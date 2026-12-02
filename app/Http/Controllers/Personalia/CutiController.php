<?php

namespace App\Http\Controllers\Personalia;

use App\Support\TransaksiKunci;

use App\Http\Controllers\Controller;
use App\Exports\GenericExport;
use App\Models\CutiBalance;
use App\Models\CutiPeriod;
use App\Models\CutiRequest;
use App\Models\CutiTemplate;
use App\Models\User;
use App\Services\HRDNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class CutiController extends Controller
{
    public function __construct(private readonly HRDNotificationService $notif) {}

    public function index(Request $request, string $userId)
    {
        $query = CutiRequest::with(['user', 'template'])
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->get('jenis'), fn ($q, $j) => $q->whereHas('template', fn ($qq) => $qq->where('jenis', $j)));

        // Staff hanya lihat miliknya sendiri
        $currentUserId = Auth::id();
        $user = User::find($userId);
        $isOwnProfile = $currentUserId == $userId;

        if ($isOwnProfile) {
            $query->where('user_id', $userId);
        }

        $cutiRequests = $query->orderBy('created_at', 'desc')->paginate(20);

        // Quota summary
        $period = CutiPeriod::where('is_active', true)->first();
        $quotas = $period
            ? CutiBalance::with('template')->where('user_id', $userId)->where('cuti_period_id', $period->id)->get()
            : collect();

        return view('personalia.cuti.index', compact('userId', 'cutiRequests', 'quotas', 'period'));
    }

    public function create(Request $request, string $userId)
    {
        $templates = CutiTemplate::where('is_active', true)->orderBy('urutan')->get();
        $period = CutiPeriod::where('is_active', true)->first();
        $quotas = $period
            ? CutiBalance::where('user_id', $userId)->where('cuti_period_id', $period->id)->get()->keyBy('cuti_template_id')
            : collect();

        return view('personalia.cuti.create', compact('userId', 'templates', 'period', 'quotas'));
    }

    public function store(Request $request, string $userId)
    {
        $validated = $request->validate([
            'cuti_template_id' => 'required|uuid|exists:cuti_templates,id',
            'tanggal_mulai' => 'required|date|after_or_equal:today',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'alasan' => 'nullable|string|max:1000',
        ]);

        $period = CutiPeriod::where('is_active', true)->first();
        $balance = CutiBalance::where('user_id', $userId)
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->where('cuti_template_id', $validated['cuti_template_id'])
            ->first();

        $start = Carbon::parse($validated['tanggal_mulai']);
        $end = Carbon::parse($validated['tanggal_selesai']);
        $jumlah = $start->diffInDays($end) + 1;

        if ($balance && $balance->tersisa < $jumlah) {
            return redirect()->back()->withInput()->with('error', 'Sisa quota tidak mencukupi. Tersisa: '.$balance->tersisa.' hari.');
        }

        TransaksiKunci::jalankan(function () use ($validated, $userId, $jumlah, $period) {
            $cuti = CutiRequest::create([
                'user_id' => $userId,
                'cuti_template_id' => $validated['cuti_template_id'],
                'cuti_period_id' => $period?->id,
                'tanggal_mulai' => $validated['tanggal_mulai'],
                'tanggal_selesai' => $validated['tanggal_selesai'],
                'jumlah_hari' => $jumlah,
                'alasan' => $validated['alasan'] ?? null,
                'status' => CutiRequest::STATUS_PENDING,
                'approval_chain' => $this->defaultApprovalChain(),
                'approval_stage' => 0,
            ]);
            try {
                $this->notif->notifyCutiRequest($cuti);
            } catch (\Throwable $e) {
            }
        });

        return redirect()->route('user.cuti.index', $userId)
            ->with('success', 'Pengajuan cuti berhasil dikirim.');
    }

    public function show(Request $request, string $userId, string $id)
    {
        $cuti = CutiRequest::with(['user', 'template', 'period', 'approver', 'rejector'])
            ->where('id', $id)->firstOrFail();
        $sisaKuota = null;
        if ($cuti->cuti_period_id) {
            $sisaKuota = CutiBalance::where('user_id', $cuti->user_id)
                ->where('cuti_period_id', $cuti->cuti_period_id)
                ->where('cuti_template_id', $cuti->cuti_template_id)
                ->value('tersisa');
        }

        return view('personalia.cuti.show', compact('userId', 'cuti', 'sisaKuota'));
    }

    public function edit(Request $request, string $userId, string $id)
    {
        $cuti = CutiRequest::where('id', $id)->where('user_id', $userId)->firstOrFail();
        if ($cuti->status !== CutiRequest::STATUS_PENDING) {
            return redirect()->route('user.cuti.index', $userId)->with('error', 'Cuti sudah diproses, tidak dapat diedit.');
        }
        $templates = CutiTemplate::where('is_active', true)->orderBy('urutan')->get();
        $period = CutiPeriod::where('is_active', true)->first();

        return view('personalia.cuti.edit', compact('userId', 'cuti', 'templates', 'period'));
    }

    public function update(Request $request, string $userId, string $id)
    {
        $cuti = CutiRequest::where('id', $id)->where('user_id', $userId)->firstOrFail();
        if ($cuti->status !== CutiRequest::STATUS_PENDING) {
            return redirect()->route('user.cuti.index', $userId)->with('error', 'Tidak dapat mengupdate cuti yang sudah diproses.');
        }

        $validated = $request->validate([
            'cuti_template_id' => 'required|uuid|exists:cuti_templates,id',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'alasan' => 'nullable|string|max:1000',
        ]);

        $start = Carbon::parse($validated['tanggal_mulai']);
        $end = Carbon::parse($validated['tanggal_selesai']);
        $jumlah = $start->diffInDays($end) + 1;

        $cuti->update([
            'cuti_template_id' => $validated['cuti_template_id'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'jumlah_hari' => $jumlah,
            'alasan' => $validated['alasan'] ?? null,
        ]);

        return redirect()->route('user.cuti.index', $userId)
            ->with('success', 'Data cuti berhasil diupdate.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $cuti = CutiRequest::where('id', $id)->where('user_id', $userId)->firstOrFail();
        if ($cuti->status !== CutiRequest::STATUS_PENDING) {
            return redirect()->route('user.cuti.index', $userId)->with('error', 'Tidak dapat menghapus cuti yang sudah diproses.');
        }
        $cuti->delete();

        return redirect()->route('user.cuti.index', $userId)->with('success', 'Pengajuan cuti berhasil dihapus.');
    }

    public function approval(Request $request, string $userId)
    {
        $pending = CutiRequest::with(['user', 'template'])
            ->where('status', CutiRequest::STATUS_PENDING)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('personalia.cuti.approval', compact('userId', 'pending'));
    }

    public function approve(Request $request, string $userId, string $id)
    {
        $cuti = CutiRequest::findOrFail($id);
        if ($cuti->status !== CutiRequest::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Cuti sudah diproses.');
        }

        $chain = $cuti->approval_chain ?: $this->defaultApprovalChain();
        $stage = (int) ($cuti->approval_stage ?? 0);
        if ($stage >= count($chain)) {
            return redirect()->back()->with('error', 'Tahap approval tidak valid.');
        }

        $this->authorizeApprovalStage($request->user(), $chain[$stage]['level'] ?? 0);
        $chain[$stage]['status'] = 'approved';
        $chain[$stage]['approved_by'] = $request->user()->id;
        $chain[$stage]['approved_at'] = now()->toDateTimeString();
        $stage++;
        $isFinal = $stage >= count($chain);

        try {
            TransaksiKunci::jalankan(function () use ($cuti, $chain, $stage, $isFinal, $request) {
                $cuti->update([
                    'approval_chain' => $chain,
                    'approval_stage' => $stage,
                    'status' => $isFinal ? CutiRequest::STATUS_APPROVED : CutiRequest::STATUS_PENDING,
                    'approved_at' => $isFinal ? now() : null,
                    'approved_by' => $isFinal ? $request->user()->id : null,
                    'approval_notes' => $request->input('notes', $cuti->approval_notes),
                ]);

                if (! $isFinal) {
                    return;
                }

                $balance = CutiBalance::query()
                    ->where('user_id', $cuti->user_id)
                    ->where('cuti_template_id', $cuti->cuti_template_id)
                    ->when($cuti->cuti_period_id, fn ($q) => $q->where('cuti_period_id', $cuti->cuti_period_id))
                    ->lockForUpdate()->first();

                if ($balance && $balance->tersisa < $cuti->jumlah_hari) {
                    throw new \RuntimeException('Sisa kuota cuti tidak mencukupi saat approval.');
                }
                if ($balance) {
                    $balance->update([
                        'digunakan' => $balance->digunakan + $cuti->jumlah_hari,
                        'tersisa' => $balance->tersisa - $cuti->jumlah_hari,
                    ]);
                }
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        try {
            $this->notif->notifyCutiDecision($cuti->fresh(), $isFinal ? 'approved' : 'pending');
        } catch (\Throwable $e) {
        }

        return redirect()->route('user.cuti.approval', $userId)
            ->with('success', $isFinal ? 'Cuti disetujui penuh.' : 'Persetujuan tahap '.$stage.' dicatat; menunggu approver berikutnya.');
    }

    public function reject(Request $request, string $userId, string $id)
    {
        $validated = $request->validate(['rejection_reason' => 'required|string|max:500']);
        $cuti = CutiRequest::findOrFail($id);
        if ($cuti->status !== CutiRequest::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Cuti sudah diproses.');
        }
        $chain = $cuti->approval_chain ?: $this->defaultApprovalChain();
        $stage = (int) ($cuti->approval_stage ?? 0);
        if ($stage < count($chain)) {
            $this->authorizeApprovalStage($request->user(), $chain[$stage]['level'] ?? 0);
        }

        $cuti->update([
            'status' => CutiRequest::STATUS_REJECTED,
            'rejected_at' => now(),
            'rejected_by' => $userId,
            'rejection_reason' => $validated['rejection_reason'],
        ]);

        try {
            $this->notif->notifyCutiDecision($cuti, 'rejected');
        } catch (\Throwable $e) {
        }

        return redirect()->route('user.cuti.approval', $userId)
            ->with('success', 'Cuti berhasil ditolak.');
    }

    public function rekap(Request $request, string $userId)
    {
        $period = CutiPeriod::where('is_active', true)->first();

        $stats = CutiRequest::with('template')
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->selectRaw('status, COUNT(*) as total, SUM(jumlah_hari) as total_hari')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $byTemplate = CutiRequest::with('template')
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->selectRaw('cuti_template_id, COUNT(*) as total, SUM(jumlah_hari) as total_hari')
            ->groupBy('cuti_template_id')
            ->get();

        $rows = CutiRequest::with(['user:id,name', 'template:id,nama', 'approver:id,name'])
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->latest('created_at')->paginate(20)->withQueryString();

        return view('personalia.cuti.rekap', compact('userId', 'stats', 'byTemplate', 'rows', 'period'));
    }

    public function rekapExport(Request $request, string $userId)
    {
        $period = CutiPeriod::where('is_active', true)->first();
        $rows = CutiRequest::with(['user:id,name', 'template:id,nama'])
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->orderByDesc('created_at')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Nama GTK', 'Jenis Cuti', 'Tanggal Mulai', 'Tanggal Selesai', 'Jumlah Hari', 'Status', 'Disetujui Oleh', 'Tanggal Approval']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->user?->name, $row->template?->nama,
                    $row->tanggal_mulai?->format('Y-m-d'), $row->tanggal_selesai?->format('Y-m-d'),
                    $row->jumlah_hari, $row->status, $row->approved_by, $row->approved_at?->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, 'rekap-cuti-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function rekapExcel(Request $request, string $userId)
    {
        $rows = CutiRequest::with(['user:id,name', 'template:id,nama'])
            ->where('cuti_period_id', \App\Models\CutiPeriod::where('is_active', true)->value('id'))
            ->orderByDesc('created_at')->get()
            ->map(fn ($row) => [
                'Nama GTK' => $row->user?->name,
                'Jenis Cuti' => $row->template?->nama,
                'Tanggal Mulai' => $row->tanggal_mulai?->format('Y-m-d'),
                'Tanggal Selesai' => $row->tanggal_selesai?->format('Y-m-d'),
                'Jumlah Hari' => $row->jumlah_hari,
                'Status' => $row->status,
                'Disetujui Oleh' => $row->approved_by,
                'Tanggal Approval' => $row->approved_at?->format('Y-m-d H:i'),
            ])->values()->all();

        return Excel::download(new GenericExport($rows), 'rekap-cuti-'.now()->format('Ymd').'.xlsx');
    }

    public function rekapPdf(Request $request, string $userId)
    {
        $rows = CutiRequest::with(['user:id,name', 'template:id,nama'])
            ->where('cuti_period_id', \App\Models\CutiPeriod::where('is_active', true)->value('id'))
            ->orderByDesc('created_at')->get();

        return app(\App\Services\Pdf\DocumentPdfService::class)->fromView(
            'personalia.cuti.rekap-pdf', compact('rows', 'userId'), 'rekap-cuti-'.now()->format('Ymd'), 'landscape'
        );
    }

    public function quota(Request $request, string $userId)
    {
        $period = CutiPeriod::where('is_active', true)->first();
        $balances = CutiBalance::with('template')
            ->where('user_id', $userId)
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->get();

        // All GTK balances untuk admin view
        $allBalances = CutiBalance::with(['template', 'user'])
            ->when($period, fn ($q) => $q->where('cuti_period_id', $period->id))
            ->orderBy('user_id')
            ->get()
            ->groupBy('user_id');

        return view('personalia.cuti.quota', compact('userId', 'balances', 'allBalances', 'period'));
    }

    public function settings(Request $request, string $userId)
    {
        $templates = CutiTemplate::orderBy('urutan')->get();
        $periods = CutiPeriod::orderBy('start_date', 'desc')->get();

        return view('personalia.cuti.settings', compact('userId', 'templates', 'periods'));
    }

    public function settingsStore(Request $request, string $userId)
    {
        $type = $request->get('_type');

        if ($type === 'template') {
            $validated = $request->validate([
                'nama' => 'required|string|max:100',
                'jenis' => 'required|in:TAHUNAN,SAKIT,BESAR,LAINNYA',
                'jumlah_hari' => 'required|integer|min:1|max:365',
                'paid' => 'boolean',
                'deskripsi' => 'nullable|string',
                'urutan' => 'nullable|integer',
            ]);
            $validated['paid'] = $request->boolean('paid');
            CutiTemplate::create($validated);
        } elseif ($type === 'period') {
            $validated = $request->validate([
                'name' => 'required|string|max:50',
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date',
            ]);
            if ($request->boolean('set_active')) {
                CutiPeriod::query()->update(['is_active' => false]);
            }
            $validated['is_active'] = $request->boolean('set_active', false);
            CutiPeriod::create($validated);
        }

        return redirect()->back()->with('success', 'Pengaturan berhasil disimpan.');
    }

    private function defaultApprovalChain(): array
    {
        return [
            ['level' => 1, 'role' => 'Kepala Personalia', 'status' => 'pending'],
            ['level' => 2, 'role' => 'Pimpinan', 'status' => 'pending'],
        ];
    }

    private function authorizeApprovalStage($user, int $level): void
    {
        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return;
        }

        $jabatan = strtolower(trim((string) ($user->employment?->jabatan ?? '')));
        $isHead = str_contains($jabatan, 'kepala humas') || str_contains($jabatan, 'kepala personalia') || str_contains($jabatan, 'wakil kepala personalia');
        $isPimpinan = $user->hasRole('Pimpinan');

        abort_unless(($level === 1 && $isHead) || ($level === 2 && $isPimpinan), 403, 'Anda bukan approver pada tahap ini.');
    }

    public function datatable(Request $request, string $userId)
    {
        $query = CutiRequest::with(['template', 'user'])
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s));

        if (Auth::id() != $userId) {
            $query->where('user_id', $userId);
        }

        return datatables()->of($query->orderBy('created_at', 'desc'))
            ->addColumn('gtk', fn ($r) => $r->user?->name ?? '-')
            ->addColumn('jenis_cuti', fn ($r) => $r->template?->nama ?? '-')
            ->addColumn('tanggal', fn ($r) => $r->tanggal_mulai->format('d/m').' - '.$r->tanggal_selesai->format('d/m/Y'))
            ->addColumn('status_badge', fn ($r) => match ($r->status) {
                'PENDING' => '<span class="badge bg-warning-subtle text-warning">Menunggu</span>',
                'APPROVED' => '<span class="badge bg-success-subtle text-success">Disetujui</span>',
                'REJECTED' => '<span class="badge bg-danger-subtle text-danger">Ditolak</span>',
                default => '<span class="badge bg-secondary-subtle">-</span>',
            })
            ->rawColumns(['status_badge'])
            ->make(true);
    }
}

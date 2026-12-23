<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;
use App\Events\StudentMutatedOut;
use App\Models\GtkEmployment;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentMutationOut;
use App\Models\StudentMutationSetting;
use App\Services\Documents\DocumentSigningService;
use App\Services\Documents\DocumentVisualService;
use App\Services\Documents\SchoolLeaderService;
use App\Services\SchoolUnitService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Pharaonic\Hijri\Hijri;
use App\Support\UserJabatan;

class StudentMutationOutController extends Controller
{
    public function index(Request $request)
    {
        $userId = request()->route('userId');

        $query = StudentMutationOut::with(['student', 'school', 'requestedBy'])
            ->orderByDesc('created_at');

        // Scoped user: only their school
        $schoolId = $request->attributes->get('schoolContextId');
        if ($schoolId) {
            $query->where('school_id', $schoolId);
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->where('student_name', 'like', "%{$q}%")
                ->orWhere('student_nisn', 'like', "%{$q}%")
                ->orWhere('letter_number', 'like', "%{$q}%")
            );
        }
        if ($request->filled('out_type')) {
            $query->where('out_type', $request->out_type);
        }

        // Determine view and out_type filter based on route
        $routeName = $request->route()->getName();
        $view = match (true) {
            str_contains($routeName, 'mutations-lulus') => 'mutations-lulus.index',
            str_contains($routeName, 'mutations-do') => 'mutations-do.index',
            default => 'mutations-out.index',
        };

        // Force out_type filter based on route
        if (str_contains($routeName, 'mutations-lulus')) {
            $query->where('out_type', 'graduation');
        } elseif (str_contains($routeName, 'mutations-do')) {
            $query->where('out_type', 'dropout');
        }

        // Statistik status — dihitung dari base query setelah school scope, search,
        // dan filter out_type (route/menu). Filter status baru diterapkan pada listing
        // setelah clone agar kartu tetap menampilkan sebaran status (COUNT murah).
        // Halaman Lulus/DO otomatis hanya menghitung out_type terkait dari route.
        $statQuery = clone $query;
        $statistics = [
            'total' => (clone $statQuery)->count(),
            'draft' => (clone $statQuery)->where('status', 'draft')->count(),
            'submitted' => (clone $statQuery)->where('status', 'submitted')->count(),
            'approved' => (clone $statQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $statQuery)->where('status', 'rejected')->count(),
        ];

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $mutations = $query->paginate(15)->withQueryString();
        $schools = School::orderBy('name')->get();

        return view($view, compact('mutations', 'schools', 'userId', 'statistics'));
    }

    public function create(Request $request)
    {
        $this->abortIfOperationalUnit();
        $userId = request()->route('userId');
        $schools = School::orderBy('name')->get();

        $schoolContextId = $request->attributes->get('schoolContextId');
        $school = $schoolContextId ? School::find($schoolContextId) : null;
        $schoolGender = $request->attributes->get('schoolGender');

        $student = null;
        if ($request->filled('student_id')) {
            $student = Student::with(['school', 'currentClassHistory.studyGroup'])
                ->when($schoolContextId, fn ($q) => $q->where('school_id', $schoolContextId))
                ->find($request->student_id);
        }
        if ($request->filled('student_id') && ! $student) {
            return redirect()->route('user.mutations-out.index', ['userId' => $userId])
                ->with('error', 'Santri tidak ditemukan pada satuan pendidikan Anda.');
        }

        // Ambil NUPY & nama kepala sekolah
        // Prioritas 1: gtk_employments berdasarkan principal_user_id di school
        // Prioritas 2: school.principal_name / principal_nip / principal_nupy
        $headEmployment = null;
        if ($schoolContextId && $school?->principal_user_id) {
            $headEmployment = GtkEmployment::with('user')
                ->where('school_id', $schoolContextId)
                ->where('user_id', $school->principal_user_id)
                ->first();
        }
        $leader = app(SchoolLeaderService::class)->forSchool($school);
        $defaultHeadName = $leader['display_name'];
        $defaultHeadNupy = $leader['nupy'];
        $defaultHeadTitle = 'Kepala Sekolah';

        // Default tanggal Masehi hari ini
        $defaultDate = now()->format('Y-m-d');
        $defaultDateHijri = $this->toHijri($defaultDate);

        // Load all active students grouped by class — no AJAX needed.
        // Filter gender sekolah bersifat lunak: bila data gender tidak konsisten
        // (mis. sekolah putra tetapi santri tercatat P), santri tetap ditampilkan
        // agar form mutasi tidak kosong.
        $studentQuery = Student::with(['currentClassHistory.studyGroup', 'mahroms', 'primaryMahrom'])
            ->where('status', 'active');
        if ($schoolContextId) {
            $studentQuery->where('school_id', $schoolContextId);
        }

        $allStudents = $studentQuery->preferredOrder()->get();

        if ($schoolGender) {
            $preferredGender = $schoolGender === 'putra' ? 'L' : 'P';
            $genderFiltered = $allStudents->where('gender', $preferredGender);

            if ($genderFiltered->isNotEmpty()) {
                $allStudents = $genderFiltered->values();
            }
        }
        $groupedStudents = [];
        $studentParentData = [];
        foreach ($allStudents as $s) {
            $sg = $s->currentClassHistory?->studyGroup;
            $label = $sg ? $sg->full_name : 'Tanpa Kelas';
            if (! isset($groupedStudents[$label])) {
                $groupedStudents[$label] = [];
            }
            $groupedStudents[$label][] = $s;
            $studentParentData[$s->id] = $this->parentDataFor($s);
        }

        // Determine out_type from route
        $routeName = $request->route()->getName();
        $defaultOutType = match (true) {
            str_contains($routeName, 'mutations-lulus') => 'graduation',
            str_contains($routeName, 'mutations-do') => 'dropout',
            default => 'mutation',
        };

        $mutationLayout = StudentMutationSetting::forSchool($schoolContextId)->layoutSettings();

        return view('mutations-out.create', compact(
            'schools', 'student', 'userId', 'schoolContextId', 'school',
            'groupedStudents', 'defaultOutType',
            'defaultHeadName', 'defaultHeadNupy', 'defaultHeadTitle',
            'defaultDate', 'defaultDateHijri', 'mutationLayout', 'studentParentData'
        ));
    }

    /**
     * Data orang tua/wali untuk autofill surat mutasi.
     *
     * @return array{name: string, occupation: string, phone: string, address: string}
     */
    private function parentDataFor(Student $student): array
    {
        $mahroms = $student->mahroms ?? collect();
        $parent = $student->primaryMahrom
            ?: $mahroms->firstWhere('is_primary', true)
            ?: $mahroms->firstWhere('relationship', 'ayah')
            ?: $mahroms->firstWhere('relationship', 'ibu')
            ?: $mahroms->firstWhere('relationship', 'wali')
            ?: $mahroms->first();

        return [
            'name' => (string) ($parent?->name ?: ($student->father_name ?: ($student->mother_name ?: ($student->guardian_name ?: '')))),
            'occupation' => (string) ($student->father_occupation ?: ($student->mother_occupation ?: ($student->guardian_occupation ?: ''))),
            'phone' => (string) ($parent?->phone ?: ($student->phone ?: ($student->mobile_phone ?: ''))),
            'address' => (string) ($parent?->address ?: ($student->address ?: '')),
        ];
    }

    public function store(Request $request)
    {
        $this->authorizeMutationWrite();
        $this->abortIfOperationalUnit();
        $userId = request()->route('userId');
        $schoolContextId = $request->attributes->get('schoolContextId');

        $data = $request->validate([
            'school_id' => 'required|exists:schools,id',
            'student_id' => 'nullable|exists:students,id',
            'out_type' => 'required|in:mutation,dropout,graduation',
            'student_name' => 'required|string|max:255',
            'student_nisn' => 'nullable|string|max:20',
            'student_nis' => 'nullable|string|max:20',
            'student_gender' => 'nullable|in:L,P',
            'student_birth_date' => 'nullable|date',
            'student_birth_place' => 'nullable|string|max:100',
            'student_address' => 'nullable|string|max:500',
            'student_previous_school' => 'nullable|string|max:255',
            'student_current_class' => 'nullable|string|max:50',
            'parent_name' => 'nullable|string|max:255',
            'parent_occupation' => 'nullable|string|max:100',
            'parent_address' => 'nullable|string|max:500',
            'parent_phone' => 'nullable|string|max:30',
            // Mutation fields
            'destination_school_name' => 'nullable|string|max:255',
            'destination_school_address' => 'nullable|string|max:500',
            'letter_number' => 'nullable|string|max:50',
            'institution_name' => 'nullable|string|max:255',
            'institution_address' => 'nullable|string|max:500',
            'institution_phone' => 'nullable|string|max:50',
            'institution_email' => 'nullable|email|max:100',
            'head_name' => 'nullable|string|max:100',
            'head_title' => 'nullable|string|max:100',
            'head_nupy' => 'nullable|string|max:50',
            'established_city' => 'nullable|string|max:100',
            'established_date' => 'nullable|date',
            'hijri_date' => 'nullable|string|max:100',
            'reason' => 'nullable|string',
            'notes' => 'nullable|string',
            // Graduation fields
            'graduation_year' => 'nullable|integer|min:1900|max:2100',
            'graduation_certificate_number' => 'nullable|string|max:50',
            'graduation_school_name' => 'nullable|string|max:255',
        ]);

        // Ensure empty student_id becomes null to avoid FK constraint violation
        if (empty($data['student_id'])) {
            unset($data['student_id']);
        } elseif (! Student::where('id', $data['student_id'])
            ->when($schoolContextId, fn ($q) => $q->where('school_id', $schoolContextId))
            ->exists()) {
            return redirect()->back()->withInput()->with('error', 'Santri terpilih tidak ditemukan pada satuan pendidikan Anda.');
        }

        // Satuan pendidikan aktif selalu menjadi pemilik data mutasi.
        if ($schoolContextId) {
            $data['school_id'] = $schoolContextId;
        }

        // Jenis mutasi mengikuti konteks menu (Lulus / Drop Out / Mutasi Keluar).
        $routeName = (string) $request->route()->getName();
        if (str_contains($routeName, 'mutations-lulus')) {
            $data['out_type'] = 'graduation';
        } elseif (str_contains($routeName, 'mutations-do')) {
            $data['out_type'] = 'dropout';
        }

        try {
            $mutation = StudentMutationOut::create([
                ...$data,
                'requested_by' => Auth::id(),
                'status' => $request->boolean('submit_now') ? 'submitted' : 'draft',
            ]);
        } catch (\Throwable $e) {
            // Detail teknis hanya masuk log — pesan ke pengguna tidak boleh
            // membocorkan nama kolom/tabel maupun query database.
            Log::error('Gagal menyimpan data PD Keluar.', [
                'user_id' => Auth::id(),
                'school_id' => $data['school_id'] ?? $schoolContextId,
                'out_type' => $data['out_type'] ?? null,
                'exception' => $e,
            ]);

            return redirect()->back()->withInput()
                ->with('error', 'Data PD Keluar gagal disimpan. Periksa kembali isian Anda lalu coba lagi.');
        }

        return redirect()->route($this->showRouteName($mutation->out_type), ['userId' => $userId, 'mutationUuid' => $mutation->id])
            ->with('success', 'Data '.$this->typeLabel($mutation->out_type).' berhasil disimpan.');
    }

    public function show(string $userId, string $mutationUuid)
    {
        $mutation = $this->findScopedMutation($mutationUuid)
            ->load(['student', 'school', 'requestedBy', 'approvedBy']);

        return view('mutations-out.show', compact('mutation', 'userId'));
    }

    public function submit(string $userId, string $mutationUuid)
    {
        $this->authorizeMutationWrite();
        $this->abortIfOperationalUnit();
        $mutation = $this->findScopedMutation($mutationUuid);

        if ($mutation->status !== 'draft') {
            return back()->with('error', 'Hanya data berstatus draft yang dapat diajukan.');
        }

        $mutation->update(['status' => 'submitted', 'submitted_at' => now()]);

        return back()->with('success', $this->typeLabel($mutation->out_type).' berhasil diajukan.');
    }

    public function approve(Request $request, string $userId, string $mutationUuid)
    {
        $this->authorizeMutationDecision();
        $this->abortIfOperationalUnit();
        $mutation = $this->findScopedMutation($mutationUuid)->load('student');

        if (in_array($mutation->status, ['approved', 'rejected'], true)) {
            return back()->with('error', 'Data mutasi ini sudah diproses sebelumnya.');
        }

        if (! $mutation->student) {
            return back()->with('error', 'Mutasi tanpa santri terdaftar tidak dapat disetujui. Lengkapi data santri terlebih dahulu.');
        }

        $this->approveMutation($mutation);

        return back()->with('success', $this->typeLabel($mutation->out_type).' berhasil disetujui.');
    }

    /**
     * Aksi massal: submit / approve / reject untuk data terpilih.
     * Melayani semua jenis (mutasi keluar, lulus, drop out).
     */
    public function bulk(Request $request, string $userId)
    {
        $data = $request->validate([
            'action' => 'required|in:submit,approve,reject',
            'ids' => 'required|array|min:1',
            'ids.*' => 'string',
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $data['action'] === 'submit' ? $this->authorizeMutationWrite() : $this->authorizeMutationDecision();

        $schoolContextId = $request->attributes->get('schoolContextId');

        $mutations = StudentMutationOut::query()
            ->when($schoolContextId, fn ($q) => $q->where('school_id', $schoolContextId))
            ->whereIn('id', $data['ids'])
            ->get();

        $processed = 0;
        $skipped = 0;

        foreach ($mutations as $mutation) {
            $final = in_array($mutation->status, ['approved', 'rejected'], true);

            if ($data['action'] === 'submit' && $mutation->status === 'draft') {
                $mutation->update(['status' => 'submitted', 'submitted_at' => now()]);
                $processed++;
            } elseif ($data['action'] === 'approve' && ! $final && $mutation->student) {
                $this->approveMutation($mutation);
                $processed++;
            } elseif ($data['action'] === 'reject' && ! $final) {
                $mutation->update([
                    'status' => 'rejected',
                    'rejection_reason' => $data['rejection_reason'] ?? 'Ditolak massal',
                    'rejected_by' => Auth::id(),
                    'rejected_at' => now(),
                ]);
                $processed++;
            } else {
                $skipped++;
            }
        }

        $message = "Aksi massal: {$processed} data diproses";
        if ($skipped > 0) {
            $message .= ", {$skipped} dilewati (status/santri tidak sesuai)";
        }

        return back()->with($processed > 0 ? 'success' : 'error', $message.'.');
    }

    /**
     * Inti approval (dipakai tombol tunggal & aksi massal).
     */
    private function approveMutation(StudentMutationOut $mutation): void
    {
        TransaksiKunci::jalankan(function () use ($mutation) {
            $mutation->update([
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);
        });

        $outType = match ($mutation->out_type) {
            'graduation' => StudentMutatedOut::TYPE_GRADUATION,
            'dropout' => StudentMutatedOut::TYPE_DROPOUT,
            default => StudentMutatedOut::TYPE_MUTATION,
        };

        StudentMutatedOut::dispatch(
            $mutation->student,
            $mutation,
            $outType,
            $mutation->established_date?->toDateString() ?? now()->toDateString(),
            auth()->id(),
        );
    }

    /**
     * Lengkapi data surat (nomor surat, sekolah tujuan, alasan).
     *
     * Dipakai untuk surat yang dibuat otomatis dari proses Kenaikan Kelas:
     * data santri sudah terisi, admin hanya perlu melengkapi nomor & tujuan.
     */
    public function updateLetter(Request $request, string $userId, string $mutationUuid)
    {
        $this->authorizeMutationWrite();
        $mutation = $this->findScopedMutation($mutationUuid);

        $data = $request->validate([
            'letter_number' => 'nullable|string|max:50',
            'destination_school_name' => 'nullable|string|max:255',
            'destination_school_address' => 'nullable|string|max:500',
            'reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
        ], [
            'max' => ':attribute maksimal :max karakter.',
        ], [
            'letter_number' => 'nomor surat',
            'destination_school_name' => 'sekolah tujuan',
            'destination_school_address' => 'alamat sekolah tujuan',
            'reason' => 'alasan',
            'notes' => 'catatan',
        ]);

        $mutation->update($data);

        return back()->with('success', 'Data surat mutasi berhasil diperbarui.');
    }

    public function reject(Request $request, string $userId, string $mutationUuid)
    {
        $this->authorizeMutationDecision();
        $mutation = $this->findScopedMutation($mutationUuid);

        if (in_array($mutation->status, ['approved', 'rejected'], true)) {
            return back()->with('error', 'Data mutasi ini sudah diproses sebelumnya.');
        }

        $mutation->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
            'rejected_by' => Auth::id(),
            'rejected_at' => now(),
        ]);

        return back()->with('success', $this->typeLabel($mutation->out_type).' ditolak.');
    }

    public function destroy(string $userId, string $mutationUuid)
    {
        $this->authorizeMutationWrite();
        $mutation = $this->findScopedMutation($mutationUuid);
        if ($mutation->status !== 'draft') {
            return back()->with('error', 'Data yang sudah diajukan tidak bisa dihapus.');
        }
        $outType = $mutation->out_type;
        $mutation->delete();

        return redirect()->route($this->indexRouteName($outType), ['userId' => $userId])
            ->with('success', 'Data '.$this->typeLabel($outType).' berhasil dihapus.');
    }

    public function saveLayout(Request $request, string $userId)
    {
        $this->authorizeMutationWrite();
        $schoolId = $request->attributes->get('schoolContextId') ?: $request->input('school_id');
        abort_unless($schoolId && School::whereKey($schoolId)->exists(), 422, 'Satuan pendidikan tidak ditemukan.');

        $validated = $request->validate([
            'margin_top' => 'required|numeric|min:0|max:50',
            'margin_right' => 'required|numeric|min:0|max:50',
            'margin_bottom' => 'required|numeric|min:0|max:50',
            'margin_left' => 'required|numeric|min:0|max:50',
            'font_family' => 'required|in:Times New Roman,Arial,Georgia,Bookman Old Style,Tahoma',
            'font_size' => 'required|numeric|min:6|max:24',
            'line_height' => 'required|numeric|min:1|max:2.5',
            'paper_size' => 'required|in:a4,folio,letter',
            'show_kop' => 'nullable|boolean',
        ]);

        StudentMutationSetting::updateOrCreate(
            ['school_id' => $schoolId],
            $validated + [
                'show_kop' => $request->boolean('show_kop'),
                'updated_by' => $request->user()?->id,
            ]
        );

        return back()->with('success', 'Pengaturan surat mutasi berhasil disimpan. Preview PDF sudah memakai pengaturan baru.');
    }

    public function previewPdf(Request $request)
    {
        $schoolContextId = $request->attributes->get('schoolContextId');
        $schoolId = $schoolContextId ?: $request->input('school_id');
        $school = $schoolId ? School::find($schoolId) : null;
        abort_unless($school, 422, 'Satuan pendidikan tidak ditemukan untuk preview.');
        $principal = app(SchoolLeaderService::class)->forSchool($school);

        $mutation = new StudentMutationOut($request->except([
            '_token', '_method', 'submit_now', 'student_id', 'school_id',
        ]));

        $mutation->school_id = $school->id;
        $mutation->out_type = in_array($request->input('out_type'), ['mutation', 'graduation', 'dropout'], true)
            ? $request->input('out_type')
            : ($this->isLulusRoute($request) ? 'graduation' : ($this->isDoRoute($request) ? 'dropout' : 'mutation'));
        $mutation->status = 'draft';
        $mutation->requested_by = Auth::id();
        $mutation->student_birth_date = $request->filled('student_birth_date')
            ? Carbon::parse($request->input('student_birth_date'))
            : null;
        $mutation->established_date = $request->filled('established_date')
            ? Carbon::parse($request->input('established_date'))
            : now();
        $mutation->setRelation('school', $school);
        $layout = StudentMutationSetting::forSchool($school->id)->layoutSettings();
        $documentMedia = app(DocumentVisualService::class)->viewData($school, 'mutasi');

        $html = view('mutations-out.print.pdf', [
            'mutation' => $mutation,
            'userId' => $request->route('userId'),
            'school' => $school,
            'layout' => $layout,
            'principal' => $principal,
            // QR final baru diterbitkan saat dokumen disimpan.
            'verification' => ['preview' => true],
            'documentMedia' => $documentMedia,
        ])->render();

        $dompdf = new Dompdf;
        $dompdf->loadHtml($html);
        $dompdf->setPaper($this->dompdfPaper($layout['paper_size'] ?? 'a4'));
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Preview-Surat-Mutasi.pdf"',
        ]);
    }

    private function dompdfPaper(string $paper): string
    {
        return match ($paper) {
            'folio' => 'folio',
            'letter' => 'letter',
            default => 'A4',
        };
    }

    private function isLulusRoute(Request $request): bool
    {
        return str_contains((string) $request->route()?->getName(), 'mutations-lulus');
    }

    private function isDoRoute(Request $request): bool
    {
        return str_contains((string) $request->route()?->getName(), 'mutations-do');
    }

    public function print(string $userId, string $mutationUuid)
    {
        $this->abortIfOperationalUnit();
        $mutation = $this->findScopedMutation($mutationUuid)->load(['student', 'school']);
        $school = $mutation->school;
        $principal = app(SchoolLeaderService::class)->forSchool($school);
        $layout = StudentMutationSetting::forSchool($school?->id)->layoutSettings();

        try {
            $verification = $this->issueVerification($mutation);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $documentMedia = app(DocumentVisualService::class)->viewData($school, 'mutasi');
        $html = view('mutations-out.print.pdf', compact('mutation', 'userId', 'school', 'layout', 'verification', 'documentMedia', 'principal'))->render();

        $dompdf = new Dompdf;
        $dompdf->loadHtml($html);
        $dompdf->setPaper($this->dompdfPaper($layout['paper_size'] ?? 'a4'));
        $dompdf->render();
        $pdf = (string) $dompdf->output();

        if ($verification) {
            app(DocumentSigningService::class)->finalize($verification['document'], $pdf);
        }

        $prefix = match ($mutation->out_type) {
            'graduation' => 'Surat-Kelulusan',
            'dropout' => 'Surat-Keterangan-DO',
            default => 'Surat-Pindah',
        };

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$prefix.'-'.($mutation->student_name ?: 'Santri').'.pdf"',
        ]);
    }

    /**
     * Daftarkan surat ke registry verifikasi publik. Kegagalan registry tidak
     * boleh menghalangi pencetakan dokumen resmi.
     */
    private function issueVerification(StudentMutationOut $mutation): ?array
    {
        // Mode PAdES ditolak selama PSrE belum siap: jangan terbit dokumen
        // yang tampak sah tanpa signature.
        $mode = app(DocumentVisualService::class)->modeForPrinting($mutation->school, 'mutasi');

        if ($mode === 'visual') {
            return null;
        }

        try {
            $title = match ($mutation->out_type) {
                'graduation' => 'Surat Keterangan Lulus',
                'dropout' => 'Surat Keterangan Drop Out',
                default => 'Surat Pindah Santri',
            };

            $leader = app(SchoolLeaderService::class)->forSchool($mutation->school);
            $signerName = $mutation->head_name ?: $leader['display_name'];
            $signers = [];
            if ($signerName) {
                $signers[] = [
                    'name' => $signerName,
                    'role' => $mutation->head_title ?: 'Kepala Sekolah',
                ];
            }

            return app(DocumentSigningService::class)->issue([
                'document_type' => 'mutasi',
                'document_number' => $mutation->letter_number,
                'title' => $title,
                'school_id' => $mutation->school_id,
                'subject_type' => 'student',
                'subject_id' => $mutation->student_id,
                'issued_by' => Auth::id(),
                'validation_mode' => $mode,
                'metadata' => [
                    'direction' => 'out',
                    'subtype' => $mutation->out_type,
                ],
            ], $signers);
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Gagal menerbitkan registry surat mutasi keluar: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Mutasi keluar/lulus/DO menonaktifkan santri. Penyusunan data hanya oleh
     * pimpinan satuan atau Tata Usaha pada konteks sekolahnya.
     */
    private function authorizeMutationWrite(): void
    {
        if ($this->isMutationAdmin()) {
            return;
        }

        $user = auth()->user();
        abort_unless(request()->attributes->get('schoolContextId'), 403, 'Pilih satuan pendidikan terlebih dahulu.');
        abort_unless(
            UserJabatan::isSchoolLeader($user)
                || UserJabatan::hasAnyLoose($user, ['kepala tata usaha', 'kepala staf tata usaha', 'tata usaha', 'staf tata usaha'])
                || $user->hasRole('Admin Tata Usaha'),
            403,
            'Hanya pimpinan satuan atau Tata Usaha yang dapat mengelola mutasi.'
        );
    }

    /**
     * Saat ini Staf TU juga memproses persetujuan (alur kelulusan berjalan
     * begitu), jadi aturan persetujuan sama dengan aturan penyusunan.
     * Pemisahan pengusul/penyetuju menunggu keputusan produk.
     */
    private function authorizeMutationDecision(): void
    {
        $this->authorizeMutationWrite();
    }

    private function isMutationAdmin(): bool
    {
        $user = auth()->user();

        return $user->isSystemAdmin() || $user->isSuperAdmin() || canPermission('super-admin-only');
    }

    private function abortIfOperationalUnit(): void
    {
        $schoolId = request()->attributes->get('schoolContextId');

        if ($schoolId && app(SchoolUnitService::class)->isOperational($schoolId)) {
            abort(403, 'Mutasi hanya dapat diproses oleh satuan pendidikan induk.');
        }
    }

    /**
     * Batasi akses data mutasi ke satuan pendidikan pengguna.
     */
    private function findScopedMutation(string $mutationUuid): StudentMutationOut
    {
        $schoolContextId = request()->attributes->get('schoolContextId');

        return StudentMutationOut::query()
            ->when($schoolContextId, fn ($q) => $q->where('school_id', $schoolContextId))
            ->findOrFail($mutationUuid);
    }

    private function showRouteName(?string $outType): string
    {
        return match ($outType) {
            'graduation' => 'user.mutations-lulus.show',
            'dropout' => 'user.mutations-do.show',
            default => 'user.mutations-out.show',
        };
    }

    private function indexRouteName(?string $outType): string
    {
        return match ($outType) {
            'graduation' => 'user.mutations-lulus.index',
            'dropout' => 'user.mutations-do.index',
            default => 'user.mutations-out.index',
        };
    }

    private function typeLabel(?string $outType): string
    {
        return match ($outType) {
            'graduation' => 'Kelulusan',
            'dropout' => 'Drop Out',
            default => 'Mutasi Keluar',
        };
    }

    private function toHijri(string $date): string
    {
        try {
            $monthsID = [
                'Muharram', 'Safar', 'Rabiul Awwal', 'Rabiul Akhir',
                'Jumadil Awwal', 'Jumadil Akhir', 'Rajab', 'Syakban',
                'Ramadan', 'Syawal', 'Dzulqa\'dah', 'Dzulhijjah',
            ];
            Hijri::getInstance();
            $h = Hijri::parse($date);

            return $h->day.' '.$monthsID[$h->month - 1].' '.$h->year.' H';
        } catch (\Throwable $e) {
            return '';
        }
    }

    // API endpoint for client-side Hijri conversion
    public function hijriConvert(Request $request)
    {
        $date = $request->get('date');
        if (! $date) {
            return response()->json(['error' => 'date required'], 422);
        }
        $hijri = $this->toHijri($date);

        return response()->json(compact('hijri'));
    }

    public function findStudent(Request $request)
    {
        $keyword = $request->get('q', '');
        $schoolContextId = $request->attributes->get('schoolContextId');
        $query = Student::query()->when($schoolContextId, fn ($q) => $q->where('school_id', $schoolContextId));
        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('nisn', 'like', "%{$keyword}%")
                    ->orWhere('uuid', 'like', "%{$keyword}%");
            });
        }
        $query->preferredOrder()->take(15);
        $students = $query->get(['id', 'uuid', 'name', 'nisn', 'status']);

        return response()->json($students);
    }
}

<?php

namespace App\Http\Controllers\Waka;

use App\Http\Controllers\Controller;
use App\Models\Ekstrakurikuler;
use App\Models\EkstrakurikulerAnggota;
use App\Models\GtkProfile;
use Illuminate\Http\Request;

class EkstrakurikulerController extends Controller
{
    public function index(Request $request)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $baseQuery = Ekstrakurikuler::query();
        if ($schoolId) {
            $baseQuery->where('school_id', $schoolId);
        }

        $query = (clone $baseQuery)->withCount(['anggotaAktif as jumlah_anggota'])
            ->with(['gtk:id,user_id', 'gtk.user:id,name', 'gtk.latestEmployment:id,user_id,nupy']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('hari')) {
            $query->where('hari', $request->hari);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'LIKE', "%{$search}%")
                    ->orWhere('pembimbing', 'LIKE', "%{$search}%")
                    ->orWhere('lokasi', 'LIKE', "%{$search}%");
            });
        }

        $ekskulList = $query->orderBy('nama')->paginate(15)->withQueryString();
        $gtkProfiles = $this->gtkOptions($schoolId);

        $statistics = [
            'total' => (clone $baseQuery)->count(),
            'aktif' => (clone $baseQuery)->where('status', Ekstrakurikuler::STATUS_AKTIF)->count(),
            'pembina' => (clone $baseQuery)->whereNotNull('gtk_id')->distinct()->count('gtk_id'),
            'peserta' => EkstrakurikulerAnggota::whereIn('ekstrakurikuler_id', (clone $baseQuery)->select('id'))
                ->where('status', EkstrakurikulerAnggota::STATUS_AKTIF)
                ->count(),
        ];

        return view('waka.ekstrakurikuler.index', compact('ekskulList', 'gtkProfiles', 'statistics'));
    }

    public function create(Request $request)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $gtks = $this->gtkOptions($schoolId);

        return view('waka.ekstrakurikuler.create', compact('gtks'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'gtk_id' => 'nullable|exists:gtk_profiles,id',
            'pembimbing' => 'nullable|string|max:255',
            'hari' => 'nullable|string|max:50',
            'jam_mulai' => 'nullable|date_format:H:i',
            'jam_selesai' => 'nullable|date_format:H:i|after:jam_mulai',
            'lokasi' => 'nullable|string|max:255',
            'deskripsi' => 'nullable|string',
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'status' => 'required|in:aktif,berhenti',
            'kuota' => 'nullable|integer|min:1',
        ]);

        $validated['school_id'] = $request->attributes->get('schoolContextId');
        if (empty($validated['gtk_id'])) {
            $validated['gtk_id'] = $request->pembimbing;
        }

        $ekskul = Ekstrakurikuler::create($validated);

        return redirect()->route('waka.ekstrakurikuler.show', ['userId' => $request->user()?->id, $ekskul->id])
            ->with('success', 'Ekstrakurikuler berhasil ditambahkan.');
    }

    public function show(Request $request, string $userId, string $ekstrakurikuler)
    {
        $id = (string) $request->route('ekstrakurikuler');
        $schoolId = $request->attributes->get('schoolContextId');
        $query = Ekstrakurikuler::with(['gtk:id,user_id', 'gtk.user:id,name', 'gtk.latestEmployment:id,user_id,nupy'])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId));
        $ekskul = $query->findOrFail($id);
        $anggota = EkstrakurikulerAnggota::with(['student:id,name,nisn', 'ekstrakurikuler:id,nama'])
            ->where('ekstrakurikuler_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();

        return view('waka.ekstrakurikuler.show', compact('ekskul', 'anggota'));
    }

    public function edit(Request $request, string $userId, string $ekstrakurikuler)
    {
        $id = (string) $request->route('ekstrakurikuler');
        $schoolId = $request->attributes->get('schoolContextId');
        $query = Ekstrakurikuler::when($schoolId, fn ($q) => $q->where('school_id', $schoolId));
        $ekskul = $query->findOrFail($id);

        $gtks = $this->gtkOptions($schoolId);

        return view('waka.ekstrakurikuler.edit', compact('ekskul', 'gtks'));
    }

    public function update(Request $request, string $userId, string $ekstrakurikuler)
    {
        $id = (string) $request->route('ekstrakurikuler');
        $schoolId = $request->attributes->get('schoolContextId');
        $ekskul = Ekstrakurikuler::when($schoolId, fn ($q) => $q->where('school_id', $schoolId))->findOrFail($id);

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'gtk_id' => 'nullable|exists:gtk_profiles,id',
            'pembimbing' => 'nullable|string|max:255',
            'hari' => 'nullable|string|max:50',
            'jam_mulai' => 'nullable|date_format:H:i',
            'jam_selesai' => 'nullable|date_format:H:i|after:jam_mulai',
            'lokasi' => 'nullable|string|max:255',
            'deskripsi' => 'nullable|string',
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'status' => 'required|in:aktif,berhenti',
            'kuota' => 'nullable|integer|min:1',
        ]);

        if (empty($validated['gtk_id'])) {
            $validated['gtk_id'] = null;
        }

        $ekskul->update($validated);

        return redirect()->route('waka.ekstrakurikuler.show', ['userId' => $request->user()?->id, $ekskul->id])
            ->with('success', 'Ekstrakurikuler berhasil diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $ekstrakurikuler)
    {
        $id = (string) $request->route('ekstrakurikuler');
        $schoolId = $request->attributes->get('schoolContextId');
        $ekskul = Ekstrakurikuler::when($schoolId, fn ($q) => $q->where('school_id', $schoolId))->findOrFail($id);
        $ekskul->delete();

        return redirect()->route('waka.ekstrakurikuler.index', ['userId' => $request->user()?->id])
            ->with('success', 'Ekstrakurikuler berhasil dihapus.');
    }

    private function gtkOptions(?string $schoolId)
    {
        $query = GtkProfile::query()
            ->with(['user:id,name', 'latestEmployment:id,user_id,nupy']);

        if ($schoolId) {
            $userIds = \App\Models\GtkEmployment::query()
                ->where('school_id', $schoolId)
                ->pluck('user_id')
                ->merge(
                    \App\Models\GtkWorkUnit::query()
                        ->whereHas('workUnit.school', fn ($q) => $q->where('id', $schoolId))
                        ->pluck('user_id')
                )
                ->unique();
            $query->whereIn('user_id', $userIds);
        }

        return $query->get()
            ->sortBy(fn ($gtk) => mb_strtolower((string) $gtk->user?->name))
            ->values();
    }
}

<?php

namespace App\Http\Controllers\Waka;

use App\Support\TransaksiKunci;
use App\Http\Controllers\Controller;
use App\Models\Ekstrakurikuler;
use App\Models\EkstrakurikulerAnggota;
use App\Models\Student;
use Illuminate\Http\Request;

class EkstrakurikulerAnggotaController extends Controller
{
    /**
     * Santri yang belum menjadi anggota aktif kegiatan ini.
     *
     * Dipakai modal "Tarik Santri": daftar dimuat sekali, pencarian
     * dilakukan di sisi browser sehingga bisa memilih beberapa santri
     * sekaligus tanpa memuat ulang tiap ketikan.
     */
    public function tersedia(Request $request)
    {
        $ekskul = $this->ekskul($request);

        $aktifIds = EkstrakurikulerAnggota::query()
            ->where('ekstrakurikuler_id', $ekskul->id)
            ->where('status', EkstrakurikulerAnggota::STATUS_AKTIF)
            ->pluck('student_id');

        $siswa = Student::query()
            ->where('school_id', $ekskul->school_id)
            ->where('status', 'active')
            ->whereNotIn('id', $aktifIds)
            ->with(['currentClassHistory.studyGroup.gradeLevel'])
            ->orderBy('name')
            ->get(['id', 'name', 'nisn', 'nis', 'gender']);

        return response()->json([
            'success' => true,
            'data' => $siswa->map(fn (Student $s) => [
                'id' => $s->id,
                'student_name' => $s->name,
                'nisn' => $s->nisn ?? '-',
                'nis' => $s->nis ?? '-',
                'class_name' => $s->currentClassHistory?->studyGroup?->name ?? '-',
                'gender' => $s->gender ?? '-',
            ])->values(),
        ]);
    }

    /**
     * Tambah beberapa santri sekaligus.
     *
     * Santri yang sudah aktif dilewati (bukan error) agar satu santri
     * bermasalah tidak menggagalkan seluruh pilihan.
     */
    public function storeMassal(Request $request)
    {
        $ekskul = $this->ekskul($request);

        $validated = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'required|exists:students,id',
            'tanggal_bergabung' => 'nullable|date',
            'status' => 'nullable|in:aktif,keluar,lulus',
            'keterangan' => 'nullable|string',
        ]);

        $tanggal = $validated['tanggal_bergabung'] ?? now()->toDateString();
        $status = $validated['status'] ?? EkstrakurikulerAnggota::STATUS_AKTIF;

        // Hanya santri pada satuan pendidikan kegiatan ini yang boleh masuk.
        $ids = Student::query()
            ->where('school_id', $ekskul->school_id)
            ->whereIn('id', $validated['student_ids'])
            ->pluck('id');

        $sudah = EkstrakurikulerAnggota::query()
            ->where('ekstrakurikuler_id', $ekskul->id)
            ->whereIn('student_id', $ids)
            ->where('status', EkstrakurikulerAnggota::STATUS_AKTIF)
            ->pluck('student_id')
            ->all();

        $baru = $ids->diff($sudah);

        TransaksiKunci::jalankan(function () use ($baru, $ekskul, $tanggal, $status, $validated) {
            foreach ($baru as $studentId) {
                EkstrakurikulerAnggota::create([
                    'ekstrakurikuler_id' => $ekskul->id,
                    'student_id' => $studentId,
                    'tanggal_bergabung' => $tanggal,
                    'status' => $status,
                    'keterangan' => $validated['keterangan'] ?? null,
                ]);
            }
        });

        $pesan = $baru->count().' santri berhasil ditambahkan.';
        if (count($sudah) > 0) {
            $pesan .= ' '.count($sudah).' santri dilewati karena sudah menjadi anggota aktif.';
        }

        return response()->json([
            'success' => true,
            'message' => $pesan,
            'ditambahkan' => $baru->count(),
            'dilewati' => count($sudah),
        ]);
    }

    public function store(Request $request, string $userId, string $ekstrakurikulerId)
    {
        $ekskul = Ekstrakurikuler::findOrFail($ekstrakurikulerId);

        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'tanggal_bergabung' => 'nullable|date',
            'status' => 'required|in:aktif,keluar,lulus',
            'keterangan' => 'nullable|string',
        ]);

        $validated['ekstrakurikuler_id'] = $ekskul->id;
        if (empty($validated['tanggal_bergabung'])) {
            $validated['tanggal_bergabung'] = now()->toDateString();
        }

        // cek duplikat aktif
        $existing = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $ekskul->id)
            ->where('student_id', $validated['student_id'])
            ->where('status', EkstrakurikulerAnggota::STATUS_AKTIF)
            ->first();
        if ($existing) {
            return back()->withErrors([
                'student_id' => 'Santri sudah menjadi anggota aktif pada kegiatan ini.',
            ])->withInput();
        }

        EkstrakurikulerAnggota::create($validated);

        return back()->with('success', 'Anggota berhasil ditambahkan.');
    }

    public function update(Request $request, string $userId, string $ekstrakurikulerId, string $id)
    {
        $ekskul = Ekstrakurikuler::findOrFail($ekstrakurikulerId);
        $anggota = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $ekskul->id)->findOrFail($id);

        $validated = $request->validate([
            'tanggal_bergabung' => 'nullable|date',
            'tanggal_keluar' => 'nullable|date|after_or_equal:tanggal_bergabung',
            'status' => 'required|in:aktif,keluar,lulus',
            'keterangan' => 'nullable|string',
        ]);

        $anggota->update($validated);

        return back()->with('success', 'Data anggota berhasil diperbarui.');
    }

    public function destroy(Request $request)
    {
        // Diambil eksplisit dari route: argumen controller diisi berdasarkan
        // posisi, sehingga {userId} bisa masuk ke $id.
        $id = (string) $request->route('id');
        $anggota = EkstrakurikulerAnggota::findOrFail($id);
        $anggota->delete();

        return back()->with('success', 'Anggota berhasil dihapus.');
    }

    /**
     * Kegiatan yang sedang dibuka, dibatasi ke satuan pendidikan pengguna
     * supaya ID dari URL tidak bisa dipakai membuka kegiatan sekolah lain.
     */
    private function ekskul(Request $request): Ekstrakurikuler
    {
        $id = (string) $request->route('ekstrakurikuler');
        $schoolId = $request->attributes->get('schoolContextId');

        return Ekstrakurikuler::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->findOrFail($id);
    }
}

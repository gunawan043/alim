<?php

namespace App\Http\Controllers\Personalia;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GtkAnalysisRun;
use App\Models\GtkEmployment;
use App\Models\GtkGapSummary;
use App\Models\JadwalKbm;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\GtkAnalysisEngine;
use Illuminate\Http\Request;

class AnalisisGtkController extends Controller
{
    /**
     * Analisis beban kerja dari hasil tersimpan.
     *
     * Analisis TIDAK berjalan saat halaman dibuka. Hasil hanya dihitung saat
     * pengguna menekan tombol "Jalankan Analisis" — analisis berat (±300
     * query) dan hanya dipakai sebagai laporan, sehingga tidak boleh
     * dijalankan otomatis oleh penyimpanan data.
     */
    public function bebanKerja(Request $request, string $userId)
    {
        // Alamat lama (menu Personalia) dialihkan ke halaman laporan agar
        // hanya ada satu tempat dan tab laporan tetap konsisten.
        if ($request->route()?->defaults['legacy_redirect'] ?? false) {
            return redirect()->route('user.laporan.akademik.beban-kerja', [
                'userId' => $userId,
            ] + $request->query());
        }

        $schoolId = $request->attributes->get('schoolContextId');

        $academicYear = $this->resolveAcademicYear($request);
        $run = $this->latestRun($schoolId, $academicYear?->id);

        $ringkasan = [];
        $perMapel = collect();
        $perGuru = collect();
        $perRombel = collect();
        $hitungStatus = fn (string $status) => 0;

        if ($run) {
            $ringkasan = $run->summary ?? [];

            $rows = GtkGapSummary::query()
                ->where('analysis_run_id', $run->id)
                ->with(['subject:id,name', 'studyGroup:id,name'])
                ->get();

            $perMapel = $rows->where('dimension', GtkGapSummary::DIMENSION_SUBJECT)->sortBy('hours_gap')->values();
            $perGuru = $rows->where('dimension', GtkGapSummary::DIMENSION_TEACHER)
                ->sortByDesc('hours_available')->values();
            $perRombel = $rows->where('dimension', GtkGapSummary::DIMENSION_STUDY_GROUP)
                ->sortBy('hours_gap')->values();

            $hitungStatus = fn (string $status) => $perMapel->where('status', $status)->count();
        }

        return view('user.laporan.akademik-beban-kerja', [
            'userId' => $userId,
            'run' => $run,
            'academicYear' => $academicYear,
            'ringkasan' => $ringkasan,
            'perMapel' => $perMapel,
            'perGuru' => $perGuru,
            'perRombel' => $perRombel,
            'jumlahDefisit' => $hitungStatus(GtkGapSummary::STATUS_DEFICIT),
            'jumlahSurplus' => $hitungStatus(GtkGapSummary::STATUS_SURPLUS),
            'jumlahTakTercakup' => $hitungStatus(GtkGapSummary::STATUS_UNCOVERED),
        ]);
    }

    /**
     * Jalankan analisis atas permintaan pengguna, lalu kembali ke halaman.
     */
    public function jalankanAnalisis(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $academicYear = $this->resolveAcademicYear($request);

        // Alamat lama (menu Personalia) dialihkan ke halaman laporan, jadi
        // tujuan setelah menjalankan analisis selalu halaman laporan.
        $tujuan = 'user.laporan.akademik.beban-kerja';

        if (! $schoolId) {
            return redirect()->route($tujuan, ['userId' => $userId])
                ->with('error', 'Satuan pendidikan belum dipilih, analisis tidak dapat dijalankan.');
        }

        try {
            app(GtkAnalysisEngine::class)->run([
                'school_id' => $schoolId,
                'academic_year_id' => $academicYear?->id,
                'scope' => GtkAnalysisRun::SCOPE_SCHOOL,
                'trigger_source' => 'halaman-analisis',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route($tujuan, ['userId' => $userId])
                ->with('error', 'Analisis beban kerja gagal dijalankan. Silakan coba lagi.');
        }

        return redirect()
            ->route($tujuan, array_filter([
                'userId' => $userId,
                'academic_year_id' => $academicYear?->id,
            ]))
            ->with('success', 'Analisis beban kerja selesai diperbarui.');
    }

    private function resolveAcademicYear(Request $request): ?AcademicYear
    {
        $id = $request->query('academic_year_id');

        if ($id) {
            $found = AcademicYear::find($id);
            if ($found) {
                return $found;
            }
        }

        return AcademicYear::where('is_active', true)->first();
    }

    /**
     * Run terakhir yang selesai DAN punya ringkasan pada lingkup sekolah + TA.
     *
     * Banyak run lama bisa berbagi `finished_at` yang sama (presisi detik),
     * dan sebagian run tidak menghasilkan ringkasan sama sekali. Tanpa
     * syarat "punya ringkasan", halaman bisa memilih run kosong padahal
     * hasil lengkap tersedia pada run lain.
     */
    private function latestRun(?string $schoolId, ?string $academicYearId): ?GtkAnalysisRun
    {
        if (! $schoolId) {
            return null;
        }

        return GtkAnalysisRun::query()
            ->where('school_id', $schoolId)
            ->where('status', GtkAnalysisRun::STATUS_COMPLETED)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereHas('summaries')
            ->latest('finished_at')
            ->latest('created_at')
            ->latest('id')
            ->first();
    }

    public function rasioIdeal(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $guruIds = JadwalKbm::where('is_active', true)
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->distinct()->pluck('teacher_id');
        $totalGuru = $guruIds->count();
        $rasioIdeal = '1:15';
        $rasioSaatIni = $totalGuru > 0 ? '1:'.round($this->studentCount($schoolId) / $totalGuru) : '1:0';
        $rasioList = StudyGroup::withCount(['studentClassHistories as jumlah_siswa' => fn ($q) => $q->where('is_active', true)])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->orderBy('name')->get()
            ->map(function (StudyGroup $group) {
                $guru = JadwalKbm::where('study_group_id', $group->id)->where('is_active', true)->distinct()->count('teacher_id');
                $siswa = (int) $group->jumlah_siswa;
                $rasio = $guru > 0 ? round($siswa / $guru) : 0;
                $status = $rasio > 20 ? 'kelebihan' : ($rasio < 10 && $rasio > 0 ? 'kekurangan' : 'ideal');

                return [
                    'kelas_mapel' => $group->name,
                    'jumlah_siswa' => $siswa,
                    'jumlah_guru' => $guru,
                    'rasio_saat_ini' => '1:'.$rasio,
                    'rasio_ideal' => '1:15',
                    'status' => $status,
                ];
            });

        return view('personalia.analisis-gtk.rasio-ideal', compact('userId', 'totalGuru', 'rasioIdeal', 'rasioSaatIni', 'rasioList'));
    }

    public function proyeksi(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $gtkAktif = User::where('is_active', true)->whereHas('employment', fn ($q) => $q->when($schoolId, fn ($s) => $s->where('school_id', $schoolId)))->count();
        $gtkPensiun = User::where('is_active', true)->whereHas('employment')->whereHas('gtkProfile', fn ($q) => $q->whereNotNull('tanggal_lahir')->whereRaw('DATE_ADD(tanggal_lahir, INTERVAL 58 YEAR) <= DATE_ADD(CURDATE(), INTERVAL 24 MONTH)'))->count();
        $kebutuhanGuru = max(1, (int) ceil($this->studentCount($schoolId) / 15));
        $rekrutmenNeeded = max(0, $kebutuhanGuru - $gtkAktif);
        $proyeksiList = collect([
            ['kelas_mapel' => 'Kebutuhan Ideal Guru', 'gtk_saat_ini' => $gtkAktif, 'kebutuhan' => $kebutuhanGuru, 'aksioma' => $rekrutmenNeeded],
            ['kelas_mapel' => 'Proyeksi Pensiun 2 Tahun', 'gtk_saat_ini' => $gtkAktif, 'kebutuhan' => max(0, $gtkAktif - $gtkPensiun), 'aksioma' => $gtkPensiun],
        ]);

        return view('personalia.analisis-gtk.proyeksi', compact('userId', 'gtkAktif', 'gtkPensiun', 'kebutuhanGuru', 'rekrutmenNeeded', 'proyeksiList'));
    }

    public function gap(Request $request, string $userId)
    {
        $data = $this->workload($request);
        $gapList = collect($data['items'])->map(function ($item) {
            $gap = round(($item['hours'] ?? 0) - 18, 1);
            $status = $gap < 0 ? 'deficit' : ($gap > 0 ? 'surplus' : 'ideal');

            return [
                'nama_gtk' => $item['nama'],
                'standar' => 18,
                'aktual' => $item['hours'],
                'gap' => $gap,
                'teacher_count' => 1,
                'status' => $item['hours'] <= 0 ? 'uncovered' : $status,
            ];
        });
        $gapNegatif = $gapList->where('gap', '<', 0)->count();
        $sesuaiStandar = $gapList->where('gap', 0)->count();
        $diBawahStandar = $gapList->where('status', 'deficit')->count();
        $totalKompetensi = $gapList->count();

        return view('personalia.analisis-gtk.gap', compact('userId', 'gapList', 'gapNegatif', 'sesuaiStandar', 'diBawahStandar', 'totalKompetensi'));
    }

    private function workload(Request $request): array
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $schedules = JadwalKbm::with('teacher:id,name')
            ->where('is_active', true)
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->get();
        $teachers = User::where('is_active', true)->whereHas('employment')
            ->when($schoolId, fn ($q) => $q->whereHas('employment', fn ($e) => $e->where('school_id', $schoolId)))
            ->orderBy('name')->get(['id', 'name']);

        $items = $teachers->map(function (User $teacher) use ($schedules) {
            $rows = $schedules->where('teacher_id', $teacher->id);
            $hours = $rows->sum(function (JadwalKbm $row) {
                if (! $row->start_time || ! $row->end_time) {
                    return 1;
                }
                return max(0, (strtotime($row->end_time) - strtotime($row->start_time)) / 3600);
            });
            $status = $hours > 40 ? 'surplus' : ($hours >= 18 ? 'balanced' : 'underload');

            return [
                'nama' => $teacher->name,
                'teaching' => round($hours, 1),
                'additional' => 0,
                'hours' => round($hours, 1),
                'status' => $status,
                'details' => ['subject_count' => $rows->pluck('subject_id')->unique()->count()],
            ];
        })->values()->all();

        return ['items' => $items];
    }

    private function studentCount(?string $schoolId): int
    {
        return \App\Models\Student::where('status', 'active')->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))->count();
    }
}

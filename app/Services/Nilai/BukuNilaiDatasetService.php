<?php

namespace App\Services\Nilai;

use App\Http\Controllers\NilaiGuruController;
use App\Models\AdminCatatanGuru;
use App\Models\AdminPresensiMapel;
use App\Models\NilaiFormatif;
use App\Models\PenghargaanAkademik;
use App\Models\StudentClassHistory;
use App\Models\TeacherAdminBook;
use App\Services\TahfidzSubjectResolver;
use App\Support\NilaiRounding;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Data seluruh tab Buku Nilai untuk satu buku, dipakai export Excel.
 *
 * Sumber angkanya SENGAJA diambil dari halaman wizard itu sendiri
 * (lewat ->getData()), bukan dari query tandingan: nilai RS, NR Final, dan
 * rata-rata formatif dihitung di beberapa tempat, dan export harus
 * menampilkan angka yang persis sama dengan layar guru.
 */
class BukuNilaiDatasetService
{
    public function __construct(private NilaiGuruController $controller) {}

    public function isTahfidz(TeacherAdminBook $book): bool
    {
        return app(TahfidzSubjectResolver::class)->isTahfidz($book->subject);
    }

    /**
     * @return array<string, mixed>
     */
    public function forBook(TeacherAdminBook $book, Request $request, string $userId): array
    {
        $tahfidz = $this->isTahfidz($book);

        return [
            'book' => $book,
            'subject' => $book->subject,
            'studyGroup' => $book->studyGroup,
            'academicYear' => $book->academicYear,
            'teacher' => $book->teacher,
            'semester' => (string) $book->semester,
            'isTahfidz' => $tahfidz,
            'nilaiRounding' => NilaiRounding::forSchool($book->school_id),
            'presensi' => $tahfidz
                ? $this->presensiTahfidz($book, $request, $userId)
                : $this->presensi($book),
            'sumatif' => $tahfidz ? null : $this->sumatif($book, $request, $userId),
            'tahfidz' => $tahfidz ? $this->tahfidz($book, $request, $userId) : null,
            'formatif' => $tahfidz ? null : $this->formatif($book, $request, $userId),
            'penghargaan' => $this->penghargaan($book),
            'catatan' => $this->catatan($book),
        ];
    }

    // ── Presensi ───────────────────────────────────────────────────

    /**
     * Presensi mapel: rekap per pertemuan + rekap per santri untuk SATU
     * semester penuh (UI hanya menampilkan satu bulan).
     *
     * @return array<string, mixed>
     */
    private function presensi(TeacherAdminBook $book): array
    {
        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book->study_group_id)->get();

        $meetings = AdminPresensiMapel::where('admin_book_id', $book->id)
            ->with('presensiSiswa')
            ->orderBy('attendance_date')
            ->get();

        $statusMap = [];
        foreach ($meetings as $meeting) {
            foreach ($meeting->presensiSiswa as $ps) {
                $statusMap[$meeting->id][$ps->student_id] = $ps->status;
            }
        }

        $meetingRows = $meetings->map(function ($meeting) {
            $counts = $meeting->presensiSiswa->groupBy('status');

            return [
                'date' => $meeting->attendance_date,
                'day' => Carbon::parse($meeting->attendance_date)->translatedFormat('l'),
                'hadir' => $counts->get('hadir')?->count() ?? 0,
                'izin' => $counts->get('izin')?->count() ?? 0,
                'sakit' => $counts->get('sakit')?->count() ?? 0,
                'alpa' => $counts->get('alpa')?->count() ?? 0,
                'total' => $meeting->presensiSiswa->count(),
            ];
        });

        $labels = $meetings->map(fn ($m) => 'P-'.$m->attendance_date->format('d'))->all();

        $studentRows = $students->map(function ($s) use ($meetings, $statusMap) {
            $perMeeting = [];
            $hadir = $izin = $sakit = $alpa = 0;

            foreach ($meetings as $meeting) {
                $st = $statusMap[$meeting->id][$s->student_id] ?? null;
                $perMeeting[] = match ($st) {
                    'hadir' => 'H',
                    'terlambat' => 'T',
                    'izin' => 'I',
                    'sakit' => 'S',
                    'alpa' => 'A',
                    default => '–',
                };
                match ($st) {
                    'hadir', 'terlambat' => $hadir++,
                    'izin' => $izin++,
                    'sakit' => $sakit++,
                    'alpa' => $alpa++,
                    default => null,
                };
            }

            $total = $meetings->count();

            return [
                'student' => $s->student,
                'per_meeting' => $perMeeting,
                'total' => $total,
                'kehadiran' => $total > 0 ? round((($hadir + $izin + $sakit) / $total) * 100, 1) : 0.0,
            ];
        });

        return [
            'meetings' => $meetingRows,
            'labels' => $labels,
            'students' => $studentRows,
        ];
    }

    /**
     * Presensi halaqah: status tanggal terpilih + riwayat semester.
     *
     * @return array<string, mixed>
     */
    private function presensiTahfidz(TeacherAdminBook $book, Request $request, string $userId): array
    {
        $data = $this->controller->wizard1($request, $userId, $book->id)->getData();

        $students = $data['students'] ?? collect();
        $history = $data['history'] ?? collect();
        $presensiMap = $data['presensiMap'] ?? collect();

        $rows = $students->map(function ($s) use ($presensiMap, $history) {
            $current = $presensiMap[$s->student_id] ?? null;
            $mine = $history->where('student_id', $s->student_id);

            return [
                'student' => $s->student,
                'status' => $current->status ?? null,
                'ket' => $current->keterangan ?? $current->note ?? null,
                'hadir' => $mine->where('status', 'hadir')->count(),
                'terlambat' => $mine->where('status', 'terlambat')->count(),
                'izin' => $mine->where('status', 'izin')->count(),
                'sakit' => $mine->where('status', 'sakit')->count(),
                'alpa' => $mine->where('status', 'alpa')->count(),
            ];
        });

        return [
            'group' => $data['group'] ?? null,
            'selectedDate' => $data['selectedDate'] ?? null,
            'students' => $rows,
        ];
    }

    // ── Nilai Sumatif ──────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function sumatif(TeacherAdminBook $book, Request $request, string $userId): array
    {
        // Sheet Mapel ikut rombel yang boleh dibaca lewat leger, termasuk
        // buku milik guru mapel lain. Wizard biasa tetap memakai scope guru.
        return $this->controller->wizard3($request, $userId, $book->id, true)->getData();
    }

    /**
     * @return array<string, mixed>
     */
    private function tahfidz(TeacherAdminBook $book, Request $request, string $userId): array
    {
        return $this->controller->wizard3($request, $userId, $book->id, true)->getData();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatif(TeacherAdminBook $book, Request $request, string $userId): array
    {
        return $this->controller->wizard4($request, $userId, $book->id)->getData();
    }

    // ── Penghargaan & Catatan (query langsung, tidak lewat view) ────

    /**
     * @return array<string, mixed>
     */
    private function penghargaan(TeacherAdminBook $book): array
    {
        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book->study_group_id)->get();

        $map = PenghargaanAkademik::where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->get()
            ->keyBy('student_id');

        return [
            'students' => $students,
            'map' => $map,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function catatan(TeacherAdminBook $book): array
    {
        return [
            'rows' => AdminCatatanGuru::where('admin_book_id', $book->id)
                ->where('semester', $book->semester)
                ->orderByDesc('note_date')
                ->get(),
        ];
    }

    /**
     * Data tab Mapel untuk satu buku — dipakai sheet Mapel pada export.
     *
     * @return array<string, mixed>
     */
    public function mapelForBook(TeacherAdminBook $book, Request $request, string $userId): array
    {
        if ($this->isTahfidz($book)) {
            $data = $this->tahfidz($book, $request, $userId);

            // Halaman tahfidz mengirim 'rows' (bukan 'students'); sheet Mapel
            // membaca daftar santri dari riwayat kelas seperti buku umum.
            $data['students'] = StudentClassHistory::with('student')
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $book->academic_year_id)
                ->where('is_active', true)
                ->orderedByStudentOfGroup($book->study_group_id)->get();

            return ['book' => $book, 'isTahfidz' => true] + $data;
        }

        return ['book' => $book, 'isTahfidz' => false] + $this->sumatif($book, $request, $userId);
    }

    /**
     * Nilai formatif mentah untuk satu santri (dipakai sheet Mapel).
     */
    public function formatifRow(TeacherAdminBook $book, string $studentId): ?NilaiFormatif
    {
        return NilaiFormatif::where('admin_book_id', $book->id)
            ->where('student_id', $studentId)
            ->where('semester', $book->semester)
            ->first();
    }

    /**
     * Penghargaan satu santri (dipakai sheet Mapel).
     */
    public function penghargaanRow(TeacherAdminBook $book, string $studentId): ?PenghargaanAkademik
    {
        return PenghargaanAkademik::where('admin_book_id', $book->id)
            ->where('student_id', $studentId)
            ->where('semester', $book->semester)
            ->first();
    }
}

<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\NilaiSumatif;
use App\Models\Subject;
use App\Models\TahfidzGradebookScore;
use App\Models\TahfidzJuzProgress;
use App\Models\TahfidzSetoran;
use App\Models\TeacherAdminBook;
use App\Support\AcademicNilai;
use Carbon\Carbon;

class TahfidzRaporService
{
    public function __construct(private TahfidzSubjectResolver $resolver) {}

    /**
     * Apakah mapel memakai format penilaian tahfidz?
     *
     * Diteruskan ke TahfidzSubjectResolver agar rapor, jadwal, leger, dan
     * sidebar memakai satu sumber kebenaran (kolom `penilaian_format`).
     */
    public function isTahfidzSubject(?Subject $subject): bool
    {
        return $this->resolver->isTahfidz($subject);
    }

    /**
     * Nilai mapel tahfidz untuk rapor.
     *
     * Sumbernya BUKAN rata-rata setoran lagi, melainkan buku nilai halaqah
     * (kolom Ziyadah, Rabt, STS, SAS yang diisi guru). Buku itu diikat ke
     * halaqah, sedangkan rapor tetap per rombel — karena itu nilai dibaca
     * per santri dari buku halaqah tempat ia terdaftar pada periode ini.
     *
     * `$row` (nilai sumatif buku mapel) tidak dipakai untuk tahfidz: format
     * tahfidz punya kolomnya sendiri dan tidak boleh tercampur dengan format
     * mapel umum.
     */
    public function scoreFor(
        string $studentId,
        TeacherAdminBook $book,
        string $academicYearId,
        string $semester,
        string $jenis,
        ?NilaiSumatif $row = null,
    ): ?float {
        if (! $this->isTahfidzSubject($book->subject)) {
            return AcademicNilai::resolveTampil($jenis, $row);
        }

        $score = TahfidzGradebookScore::query()
            ->whereHas('gradebook', fn ($q) => $q
                ->where('subject_id', $book->subject_id)
                ->where('academic_year_id', $academicYearId)
                ->where('semester', $semester)
                ->where('is_active', true))
            ->where('student_id', $studentId)
            ->first();

        // Mapel tahfidz yang belum punya buku halaqah menyimpan nilai per
        // rombel (tanpa gradebook). Nilai itu tetap harus terbaca di leger
        // dan rapor.
        if (! $score) {
            $score = TahfidzGradebookScore::query()
                ->whereNull('tahfidz_gradebook_id')
                ->where('student_id', $studentId)
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $academicYearId)
                ->first();
        }

        if (! $score) {
            return null;
        }

        // SAS memakai Nilai Rapor SAS yang dihitung berbobot (sama dengan yang
        // tampil di w3). Bila belum tersimpan, jatuh ke NR Final lalu kolom SAS.
        // STS memakai kolom STS; bila kosong, jatuh ke rapor STS lalu NR Final.
        if ($jenis === 'sas') {
            if ($score->rapor_sas !== null) {
                return (float) $score->rapor_sas;
            }

            if ($score->nr_final !== null) {
                return (float) $score->nr_final;
            }

            return $score->sas !== null ? (float) $score->sas : null;
        }

        if ($score->sts !== null) {
            return (float) $score->sts;
        }

        if ($score->rapor_sts !== null) {
            return (float) $score->rapor_sts;
        }

        return $score->nr_final !== null ? (float) $score->nr_final : null;
    }

    public function jumlahJuz(string $studentId, string $academicYearId): int
    {
        return (int) TahfidzJuzProgress::query()
            ->where('student_id', $studentId)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('status', ['selesai_ziyadah', 'sudah_tasmi'])
            ->count();
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function semesterRange(AcademicYear $academicYear, string $semester): array
    {
        $start = Carbon::parse($academicYear->start_date)->startOfMonth();
        $end = $academicYear->end_date
            ? Carbon::parse($academicYear->end_date)->endOfMonth()
            : $start->copy()->addMonths(11)->endOfMonth();

        if ($semester === 'ganjil') {
            return [$start, $start->copy()->addMonths(5)->endOfMonth()->min($end)];
        }

        return [$start->copy()->addMonths(6)->startOfMonth()->max($start), $end];
    }
}

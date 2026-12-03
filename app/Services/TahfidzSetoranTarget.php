<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\PekanEfektif;
use App\Models\Student;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzSetoran;
use Carbon\Carbon;

/**
 * Menentukan halaqah yang menaungi sebuah setoran.
 *
 * Guru pengganti harus dapat mencatat setoran santri yang bukan anggotanya —
 * termasuk santri yang belum masuk halaqah mana pun. Karena itu halaqah
 * setoran tidak lagi wajib diketahui guru:
 *
 * 1. Guru memilih halaqah secara eksplisit → dipakai (bila santri anggotanya).
 * 2. Tidak memilih → halaqah tempat santri terdaftar pada tahun ajaran aktif.
 * 3. Tidak punya halaqah → setoran tetap tersimpan dengan halaqah kosong.
 */
class TahfidzSetoranTarget
{
    /**
     * Arahkan data setoran ke halaqah yang tepat.
     *
     * @param  array<string, mixed>  $data  payload setoran yang akan disimpan;
     *                                      tahfidz_group_id diisi/dikosongkan di sini.
     * @param  string  $academicYearId  tahun ajaran yang dipakai bila halaqah kosong.
     */
    public function lengkapi(array $data, string $studentId, string $academicYearId): array
    {
        $data['student_id'] = $studentId;

        $terpilih = $data['tahfidz_group_id'] ?? null;

        if (blank($terpilih)) {
            $otomatis = $this->halaqahSantri($studentId, $academicYearId);
            $data['tahfidz_group_id'] = $otomatis;

            return $data;
        }

        // Halaqah yang dipilih harus benar-benar memuat santri ini. Santri
        // dari halaqah lain atau tanpa halaqah disimpan sebagai setoran
        // tanpa halaqah, bukan dipaksa masuk ke rombongan yang salah.
        $data['tahfidz_group_id'] = $this->anggotaAktif($studentId, (string) $terpilih, $academicYearId)
            ? (string) $terpilih
            : null;

        return $data;
    }

    /**
     * Halaqah tempat santri terdaftar sebagai anggota aktif.
     * Bila santri punya lebih dari satu (data lama), dipakai yang terbaru.
     */
    public function halaqahSantri(string $studentId, string $academicYearId): ?string
    {
        return TahfidzGroupMember::query()
            ->where('student_id', $studentId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'aktif')
            ->orderByDesc('join_date')
            ->orderByDesc('created_at')
            ->value('tahfidz_group_id');
    }

    public function anggotaAktif(string $studentId, string $groupId, string $academicYearId): bool
    {
        return TahfidzGroupMember::query()
            ->where('student_id', $studentId)
            ->where('tahfidz_group_id', $groupId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'aktif')
            ->exists();
    }

    /**
     * Pekan efektif yang sedang berjalan untuk sekolah pada tanggal ini.
     *
     * Bila tanggal jatuh di pekan yang tidak efektif (libur/ujian), dipakai
     * pekan efektif terakhir sebelum tanggal. Null bila belum ada pekan
     * efektif yang berjalan atau jadwal pekan belum disusun.
     */
    public function pekanEfektifBerjalan(?string $schoolId, string $academicYearId, Carbon|string|null $tanggal): ?int
    {
        $date = $tanggal ? Carbon::parse($tanggal)->startOfDay() : now()->startOfDay();

        return PekanEfektif::query()
            ->where('academic_year_id', $academicYearId)
            ->when($schoolId, fn ($query) => $query->where('school_id', $schoolId))
            ->whereIn('jenis', [PekanEfektif::JENIS_EFEKTIF, PekanEfektif::JENIS_UJIAN])
            ->where('tanggal_mulai', '<=', $date->toDateString())
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('minggu_ke')
            ->value('minggu_ke');
    }

    /**
     * Pekan yang harus dipakai untuk setoran baru.
     *
     * Kunci: pekan tidak boleh loncat. Jika guru sudah mencatat setoran pada
     * pekan tertentu untuk halaqah (atau santri tanpa halaqah), setoran
     * berikutnya tetap di pekan itu sampai ada setoran pada pekan efektif
     * berikutnya — pekan yang terlewat tetap dilalui satu per satu.
     */
    public function pekanSetoranBaru(
        string $studentId,
        ?string $groupId,
        string $academicYearId,
        ?string $schoolId,
        Carbon|string|null $tanggal
    ): int {
        $target = $this->pekanEfektifBerjalan($schoolId, $academicYearId, $tanggal);

        $terakhir = TahfidzSetoran::query()
            ->where('academic_year_id', $academicYearId)
            ->when($groupId, fn ($query) => $query->where('tahfidz_group_id', $groupId))
            ->when(! $groupId, fn ($query) => $query->where('student_id', $studentId)->whereNull('tahfidz_group_id'))
            ->whereIn('setoran_type', ['ziyadah', 'robet'])
            ->whereNotNull('week_number')
            ->orderByDesc('setoran_date')
            ->orderByDesc('created_at')
            ->value('week_number');

        $terakhir = $terakhir !== null ? (int) $terakhir : null;

        if ($target === null) {
            return $terakhir ?? 1;
        }

        return (int) max($target, $terakhir ?? $target);
    }
}

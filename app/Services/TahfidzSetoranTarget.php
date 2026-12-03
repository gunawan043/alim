<?php

namespace App\Services;

use App\Models\TahfidzGroupMember;
use App\Models\TahfidzSetoran;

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
}

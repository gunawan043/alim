<?php

namespace App\Services\Dashboard;

/**
 * Profil tampilan dashboard per jabatan.
 *
 * Satu role (mis. Satuan Pendidikan) dipakai banyak jabatan: kepala, guru,
 * wali kelas, bendahara. Profil menentukan kelompok data yang dihitung,
 * KPI, grafik, dan temuan yang tampil, supaya:
 *   - guru melihat kelas yang ia ajar, bukan ringkasan se-sekolah;
 *   - info sistem/SDM (job gagal, akun tanpa role, kontrak GTK) hanya tampil
 *     ke pemiliknya;
 *   - analitik tidak menghitung belasan kelompok data yang tidak dipakai.
 */
final class DashboardProfile
{
    /** Kelompok data DashboardAnalyticsService yang dibutuhkan tiap profil. */
    public const GROUPS = [
        'satuan-pendidikan' => ['students', 'distribution', 'attendance', 'mutations', 'gtk', 'rombel', 'academic_health'],
        'pimpinan' => ['students', 'distribution', 'attendance', 'mutations', 'gtk', 'rombel', 'academic_health', 'sarpras'],
        'guru' => ['teacher'],
        'wali-kelas' => ['homeroom', 'attendance'],
        'keuangan' => ['finance'],
        'personalia' => ['gtk', 'sdm'],
        'asrama' => ['boarding'],
        'tahfidz' => ['tahfidz', 'students'],
        'uks' => ['health', 'students'],
        'unit-rumah-tangga' => ['sarpras'],
        'super-admin' => ['system'],
    ];

    /** Temuan yang relevan per profil (kunci temuan di DashboardPresenter). */
    public const FINDINGS = [
        'satuan-pendidikan' => ['rombel_without_homeroom', 'rombel_over_capacity', 'jurnal_kosong'],
        'pimpinan' => ['rombel_without_homeroom', 'rombel_over_capacity', 'jurnal_kosong', 'contract_ending', 'sarpras_sla'],
        'guru' => ['teacher_nilai_kosong', 'teacher_jurnal_kosong'],
        'wali-kelas' => [],
        'keuangan' => [],
        'personalia' => ['contract_ending'],
        'asrama' => [],
        'tahfidz' => [],
        'uks' => [],
        'unit-rumah-tangga' => ['sarpras_sla'],
        'super-admin' => ['failed_job', 'users_without_role'],
    ];

    /** Profil yang menampilkan grafik tren & distribusi santri se-unit. */
    public const SCHOOL_TREND_PROFILES = ['satuan-pendidikan', 'pimpinan'];

    /**
     * @param  array<int, string>  $profiles
     * @return array<int, string>
     */
    public static function groups(array $profiles): array
    {
        $groups = [];
        foreach ($profiles as $profile) {
            $groups = array_merge($groups, self::GROUPS[$profile] ?? self::GROUPS['satuan-pendidikan']);
        }

        return array_values(array_unique($groups));
    }

    /**
     * @param  array<int, string>  $profiles
     * @return array<int, string>
     */
    public static function findings(array $profiles): array
    {
        $keys = [];
        foreach ($profiles as $profile) {
            $keys = array_merge($keys, self::FINDINGS[$profile] ?? []);
        }

        return array_values(array_unique($keys));
    }

    /**
     * Profil untuk jabatan di dashboard Satuan Pendidikan.
     * Kode jabatan = structural_positions.code (lihat config/dashboard/satuan-pendidikan.php).
     *
     * @param  array<int, string>  $tugasTambahan
     * @return array<int, string>
     */
    public static function forSchoolJabatan(string $jabatanCode, array $tugasTambahan, bool $isHomeroom): array
    {
        $code = strtolower($jabatanCode);

        $profiles = match (true) {
            str_contains($code, 'bendah'), str_contains($code, 'kasir') => ['keuangan'],
            str_contains($code, '_guru') => ['guru'],
            default => ['satuan-pendidikan'],
        };

        $isWaliKelas = $isHomeroom || collect($tugasTambahan)
            ->contains(fn ($tugas) => str_starts_with(strtolower(trim((string) $tugas)), 'wali kelas'));

        if ($isWaliKelas) {
            $profiles[] = 'wali-kelas';
        }

        return array_values(array_unique($profiles));
    }
}

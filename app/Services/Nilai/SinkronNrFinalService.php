<?php

namespace App\Services\Nilai;

use App\Models\AcademicYear;
use App\Models\NilaiSumatif;
use App\Models\TeacherAdminBook;
use App\Services\NilaiBookBackupService;
use App\Services\SumatifHarianService;
use Illuminate\Support\Facades\Log;

/**
 * Penyamaan NR Final pada seluruh buku nilai.
 *
 * Sebelum rumus NR Final memakai NR Murni, angka hasil rumus lama
 * (RS × wRS) ikut tersimpan sebagai koreksi manual. Akibatnya NR Final
 * tidak lagi mengikuti rumus dan tidak pernah dihitung ulang.
 *
 * Aturan yang diterapkan:
 *  - Hanya buku periode aktif & tidak dikunci yang diselaraskan.
 *  - Nilai turunan (RSA, NR Murni, NR Final) dihitung ulang dari RS/STS/SAS
 *    yang tersimpan.
 *  - NR Final yang lebih kecil dari NR Murni selalu dikembalikan ke rumus,
 *    termasuk bila terkunci manual.
 *  - Koreksi manual yang berbeda dari rumus tetapi tidak di bawah NR Murni
 *    dipertahankan.
 */
class SinkronNrFinalService
{
    /** Selisih maksimum agar dianggap sama (pembulatan 2 desimal). */
    public const TOLERANSI = 0.011;

    /**
     * @param  array{sekolah?:?string, rombel?:?string, tahun?:?string, semester?:?string}  $filter
     * @return array{buku:int, baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}
     */
    public function periksa(array $filter = []): array
    {
        $total = ['buku' => 0, 'baris' => 0, 'nrf_bawah_murni' => 0, 'nrm' => 0, 'rsa' => 0];

        foreach ($this->bukuTertulis($filter) as $book) {
            $hasil = $this->periksaBuku($book);

            if ($hasil['baris'] === 0) {
                continue;
            }

            $total = $this->tambah($total, $hasil);
        }

        return $total;
    }

    /**
     * Selaraskan semua buku pada filter. Cadangan dibuat per buku sebelum
     * menulis, supaya nilai lama tetap bisa dikembalikan.
     *
     * @param  array{sekolah?:?string, rombel?:?string, tahun?:?string, semester?:?string}  $filter
     * @return array{buku:int, baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}
     */
    public function terapkan(array $filter = []): array
    {
        $total = ['buku' => 0, 'baris' => 0, 'nrf_bawah_murni' => 0, 'nrm' => 0, 'rsa' => 0];
        $backup = app(NilaiBookBackupService::class);

        foreach ($this->bukuTertulis($filter) as $book) {
            if ($this->periksaBuku($book)['baris'] === 0) {
                continue;
            }

            try {
                $backup->storeIfChanged($book, 'sebelum-sinkron-nr-final');
            } catch (\Throwable $e) {
                Log::warning('Cadangan nilai sebelum penyamaan NR Final gagal dibuat', [
                    'admin_book_id' => $book->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $total = $this->tambah($total, $this->terapkanBuku($book));
        }

        return $total;
    }

    /**
     * @param  array{buku:int, baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}  $total
     * @param  array{baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}  $hasil
     * @return array{buku:int, baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}
     */
    private function tambah(array $total, array $hasil): array
    {
        $total['buku']++;
        $total['baris'] += $hasil['baris'];
        $total['nrf_bawah_murni'] += $hasil['nrf_bawah_murni'];
        $total['nrm'] += $hasil['nrm'];
        $total['rsa'] += $hasil['rsa'];

        return $total;
    }

    /**
     * Buku yang boleh ditulis: periode aktif dan tidak dikunci.
     *
     * @param  array{sekolah?:?string, rombel?:?string, tahun?:?string, semester?:?string}  $filter
     * @return \Illuminate\Database\Eloquent\Collection<int, TeacherAdminBook>
     */
    private function bukuTertulis(array $filter)
    {
        $aktif = AcademicYear::where('is_active', true)->first();
        $tahunAktif = $aktif?->id;
        $semesterAktif = $aktif?->semester;

        return TeacherAdminBook::query()
            ->when($filter['sekolah'] ?? null, fn ($q, $id) => $q->where('school_id', $id))
            ->when($filter['rombel'] ?? null, fn ($q, $id) => $q->where('study_group_id', $id))
            ->when(
                $filter['tahun'] ?? $tahunAktif,
                fn ($q, $id) => $q->where('academic_year_id', $id)
            )
            ->when(
                $filter['semester'] ?? $semesterAktif,
                fn ($q, $semester) => $q->where('semester', $semester)
            )
            ->where('is_active', true)
            ->whereNull('locked_at')
            ->orderBy('school_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}
     */
    private function periksaBuku(TeacherAdminBook $book): array
    {
        $hasil = ['baris' => 0, 'nrf_bawah_murni' => 0, 'nrm' => 0, 'rsa' => 0];

        foreach ($this->barisBuku($book) as $row) {
            $hitung = $this->hitungBaris($book, $row);
            if ($hitung === null) {
                continue;
            }

            if (! $hitung['berubah']) {
                continue;
            }

            $hasil['baris']++;
            $hasil['nrf_bawah_murni'] += $hitung['nrf_bawah_murni'] ? 1 : 0;
            $hasil['nrm'] += $hitung['nrm_berubah'] ? 1 : 0;
            $hasil['rsa'] += $hitung['rsa_berubah'] ? 1 : 0;
        }

        return $hasil;
    }

    /**
     * @return array{baris:int, nrf_bawah_murni:int, nrm:int, rsa:int}
     */
    private function terapkanBuku(TeacherAdminBook $book): array
    {
        $hasil = ['baris' => 0, 'nrf_bawah_murni' => 0, 'nrm' => 0, 'rsa' => 0];

        foreach ($this->barisBuku($book) as $row) {
            $hitung = $this->hitungBaris($book, $row);
            if ($hitung === null || ! $hitung['berubah']) {
                continue;
            }

            // Dihitung ulang langsung, bukan lewat recalcByBook: aturan NR
            // Final di sana tidak melepas penanda manual, sehingga nilai yang
            // sudah dihitung ulang bisa tertahan pada pemindaian berikutnya.
            $row->nr_final_manual = false;
            $row->nr_final = $hitung['nr_final'];
            $row->saveQuietly();

            $hasil['baris']++;
            $hasil['nrf_bawah_murni'] += $hitung['nrf_bawah_murni'] ? 1 : 0;
            $hasil['nrm'] += $hitung['nrm_berubah'] ? 1 : 0;
            $hasil['rsa'] += $hitung['rsa_berubah'] ? 1 : 0;
        }

        if ($hasil['baris'] > 0) {
            app(SumatifHarianService::class)->recalcByBook($book, true);
        }

        return $hasil;
    }

    private function barisBuku(TeacherAdminBook $book)
    {
        return NilaiSumatif::where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->get();
    }

    /**
     * Hitung keadaan seharusnya satu baris. Null bila datanya belum lengkap
     * sehingga turunan tidak bisa dihitung.
     *
     * @return array{berubah:bool, nr_final:?float, nrf_bawah_murni:bool, nrm_berubah:bool, rsa_berubah:bool}|null
     */
    private function hitungBaris(TeacherAdminBook $book, NilaiSumatif $row): ?array
    {
        $rs = $row->rs !== null ? (float) $row->rs : null;
        $sts = $row->sts !== null ? (float) $row->sts : null;
        $sas = $row->sas !== null ? (float) $row->sas : null;

        if ($rs === null || $sts === null || $sas === null) {
            return null;
        }

        $wRs = (float) ($book->nr_final_weight_rs ?? 50.0);
        $wSts = (float) ($book->nr_final_weight_sts ?? 25.0);
        $wSas = (float) ($book->nr_final_weight_sas ?? 25.0);

        $rsa = NilaiSumatif::calcRsa($sts, $sas);
        $nrMurni = NilaiSumatif::calcNrMurni($rs, $rsa);
        $nrFinal = NilaiSumatif::calcNrFinalDariMurni($nrMurni, $rs, $sts, $sas, $wRs, $wSts, $wSas);

        $nrmBerubah = $nrMurni !== null
            && ($row->nr_murni === null || abs((float) $row->nr_murni - $nrMurni) > self::TOLERANSI);

        $rsaBerubah = $rsa !== null
            && ($row->rsa === null || abs((float) $row->rsa - $rsa) > self::TOLERANSI);

        // NR Final di bawah NR Murni tidak mungkin hasil rumus berbobot
        // (NR Murni = rata-rata RS & RSA) — selalu dikembalikan ke rumus.
        $nrfBawahMurni = $row->nr_final !== null && $nrMurni !== null
            && (float) $row->nr_final < $nrMurni - self::TOLERANSI;

        $nrfBerubah = $nrFinal !== null
            && ($row->nr_final === null || abs((float) $row->nr_final - $nrFinal) > self::TOLERANSI);

        // Baris manual yang tidak di bawah NR Murni = koreksi guru: biarkan.
        // Yang di bawah NR Murni dibiarkan lepas kuncinya dan langsung
        // dihitung ulang, bukan menunggu pemindaian berikutnya.
        $berubah = $nrmBerubah || $rsaBerubah
            || $nrfBawahMurni
            || (! $row->nr_final_manual && $nrfBerubah);

        return [
            'berubah' => $berubah,
            'nr_final' => $nrFinal,
            'nrf_bawah_murni' => $nrfBawahMurni,
            'nrm_berubah' => $nrmBerubah,
            'rsa_berubah' => $rsaBerubah,
        ];
    }
}

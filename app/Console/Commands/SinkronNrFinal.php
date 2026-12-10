<?php

namespace App\Console\Commands;

use App\Services\Nilai\SinkronNrFinalService;
use Illuminate\Console\Command;

/**
 * Samakan NR Final seluruh buku nilai pada periode aktif.
 *
 * Tanpa opsi = laporan saja (dry-run). Gunakan --apply untuk menulis.
 * Aturan lengkap ada di SinkronNrFinalService.
 */
class SinkronNrFinal extends Command
{
    protected $signature = 'nilai:sinkron-nr-final
                            {--apply : Tulis perubahan. Tanpa opsi ini hanya laporan}
                            {--sekolah= : Batasi ke satu school_id}
                            {--rombel= : Batasi ke satu study_group_id}
                            {--tahun= : Batasi ke satu academic_year_id (bawaan: TA aktif)}
                            {--semester= : Batasi ke ganjil|genap (bawaan: semester TA aktif)}';

    protected $description = 'Hitung ulang NR Final yang tidak mengikuti rumus, termasuk yang terkunci manual tetapi di bawah NR Murni.';

    public function handle(): int
    {
        $filter = [
            'sekolah' => $this->option('sekolah') ?: null,
            'rombel' => $this->option('rombel') ?: null,
            'tahun' => $this->option('tahun') ?: null,
            'semester' => $this->option('semester') ?: null,
        ];

        $service = app(SinkronNrFinalService::class);
        $apply = (bool) $this->option('apply');

        $hasil = $apply ? $service->terapkan($filter) : $service->periksa($filter);

        $this->info($apply
            ? '=== PENYAMAAN NR FINAL ==='
            : '=== LAPORAN (dry-run, tidak ada yang ditulis) ===');

        $this->table(
            ['Keterangan', 'Jumlah'],
            [
                ['Buku tersentuh', $hasil['buku']],
                ['Baris dihitung ulang', $hasil['baris']],
                ['NR Final di bawah NR Murni', $hasil['nrf_bawah_murni']],
                ['NR Murni diselaraskan', $hasil['nrm']],
                ['RSA diselaraskan', $hasil['rsa']],
            ],
        );

        if (! $apply && $hasil['buku'] > 0) {
            $this->warn('Jalankan ulang dengan --apply untuk menulis perubahan.');
        }

        return self::SUCCESS;
    }
}

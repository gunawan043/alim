<?php

namespace App\Console\Commands;

use App\Models\GtkAnalysisRun;
use Illuminate\Console\Command;

/**
 * Pangkas riwayat analisis beban kerja.
 *
 * Dulu analisis dipicu otomatis oleh setiap perubahan penugasan, sehingga
 * production menumpuk puluhan ribu run tanpa ada yang membacanya. Perintah
 * ini menyisakan beberapa run terakhir per sekolah (pembanding riwayat) dan
 * menghapus sisanya. Ringkasan milik run yang dihapus ikut terhapus lewat
 * cascade.
 *
 * Selalu jalankan dengan --dry-run lebih dulu.
 */
class PruneGtkAnalysisRuns extends Command
{
    protected $signature = 'gtk:prune-analysis
                            {--keep=10 : Jumlah run terakhir yang disimpan per sekolah}
                            {--dry-run : Tampilkan rencana tanpa menghapus}';

    protected $description = 'Hapus riwayat analisis beban kerja lama, sisakan N run terakhir per sekolah.';

    public function handle(): int
    {
        $keep = max(0, (int) $this->option('keep'));
        $dryRun = (bool) $this->option('dry-run');

        $totalAwal = GtkAnalysisRun::count();

        if ($totalAwal === 0) {
            $this->info('Tidak ada riwayat analisis.');

            return self::SUCCESS;
        }

        $sekolahIds = GtkAnalysisRun::query()
            ->select('school_id')
            ->distinct()
            ->pluck('school_id');

        $rencanaHapus = [];

        foreach ($sekolahIds as $schoolId) {
            $query = GtkAnalysisRun::query()
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->when(! $schoolId, fn ($q) => $q->whereNull('school_id'))
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            $ids = $query->pluck('id');

            if ($ids->count() <= $keep) {
                continue;
            }

            $hapus = $ids->slice($keep)->values()->all();
            $rencanaHapus[$schoolId ?: '(tanpa sekolah)'] = count($hapus);

            if ($dryRun) {
                continue;
            }

            foreach (array_chunk($hapus, 500) as $chunk) {
                GtkAnalysisRun::whereIn('id', $chunk)->delete();
            }
        }

        $jumlahHapus = array_sum($rencanaHapus);

        foreach ($rencanaHapus as $label => $jumlah) {
            $this->line(sprintf('  %-38s %s run', $label, number_format($jumlah)));
        }

        if ($dryRun) {
            $this->warn(sprintf(
                'DRY-RUN: %s dari %s run akan dihapus (menyimpan %d terakhir per sekolah).',
                number_format($jumlahHapus),
                number_format($totalAwal),
                $keep,
            ));

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Selesai: %s run dihapus, %s tersisa.',
            number_format($jumlahHapus),
            number_format(GtkAnalysisRun::count()),
        ));

        return self::SUCCESS;
    }
}

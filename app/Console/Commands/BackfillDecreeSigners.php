<?php

namespace App\Console\Commands;

use App\Models\InstitutionDecree;
use App\Models\School;
use App\Services\Documents\SchoolLeaderService;
use Illuminate\Console\Command;

/**
 * Isi penandatangan SK yang masih kosong dengan kepala sekolah.
 *
 * SK lama dibuat saat penyimpanan belum mengisi `signed_by`; cetaknya tetap
 * benar karena halaman cetak memakai kepala sekolah sebagai cadangan, tetapi
 * datanya kosong. Perintah ini menyamakan data dengan yang tercetak.
 */
class BackfillDecreeSigners extends Command
{
    protected $signature = 'decree:backfill-signers
        {--apply : Simpan perubahan (tanpa ini hanya menampilkan laporan)}
        {--school= : Batasi ke satu satuan pendidikan (id)}';

    protected $description = 'Isi penandatangan SK yang kosong dengan kepala sekolah.';

    public function handle(SchoolLeaderService $leader): int
    {
        $apply = (bool) $this->option('apply');

        $decrees = InstitutionDecree::query()
            ->where(fn ($q) => $q->whereNull('signed_by')->orWhere('signed_by', ''))
            ->when($this->option('school'), fn ($q, $id) => $q->where('school_id', $id))
            ->orderBy('decree_number')
            ->get();

        if ($decrees->isEmpty()) {
            $this->info('Tidak ada SK tanpa penandatangan.');

            return self::SUCCESS;
        }

        $schools = School::whereIn('id', $decrees->pluck('school_id')->filter()->unique())->get()->keyBy('id');
        $rows = [];
        $changed = 0;

        foreach ($decrees as $decree) {
            $school = $decree->school_id ? $schools->get($decree->school_id) : null;
            $principal = $leader->signerForSchool($school);

            if (! $principal) {
                $rows[] = [$decree->decree_number, $school?->name ?? '-', '(kepala sekolah belum ditetapkan)', 'dilewati'];
                continue;
            }

            if ($apply) {
                $decree->update(['signed_by' => $principal->id]);
            }

            $changed++;
            $rows[] = [$decree->decree_number, $school?->name ?? '-', $principal->name, $apply ? 'diisi' : 'akan diisi'];
        }

        $this->table(['Nomor SK', 'Satuan Pendidikan', 'Penandatangan', 'Status'], $rows);

        if (! $apply) {
            $this->warn("{$changed} SK akan diisi. Jalankan ulang dengan --apply untuk menyimpan.");
        } else {
            $this->info("{$changed} SK diperbarui.");
        }

        return self::SUCCESS;
    }
}

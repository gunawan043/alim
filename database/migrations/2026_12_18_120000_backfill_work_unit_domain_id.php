<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Isi work_units.domain_id yang masih kosong.
 *
 * Kolom domain_id sudah ditambahkan oleh migrasi 2026_09_18_000001
 * (add_domain_id_to_work_units_table), tetapi backfill-nya hanya mengenali
 * tipe "Unit Akademik" dan beberapa kode DEP-*. Hasilnya di produksi semua
 * 29 satuan kerja masih NULL, sehingga jabatan tidak bisa difilter per
 * satuan kerja.
 *
 * Pemetaan ini memakai kode unit lebih dulu (paling spesifik), lalu tipe unit.
 * Unit asrama (kode PNG-*) mengikuti domain "asrama".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasColumn('work_units', 'domain_id')) {
            return;
        }

        $domainIds = DB::table('domains')->pluck('id', 'code');

        if ($domainIds->isEmpty()) {
            return;
        }

        // Kode unit -> kode domain (prioritas pertama).
        $byCode = [
            'DEP-KEU' => 'keuangan',
            'DEP-URT' => 'unit_rumah_tangga',
            'DEP-UKS' => 'uks',
            'DEP-SATPAM' => 'satuan_keamanan',
            'DEP-PERPUS' => 'perpustakaan',
            'DEP-TIJ' => 'teknologi_informasi',
            'DEP-HUMAS' => 'humas_personalia',
            'DEP-UPGIZI' => 'unit_pelayanan_gizi',
            'DEP-TAH' => 'departemen_tahfidz',
            'DEP-BHS' => 'departemen_bahasa',
            'DEP-LAB' => 'teknologi_informasi',
            'DEP-DAK' => 'humas_personalia',
        ];

        // Tipe unit -> kode domain (prioritas kedua).
        $byType = [
            'Unit Akademik' => 'satuan_pendidikan',
            'Unit Administrasi' => 'satuan_pendidikan',
            'Unsur Pimpinan' => 'pimpinan',
            'Unit Humas Publikasi' => 'humas_personalia',
            'Pelayanan Kesehatan' => 'uks',
        ];

        $rows = DB::table('work_units')->select('id', 'code', 'type')->get();

        foreach ($rows as $row) {
            $domainCode = $byCode[$row->code] ?? $byType[$row->type] ?? null;

            // Unit asrama (contoh: PNG-001) memakai domain asrama.
            if (! $domainCode && str_starts_with((string) $row->code, 'PNG-')) {
                $domainCode = 'asrama';
            }

            if (! $domainCode) {
                continue;
            }

            $domainId = $domainIds[$domainCode] ?? null;
            if (! $domainId) {
                continue;
            }

            DB::table('work_units')
                ->where('id', $row->id)
                ->whereNull('domain_id')
                ->update(['domain_id' => $domainId]);
        }
    }

    public function down(): void
    {
        // Data domain_id bersifat informatif untuk relasi unit -> jabatan;
        // tidak dikosongkan kembali agar relasi yang sudah terisi tetap utuh.
    }
};

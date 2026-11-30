<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar mapel rapor berlaku untuk satu TINGKAT, kecuali Kelas 11 & 12 yang
 * berlaku per ROMBEL karena ada penjurusan.
 *
 * Kolom `study_group_id` NULL berarti pengaturan tingkat (dipakai seluruh
 * rombel di tingkat itu). Terisi berarti pengaturan khusus rombel tersebut,
 * sehingga rombel Kelas 11 lain tidak ikut berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_subjects')) {
            return;
        }

        if (! Schema::hasColumn('rapor_subjects', 'study_group_id')) {
            Schema::table('rapor_subjects', function (Blueprint $table) {
                $table->foreignUuid('study_group_id')
                    ->nullable()
                    ->after('grade_level_id')
                    ->constrained('study_groups')
                    ->cascadeOnDelete();

                $table->index(['study_group_id', 'academic_year_id', 'semester'], 'rapor_subjects_group_idx');
            });
        }

        // Indeks unik lama boleh saja sudah hilang (mis. up sebelumnya
        // sempat menjalankan DDL non-transaksional di MySQL) — jangan berhenti
        // sebelum indeks pengganti terpasang.
        //
        // Schema::hasIndex() TIDAK bisa dipakai untuk postgres/SQLite: deteksinya
        // berbasis nama index (`..._unique`), sedangkan SQLite menamai indeks
        // UNIQUE tabel tanpa nama sebagai `sqlite_autoindex_<tabel>_<n>`.
        if (! $this->hasUniqueIndex()
            && $this->hasIndexByName('rapor_subjects_scope_unique')) {
            return;
        }

        // Unik lama tidak membedakan rombel. MySQL/MariaDB bisa menolak
        // dropUnique karena indeks itu masih dipakai foreign key, dan DDL-nya
        // tidak transaksional — indeks pengganti dibuat lebih dulu, lalu yang
        // lama dilepas lewat ALTER TABLE langsung (tanpa memeriksa FK).
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (! $this->hasIndexByName('rapor_subjects_scope_unique')) {
                Schema::table('rapor_subjects', function (Blueprint $table) {
                    $table->unique(
                        ['school_id', 'academic_year_id', 'semester', 'grade_level_id', 'study_group_id', 'subject_id'],
                        'rapor_subjects_scope_unique'
                    );
                });
            }

            Schema::getConnection()->statement('ALTER TABLE rapor_subjects DROP INDEX rapor_subjects_unique');
        }
    }

    private function hasIndexByName(string $name): bool
    {
        return collect(Schema::getIndexes('rapor_subjects'))
            ->contains(fn (array $index) => strcasecmp((string) $index['name'], $name) === 0);
    }

    /**
     * Indeks unik lama: memuat school_id tetapi belum membedakan rombel.
     */
    private function hasUniqueIndex(): bool
    {
        return collect(Schema::getIndexes('rapor_subjects'))
            ->contains(fn (array $index) => $index['unique']
                && in_array('school_id', $index['columns'], true)
                && ! in_array('study_group_id', $index['columns'], true));
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_subjects') || ! Schema::hasColumn('rapor_subjects', 'study_group_id')) {
            return;
        }

        Schema::table('rapor_subjects', function (Blueprint $table) {
            $table->dropIndex('rapor_subjects_group_idx');
            $table->dropConstrainedForeignId('study_group_id');
        });
    }
};

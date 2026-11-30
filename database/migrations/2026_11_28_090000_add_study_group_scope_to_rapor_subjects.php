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

        // SKEMA TUJUAN (semua driver):
        //   - indeks unik baru memuat study_group_id;
        //   - indeks unik lama `rapor_subjects_unique` yang tidak memuat
        //     study_group_id SUDAH DIHAPUS.
        //
        // Versi sebelumnya hanya menangani MySQL sehingga di SQLite migrasi
        // tercatat "Ran" padahal indeks unik lama masih terpasang. Akibatnya
        // menyimpan daftar mapel per rombel (Kelas 11/12) selalu gagal 500:
        // baris rombel lain bentrok dengan baris tingkat pada
        // (school_id, academic_year_id, semester, grade_level_id, subject_id).
        //
        // Schema::hasIndex() tidak dipakai: deteksinya berbasis nama, sedangkan
        // SQLite menamai indeks UNIQUE tanpa nama `sqlite_autoindex_<tabel>_<n>`.
        $driver = Schema::getConnection()->getDriverName();

        if (! $this->hasIndexByName('rapor_subjects_scope_unique')) {
            Schema::table('rapor_subjects', function (Blueprint $table) {
                $table->unique(
                    ['school_id', 'academic_year_id', 'semester', 'grade_level_id', 'study_group_id', 'subject_id'],
                    'rapor_subjects_scope_unique'
                );
            });
        }

        // Lepas indeks unik lama yang belum membedakan rombel.
        if ($driver === 'sqlite') {
            $stale = collect(Schema::getIndexes('rapor_subjects'))
                ->filter(fn (array $index) => $index['unique']
                    && in_array('school_id', $index['columns'], true)
                    && ! in_array('study_group_id', $index['columns'], true));

            foreach ($stale as $index) {
                // Indeks buatan CREATE UNIQUE INDEX bisa di-DROP; indeks otomatis
                // (sqlite_autoindex_*) hanya bisa dihapus dengan membangun ulang tabel.
                if (str_starts_with((string) $index['name'], 'sqlite_autoindex_')) {
                    continue;
                }

                Schema::getConnection()->statement('DROP INDEX IF EXISTS "'.$index['name'].'"');
            }
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            if ($this->hasIndexByName('rapor_subjects_unique')) {
                Schema::getConnection()->statement('ALTER TABLE rapor_subjects DROP INDEX rapor_subjects_unique');
            }
        }
    }

    private function hasIndexByName(string $name): bool
    {
        return collect(Schema::getIndexes('rapor_subjects'))
            ->contains(fn (array $index) => strcasecmp((string) $index['name'], $name) === 0);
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

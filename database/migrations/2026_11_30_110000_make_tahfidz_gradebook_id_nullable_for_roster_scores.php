<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nilai tahfidz boleh disimpan per rombel, tanpa buku halaqah.
 *
 * Rombel yang diampu guru pada SK bisa saja belum memiliki halaqah, tetapi
 * guru tetap harus bisa menilai mapel tahfidz santri di rombelnya. Baris
 * seperti itu memakai `study_group_id` rombel dan `tahfidz_gradebook_id`
 * kosong, sehingga rapor tetap membacanya dari tabel yang sama.
 *
 * Unik index lama `(tahfidz_gradebook_id, student_id)` tidak menjaga baris
 * tanpa buku (NULL tidak pernah bentrok), jadi ditambah index kedua untuk
 * jalur rombel: satu nilai per santri per rombel per tahun.
 *
 * Catatan portabilitas: kolom diubah menjadi nullable tanpa ->change() agar
 * jalan di SQLite (dobel NOT NULL-nya) maupun MySQL; FK tetap dipertahankan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $this->rebuildForSqlite(makeNullable: true);
        } else {
            Schema::table('tahfidz_gradebook_scores', function ($table) {
                $table->uuid('tahfidz_gradebook_id')->nullable()->change();
            });
        }

        // Satu nilai per santri per rombel untuk baris tanpa buku halaqah.
        // Partial index didukung SQLite; MySQL memakai index biasa karena
        // NULL pada kolom unik tidak dianggap bentrok.
        if ($driver === 'sqlite') {
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS unique_tahfidz_roster_score
                 ON tahfidz_gradebook_scores (study_group_id, student_id, academic_year_id)
                 WHERE tahfidz_gradebook_id IS NULL'
            );
        } else {
            // Tahun ajaran nilai rombel perlu tercatat: nilai tanpa buku halaqah
            // tidak punya academic_year_id dari buku, jadi disimpan langsung.
            Schema::table('tahfidz_gradebook_scores', function ($table) {
                $table->uuid('academic_year_id')->nullable()->after('student_id');
                $table->unique(['study_group_id', 'student_id', 'academic_year_id'], 'unique_tahfidz_roster_score');
            });
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS unique_tahfidz_roster_score');
        } else {
            Schema::table('tahfidz_gradebook_scores', function ($table) {
                $table->dropUnique('unique_tahfidz_roster_score');
            });
        }

        // Baris rombel tanpa buku halaqah tidak bisa bertahan pada skema lama.
        DB::table('tahfidz_gradebook_scores')->whereNull('tahfidz_gradebook_id')->delete();

        if ($driver === 'sqlite') {
            $this->rebuildForSqlite(makeNullable: false);
        } else {
            Schema::table('tahfidz_gradebook_scores', function ($table) {
                $table->uuid('tahfidz_gradebook_id')->nullable(false)->change();
            });
        }
    }

    /**
     * SQLite tidak mendukung ALTER COLUMN. Tabel dibangun ulang dengan definisi
     * baru, data disalin apa adanya, lalu tabel lama diganti.
     */
    private function rebuildForSqlite(bool $makeNullable): void
    {
        $nullable = $makeNullable ? 'NULL' : 'NOT NULL';

        DB::statement('PRAGMA foreign_keys = OFF');

        DB::statement(
            'CREATE TABLE tahfidz_gradebook_scores_new (
                id varchar NOT NULL PRIMARY KEY,
                tahfidz_gradebook_id varchar '.$nullable.'
                    REFERENCES tahfidz_gradebooks(id) ON DELETE CASCADE,
                student_id varchar NOT NULL REFERENCES students(id) ON DELETE CASCADE,
                academic_year_id varchar NULL,
                study_group_id varchar NULL REFERENCES study_groups(id) ON DELETE SET NULL,
                ziyadah decimal(5,2) NULL,
                rabt decimal(5,2) NULL,
                sts decimal(5,2) NULL,
                sas decimal(5,2) NULL,
                nr_final decimal(5,2) NULL,
                ket varchar(100) NULL,
                created_at datetime NULL,
                updated_at datetime NULL,
                npt decimal(5,2) NULL,
                tikrar decimal(5,2) NULL
            )'
        );

        DB::statement(
            'INSERT INTO tahfidz_gradebook_scores_new
                (id, tahfidz_gradebook_id, student_id, academic_year_id, study_group_id,
                 ziyadah, rabt, sts, sas, nr_final, ket, created_at, updated_at, npt, tikrar)
             SELECT id, tahfidz_gradebook_id, student_id, NULL, study_group_id,
                    ziyadah, rabt, sts, sas, nr_final, ket, created_at, updated_at, npt, tikrar
             FROM tahfidz_gradebook_scores'
        );

        DB::statement('DROP TABLE tahfidz_gradebook_scores');
        DB::statement('ALTER TABLE tahfidz_gradebook_scores_new RENAME TO tahfidz_gradebook_scores');

        // Index lama dikembalikan agar menambah nilai per halaqah tetap unik.
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS unique_tahfidz_score_per_student
             ON tahfidz_gradebook_scores (tahfidz_gradebook_id, student_id)'
        );

        DB::statement('PRAGMA foreign_keys = ON');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks unik santri (nisn, nik, school_id+nis, school_id+nisn) harus
 * mengabaikan baris yang di-soft-delete. Tanpa itu, data yang dinonaktifkan
 * (mis. duplikat dari impor lama) tetap menempati indeks dan membuat impor
 * atau pemindahan satuan pendidikan gagal "UNIQUE constraint failed".
 *
 * SQLite dan MySQL belum sama-sama mendukung partial index lewat Blueprint,
 * jadi SQL ditulis per driver:
 *  - SQLite: partial unique index `... WHERE deleted_at IS NULL`.
 *  - MySQL/MariaDB: generated column NULL saat terhapus (MySQL menganggap
 *    NULL unik), lalu indeks unik di atas kolom generated itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('students')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $this->upSqlite();

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->upMysql();
        }
    }

    private function upSqlite(): void
    {
        $this->dropIndexIfExists('students_nisn_unique');
        $this->dropIndexIfExists('students_nisn_index');
        $this->dropIndexIfExists('students_school_id_nisn_unique');
        $this->dropIndexIfExists('students_school_id_nis_unique');
        $this->dropIndexIfExists('students_nik_unique');

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_nisn_unique ON students (nisn) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_school_id_nisn_unique ON students (school_id, nisn) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_school_id_nis_unique ON students (school_id, nis) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_nik_unique ON students (nik) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS students_nisn_index ON students (nisn)');
    }

    private function upMysql(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'nisn_unique_active')) {
                $table->string('nisn_unique_active', 20)->nullable()->storedAs('case when deleted_at is null then nisn else null end');
            }
            if (! Schema::hasColumn('students', 'nik_unique_active')) {
                $table->string('nik_unique_active', 30)->nullable()->storedAs('case when deleted_at is null then nik else null end');
            }
            if (! Schema::hasColumn('students', 'nis_unique_active')) {
                $table->string('nis_unique_active', 20)->nullable()->storedAs('case when deleted_at is null then concat(school_id, "|", nis) else null end');
            }
            if (! Schema::hasColumn('students', 'nisn_school_unique_active')) {
                $table->string('nisn_school_unique_active', 40)->nullable()->storedAs('case when deleted_at is null then concat(school_id, "|", nisn) else null end');
            }
        });

        $this->dropMysqlIndex('students_nisn_unique');
        $this->dropMysqlIndex('students_school_id_nisn_unique');
        $this->dropMysqlIndex('students_school_id_nis_unique');
        $this->dropMysqlIndex('students_nik_unique');

        Schema::table('students', function (Blueprint $table) {
            $table->unique('nisn_unique_active', 'students_nisn_unique');
            $table->unique('nik_unique_active', 'students_nik_unique');
            $table->unique('nis_unique_active', 'students_nis_unique_active');
            $table->unique('nisn_school_unique_active', 'students_school_id_nisn_unique');
        });
    }

    private function dropIndexIfExists(string $name): void
    {
        DB::statement('DROP INDEX IF EXISTS "'.$name.'"');
    }

    private function dropMysqlIndex(string $name): void
    {
        $exists = DB::selectOne(
            'select count(*) as c from information_schema.statistics where table_schema = database() and table_name = ? and index_name = ?',
            ['students', $name]
        );

        if (($exists->c ?? 0) > 0) {
            DB::statement('ALTER TABLE students DROP INDEX `'.$name.'`');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('students')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $this->dropIndexIfExists('students_nisn_unique');
            $this->dropIndexIfExists('students_school_id_nisn_unique');
            $this->dropIndexIfExists('students_school_id_nis_unique');
            $this->dropIndexIfExists('students_nik_unique');

            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_nisn_unique ON students (nisn)');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_school_id_nisn_unique ON students (school_id, nisn)');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_school_id_nis_unique ON students (school_id, nis)');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_nik_unique ON students (nik)');

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropUnique('students_nisn_unique');
                $table->dropUnique('students_nik_unique');
                $table->dropUnique('students_nis_unique_active');
                $table->dropUnique('students_school_id_nisn_unique');

                foreach (['nisn_unique_active', 'nik_unique_active', 'nis_unique_active', 'nisn_school_unique_active'] as $column) {
                    if (Schema::hasColumn('students', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });

            Schema::table('students', function (Blueprint $table) {
                $table->unique('nisn', 'students_nisn_unique');
                $table->unique('nik', 'students_nik_unique');
                $table->unique(['school_id', 'nis'], 'students_school_id_nis_unique');
                $table->unique(['school_id', 'nisn'], 'students_school_id_nisn_unique');
            });
        }
    }
};

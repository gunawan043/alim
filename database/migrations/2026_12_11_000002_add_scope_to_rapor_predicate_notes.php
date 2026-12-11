<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cakupan catatan rapor per predikat.
 *
 * Sebelumnya catatan hanya bisa disimpan untuk satu rombel (study_group_id
 * wajib). Sekarang satu catatan bisa berlaku untuk:
 *   rombel   → satu rombel (study_group_id terisi)
 *   tingkat  → semua rombel di tingkat kelas (grade_level_id terisi)
 *   sekolah  → semua rombel di satuan pendidikan (keduanya kosong)
 *
 * study_group_id dibuat nullable dan indeks unik lama diganti indeks unik
 * baru yang memuat scope + tingkat, supaya satu predikat hanya punya satu
 * baris per cakupan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_predicate_notes')) {
            return;
        }

        if (! Schema::hasColumn('rapor_predicate_notes', 'scope')) {
            Schema::table('rapor_predicate_notes', function (Blueprint $table) {
                $table->string('scope', 10)->default('rombel')->index();
                $table->char('grade_level_id', 36)->nullable()->index();
            });
        }

        // Baris lama semuanya cakupan rombel.
        DB::table('rapor_predicate_notes')
            ->whereNull('scope')
            ->update(['scope' => 'rombel']);

        // study_group_id harus boleh kosong untuk cakupan tingkat/sekolah.
        // SQLite tidak bisa mengubah kolom NOT NULL lewat Blueprint biasa,
        // jadi tabel dibangun ulang (datanya disalin utuh).
        if (! $this->studyGroupIsNullable()) {
            $this->rebuildWithoutNotNull();
        }

        $this->dropOldUnique();
        $this->addScopeUnique();
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_predicate_notes')) {
            return;
        }

        // Baris cakupan tingkat/sekolah tidak bisa dikembalikan ke bentuk
        // per-rombel, jadi dibuang agar tidak menyisakan baris tanpa rombel.
        DB::table('rapor_predicate_notes')
            ->where('scope', '!=', 'rombel')
            ->delete();

        $this->dropIndexIfExists('rapor_predicate_notes_scope_unique');

        if (Schema::hasColumn('rapor_predicate_notes', 'grade_level_id')) {
            Schema::table('rapor_predicate_notes', function (Blueprint $table) {
                $table->dropColumn(['scope', 'grade_level_id']);
            });
        }

        $this->addOldUnique();
    }

    private function studyGroupIsNullable(): bool
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            // MySQL: cek nullability lewat information_schema.
            $row = DB::selectOne(
                "select IS_NULLABLE as nullable from information_schema.COLUMNS
                 where TABLE_SCHEMA = database() and TABLE_NAME = 'rapor_predicate_notes'
                   and COLUMN_NAME = 'study_group_id'"
            );

            return strtoupper((string) ($row->nullable ?? '')) === 'YES';
        }

        $row = DB::selectOne("select sql from sqlite_master where type = 'table' and name = 'rapor_predicate_notes'");

        return $row !== null && ! preg_match('/study_group_id[^,]*not null/i', (string) $row->sql);
    }

    private function rebuildWithoutNotNull(): void
    {
        $columns = Schema::getColumnListing('rapor_predicate_notes');
        $rows = DB::table('rapor_predicate_notes')->get();

        $this->dropIndexIfExists('rapor_predicate_notes_unique');
        $this->dropIndexIfExists('rapor_predicate_notes_scope_unique');

        // Nama indeks di SQLite berlaku global; indeks tabel lama dilepas
        // dulu agar tabel baru bisa memakai nama indeks yang sama.
        $this->dropAllIndexes('rapor_predicate_notes');

        Schema::rename('rapor_predicate_notes', 'rapor_predicate_notes_old');

        Schema::create('rapor_predicate_notes', function (Blueprint $table) {
            $table->id();
            $table->char('school_id', 36)->nullable()->index();
            $table->char('study_group_id', 36)->nullable()->index();
            $table->char('academic_year_id', 36)->index();
            $table->string('semester', 10);
            $table->string('predicate', 40);
            $table->text('note')->nullable();
            $table->text('note_ar')->nullable();
            $table->char('updated_by', 36)->nullable();
            $table->string('scope', 10)->default('rombel')->index();
            $table->char('grade_level_id', 36)->nullable()->index();
            $table->timestamps();
        });

        $keep = array_values(array_intersect($columns, [
            'id', 'school_id', 'study_group_id', 'academic_year_id', 'semester',
            'predicate', 'note', 'note_ar', 'updated_by', 'scope',
            'grade_level_id', 'created_at', 'updated_at',
        ]));

        foreach ($rows->chunk(200) as $chunk) {
            DB::table('rapor_predicate_notes')->insert(
                $chunk->map(fn ($row) => collect($row)->only($keep)->all())->all()
            );
        }

        Schema::drop('rapor_predicate_notes_old');
    }

    private function dropOldUnique(): void
    {
        $this->dropIndexIfExists('rapor_predicate_notes_unique');

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            try {
                Schema::table('rapor_predicate_notes', function (Blueprint $table) {
                    $table->dropUnique('rapor_predicate_notes_unique');
                });
            } catch (\Throwable) {
                // Indeks sudah tidak ada.
            }
        }
    }

    private function addOldUnique(): void
    {
        try {
            Schema::table('rapor_predicate_notes', function (Blueprint $table) {
                $table->unique(
                    ['study_group_id', 'academic_year_id', 'semester', 'predicate'],
                    'rapor_predicate_notes_unique',
                );
            });
        } catch (\Throwable) {
            // Indeks sudah ada.
        }
    }

    private function addScopeUnique(): void
    {
        try {
            Schema::table('rapor_predicate_notes', function (Blueprint $table) {
                $table->unique(
                    ['scope', 'study_group_id', 'grade_level_id', 'academic_year_id', 'semester', 'predicate'],
                    'rapor_predicate_notes_scope_unique',
                );
            });
        } catch (\Throwable) {
            // Indeks sudah ada.
        }
    }

    /**
     * Lepas semua indeks milik tabel (SQLite: nama indeks unik per database).
     */
    private function dropAllIndexes(string $table): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        $indexes = DB::select(
            "select name from sqlite_master where type = 'index' and tbl_name = ? and name not like 'sqlite_autoindex%'",
            [$table]
        );

        foreach ($indexes as $index) {
            try {
                DB::statement('drop index if exists "'.$index->name.'"');
            } catch (\Throwable) {
                // Indeks sudah hilang.
            }
        }
    }

    private function dropIndexIfExists(string $name): void
    {
        try {
            Schema::table('rapor_predicate_notes', function (Blueprint $table) use ($name) {
                $table->dropIndex($name);
            });
        } catch (\Throwable) {
            // Indeks tidak ada.
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat mutasi kamar tidak boleh menghalangi penghapusan kamar.
 *
 * Sebelumnya `dormitory_room_moves.from_room_id` dan `to_room_id` NOT NULL
 * dengan foreign key tanpa aksi on delete. Kamar yang pernah dipakai mutasi
 * (termasuk kamar baru hasil import penempatan) gagal dihapus dengan
 * "FOREIGN KEY constraint failed" — halaman hapus kamar balas 500.
 *
 * Kedua kolom kini nullable dengan `nullOnDelete`: riwayat mutasi tetap
 * tersimpan (tanggal, santri, alasan), hanya rujukan kamarnya yang dikosongkan
 * ketika kamar dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dormitory_room_moves')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->rebuildSqlite();

            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            // Perlu informasi skema asli (DROP FOREIGN KEY / MODIFY).
            Schema::disableForeignKeyConstraints();

            try {
                foreach (['from_room_id', 'to_room_id'] as $column) {
                    $constraint = $this->foreignKeyName($column);
                    if ($this->hasForeignKey($column)) {
                        DB::statement("ALTER TABLE dormitory_room_moves DROP FOREIGN KEY `{$constraint}`");
                    }
                }

                DB::statement('ALTER TABLE dormitory_room_moves MODIFY from_room_id CHAR(36) NULL, MODIFY to_room_id CHAR(36) NULL');

                foreach (['from_room_id', 'to_room_id'] as $column) {
                    $constraint = $this->foreignKeyName($column);
                    DB::statement("ALTER TABLE dormitory_room_moves ADD CONSTRAINT `{$constraint}` FOREIGN KEY (`{$column}`) REFERENCES dormitory_rooms(id) ON DELETE SET NULL");
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }

            return;
        }

        // Driver lain (PostgreSQL dsb.): ubah kolom dan FK lewat Schema.
        Schema::table('dormitory_room_moves', function (Blueprint $table) {
            $table->dropForeign(['from_room_id']);
            $table->dropForeign(['to_room_id']);
        });

        Schema::table('dormitory_room_moves', function (Blueprint $table) {
            $table->uuid('from_room_id')->nullable()->change();
            $table->uuid('to_room_id')->nullable()->change();
        });

        Schema::table('dormitory_room_moves', function (Blueprint $table) {
            $table->foreign('from_room_id')->references('id')->on('dormitory_rooms')->nullOnDelete();
            $table->foreign('to_room_id')->references('id')->on('dormitory_rooms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Sengaja tidak mengembalikan NOT NULL: baris mutasi untuk kamar yang
        // sudah dihapus menyimpan NULL dan tidak boleh membuat rollback gagal.
    }

    /**
     * SQLite tidak bisa mengubah definisi foreign key lewat ALTER TABLE;
     * tabel dibangun ulang dengan definisi baru lalu data disalin.
     */
    private function rebuildSqlite(): void
    {
        $rows = DB::table('dormitory_room_moves')->get();

        DB::statement('PRAGMA foreign_keys = OFF');

        try {
            DB::statement('DROP TABLE IF EXISTS dormitory_room_moves_new');

            DB::statement(<<<'SQL'
CREATE TABLE "dormitory_room_moves_new" (
    "id" varchar not null,
    "student_id" varchar not null,
    "from_room_id" varchar,
    "to_room_id" varchar,
    "dormitory_id" varchar not null,
    "academic_year_id" varchar not null,
    "move_date" date not null,
    "reason" text,
    "move_type" varchar check ("move_type" in ('rotasi', 'permintaan', 'sanksi', 'kondisi_kesehatan', 'lainnya')) not null,
    "approved_by" varchar,
    "approval_status" varchar check ("approval_status" in ('pending', 'approved', 'rejected')) not null default 'pending',
    "notes" text,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("student_id") references "students"("id") on delete cascade,
    foreign key("from_room_id") references "dormitory_rooms"("id") on delete set null,
    foreign key("to_room_id") references "dormitory_rooms"("id") on delete set null,
    foreign key("dormitory_id") references "dormitories"("id") on delete cascade,
    foreign key("academic_year_id") references "academic_years"("id") on delete cascade,
    foreign key("approved_by") references "users"("id") on delete set null,
    primary key ("id")
)
SQL);

            foreach ($rows->chunk(200) as $chunk) {
                DB::table('dormitory_room_moves_new')->insert(
                    $chunk->map(fn ($row) => (array) $row)->all()
                );
            }

            DB::statement('DROP TABLE dormitory_room_moves');
            DB::statement('ALTER TABLE dormitory_room_moves_new RENAME TO dormitory_room_moves');
            DB::statement('CREATE INDEX "dormitory_room_moves_student_id_academic_year_id_index" on "dormitory_room_moves" ("student_id", "academic_year_id")');

            // Tabel yang merujuk dormitory_room_moves ikut menunjuk tabel baru
            // (FK SQLite mengikat nama tabel); RENAME di atas sudah menangani
            // ini pada SQLite modern, dan pengecekan cepat memastikan relasi utuh.
            $broken = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND sql LIKE '%REFERENCES \"dormitory_room_moves_new\"%'");
            if ($broken !== []) {
                throw new \RuntimeException('Masih ada tabel yang merujuk dormitory_room_moves_new: '.implode(', ', array_column($broken, 'name')));
            }
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }

    private function foreignKeyName(string $column): string
    {
        return 'dormitory_room_moves_'.$column.'_foreign';
    }

    private function hasForeignKey(string $column): bool
    {
        $database = DB::getDatabaseName();

        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'dormitory_room_moves')
            ->where('COLUMN_NAME', $column)
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->exists();
    }
};

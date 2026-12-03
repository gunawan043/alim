<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// =============================================================================
// Setoran tanpa halaqah.
//
// Guru pengganti kerap mencatat setoran santri yang halaqahnya bukan miliknya
// — bahkan santri yang belum pernah dimasukkan ke halaqah mana pun. Setoran
// itu harus tetap tercatat atas nama santri dan gurunya, walaupun tidak
// menempel ke halaqah.
//
// Kolom tahfidz_group_id menjadi boleh kosong; FK-nya diganti nullOnDelete
// agar menghapus halaqah tidak ikut menghapus setoran yang sudah tercatat.
//
// MySQL: FK dilepas, kolom diubah, FK dipasang ulang.
// SQLite: Laravel membangun ulang tabel lewat change(); foreign_keys
// dimatikan selama proses karena penyalinan baris tidak memeriksa relasi.
// =============================================================================
return new class extends Migration
{
    public function up(): void
    {
        $this->ubahKolom(bolehKosong: true);
    }

    /**
     * Mengembalikan kolom menjadi wajib HANYA bila tidak ada setoran tanpa
     * halaqah. Jika ada, migrasi dibatalkan — mengembalikan skema berarti
     * menghapus setoran yang justru ingin diselamatkan.
     */
    public function down(): void
    {
        if (DB::table('tahfidz_setorans')->whereNull('tahfidz_group_id')->exists()) {
            throw new RuntimeException(
                'Setoran tanpa halaqah masih ada; kolom tahfidz_group_id tidak boleh dikembalikan menjadi wajib.'
            );
        }

        $this->ubahKolom(bolehKosong: false);
    }

    private function ubahKolom(bool $bolehKosong): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        if ($sqlite) {
            DB::statement('PRAGMA foreign_keys = OFF');
        }

        try {
            Schema::table('tahfidz_setorans', function (Blueprint $table) {
                $table->dropForeign(['tahfidz_group_id']);
            });

            Schema::table('tahfidz_setorans', function (Blueprint $table) use ($bolehKosong) {
                if ($bolehKosong) {
                    $table->uuid('tahfidz_group_id')->nullable()->change();
                } else {
                    $table->uuid('tahfidz_group_id')->nullable(false)->change();
                }
            });

            Schema::table('tahfidz_setorans', function (Blueprint $table) use ($bolehKosong) {
                // Setoran harus tetap ada bila halaqahnya dihapus; setoran
                // tanpa halaqah adalah keadaan yang sah, bukan data yatim.
                $bolehKosong
                    ? $table->foreign('tahfidz_group_id')->references('id')->on('tahfidz_groups')->nullOnDelete()
                    : $table->foreign('tahfidz_group_id')->references('id')->on('tahfidz_groups')->cascadeOnDelete();
            });
        } finally {
            if ($sqlite) {
                DB::statement('PRAGMA foreign_keys = ON');

                $cek = DB::select('PRAGMA foreign_key_check');
                if ($cek !== []) {
                    throw new RuntimeException('Pemeriksaan relasi tahfidz_setorans gagal setelah perubahan kolom.');
                }
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda "reminder todo sudah dikirim".
 *
 * Sebelumnya scopeNeedsReminder() hanya melihat reminder_at <= now(), tanpa
 * penanda apa pun. Karena command berjalan tiap menit, todo yang reminder_at-nya
 * sudah lewat dikirimi email SETIAP MENIT tanpa henti. Setiap pengiriman membuka
 * dan menulis database, sehingga database selalu sibuk dan akhirnya korup
 * (insiden 14 Des 2026: satu todo dikirim 11.779 kali).
 *
 * Dengan kolom ini, todo hanya direminder sekali. Null = belum pernah dikirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('todos', 'reminder_sent_at')) {
            return;
        }

        Schema::table('todos', function (Blueprint $table) {
            $table->dateTime('reminder_sent_at')->nullable()->after('reminder_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('todos', 'reminder_sent_at')) {
            Schema::table('todos', function (Blueprint $table) {
                $table->dropColumn('reminder_sent_at');
            });
        }
    }
};

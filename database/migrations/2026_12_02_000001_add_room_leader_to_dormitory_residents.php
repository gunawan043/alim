<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ketua kamar ditandai pada baris penghuni, bukan tabel tersendiri: ketua
 * wajib menempati kamar yang dipimpinnya, sehingga statusnya hilang sendiri
 * saat ia pindah/keluar. Satu kamar boleh memiliki lebih dari satu ketua.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dormitory_residents')) {
            return;
        }

        Schema::table('dormitory_residents', function (Blueprint $table) {
            if (! Schema::hasColumn('dormitory_residents', 'is_room_leader')) {
                $table->boolean('is_room_leader')->default(false)->after('is_active');
            }
        });

        if (! Schema::hasColumn('dormitory_residents', 'is_room_leader')) {
            return;
        }

        Schema::table('dormitory_residents', function (Blueprint $table) {
            $table->index(['room_id', 'is_room_leader'], 'dormitory_residents_room_leader_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('dormitory_residents', 'is_room_leader')) {
            return;
        }

        Schema::table('dormitory_residents', function (Blueprint $table) {
            $table->dropIndex('dormitory_residents_room_leader_index');
            $table->dropColumn('is_room_leader');
        });
    }
};

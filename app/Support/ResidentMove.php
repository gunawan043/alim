<?php

namespace App\Support;

use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryRoomMove;
use Illuminate\Support\Str;

/**
 * Jejak perpindahan kamar untuk aksi administratif yang otomatis memindahkan
 * penghuni (mis. santri ditetapkan sebagai ketua kamar dari kamar lain).
 *
 * Mutasi biasa di modul asrama memakai approval pending → approved. Di sini
 * mutasi dicatat berstatus `approved` sekaligus, karena pemindahannya adalah
 * bagian dari satu aksi yang sudah dijalankan wali asrama — bukan pengajuan
 * yang menunggu persetujuan pihak lain. Panggil di dalam transaksi.
 */
class ResidentMove
{
    public static function record(
        DormitoryResident $resident,
        DormitoryRoom $toRoom,
        string $toDormitoryId,
        ?string $academicYearId,
        string $reason,
        ?string $approvedBy = null
    ): ?DormitoryRoomMove {
        // Tidak ada perpindahan (sudah di kamar itu) → tidak perlu jejak.
        if ((string) $resident->room_id === (string) $toRoom->id
            && (string) $resident->dormitory_id === (string) $toDormitoryId) {
            return null;
        }

        // Asal tanpa kamar (baru tarik data) tidak bisa dicatat: kolom
        // from_room_id NOT NULL.
        if (! $resident->room_id) {
            return null;
        }

        return DormitoryRoomMove::forceCreate([
            'id' => (string) Str::uuid(),
            'student_id' => $resident->student_id,
            'from_room_id' => $resident->room_id,
            'to_room_id' => $toRoom->id,
            'dormitory_id' => $toDormitoryId,
            'academic_year_id' => $academicYearId ?? $resident->academic_year_id,
            'move_date' => now()->toDateString(),
            'reason' => $reason,
            'move_type' => 'rotasi',
            'approved_by' => $approvedBy,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

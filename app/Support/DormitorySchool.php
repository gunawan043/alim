<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satuan pendidikan asal dari asrama tempat pengguna bertugas.
 *
 * GTK asrama (Kepala Asrama, Staf Asrama, Musrif) umumnya tidak punya
 * `gtk_employments.school_id` karena ditempatkan di asrama, bukan di unit
 * pendidikan. Akibatnya konteks sekolah kosong dan halaman data santri
 * menampilkan SELURUH santri dari semua sekolah.
 *
 * Setiap asrama sudah menyimpan `school_id` — satuan pendidikan asalnya —
 * sehingga sekolah itu dipakai sebagai konteks bagi pengguna tersebut.
 */
class DormitorySchool
{
    /**
     * Sekolah asal asrama tempat user bertugas.
     *
     * Diambil dari asrama yang ia pimpin (head_id) lebih dulu, lalu dari
     * penugasan staf yang masih aktif. Hanya satu sekolah yang dikembalikan:
     * bila ia bertugas di beberapa asrama dengan sekolah berbeda, dipakai
     * yang pertama agar konteks tetap tunggal.
     */
    public static function schoolIdFor(?string $userId): ?string
    {
        if (! $userId) {
            return null;
        }

        $user = User::find($userId);

        if (! $user) {
            return null;
        }

        try {
            $ledSchool = DB::table('dormitories')
                ->where('head_id', $user->id)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->whereNotNull('school_id')
                ->orderBy('name')
                ->value('school_id');

            if ($ledSchool) {
                return $ledSchool;
            }

            $today = now()->toDateString();

            $assignedSchool = DB::table('dormitory_staff_assignments as a')
                ->join('dormitories as d', 'd.id', '=', 'a.dormitory_id')
                ->where('a.user_id', $user->id)
                ->where('a.status', 'active')
                ->where(fn ($q) => $q->whereNull('a.end_date')->orWhereDate('a.end_date', '>=', $today))
                ->whereNull('d.deleted_at')
                ->whereNotNull('d.school_id')
                ->orderBy('d.name')
                ->value('d.school_id');

            if ($assignedSchool) {
                return $assignedSchool;
            }

            // Musrif/Musyrif ditugaskan per kamar, bukan per asrama.
            return DB::table('room_supervisors as r')
                ->join('dormitories as d', 'd.id', '=', 'r.dormitory_id')
                ->where('r.user_id', $user->id)
                ->where('r.status', 'active')
                ->where(fn ($q) => $q->whereNull('r.end_date')->orWhereDate('r.end_date', '>=', $today))
                ->whereNull('d.deleted_at')
                ->whereNotNull('d.school_id')
                ->orderBy('d.name')
                ->value('d.school_id');
        } catch (\Throwable) {
            // Skema asrama tidak lengkap pada instalasi tertentu.
            return null;
        }
    }
}

<?php

namespace App\Services\Wali;

use App\Models\StudentClassHistory;
use App\Models\User;
use App\Models\WaliSantri;
use App\Services\NotificationUniversalService;
use App\Support\UserJabatan;
use App\Support\WaliLinkAccess;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi penghubungan wali ke petugas sekolah lewat in-app + WhatsApp.
 *
 * Penerima: Super Admin/System Admin, dan petugas sekolah santri tersebut —
 * Tata Usaha, Kesiswaan, Waka, Kepala/Wakil Kepala, serta Wali Kelas rombel
 * santri. Semua pengajuan (mahrom yang langsung aktif maupun non-mahrom yang
 * menunggu validasi) dikirimkan.
 */
class WaliLinkNotifier
{
    /** Jabatan sekolah yang selalu menerima pemberitahuan. */
    private const SCHOOL_JABATAN = [
        'tata usaha',
        'kesiswaan',
        'waka',
        'wakil kepala',
        'kepala satuan pendidikan',
        'kepala sekolah',
    ];

    public function notifySchool(WaliSantri $link, string $event): int
    {
        try {
            $link->loadMissing(['user:id,name,email,no_hp', 'student:id,name,school_id', 'student.school:id,name']);

            $schoolId = $link->student?->school_id;
            $recipients = $this->recipients($schoolId, $link->student_id);

            if ($recipients === []) {
                Log::info('WaliLinkNotifier: tidak ada penerima petugas sekolah.', [
                    'link_id' => $link->id,
                ]);

                return 0;
            }

            $isPending = $event === 'pending';
            $waliName = $link->user?->name ?? 'Wali';
            $studentName = $link->student?->name ?? 'Santri';
            $schoolName = $link->student?->school?->name ?? '';
            $relationship = ucfirst((string) $link->role);

            $title = $isPending
                ? 'Pengajuan Penghubungan Wali Menunggu Validasi'
                : 'Mahrom Terhubung dengan Santri';

            $message = $isPending
                ? "Pengajuan wali baru: {$waliName} sebagai {$relationship} dari {$studentName}".($schoolName ? " ({$schoolName})" : '').'. Hubungan belum termasuk mahrom, mohon divalidasi di menu Penghubungan Wali.'
                : "{$waliName} sebagai {$relationship} telah terhubung dengan {$studentName}".($schoolName ? " ({$schoolName})" : '').' dan tercatat sebagai mahrom.';

            app(NotificationUniversalService::class)->sendToMany($recipients, [
                'module' => 'system',
                'reference_type' => WaliSantri::class,
                'reference_id' => $link->id,
                'reference_code' => (string) $link->role,
                'type' => 'info',
                'action' => $isPending ? 'wali_link_pending' : 'wali_link_active',
                'title' => $title,
                'message' => $message,
                'priority' => $isPending ? 'high' : 'medium',
                // Kedua peristiwa dikirim lewat WhatsApp: pengajuan non-mahrom
                // butuh validasi petugas, sedangkan mahrom yang langsung aktif
                // perlu diketahui sekolah tanpa membuka aplikasi.
                'send_whatsapp' => true,
                'data' => [
                    'wali_id' => $link->user_id,
                    'student_id' => $link->student_id,
                    'relationship' => $link->role,
                    'status' => $link->status,
                ],
            ]);

            return count($recipients);
        } catch (\Throwable $e) {
            Log::warning('WaliLinkNotifier: gagal mengirim notifikasi.', [
                'link_id' => $link->id,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * @return list<string>
     */
    private function recipients(?string $schoolId, ?string $studentId): array
    {
        $admins = User::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('is_system_admin', true)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('name', 'Super Admin'));
            })
            ->pluck('id');

        $schoolStaff = User::query()
            ->where('is_active', true)
            ->when($schoolId, fn ($query) => $query->whereHas(
                'employment',
                fn ($employment) => $employment->where('school_id', $schoolId)
            ), fn ($query) => $query->whereRaw('1 = 0'))
            ->with('employment:id,user_id,school_id,jabatan')
            ->get(['id'])
            ->filter(fn (User $user) => $this->hasSchoolJabatan($user) || WaliLinkAccess::canManage($user))
            ->pluck('id');

        $homeroom = $studentId ? $this->homeroomTeachers($studentId) : collect();

        return $admins->merge($schoolStaff)->merge($homeroom)
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Cocokkan jabatan petugas sekolah dengan pencocokan longgar (mis.
     * "waka kesiswaan", "kepala tata usaha sekolah").
     */
    private function hasSchoolJabatan(User $user): bool
    {
        foreach (UserJabatan::candidates($user) as $jabatan) {
            foreach (self::SCHOOL_JABATAN as $needle) {
                if ($jabatan === $needle || str_starts_with($jabatan, $needle.' ')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Wali Kelas rombel aktif santri.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function homeroomTeachers(string $studentId)
    {
        $teacherIds = StudentClassHistory::query()
            ->where('student_id', $studentId)
            ->where('is_active', true)
            ->whereNotNull('study_group_id')
            ->with('studyGroup:id,homeroom_teacher_id')
            ->get()
            ->pluck('studyGroup.homeroom_teacher_id');

        return User::query()
            ->where('is_active', true)
            ->whereIn('id', $teacherIds->filter()->unique())
            ->pluck('id');
    }
}

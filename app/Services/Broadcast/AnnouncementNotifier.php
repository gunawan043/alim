<?php

namespace App\Services\Broadcast;

use App\Models\DormitoryStaffAssignment;
use App\Models\HumasAnnouncement;
use App\Models\RoomSupervisor;
use App\Models\User;
use App\Models\WaliSantri;
use App\Services\NotificationBroadcastService;
use App\Support\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pengirim pengumuman/broadcast ke wali dan/atau GTK sesuai target:
 * global, sekolah, asrama, atau kelas.
 */
class AnnouncementNotifier
{
    public function notify(HumasAnnouncement $announcement, User $publisher): int
    {
        $channels = $announcement->channels ?: ['inapp'];
        $sendWhatsapp = in_array('wa', $channels, true);
        $sendPush = in_array('push', $channels, true);
        $group = $announcement->recipient_group ?: 'wali';
        $priority = in_array($announcement->severity, ['urgent', 'emergency'], true) ? 'high' : 'medium';

        $service = app(NotificationBroadcastService::class);
        $sent = 0;

        if (in_array($group, ['wali', 'both'], true)) {
            foreach ($this->waliLinks($announcement) as $link) {
                $token = $link->access_token;
                $url = $token
                    ? route('portal.announcements.show', ['token' => $token, 'id' => $announcement->id])
                    : route('user.announcements.show', ['userId' => $link->user_id, 'id' => $announcement->id]);

                $service->send((string) $link->user_id, [
                    'module' => 'system',
                    'type' => in_array($announcement->severity, ['urgent', 'emergency'], true) ? 'danger' : 'info',
                    'priority' => $priority,
                    'title' => $announcement->title,
                    'message' => $announcement->excerpt ?: Str::limit(strip_tags((string) $announcement->content), 180),
                    'action_url' => $url,
                    'reference_type' => HumasAnnouncement::class,
                    'reference_id' => $announcement->id,
                    'action_text' => 'Baca Pengumuman',
                    'send_whatsapp' => $sendWhatsapp,
                    'send_push' => $sendPush,
                    'data' => [
                        'announcement_id' => $announcement->id,
                        'student_id' => $link->student_id,
                        'student_name' => $link->student?->name,
                        'school_id' => $link->school_id,
                        'school_name' => $link->student?->school?->name,
                        'target_type' => $announcement->target_type,
                        'dormitory_id' => $announcement->dormitory_id,
                        'study_group_id' => $announcement->study_group_id,
                        'ack_required' => (bool) $announcement->ack_required,
                        'severity' => $announcement->severity,
                    ],
                ]);
                $sent++;
            }
        }

        if (in_array($group, ['gtk', 'both'], true)) {
            foreach ($this->gtkUsers($announcement) as $recipientId) {
                if ((string) $recipientId === (string) $publisher->id) {
                    continue;
                }

                $service->send((string) $recipientId, [
                    'module' => 'system',
                    'type' => in_array($announcement->severity, ['urgent', 'emergency'], true) ? 'danger' : 'info',
                    'priority' => $priority,
                    'title' => $announcement->title,
                    'message' => $announcement->excerpt ?: Str::limit(strip_tags((string) $announcement->content), 180),
                    'action_url' => route('user.announcements.show', ['userId' => $recipientId, 'id' => $announcement->id]),
                    'reference_type' => HumasAnnouncement::class,
                    'reference_id' => $announcement->id,
                    'action_text' => 'Baca Pengumuman',
                    'send_whatsapp' => $sendWhatsapp,
                    'send_push' => $sendPush,
                    'data' => [
                        'announcement_id' => $announcement->id,
                        'target_type' => $announcement->target_type,
                        'ack_required' => (bool) $announcement->ack_required,
                        'severity' => $announcement->severity,
                    ],
                ]);
                $sent++;
            }
        }

        $this->audit($announcement, $publisher, $sent);

        return $sent;
    }

    /** Jejak audit S-24: siapa menerbitkan/menyiarkan apa, ke target mana, berapa penerima. */
    private function audit(HumasAnnouncement $announcement, User $publisher, int $sent): void
    {
        $isBroadcast = in_array($announcement->category, ['broadcast', 'darurat', 'emergency'], true);

        AuditTrail::record($isBroadcast ? 'broadcast.sent' : 'announcement.published', $announcement, array_filter([
            'title' => Str::limit((string) $announcement->title, 120),
            'category' => $announcement->category,
            'severity' => $announcement->severity,
            'target_type' => $announcement->target_type ?: ($announcement->school_id ? 'school' : 'global'),
            'school_id' => $announcement->school_id,
            'dormitory_id' => $announcement->dormitory_id,
            'study_group_id' => $announcement->study_group_id,
            'recipient_group' => $announcement->recipient_group,
            'channels' => $announcement->channels ?: ['inapp'],
            'recipients' => $sent,
        ], fn ($value) => $value !== null && $value !== ''), (string) $publisher->id);
    }

    /**
     * @return Collection<int, WaliSantri>
     */
    private function waliLinks(HumasAnnouncement $announcement)
    {
        // Gagal tertutup: target asrama/kelas tanpa ID, atau target tak dikenal,
        // TIDAK dikirim ke siapa pun (dulu filter dilewati → semua wali).
        $type = $announcement->target_type ?: ($announcement->school_id ? 'school' : 'global');
        // Tanpa school_id = pengumuman pondok (semua wali), sesuai konvensi model.
        $missingTarget = match ($type) {
            'global', 'school' => false,
            'dormitory' => ! $announcement->dormitory_id,
            'class' => ! $announcement->study_group_id,
            default => true,
        };
        if ($missingTarget) {
            Log::warning('Pengumuman tidak dikirim: target penerima tidak lengkap', [
                'announcement_id' => $announcement->id,
                'target_type' => $type,
            ]);

            return collect();
        }

        $links = WaliSantri::with(['student:id,name,school_id', 'student.school:id,name'])
            ->where('status', WaliSantri::STATUS_ACTIVE)
            ->whereNotNull('user_id')
            ->when($announcement->target_type === 'school' && $announcement->school_id,
                fn ($query) => $query->where('school_id', $announcement->school_id))
            ->when($announcement->target_type === 'dormitory' && $announcement->dormitory_id,
                fn ($query) => $query->whereHas('student', fn ($student) => $student->whereHas(
                    'activeDormitoryResident',
                    fn ($resident) => $resident->where('dormitory_id', $announcement->dormitory_id)
                )))
            ->when($announcement->target_type === 'class' && $announcement->study_group_id,
                fn ($query) => $query->whereHas('student', fn ($student) => $student->whereHas(
                    'classHistories',
                    fn ($history) => $history->where('study_group_id', $announcement->study_group_id)
                        ->where('is_active', true)
                )))
            ->get();

        // Satu notifikasi per akun wali (wali dengan 2 anak di target yang sama
        // tidak menerima ganda).
        return $links->unique('user_id')->values();
    }

    /**
     * Perkiraan jumlah penerima tanpa mengirim apa pun (untuk konfirmasi
     * sebelum broadcast dikirim).
     *
     * @return array{wali: int, gtk: int, total: int}
     */
    public function estimate(HumasAnnouncement $announcement, ?User $publisher = null): array
    {
        $group = $announcement->recipient_group ?: 'wali';

        $wali = in_array($group, ['wali', 'both'], true) ? $this->waliLinks($announcement)->count() : 0;
        $gtk = in_array($group, ['gtk', 'both'], true)
            ? $this->gtkUsers($announcement)
                ->reject(fn ($id) => $publisher && (string) $id === (string) $publisher->id)
                ->count()
            : 0;

        return ['wali' => $wali, 'gtk' => $gtk, 'total' => $wali + $gtk];
    }

    /**
     * GTK penerima sesuai target. Asrama → pengurus asrama itu (kepala, staf
     * aktif, wali kamar, pembina gedung); kelas → wali kelasnya. Sebelumnya
     * target asrama/kelas diabaikan sehingga seluruh GTK sekolah menerima.
     * Aturan ini sama dengan penyaringan modal broadcast di dashboard.
     *
     * @return Collection<int, string>
     */
    private function gtkUsers(HumasAnnouncement $announcement)
    {
        $scopedIds = match ($announcement->target_type) {
            'dormitory' => $announcement->dormitory_id
                ? $this->dormitoryStaffIds((string) $announcement->dormitory_id)
                : [],
            'class' => $announcement->study_group_id
                ? $this->homeroomTeacherIds((string) $announcement->study_group_id)
                : [],
            default => null,
        };

        if ($scopedIds === []) {
            return collect();
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('employment')
            ->when($scopedIds !== null, fn (Builder $query) => $query->whereIn('id', $scopedIds))
            ->when($scopedIds === null && $announcement->school_id, fn (Builder $query) => $query->whereHas(
                'employment',
                fn (Builder $employment) => $employment->where('school_id', $announcement->school_id)
            ))
            ->pluck('id')
            ->unique()
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function dormitoryStaffIds(string $dormitoryId): array
    {
        $sources = [
            fn () => DB::table('dormitories')->where('id', $dormitoryId)->pluck('head_id'),
            fn () => DormitoryStaffAssignment::active()->where('dormitory_id', $dormitoryId)->pluck('user_id'),
            fn () => RoomSupervisor::active()->where('dormitory_id', $dormitoryId)->pluck('user_id'),
            fn () => DB::table('dormitory_wings')->where('dormitory_id', $dormitoryId)->pluck('supervisor_id'),
        ];

        return $this->collectIds($sources);
    }

    /**
     * @return array<int, string>
     */
    private function homeroomTeacherIds(string $studyGroupId): array
    {
        $sources = [
            fn () => DB::table('study_groups')->where('id', $studyGroupId)->pluck('homeroom_teacher_id'),
            fn () => DB::table('homeroom_assignments')
                ->where('study_group_id', $studyGroupId)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->pluck('teacher_id'),
        ];

        return $this->collectIds($sources);
    }

    /**
     * @param  array<int, callable(): Collection>  $sources
     * @return array<int, string>
     */
    private function collectIds(array $sources): array
    {
        $ids = collect();

        foreach ($sources as $source) {
            try {
                $ids = $ids->merge($source());
            } catch (\Throwable) {
                // Tabel sumber belum tersedia pada instalasi tertentu.
            }
        }

        return $ids->filter()->map(fn ($id) => (string) $id)->unique()->values()->all();
    }
}

<?php

namespace App\Services\Notifications;

use App\Models\DormitoryPermit;
use App\Models\DormitoryReward;
use App\Models\DormitoryVisitLog;
use App\Models\Kaldik;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\TeacherAdminBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi WhatsApp untuk wali santri / terpusat ke nomor admin ALIM.
 *
 * Mode penerima (settings `wa_delivery_mode` atau config `whatsapp.delivery_mode`):
 *  - central  : semua pesan ke SATU nomor admin ALIM (menyertakan identitas wali)
 *  - guardian : ke nomor wali (mahrom utama)
 *  - both     : keduanya
 *
 * Template dapat ditimpa via settings `wa_template_{key}`.
 */
class GuardianWhatsAppNotifier
{
    public function __construct(private readonly WhatsAppGatewayService $gateway) {}

    public function notifyPickedUp(DormitoryPermit $permit): bool
    {
        if (! $this->eventEnabled('permit_picked_up')) {
            return false;
        }

        $student = $permit->student;

        if (! $student) {
            return false;
        }

        $penjemput = trim((string) $permit->companion_name);
        $relasi = trim((string) $permit->companion_relation);

        $message = $this->template('picked_up', [
            'santri' => $student->name,
            'waktu' => $permit->pickup_scanned_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
            'penjemput' => ($penjemput !== '' ? $penjemput : '-').($relasi !== '' ? " ({$relasi})" : ''),
            'tujuan' => $permit->destination ?: '-',
            'estimasi' => $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '-',
        ]);

        $message = $this->withRecorder($message, $this->staffName($permit->created_by));

        return $this->sendPermitToTargets($permit, $message, 'permit_picked_up', $permit->id);
    }

    public function notifyReturned(DormitoryPermit $permit): bool
    {
        if (! $this->eventEnabled('permit_returned')) {
            return false;
        }

        $student = $permit->student;

        if (! $student) {
            return false;
        }

        $message = $this->template('returned', [
            'santri' => $student->name,
            'waktu' => $permit->actual_return_datetime?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
        ]);

        $message = $this->withRecorder($message, $this->staffName($permit->created_by));

        return $this->sendPermitToTargets($permit, $message, 'permit_returned', $permit->id);
    }

    public function notifyPermitSubmitted(DormitoryPermit $permit): bool
    {
        if (! $this->eventEnabled('permit_submitted') || ! $permit->student) {
            return false;
        }

        $message = $this->template('permit_submitted', [
            'santri' => $permit->student->name,
            'jenis' => ucfirst(str_replace('_', ' ', (string) $permit->permit_type)),
            'berangkat' => $permit->departure_datetime?->format('d/m/Y H:i') ?? '-',
            'estimasi' => $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '-',
            'penjemput' => trim((string) ($permit->companion_name ?: '-')),
        ]);

        $message = $this->withRecorder($message, $this->staffName($permit->created_by));

        return $this->sendPermitToTargets($permit, $message, 'permit_submitted', $permit->id);
    }

    public function notifyPermitApproved(DormitoryPermit $permit): bool
    {
        if (! $this->eventEnabled('permit_approved') || ! $permit->student) {
            return false;
        }

        $message = $this->template('permit_approved', [
            'santri' => $permit->student->name,
            'jenis' => ucfirst(str_replace('_', ' ', (string) $permit->permit_type)),
            'berangkat' => $permit->departure_datetime?->format('d/m/Y H:i') ?? '-',
            'estimasi' => $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '-',
            'penjemput' => trim((string) ($permit->companion_name ?: '-')),
        ]);

        $message = $this->withRecorder($message, $this->staffName($permit->created_by));

        return $this->sendPermitToTargets($permit, $message, 'permit_approved', $permit->id);
    }

    public function notifyPermitRejected(DormitoryPermit $permit, ?string $note = null): bool
    {
        if (! $this->eventEnabled('permit_rejected') || ! $permit->student) {
            return false;
        }

        $message = $this->template('permit_rejected', [
            'santri' => $permit->student->name,
            'jenis' => ucfirst(str_replace('_', ' ', (string) $permit->permit_type)),
            'catatan' => $note ?: '-',
        ]);

        $message = $this->withRecorder($message, $this->staffName($permit->created_by));

        return $this->sendPermitToTargets($permit, $message, 'permit_rejected', $permit->id);
    }

    public function notifyViolation(Student $student, string $kasus, ?string $tanggal = null, ?string $catatan = null): bool
    {
        if (! $this->eventEnabled('violation')) {
            return false;
        }

        $message = $this->template('violation', [
            'santri' => $student->name,
            'kasus' => $kasus,
            'tanggal' => $tanggal ?: now()->format('d/m/Y'),
            'catatan' => $catatan ? '• Catatan: '.$catatan."\n" : '',
        ]);

        return $this->sendToTargets($student, $message, 'violation', $student->id);
    }

    /**
     * WhatsApp ke wali saat satuan pendidikan mencatat prestasi.
     * Dikirim sebelum approval asrama; bukan notifikasi penghargaan final.
     */
    public function notifyAchievement(StudentAchievement $achievement): bool
    {
        if (! $this->eventEnabled('achievement') || ! $achievement->student) {
            return false;
        }

        $message = $this->template('achievement_submitted', [
            'santri' => $achievement->student->name,
            'prestasi' => $achievement->event_name,
            'tingkat' => $achievement->level_label,
            'peringkat' => $achievement->position_label,
            'tanggal' => $achievement->event_date?->format('d/m/Y') ?? '-',
        ]);

        return $this->sendToTargets($achievement->student, $message, 'achievement_submitted', (string) $achievement->id);
    }

    public function notifyReward(DormitoryReward $reward): bool
    {
        if (! $this->eventEnabled('achievement') || ! $reward->student) {
            return false;
        }

        $message = $this->template('achievement', [
            'santri' => $reward->student->name,
            'prestasi' => $reward->title ?: 'Penghargaan asrama',
            'catatan' => trim(implode(' • ', array_filter([
                $reward->category_text ? 'Kategori: '.$reward->category_text : null,
                $reward->level_text ? 'Level: '.$reward->level_text : null,
                (int) $reward->points > 0 ? 'Poin: +'.$reward->points : null,
                $reward->description,
            ]))),
        ]);

        return $this->sendToTargets($reward->student, $message, 'achievement', (string) $reward->id);
    }

    public function notifyOverdue(DormitoryPermit $permit): bool
    {
        if (! $this->eventEnabled('overdue') || ! $permit->student) {
            return false;
        }

        $message = $this->template('overdue', [
            'santri' => $permit->student->name,
            'estimasi' => $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '-',
        ]);

        $message = $this->withRecorder($message, $this->staffName($permit->created_by));

        return $this->sendPermitToTargets($permit, $message, 'overdue', $permit->id);
    }

    public function notifyVisit(DormitoryVisitLog $visit, string $stage = 'approved'): bool
    {
        if (! $this->eventEnabled('visit') || ! $visit->student) {
            return false;
        }

        $rejected = $stage === 'rejected';
        $message = $this->template($rejected ? 'visit_rejected' : 'visit', [
            'santri' => $visit->student->name,
            'pengunjung' => trim((string) ($visit->visitor_name ?: '-')),
            'jadwal' => $visit->expected_arrival_datetime?->format('d/m/Y H:i') ?? '-',
            'catatan' => $visit->approval_note ?: '-',
        ]);

        $message = $this->withRecorder($message, $this->staffName($visit->created_by));

        return $this->sendToTargets($visit->student, $message, 'visit', (string) $visit->id, $visit->dormitory_id);
    }

    public function notifyReturnReminder(DormitoryPermit $permit): bool
    {
        if (! $this->eventEnabled('reminder') || ! $permit->student) {
            return false;
        }

        $message = $this->template('permit_reminder', [
            'santri' => $permit->student->name,
            'estimasi' => $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '-',
        ]);

        return $this->sendPermitToTargets($permit, $message, 'permit_reminder', (string) $permit->id);
    }

    public function notifySick(
        Student $student,
        ?string $note = null,
        string $source = 'uks',
        ?string $recordedBy = null,
        ?string $dormitoryId = null,
    ): bool {
        if (! $this->eventEnabled('student_sick')) {
            return false;
        }

        $message = $this->template('sick', [
            'santri' => $student->name,
            'catatan_sumber' => $source === 'uks' ? 'UKS (klinik sekolah)' : $source,
            'catatan' => $note ? '• Catatan: '.$note."\n" : '',
        ]);

        $message = $this->withRecorder($message, $this->staffName($recordedBy));

        return $this->sendToTargets($student, $message, 'student_sick', $student->id, $dormitoryId);
    }

    /**
     * Rapor/nilai final siap ditinjau (dipicu saat buku nilai final dikunci).
     */
    public function notifyRaporReady(TeacherAdminBook $book): bool
    {
        if (! $this->eventEnabled('rapor')) {
            return false;
        }

        $book->loadMissing(['subject:id,name', 'studyGroup:id,name']);

        $message = $this->template('rapor', [
            'mapel' => $book->subject?->name ?? '-',
            'rombel' => $book->studyGroup?->name ?? '-',
            'judul' => 'Nilai final & rapor siap',
            'waktu' => now()->format('d/m/Y H:i'),
        ]);

        return $this->sendCentralOnly($message, 'rapor_ready', (string) $book->id);
    }

    /**
     * Pemberitahuan libur/jadwal (Kaldik).
     */
    public function notifyHoliday(Kaldik $kaldik): bool
    {
        if (! $this->eventEnabled('holiday')) {
            return false;
        }

        $tanggal = ($kaldik->start_date?->format('d/m/Y') ?? '-')
            .($kaldik->end_date ? ' s.d. '.$kaldik->end_date->format('d/m/Y') : '');

        $message = $this->template('holiday', [
            'judul' => $kaldik->name ?? 'Libur',
            'tanggal' => $tanggal,
            'catatan_sumber' => Kaldik::TYPE_OPTIONS[$kaldik->type] ?? 'Libur',
        ]);

        return $this->sendCentralOnly($message, 'holiday', (string) $kaldik->id);
    }

    // ── Penerima & pengiriman ───────────────────────────────────────

    /**
     * Kirim pesan ke wali. Bila `$dormitoryId` diberikan dan santri mondok,
     * Kepala Asrama (serta wakil aktif) ikut menerima salinan.
     */
    private function sendToTargets(
        Student $student,
        string $message,
        string $event,
        string $refId,
        ?string $dormitoryId = null,
    ): bool {
        $targets = $this->resolveTargets($student);
        $seen = [];

        foreach ($targets as $target) {
            $digits = preg_replace('/\D+/', '', (string) $target['phone']);
            if ($digits !== '') {
                $seen[$digits] = true;
            }
        }

        foreach ($this->guardianPhones($student) as $phone) {
            $digits = preg_replace('/\D+/', '', (string) $phone);
            if ($digits === '' || isset($seen[$digits])) {
                continue;
            }

            $seen[$digits] = true;
            $targets[] = ['phone' => $phone, 'central' => false, 'head' => false];
        }

        if ($dormitoryId) {
            foreach ($this->dormitoryHeadPhones($dormitoryId) as $phone) {
                $digits = preg_replace('/\D+/', '', (string) $phone);
                if ($digits === '' || isset($seen[$digits])) {
                    continue;
                }

                $seen[$digits] = true;
                $targets[] = ['phone' => $phone, 'central' => false, 'head' => true];
            }
        }

        if ($targets === []) {
            return false;
        }

        $guardianName = $this->guardianName($student);
        $guardianPhone = $this->guardianPhone($student);
        $ok = false;

        foreach ($targets as $target) {
            $body = $message;

            if (! empty($target['head'])) {
                $body = 'Untuk Kepala Asrama — santri: '.$student->name."\n\n".$message;
            } elseif (! empty($target['central'])) {
                $body = 'Untuk wali: '.($guardianName ?: 'Wali '.$student->name)
                    .($guardianPhone ? " ({$guardianPhone})" : '')
                    ." — santri: {$student->name}\n\n".$message;
            }

            $ok = $this->send((string) $target['phone'], $this->withBrandFooter($body), $event, $refId) || $ok;
        }

        return $ok;
    }

    /**
     * Notifikasi izin asrama: wali (semua nomor mahrom aktif) + kepala asrama.
     * Mode central tetap dihormati, tetapi wali dan kepala asrama selalu
     * dimasukkan agar informasi izin tidak hanya berhenti di admin.
     */
    private function sendPermitToTargets(DormitoryPermit $permit, string $message, string $event, string $refId): bool
    {
        // Izin massal tidak mengirim pemberitahuan WhatsApp ke wali.
        if ($permit->isMassal()) {
            return false;
        }

        $student = $permit->student;

        if (! $student) {
            return false;
        }

        return $this->sendToTargets($student, $message, $event, $refId, $permit->dormitory_id);
    }

    /**
     * Semua nomor wali/mahrom aktif, ditambah nomor santri sebagai fallback.
     *
     * @return array<int, string>
     */
    private function guardianPhones(Student $student): array
    {
        $phones = DB::table('student_mahroms')
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->pluck('phone')
            ->filter()
            ->map(fn ($phone) => trim((string) $phone))
            ->filter()
            ->values()
            ->all();

        foreach ([$student->mobile_phone, $student->phone] as $fallback) {
            if (filled($fallback)) {
                $phones[] = trim((string) $fallback);
            }
        }

        return array_values(array_unique(array_filter($phones)));
    }

    /**
     * Nomor Kepala Asrama (dan wakil yang tercatat aktif) untuk izin terkait.
     *
     * @return array<int, string>
     */
    private function dormitoryHeadPhones(?string $dormitoryId): array
    {
        if (! $dormitoryId) {
            return [];
        }

        $phones = [];

        try {
            $dormitory = \App\Models\Dormitory::with('head')->find($dormitoryId);

            if ($dormitory) {
                foreach ([$dormitory->head?->no_hp, $dormitory->head?->phone, $dormitory->phone] as $phone) {
                    if (filled($phone)) {
                        $phones[] = trim((string) $phone);
                    }
                }
            }

            $assignments = \App\Models\DormitoryStaffAssignment::query()
                ->with('user')
                ->where('dormitory_id', $dormitoryId)
                ->where('status', 'active')
                ->whereIn('position', [\App\Support\DormitoryPosition::KEPALA, \App\Support\DormitoryPosition::WAKIL])
                ->get();

            foreach ($assignments as $assignment) {
                foreach ([$assignment->user?->no_hp, $assignment->user?->phone] as $phone) {
                    if (filled($phone)) {
                        $phones[] = trim((string) $phone);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mengambil nomor kepala asrama untuk notifikasi izin', [
                'dormitory_id' => $dormitoryId,
                'error' => $e->getMessage(),
            ]);
        }

        return array_values(array_unique(array_filter($phones)));
    }

    /**
     * Kirim ke nomor admin ALIM — hanya bila mode penerima menyertakan
     * admin (`central` / `both`). Pada mode `guardian` pesan ini tidak
     * dikirim, supaya nomor admin tidak menerima salinan semua notifikasi.
     */
    private function sendCentralOnly(string $message, string $event, string $refId): bool
    {
        if (! in_array($this->gateway->deliveryMode(), ['central', 'both'], true)) {
            return false;
        }

        $central = $this->gateway->centralNumber();

        if (! $central) {
            return false;
        }

        return $this->send($central, $this->withBrandFooter($message), $event, $refId);
    }

    /**
     * @return array<int, array{phone: string, central: bool}>
     */
    private function resolveTargets(Student $student): array
    {
        $mode = $this->gateway->deliveryMode();
        $central = $this->gateway->centralNumber();
        $guardian = $this->guardianPhone($student);

        $targets = [];

        if (in_array($mode, ['central', 'both'], true) && $central) {
            $targets[] = ['phone' => $central, 'central' => true];
        }

        if (in_array($mode, ['guardian', 'both'], true) && $guardian) {
            $targets[] = ['phone' => $guardian, 'central' => false];
        }

        // Fallback: mode central tanpa nomor admin → kirim ke nomor wali.
        if ($targets === [] && $guardian) {
            $targets[] = ['phone' => $guardian, 'central' => false];
        }

        return $targets;
    }

    /**
     * Template pesan: settings `wa_template_{key}` / `wa.template.{key}` menimpa config.
     *
     * @param  array<string, string>  $vars
     */
    private function template(string $key, array $vars): string
    {
        $template = null;

        if (function_exists('setting')) {
            foreach (['wa.template.'.$key, 'wa_template_'.$key] as $settingKey) {
                $value = setting($settingKey, null);

                if (is_string($value) && $value !== '') {
                    $template = $value;
                    break;
                }
            }
        }

        $template = $template ?: (string) config('whatsapp.templates.'.$key, '');

        foreach ($vars as $placeholder => $value) {
            $template = str_replace('{'.$placeholder.'}', (string) $value, $template);
        }

        return $template;
    }

    /**
     * Tambahkan footer branding ALIM bila dikonfigurasi.
     * Watermark provider tetap ditentukan paket Fonnte, bukan oleh footer ini.
     */
    private function withBrandFooter(string $message): string
    {
        return $this->gateway->withBrandFooter($message);
    }

    /**
     * Toggle jenis notifikasi: settings `wa_event_{event}` menimpa config.
     */
    private function eventEnabled(string $event): bool
    {
        // Nama event internal tidak selalu sama dengan kunci setting di UI
        // (mis. permit_picked_up disimpan sebagai wa_event_picked_up).
        $aliases = [
            'permit_picked_up' => 'picked_up',
            'permit_returned' => 'returned',
            'student_sick' => 'sick',
        ];

        if (function_exists('setting')) {
            $keys = ['wa_event_'.$event, 'wa.event.'.$event];
            if (isset($aliases[$event])) {
                $keys[] = 'wa_event_'.$aliases[$event];
                $keys[] = 'wa.event.'.$aliases[$event];
            }

            foreach ($keys as $key) {
                $value = setting($key, null);
                if ($value !== null && $value !== '') {
                    return (bool) ((int) $value);
                }
            }
        }

        return (bool) config('whatsapp.events.'.$event, true);
    }

    private function guardianPhone(Student $student): ?string
    {
        $phone = DB::table('student_mahroms')
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->value('phone');

        return $phone ?: ($student->mobile_phone ?: ($student->phone ?: null));
    }

    private function guardianName(Student $student): ?string
    {
        return DB::table('student_mahroms')
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->value('name');
    }

    /**
     * Tambahkan nama petugas pencatat pada pesan.
     */
    private function withRecorder(string $message, ?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '' || str_contains($message, 'Dicatat oleh: '.$name)) {
            return $message;
        }

        return rtrim($message)."\n\n• Dicatat oleh: ".$name;
    }

    private function staffName(?string $userId): ?string
    {
        if (! $userId) {
            return null;
        }

        try {
            return \App\Models\User::whereKey($userId)->value('name');
        } catch (\Throwable $e) {
            Log::warning('Gagal mengambil nama petugas pencatat', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function send(string $phone, string $message, string $event, string $refId): bool
    {
        try {
            return $this->gateway->send($phone, $message, [
                'event' => $event,
                'reference_id' => $refId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('GuardianWhatsAppNotifier gagal', [
                'event' => $event,
                'reference_id' => $refId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}

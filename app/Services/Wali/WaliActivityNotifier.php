<?php

namespace App\Services\Wali;

use App\Models\AdminPresensiHarian;
use App\Models\TahfidzSetoran;
use App\Services\NotificationUniversalService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi harian untuk wali santri (in-app + push ke aplikasi ALIM Wali):
 *  - setoran tahfidz baru dicatat guru,
 *  - santri tercatat tidak hadir penuh hari ini (alpa/sakit/izin/terlambat).
 *
 * Aplikasi membuka halaman Tahfidz / Kehadiran dari `module` + `reference_type`.
 * Gagal mengirim tidak boleh menggagalkan simpan guru — galat hanya dicatat.
 */
class WaliActivityNotifier
{
    /** Setoran/absen lama yang baru diinput (rekap mundur) tidak dikirim. */
    private const SETORAN_MAX_AGE_DAYS = 1;

    /** Status yang dikabarkan; "hadir" tidak dikirim agar wali tidak dibanjiri push. */
    private const ATTENDANCE_STATUS = [
        'alpa' => ['label' => 'Alpa', 'sentence' => 'tercatat tidak hadir tanpa keterangan (alpa)', 'type' => 'warning', 'priority' => 'high'],
        'sakit' => ['label' => 'Sakit', 'sentence' => 'tercatat sakit', 'type' => 'info', 'priority' => 'medium'],
        'izin' => ['label' => 'Izin', 'sentence' => 'tercatat izin', 'type' => 'info', 'priority' => 'medium'],
        'terlambat' => ['label' => 'Terlambat', 'sentence' => 'tercatat datang terlambat', 'type' => 'info', 'priority' => 'medium'],
    ];

    public function __construct(private readonly NotificationUniversalService $notifications) {}

    public function setoranRecorded(TahfidzSetoran $setoran): void
    {
        if (! $setoran->student_id || ! $this->isRecent($setoran->setoran_date, self::SETORAN_MAX_AGE_DAYS)) {
            return;
        }

        $name = $this->firstName($setoran->student?->name);
        $parts = array_filter([
            $this->setoranType($setoran->setoran_type),
            $this->setoranRange($setoran),
            $setoran->nilai_setoran !== null ? 'Nilai '.$this->number($setoran->nilai_setoran) : null,
            $setoran->status ? $setoran->status_label : null,
        ]);

        $this->send([$setoran->student_id], [
            'module' => 'tahfidz',
            'reference_type' => 'tahfidz_setoran',
            'reference_id' => $setoran->id,
            'type' => $setoran->status === 'ulang' ? 'warning' : 'success',
            'action' => 'setoran_recorded',
            'title' => "Setoran tahfidz {$name}",
            'message' => $parts ? implode(' · ', $parts) : 'Setoran hafalan baru telah dicatat.',
            'priority' => 'medium',
            'data' => ['setoran_date' => $setoran->setoran_date?->toDateString()],
        ]);
    }

    public function attendanceRecorded(AdminPresensiHarian $record): void
    {
        $status = self::ATTENDANCE_STATUS[(string) $record->status] ?? null;
        if (! $status || ! $record->student_id || $record->isAutoFilled()) {
            return;
        }
        // Hanya catatan hari ini: koreksi/rekap tanggal lampau tidak dikirim.
        if (! $record->attendance_date?->isToday()) {
            return;
        }

        $name = $this->firstName($record->student?->name);
        $this->send([$record->student_id], [
            'module' => 'attendance',
            'reference_type' => 'student_attendance',
            'reference_id' => $record->id,
            'type' => $status['type'],
            'action' => 'attendance_recorded',
            'title' => "Kehadiran {$name}: {$status['label']}",
            'message' => "{$name} {$status['sentence']} hari ini. Buka Kehadiran untuk melihat rinciannya.",
            'priority' => $status['priority'],
            'data' => [
                'attendance_date' => $record->attendance_date->toDateString(),
                'status' => (string) $record->status,
            ],
        ]);
    }

    /** @param  array<int, string>  $studentIds */
    private function send(array $studentIds, array $payload): void
    {
        try {
            $this->notifications->notifyGuardiansForStudents($studentIds, $payload);
        } catch (\Throwable $e) {
            Log::warning('Notifikasi wali gagal dikirim', [
                'action' => $payload['action'] ?? null,
                'reference_id' => $payload['reference_id'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function isRecent(?CarbonInterface $date, int $maxAgeDays): bool
    {
        return $date !== null
            && $date->copy()->startOfDay()->gte(now()->startOfDay()->subDays($maxAgeDays))
            && $date->copy()->startOfDay()->lte(now()->startOfDay());
    }

    private function firstName(?string $name): string
    {
        $first = strtok(trim((string) $name), ' ');

        return $first !== false && $first !== '' ? $first : 'Ananda';
    }

    private function setoranType(?string $type): ?string
    {
        return match ($type) {
            'ziyadah' => 'Ziyadah',
            'murajaah' => "Muraja'ah",
            'tikror' => 'Tikrar',
            'robet' => 'Robet',
            default => null,
        };
    }

    private function setoranRange(TahfidzSetoran $setoran): ?string
    {
        $juz = $setoran->juz ? 'Juz '.$setoran->juz : null;
        $start = $setoran->halaman_start !== null ? $this->number($setoran->halaman_start) : null;
        $end = $setoran->halaman_end !== null ? $this->number($setoran->halaman_end) : null;
        $pages = match (true) {
            $start !== null && $end !== null && $start !== $end => "hlm {$start}–{$end}",
            $start !== null => "hlm {$start}",
            default => null,
        };
        $range = trim(implode(' ', array_filter([$juz, $pages])));

        if ($range !== '') {
            return $range;
        }

        $materi = trim((string) $setoran->materi_hafalan);

        return $materi !== '' ? $materi : null;
    }

    private function number(mixed $value): string
    {
        $number = (float) $value;

        return fmod($number, 1.0) === 0.0 ? (string) (int) $number : rtrim(rtrim(number_format($number, 1, ',', ''), '0'), ',');
    }
}

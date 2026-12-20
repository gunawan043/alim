<?php

namespace App\Services\Wali;

use App\Models\AdminPresensiHarian;
use App\Models\StudentAttendance;
use Illuminate\Support\Collection;

/**
 * Kehadiran harian santri untuk aplikasi wali.
 *
 * Sumber utama = presensi harian wali kelas (`admin_presensi_harian`).
 * Tabel lama `student_attendances` (diisi otomatis dari UKS/izin asrama)
 * hanya mengisi tanggal yang belum dicatat wali kelas.
 * Status dinormalkan ke hadir/izin/sakit/alpa; "terlambat" = hadir dengan
 * label "Terlambat".
 */
class WaliAttendanceReader
{
    private const LABELS = [
        'hadir' => 'Hadir',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'alpa' => 'Alpa',
    ];

    /**
     * @return Collection<int, array{id: string, date: string, status: string, status_label: string, arrival_time: ?string, leave_time: ?string, notes: ?string}>
     */
    public function between(string $studentId, string $start, string $end): Collection
    {
        $daily = AdminPresensiHarian::query()
            ->where('student_id', $studentId)
            ->whereBetween('attendance_date', [$start, $end])
            ->orderByDesc('updated_at')
            ->get()
            ->unique(fn (AdminPresensiHarian $r) => $r->attendance_date?->toDateString())
            ->map(fn (AdminPresensiHarian $r) => $this->row(
                (string) $r->id,
                $r->attendance_date?->toDateString(),
                (string) $r->status,
                null,
                null,
                $r->notes,
            ))
            ->filter(fn (array $row) => $row['date'] !== '');

        $covered = $daily->pluck('date')->flip();

        $legacy = StudentAttendance::query()
            ->where('student_id', $studentId)
            ->whereBetween('attendance_date', [$start, $end])
            ->get()
            ->map(fn (StudentAttendance $a) => $this->row(
                (string) $a->id,
                $a->attendance_date?->format('Y-m-d'),
                (string) $a->status,
                $a->arrival_time,
                $a->leave_time,
                $a->notes,
            ))
            ->filter(fn (array $row) => $row['date'] !== '' && ! $covered->has($row['date']));

        return $daily->concat($legacy)->sortByDesc('date')->values();
    }

    /** @return array{hadir: int, izin: int, sakit: int, alpa: int} */
    public function counts(string $studentId, string $start, string $end): array
    {
        $counts = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0];
        foreach ($this->between($studentId, $start, $end) as $row) {
            if (array_key_exists($row['status'], $counts)) {
                $counts[$row['status']]++;
            }
        }

        return $counts;
    }

    private function row(string $id, ?string $date, string $status, ?string $arrival, ?string $leave, ?string $notes): array
    {
        $isLate = $status === 'terlambat';
        $normalized = match ($status) {
            'terlambat' => 'hadir',
            'alpha' => 'alpa',
            default => $status,
        };

        return [
            'id' => $id,
            'date' => (string) $date,
            'status' => $normalized,
            'status_label' => $isLate ? 'Terlambat' : (self::LABELS[$normalized] ?? ucfirst($normalized)),
            'arrival_time' => $arrival,
            'leave_time' => $leave,
            'notes' => $notes,
        ];
    }
}

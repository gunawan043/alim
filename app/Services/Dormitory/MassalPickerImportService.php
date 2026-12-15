<?php

namespace App\Services\Dormitory;

use App\Models\AcademicYear;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\StudentMahrom;
use App\Support\TransaksiKunci;
use Illuminate\Support\Str;

/**
 * Impor data penjemput untuk izin kepulangan masal.
 *
 * Alur dua tahap:
 *   1. plan()   — cocokkan baris berkas ke santri & izin massal aktif, tanpa menulis.
 *   2. commit() — simpan penjemput ke izin massal (dan daftar mahrom) sekaligus.
 */
class MassalPickerImportService
{
    private const RELATION_MAP = [
        'ayah' => 'ayah', 'bapak' => 'ayah', 'abi' => 'ayah', 'ayah kandung' => 'ayah',
        'ibu' => 'ibu', 'ummi' => 'ibu', 'ibu kandung' => 'ibu',
        'kakak' => 'kakak', 'kakak laki-laki' => 'kakak', 'kakak perempuan' => 'kakak',
        'adik' => 'adik',
        'paman' => 'paman', 'om' => 'paman', 'om ' => 'paman', 'pakde' => 'paman',
        'bibi' => 'bibi', 'tante' => 'bibi', 'tanta' => 'bibi', 'bude' => 'bibi',
        'kakek' => 'kakek', 'nenek' => 'nenek',
        'suami' => 'suami', 'istri' => 'istri',
        'sepupu' => 'sepupu', 'wali' => 'wali', 'anak' => 'anak',
        'kakek/nenek' => 'kakek', 'mertua' => 'lainnya', 'ipar' => 'lainnya',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $rows  baris asosiatif: nama_santri, kelas_kamar, nama_penjemput, no_hp, hubungan
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function plan(array $rows, string $dormitoryId, ?string $academicYearId): array
    {
        $academicYearId ??= AcademicYear::where('is_active', true)->value('id');

        $residents = DormitoryResident::with(['student', 'room'])
            ->where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->get();

        $activeMassal = DormitoryPermit::where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('status', ['pending', 'approved', 'overdue', 'picked_up'])
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (DormitoryPermit $p) => $p->isMassal() && is_null($p->pickup_scanned_at))
            ->groupBy('student_id')
            ->map(fn ($g) => $g->first());

        $plan = [];
        $stats = ['total' => 0, 'ok' => 0, 'error' => 0];

        foreach ($rows as $index => $row) {
            $line = ((int) ($row['_row'] ?? ($index + 2)));
            $namaSantri = trim((string) ($row['nama_santri'] ?? ''));
            $kelasKamar = trim((string) ($row['kelas_kamar'] ?? $row['kelas'] ?? ''));
            $namaPenjemput = trim((string) ($row['nama_penjemput'] ?? $row['nama_wali'] ?? ''));
            $noHp = trim((string) ($row['no_hp'] ?? $row['telp'] ?? ''));
            $hubunganRaw = trim((string) ($row['hubungan'] ?? $row['hubungan_kerabat'] ?? ''));

            if ($namaSantri === '') {
                continue;
            }

            $stats['total']++;
            $entry = [
                'row' => $line,
                'nama_santri' => $namaSantri,
                'kelas_kamar' => $kelasKamar,
                'nama_penjemput' => $namaPenjemput,
                'no_hp' => $noHp,
                'hubungan' => $hubunganRaw,
                'hubungan_key' => $this->normalizeRelation($hubunganRaw),
                'student_id' => null,
                'permit_id' => null,
                'kelas' => null,
                'kamar' => null,
                'status' => 'error',
                'message' => '',
            ];

            if ($namaPenjemput === '') {
                $entry['message'] = 'Nama penjemput kosong.';
                $plan[] = $entry;
                $stats['error']++;

                continue;
            }

            $matches = $this->matchResidents($residents, $namaSantri, $kelasKamar);

            if ($matches->count() === 0) {
                $entry['message'] = 'Santri tidak ditemukan di asrama ini.';
                $plan[] = $entry;
                $stats['error']++;

                continue;
            }

            if ($matches->count() > 1) {
                $entry['message'] = 'Santri ditemukan lebih dari satu ('.$matches->pluck('student.name')->filter()->implode(', ').'); lengkapi kolom kelas/kamar.';
                $plan[] = $entry;
                $stats['error']++;

                continue;
            }

            /** @var DormitoryResident $resident */
            $resident = $matches->first();
            $permit = $activeMassal->get($resident->student_id);

            $entry['student_id'] = $resident->student_id;
            $entry['kelas'] = $resident->student?->class_name;
            $entry['kamar'] = $resident->room?->name;

            if (! $permit) {
                $entry['message'] = 'Tidak ada izin massal aktif untuk santri ini.';
                $plan[] = $entry;
                $stats['error']++;

                continue;
            }

            $entry['permit_id'] = $permit->id;
            $entry['status'] = 'ok';
            $entry['message'] = 'Siap disimpan'.($permit->companion_name ? ' (mengganti: '.$permit->companion_name.')' : '');
            $plan[] = $entry;
            $stats['ok']++;
        }

        return ['rows' => $plan, 'summary' => $stats];
    }

    /**
     * Simpan hasil rencana ke izin massal terkait.
     *
     * @param  array<int, array<string, mixed>>  $planRows
     * @return array{saved: int, skipped: int, failed: array<int, string>}
     */
    public function commit(array $planRows, string $dormitoryId): array
    {
        $saved = 0;
        $failed = [];

        foreach ($planRows as $row) {
            if (($row['status'] ?? '') !== 'ok' || empty($row['permit_id'])) {
                continue;
            }

            try {
                TransaksiKunci::jalankan(function () use ($row, $dormitoryId) {
                    $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->find($row['permit_id']);
                    if (! $permit || ! $permit->isMassal() || $permit->pickup_scanned_at) {
                        return;
                    }

                    $relation = $row['hubungan_key'] ?: 'wali';
                    $permit->forceFill([
                        'companion_name' => $row['nama_penjemput'],
                        'companion_relation' => $row['hubungan'] !== '' ? $row['hubungan'] : $relation,
                        'companion_phone' => $row['no_hp'] !== '' ? $row['no_hp'] : null,
                        'companion_is_mahrom' => true,
                        'pickup_authorization_status' => 'approved',
                        'pickup_authorization_note' => 'Penjemput diimpor: '.$row['nama_penjemput'].'.',
                        'pickup_details' => array_merge($permit->pickup_details ?? [], [
                            'massal' => true,
                            'massal_picker_source' => 'import',
                        ]),
                    ])->save();

                    // Daftarkan ke mahrom santri bila belum ada (agar penjemput
                    // tercatat sebagai mahrom di data induk).
                    $existing = StudentMahrom::where('student_id', $permit->student_id)
                        ->where('is_active', true)
                        ->get()
                        ->first(function (StudentMahrom $m) use ($row) {
                            return mb_strtolower(trim($m->name)) === mb_strtolower(trim($row['nama_penjemput']));
                        });

                    if (! $existing) {
                        $hasPrimary = StudentMahrom::where('student_id', $permit->student_id)
                            ->where('is_active', true)
                            ->where('is_primary', true)
                            ->exists();

                        StudentMahrom::create([
                            'id' => (string) Str::uuid(),
                            'student_id' => $permit->student_id,
                            'name' => $row['nama_penjemput'],
                            'relationship' => $relation,
                            'phone' => $row['no_hp'] !== '' ? $row['no_hp'] : null,
                            'is_active' => true,
                            'is_primary' => ! $hasPrimary,
                        ]);
                    }

                    DormitoryAudit::log('DORMITORY_PERMIT_PICKER_IMPORTED', 'dormitory_permits', $permit->id, [
                        'picker_name' => $row['nama_penjemput'],
                    ]);
                });

                $saved++;
            } catch (\Throwable $e) {
                $failed[] = $row['nama_santri'].' ('.$e->getMessage().')';
            }
        }

        return ['saved' => $saved, 'skipped' => count(array_filter($planRows, fn ($r) => ($r['status'] ?? '') !== 'ok')), 'failed' => $failed];
    }

    /**
     * Cocokkan santri berdasarkan nama (dan kelas/kamar bila diisi).
     *
     * @throws \Illuminate\Support\Collection<int, DormitoryResident>
     */
    private function matchResidents($residents, string $namaSantri, string $kelasKamar)
    {
        $needle = $this->normalizeName($namaSantri);

        $matches = $residents->filter(function (DormitoryResident $r) use ($needle) {
            $name = $this->normalizeName((string) ($r->student?->name ?? ''));

            return $name !== '' && ($name === $needle || str_contains($name, $needle) || str_contains($needle, $name));
        });

        if ($matches->count() > 1 && $kelasKamar !== '') {
            $filtered = $matches->filter(fn (DormitoryResident $r) => $this->matchesClassOrRoom($r, $kelasKamar));
            if ($filtered->count() >= 1) {
                $matches = $filtered;
            }
        }

        return $matches;
    }

    private function matchesClassOrRoom(DormitoryResident $resident, string $kelasKamar): bool
    {
        $target = $this->normalizeName($kelasKamar);
        $className = $this->normalizeName((string) ($resident->student?->class_name ?? ''));
        $roomName = $this->normalizeName((string) ($resident->room?->name ?? ''));

        return ($className !== '' && ($className === $target || str_contains($className, $target) || str_contains($target, $className)))
            || ($roomName !== '' && ($roomName === $target || str_contains($roomName, $target) || str_contains($target, $roomName)));
    }

    private function normalizeName(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/\s+/u', ' ', $value);

        return (string) $value;
    }

    private function normalizeRelation(string $relation): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $relation) ?? ''));

        return self::RELATION_MAP[$key] ?? '';
    }

    /**
     * Normalisasi nama kolom heading dari berkas.
     */
    public static function normalizeHeading(string $heading): string
    {
        $key = mb_strtolower(trim($heading));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';

        return match (trim($key, '_')) {
            'nama_santri', 'santri', 'nama', 'nama_siswa' => 'nama_santri',
            'kelas_kamar', 'kelas_/_kamar', 'kelas_or_kamar' => 'kelas_kamar',
            'nama_wali', 'nama_wali_/_penjemput', 'nama_wali_penjemput', 'nama_penjemput', 'penjemput', 'wali' => 'nama_penjemput',
            'no_hp', 'no_hp_', 'nohp', 'phone', 'telepon', 'telp', 'no_telepon' => 'no_hp',
            'hubungan', 'hubungan_kerabat', 'kerabat', 'hubungan_keluarga' => 'hubungan',
            default => trim($key, '_'),
        };
    }
}

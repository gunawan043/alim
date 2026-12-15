<?php

namespace App\Services\Dormitory;

use App\Models\AcademicYear;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\StudentMahrom;
use App\Support\TransaksiKunci;
use Illuminate\Support\Facades\Log;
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
    public function plan(array $rows, string $dormitoryId, ?string $academicYearId, array $resolved = []): array
    {
        $academicYearId ??= AcademicYear::where('is_active', true)->value('id');

        $residents = DormitoryResident::with(['student.currentClassHistory.studyGroup.gradeLevel', 'room'])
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

        // Izin lain yang belum selesai (berobat, pulang, musibah, ...): santri
        // yang belum punya izin massal tetapi masih memegang izin aktif tidak
        // bisa dibuatkan izin massal baru — dilaporkan siap dicocokkan.
        $activeOther = DormitoryPermit::where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('status', ['pending', 'approved', 'overdue', 'picked_up', 'late_return'])
            ->orderByDesc('departure_datetime')
            ->get()
            ->groupBy('student_id');

        $plan = [];
        $stats = ['total' => 0, 'ok' => 0, 'new' => 0, 'uncertain' => 0, 'error' => 0, 'rejected' => 0];
        $usedStudentIds = [];

        foreach ($rows as $index => $row) {
            $line = ((int) ($row['_row'] ?? ($index + 2)));
            $resolvedRow = $resolved[$line] ?? $resolved[(string) $line] ?? null;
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
                'candidates' => [],
                'status' => 'error',
                'message' => '',
            ];

            if ($namaPenjemput === '') {
                $entry['message'] = 'Nama penjemput kosong.';
                $plan[] = $entry;
                $stats['error']++;

                continue;
            }

            // Baris yang sudah dikonfirmasi/ditolak petugas di pratinjau.
            if (is_array($resolvedRow) && ($resolvedRow['_resolve'] ?? '') !== '') {
                $decision = (string) $resolvedRow['_resolve'];
                $pickedId = $resolvedRow['student_id'] ?? null;

                if ($decision === 'reject') {
                    $entry['status'] = 'rejected';
                    $entry['message'] = 'Ditolak petugas.';
                    $plan[] = $entry;
                    $stats['rejected']++;
                    $stats['total'] = max(0, $stats['total'] - 1);

                    continue;
                }

                if (in_array($decision, ['ok', 'confirmed'], true) && $pickedId && $residents->contains('student_id', $pickedId)) {
                    $resident = $residents->firstWhere('student_id', $pickedId);
                    $permit = $activeMassal->get($resident->student_id);

                    $entry['student_id'] = $resident->student_id;
                    $entry['kelas'] = $resident->student?->class_name;
                    $entry['kamar'] = $resident->room?->name;
                    $entry['candidates'] = [[
                        'student_id' => $resident->student_id,
                        'name' => $resident->student?->name ?? '—',
                        'kelas' => $resident->student?->class_name,
                        'kamar' => $resident->room?->name,
                        'confidence' => 'dikonfirmasi',
                        'has_massal' => $permit !== null,
                    ]];

                    $permit = $permit ?? ($activeOther->get($resident->student_id) ?? collect())
                        ->sortBy(fn (DormitoryPermit $p) => $p->isMassal() ? 1 : 0)
                        ->first();

                    if (isset($usedStudentIds[$resident->student_id])) {
                        $entry['status'] = 'error';
                        $entry['message'] = 'Santri ini sudah dicocokkan pada baris lain (baris '.$usedStudentIds[$resident->student_id].').';
                        $plan[] = $entry;
                        $stats['error']++;

                        continue;
                    }
                    $usedStudentIds[$resident->student_id] = $line;

                    if (! $permit) {
                        $entry['status'] = 'error';
                        $entry['message'] = 'Tidak ada izin aktif untuk santri ini.';
                        $plan[] = $entry;
                        $stats['error']++;

                        continue;
                    }

                    $entry['permit_id'] = $permit->id;
                    $entry['status'] = 'ok';
                    $entry['message'] = 'Dikonfirmasi petugas: '.($resident->student?->name ?? '—').($permit->companion_name ? ' (akan mengganti penjemput: '.$permit->companion_name.')' : '');
                    $plan[] = $entry;
                    $stats['ok']++;

                    continue;
                }
            }

            // Pencocokan HANYA berdasarkan nama. Cocok persis (tunggal / satu
            // izin massal aktif) → langsung siap disimpan tanpa konfirmasi dan
            // tanpa alternatif nama lain. Tidak ada kemiripan/saran kandidat.
            $suggestion = $this->matchExactByName($residents, $namaSantri, $activeMassal);

            if ($suggestion['resident'] !== null) {
                $resident = $suggestion['resident'];
                $permit = $activeMassal->get($resident->student_id);

                $entry['student_id'] = $resident->student_id;
                $entry['kelas'] = $resident->student?->class_name;
                $entry['kamar'] = $resident->room?->name;
                $entry['candidates'] = [[
                    'student_id' => $resident->student_id,
                    'name' => $resident->student?->name ?? '—',
                    'kelas' => $resident->student?->class_name,
                    'kamar' => $resident->room?->name,
                    'confidence' => 'persis',
                    'has_massal' => $permit !== null,
                ]];

                if (isset($usedStudentIds[$resident->student_id])) {
                    $entry['status'] = 'error';
                    $entry['message'] = 'Santri ini sudah dicocokkan pada baris lain (baris '.$usedStudentIds[$resident->student_id].').';
                    $plan[] = $entry;
                    $stats['error']++;

                    continue;
                }
                $usedStudentIds[$resident->student_id] = $line;

                if (! $permit) {
                    // Santri masih punya izin lain yang belum selesai → izin
                    // massal baru tidak bisa dibuat. Penjemput disimpan ke izin
                    // aktif itu agar tetap tercatat tanpa memblokir impor.
                    // Utamakan izin non-massal; izin massal yang sudah discan
                    // keluar pun boleh dipakai agar penjemput tetap tersimpan.
                    $other = ($activeOther->get($resident->student_id) ?? collect())
                        ->sortBy(fn (DormitoryPermit $p) => $p->isMassal() ? 1 : 0)
                        ->first();
                    if ($other) {
                        $entry['status'] = 'ok';
                        $entry['permit_id'] = $other->id;
                        $entry['message'] = 'Nama persis: '.($resident->student?->name ?? '—')
                            .' — masih punya izin '.($other->permit_type_text ?? $other->permit_type).' belum selesai'
                            .($other->companion_name ? ' (akan mengganti penjemput: '.$other->companion_name.')' : ' (siap diisikan penjemput)')
                            .'.';
                        $plan[] = $entry;
                        $stats['ok']++;

                        continue;
                    }

                    // Nama cocok persis tetapi belum punya izin massal aktif:
                    // akan diajukan sebagai izin massal BARU dengan pengaturan
                    // tanggal keluar & kembali saat disimpan.
                    $entry['status'] = 'new';
                    $entry['message'] = 'Nama persis: '.($resident->student?->name ?? '—').' — belum punya izin massal, akan dibuatkan izin baru.';
                    $plan[] = $entry;
                    $stats['new']++;

                    continue;
                }

                $entry['permit_id'] = $permit->id;
                $entry['status'] = 'ok';
                $entry['message'] = 'Nama persis: '.($resident->student?->name ?? '—').($permit->companion_name ? ' (akan mengganti penjemput: '.$permit->companion_name.')' : '');
                $plan[] = $entry;
                $stats['ok']++;

                continue;
            }

            $entry['status'] = 'error';
            $entry['message'] = $suggestion['reason'] ?? 'Nama santri tidak ditemukan persis di asrama ini.';
            $entry['candidates'] = [];
            $plan[] = $entry;
            $stats['error']++;
        }

        return ['rows' => $plan, 'summary' => $stats];
    }

    /**
     * Cocokkan nama santri PERSIS (tanpa kemiripan). Nama sama persis pada
     * lebih dari satu santri → tidak dipilih otomatis, dilaporkan gagal agar
     * petugas memperbaiki nama di berkas.
     *
     * @return array{resident:?DormitoryResident, reason:?string}
     */
    private function matchExactByName($residents, string $namaSantri, $activeMassal): array
    {
        $needle = $this->normalizeName($namaSantri);

        $exact = $residents->filter(
            fn (DormitoryResident $r) => $this->normalizeName((string) ($r->student?->name ?? '')) === $needle
        )->values();

        if ($exact->isEmpty()) {
            return ['resident' => null, 'reason' => 'Nama santri tidak ditemukan persis di asrama ini.'];
        }

        if ($exact->count() === 1) {
            return ['resident' => $exact->first(), 'reason' => null];
        }

        // Nama sama persis di banyak santri: hanya diterima bila tepat satu
        // di antaranya memiliki izin massal aktif.
        $withPermit = $exact->filter(fn (DormitoryResident $r) => $activeMassal->has($r->student_id));
        if ($withPermit->count() === 1) {
            return ['resident' => $withPermit->first(), 'reason' => null];
        }

        return [
            'resident' => null,
            'reason' => 'Nama santri ini muncul pada '.$exact->count().' data santri di asrama ini. Perbaiki nama di berkas agar unik.',
        ];
    }

    /**
     * Simpan hasil rencana ke izin massal terkait.
     *
     * Mengembalikan daftar `permit_ids` yang benar-benar diperbarui supaya
     * impor terakhir bisa dibatalkan (dikembalikan ke nilai semula).
     *
     * @param  array<int, array<string, mixed>>  $planRows
     * @return array{saved: int, created: int, skipped: int, failed: array<int, string>, locked: int, permit_ids: array<int, string>, row_results: array<int, array{permit_id: string, created: bool}>}
     */
    public function commit(array $planRows, string $dormitoryId, ?callable $createPermit = null): array
    {
        $saved = 0;
        $created = 0;
        $failed = [];
        $updatedIds = [];
        $locked = 0;
        $rowResults = [];

        // Seluruh baris diproses dalam satu transaksi kunci tunggal agar lock
        // SQLite diakuisisi sekali di awal (BEGIN IMMEDIATE) dan tidak
        // bolak-balik menunggu lock di tengah impor. Transaksi per-baris di
        // bawah menjadi savepoint; bila satu baris gagal, hanya baris itu
        // yang di-rollback.
        TransaksiKunci::jalankan(function () use ($planRows, $dormitoryId, $createPermit, &$saved, &$created, &$failed, &$updatedIds, &$locked, &$rowResults) {
            foreach ($planRows as $row) {
                $status = $row['status'] ?? '';
                if (! in_array($status, ['ok', 'confirmed', 'new'], true)) {
                    continue;
                }
                if ($status !== 'new' && empty($row['permit_id'])) {
                    continue;
                }
                if ($status === 'new' && (empty($row['student_id']) || $createPermit === null)) {
                    continue;
                }

                try {

                    $didUpdate = false;
                    $newPermitId = $row['permit_id'] ?? null;
                    TransaksiKunci::jalankan(function () use ($row, $dormitoryId, $status, $createPermit, &$didUpdate, &$newPermitId) {
                        $permit = null;
                        if ($status === 'new') {
                            // Belum punya izin massal → buat izin baru dengan
                            // pengaturan tanggal keluar/kembali dari form impor.
                            try {
                                $permit = $createPermit($row['student_id']);
                            } catch (\Throwable $e) {
                                throw new \RuntimeException($e->getMessage(), 0, $e);
                            }
                            if (! $permit instanceof DormitoryPermit) {
                                return;
                            }
                            $newPermitId = $permit->id;
                        } else {
                            $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->find($row['permit_id']);
                        }
                        if (! $permit || ($permit->isMassal() && $permit->pickup_scanned_at)) {
                            return;
                        }

                        $relation = $row['hubungan_key'] ?: 'wali';

                        // Simpan nilai semula agar impor bisa dibatalkan sepenuhnya.
                        $backup = [
                            'companion_name' => $permit->companion_name,
                            'companion_relation' => $permit->companion_relation,
                            'companion_phone' => $permit->companion_phone,
                            'companion_is_mahrom' => (bool) $permit->companion_is_mahrom,
                            'pickup_authorization_status' => $permit->pickup_authorization_status,
                            'pickup_authorization_note' => $permit->pickup_authorization_note,
                            'pickup_authorized_by' => $permit->pickup_authorized_by,
                            'pickup_authorized_at' => $permit->pickup_authorized_at?->toDateTimeString(),
                        ];

                        // Daftarkan ke mahrom santri bila belum ada (agar penjemput
                        // tercatat sebagai mahrom di data induk).
                        $existing = StudentMahrom::where('student_id', $permit->student_id)
                            ->where('is_active', true)
                            ->get()
                            ->first(function (StudentMahrom $m) use ($row) {
                                return mb_strtolower(trim($m->name)) === mb_strtolower(trim($row['nama_penjemput']));
                            });

                        $createdMahromId = null;
                        if (! $existing) {
                            $hasPrimary = StudentMahrom::where('student_id', $permit->student_id)
                                ->where('is_active', true)
                                ->where('is_primary', true)
                                ->exists();

                            $created = StudentMahrom::create([
                                'id' => (string) Str::uuid(),
                                'student_id' => $permit->student_id,
                                'name' => $row['nama_penjemput'],
                                'relationship' => $relation,
                                'phone' => $row['no_hp'] !== '' ? $row['no_hp'] : null,
                                'is_active' => true,
                                'is_primary' => ! $hasPrimary,
                            ]);
                            $createdMahromId = $created->id;
                        }

                        // Izin lain (non-massal) yang dipakai: jangan menandai
                        // massal agar alur izin itu (notifikasi, dll.) tetap.
                        $wasMassal = $permit->isMassal();
                        $permit->forceFill([
                            'companion_name' => $row['nama_penjemput'],
                            'companion_relation' => $row['hubungan'] !== '' ? $row['hubungan'] : $relation,
                            'companion_phone' => $row['no_hp'] !== '' ? $row['no_hp'] : null,
                            'companion_is_mahrom' => true,
                            'pickup_authorization_status' => 'approved',
                            'pickup_authorization_note' => 'Penjemput diimpor: '.$row['nama_penjemput'].'.',
                            'pickup_details' => array_merge($permit->pickup_details ?? [], [
                                'massal' => $wasMassal,
                                'massal_picker_source' => 'import',
                                'picker_import_name' => $row['nama_penjemput'],
                                'picker_import_backup' => $backup,
                                'picker_import_backup_mahrom_id' => $createdMahromId,
                            ]),
                        ])->save();

                        DormitoryAudit::log('DORMITORY_PERMIT_PICKER_IMPORTED', 'dormitory_permits', $permit->id, [
                            'picker_name' => $row['nama_penjemput'],
                        ]);

                        $didUpdate = true;
                    });

                    if ($didUpdate && $newPermitId) {
                        $updatedIds[] = (string) $newPermitId;
                        if ($status === 'new') {
                            $created++;
                        }
                        $rowResults[(int) ($row['row'] ?? 0)] = [
                            'permit_id' => (string) $newPermitId,
                            'created' => $status === 'new',
                        ];
                    }
                    $saved++;
                } catch (\Throwable $e) {
                    Log::error('Import penjemput: baris gagal diproses', [
                        'dormitory_id' => $dormitoryId,
                        'row' => $row['row'] ?? null,
                        'nama_santri' => $row['nama_santri'] ?? null,
                        'message' => $e->getMessage(),
                    ]);
                    if (TransaksiKunci::terkunci($e)) {
                        $locked++;
                        $failed[] = $row['nama_santri'].' (data sedang dipakai pengguna lain — coba simpan lagi)';
                    } else {
                        $failed[] = $row['nama_santri'].' ('.$this->failureReason($e).')';
                    }
                }
            }
        });

        return [
            'saved' => $saved,
            'created' => $created,
            'skipped' => count(array_filter($planRows, fn ($r) => ! in_array($r['status'] ?? '', ['ok', 'new', 'saved'], true))),
            'failed' => $failed,
            'locked' => $locked,
            'permit_ids' => $updatedIds,
            'row_results' => $rowResults,
        ];
    }

    /**
     * Tindak lanjut baris yang dilewati saat impor: cocokkan manual ke satu
     * santri yang dipilih petugas → penjemput baris itu disimpan ke izin
     * massal aktif santri tersebut (dan daftar mahrom).
     *
     * @param  array<string, mixed>  $row
     * @return array{ok: bool, permit_id: ?string, name: ?string, message: string}
     */
    public function applyFollowUp(array $row, string $studentId, string $dormitoryId, ?string $academicYearId): array
    {
        $academicYearId ??= AcademicYear::where('is_active', true)->value('id');

        $resident = DormitoryResident::with('student')
            ->where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->where('student_id', $studentId)
            ->first();

        if (! $resident || ! $resident->student) {
            return ['ok' => false, 'permit_id' => null, 'name' => null, 'message' => 'Santri tidak ditemukan sebagai penghuni aktif asrama ini.'];
        }

        $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $academicYearId)
            ->where('student_id', $studentId)
            ->whereIn('status', ['pending', 'approved', 'overdue', 'picked_up', 'late_return'])
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (DormitoryPermit $p) => ! $p->isMassal() || is_null($p->pickup_scanned_at))
            ->first();

        if (! $permit) {
            return ['ok' => false, 'permit_id' => null, 'name' => $resident->student->name ?? null, 'message' => 'Santri ini tidak memiliki izin aktif.'];
        }

        $namaPenjemput = trim((string) ($row['nama_penjemput'] ?? ''));
        if ($namaPenjemput === '') {
            return ['ok' => false, 'permit_id' => null, 'name' => $resident->student->name ?? null, 'message' => 'Nama penjemput pada baris ini kosong.'];
        }

        $relation = ($row['hubungan_key'] ?? '') ?: 'wali';

        $result = TransaksiKunci::jalankan(function () use ($permit, $resident, $row, $namaPenjemput, $relation) {
            $backup = [
                'companion_name' => $permit->companion_name,
                'companion_relation' => $permit->companion_relation,
                'companion_phone' => $permit->companion_phone,
                'companion_is_mahrom' => (bool) $permit->companion_is_mahrom,
                'pickup_authorization_status' => $permit->pickup_authorization_status,
                'pickup_authorization_note' => $permit->pickup_authorization_note,
                'pickup_authorized_by' => $permit->pickup_authorized_by,
                'pickup_authorized_at' => $permit->pickup_authorized_at?->toDateTimeString(),
            ];

            $existing = StudentMahrom::where('student_id', $resident->student_id)
                ->where('is_active', true)
                ->get()
                ->first(fn (StudentMahrom $m) => mb_strtolower(trim($m->name)) === mb_strtolower(trim($namaPenjemput)));

            $createdMahromId = null;
            if (! $existing) {
                $hasPrimary = StudentMahrom::where('student_id', $resident->student_id)
                    ->where('is_active', true)
                    ->where('is_primary', true)
                    ->exists();

                $created = StudentMahrom::create([
                    'id' => (string) Str::uuid(),
                    'student_id' => $resident->student_id,
                    'name' => $namaPenjemput,
                    'relationship' => $relation,
                    'phone' => ($row['no_hp'] ?? '') !== '' ? $row['no_hp'] : null,
                    'is_active' => true,
                    'is_primary' => ! $hasPrimary,
                ]);
                $createdMahromId = $created->id;
            }

            $permit->forceFill([
                'companion_name' => $namaPenjemput,
                'companion_relation' => ($row['hubungan'] ?? '') !== '' ? $row['hubungan'] : $relation,
                'companion_phone' => ($row['no_hp'] ?? '') !== '' ? $row['no_hp'] : null,
                'companion_is_mahrom' => true,
                'pickup_authorization_status' => 'approved',
                'pickup_authorization_note' => 'Penjemput diimpor (tindak lanjut baris dilewati): '.$namaPenjemput.'.',
                'pickup_authorized_at' => $permit->pickup_authorized_at ?? now(),
                'pickup_details' => array_merge($permit->pickup_details ?? [], [
                    'massal' => $permit->isMassal() ? true : false,
                    'massal_picker_source' => 'import',
                    'picker_import_name' => $namaPenjemput,
                    'picker_import_backup' => $backup,
                    'picker_import_backup_mahrom_id' => $createdMahromId,
                    'picker_import_follow_up_row' => $row['row'] ?? null,
                ]),
            ])->save();

            DormitoryAudit::log('DORMITORY_PERMIT_PICKER_IMPORTED', 'dormitory_permits', $permit->id, [
                'picker_name' => $namaPenjemput,
                'follow_up_row' => $row['row'] ?? null,
            ]);

            return ['permit_id' => (string) $permit->id, 'name' => $resident->student->name ?? null];
        });

        return [
            'ok' => true,
            'permit_id' => $result['permit_id'],
            'name' => $result['name'],
            'message' => 'Penjemput dicocokkan ke '.($result['name'] ?? 'santri').'.',
        ];
    }

    /**
     * Batalkan impor penjemput terakhir: kembalikan penjemput pada izin massal
     * yang terpengaruh ke nilai sebelum impor (bila tersedia di backup).
     *
     * @param  array<int, string>  $permitIds
     * @param  array<int, string>  $importedNames  nama penjemput hasil impor per permit
     * @return array{restored: int, failed: array<int, string>}
     */
    public function cancelImport(array $permitIds, array $importedNames, string $dormitoryId): array
    {
        $restored = 0;
        $failed = [];

        foreach ($permitIds as $permitId) {
            try {
                $ok = false;
                TransaksiKunci::jalankan(function () use ($permitId, $importedNames, $dormitoryId, &$ok) {
                    $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->find($permitId);
                    if (! $permit) {
                        return;
                    }

                    $details = $permit->pickup_details ?? [];
                    $previous = $details['picker_import_backup'] ?? null;
                    $importedName = $importedNames[$permitId] ?? ($details['picker_import_name'] ?? null);
                    $backupMahromId = $details['picker_import_backup_mahrom_id'] ?? null;

                    // Jangan sentuh penjemput yang sudah diubah/discan setelah impor.
                    $currentName = (string) ($permit->companion_name ?? '');
                    $matchesImported = $importedName !== null
                        && mb_strtolower(trim($currentName)) === mb_strtolower(trim((string) $importedName));

                    unset($details['picker_import_backup'], $details['picker_import_name'], $details['picker_import_backup_mahrom_id']);

                    if ($previous !== null) {
                        $permit->forceFill([
                            'companion_name' => $previous['companion_name'] ?? null,
                            'companion_relation' => $previous['companion_relation'] ?? null,
                            'companion_phone' => $previous['companion_phone'] ?? null,
                            'companion_is_mahrom' => (bool) ($previous['companion_is_mahrom'] ?? false),
                            'pickup_authorization_status' => $previous['pickup_authorization_status'] ?? $permit->pickup_authorization_status,
                            'pickup_authorization_note' => $previous['pickup_authorization_note'] ?? $permit->pickup_authorization_note,
                            'pickup_authorized_by' => $previous['pickup_authorized_by'] ?? $permit->pickup_authorized_by,
                            'pickup_authorized_at' => $previous['pickup_authorized_at'] ?? $permit->pickup_authorized_at,
                            'pickup_details' => $details,
                        ]);
                    } elseif ($matchesImported) {
                        // Tanpa backup (impor lama): kosongkan penjemput kembali.
                        $permit->forceFill([
                            'companion_name' => null,
                            'companion_relation' => null,
                            'companion_phone' => null,
                            'companion_is_mahrom' => false,
                            'pickup_authorization_status' => 'pending',
                            'pickup_authorization_note' => null,
                            'pickup_authorized_by' => null,
                            'pickup_authorized_at' => null,
                            'pickup_details' => $details,
                        ]);
                    } else {
                        // Sudah diganti/discan setelah impor — tidak diubah.
                        return;
                    }

                    // Nonaktifkan mahrom yang dibuat impor ini (bila ada).
                    if ($backupMahromId) {
                        StudentMahrom::where('id', $backupMahromId)->update(['is_active' => false, 'is_primary' => false]);
                    }

                    $permit->save();
                    DormitoryAudit::log('DORMITORY_PERMIT_PICKER_IMPORT_CANCELLED', 'dormitory_permits', $permit->id, [
                        'picker_name' => $importedName,
                    ]);
                    $ok = true;
                });

                if ($ok) {
                    $restored++;
                }
            } catch (\Throwable $e) {
                $failed[] = $permitId.' ('.$e->getMessage().')';
            }
        }

        return ['restored' => $restored, 'failed' => $failed];
    }

    /**
     * Alasan ringkas yang bisa dipahami petugas untuk kegagalan satu baris.
     */
    private function failureReason(\Throwable $e): string
    {
        $current = $e;
        while ($current) {
            $message = trim((string) $current->getMessage());
            if (str_contains($message, 'masih memiliki izin')) {
                $type = null;
                if (preg_match('/izin\s+([^\s]+)\s+yang belum selesai/u', $message, $m)) {
                    $type = $m[1];
                }
                $detail = $type ? "masih punya izin {$type} yang belum selesai" : 'masih memiliki izin lain yang belum selesai';

                return $detail.' — selesaikan izin lama atau catat manual di halaman tindak lanjut';
            }
            if ($message !== '' && preg_match('/^(Bukan penghuni aktif|PDP belum dicatat|Jenis izin ini sedang dinonaktifkan|Tidak ada izin|Santri tidak ditemukan)/u', $message)) {
                return $message;
            }
            $current = $current->getPrevious();
        }

        return 'gagal diproses — coba simpan lagi atau catat manual';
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

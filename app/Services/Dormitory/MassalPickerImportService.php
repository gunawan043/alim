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

        $plan = [];
        $stats = ['total' => 0, 'ok' => 0, 'uncertain' => 0, 'error' => 0, 'rejected' => 0];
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

                    if (! $permit) {
                        $entry['status'] = 'error';
                        $entry['message'] = 'Tidak ada izin massal aktif untuk santri ini.';
                        $plan[] = $entry;
                        $stats['error']++;

                        continue;
                    }

                    if (isset($usedStudentIds[$resident->student_id])) {
                        $entry['status'] = 'error';
                        $entry['message'] = 'Santri ini sudah dicocokkan pada baris lain (baris '.$usedStudentIds[$resident->student_id].').';
                        $plan[] = $entry;
                        $stats['error']++;

                        continue;
                    }
                    $usedStudentIds[$resident->student_id] = $line;

                    $entry['permit_id'] = $permit->id;
                    $entry['status'] = 'ok';
                    $entry['message'] = 'Dikonfirmasi petugas: '.($resident->student?->name ?? '—').($permit->companion_name ? ' (mengganti: '.$permit->companion_name.')' : '');
                    $plan[] = $entry;
                    $stats['ok']++;

                    continue;
                }
            }

            $entry['candidates'] = $this->suggestCandidates($residents, $namaSantri, $kelasKamar, $activeMassal);

            if ($entry['candidates'] === []) {
                $entry['message'] = 'Santri tidak ditemukan di asrama ini.';
                $plan[] = $entry;
                $stats['error']++;

                continue;
            }

            // Nama persis & tunggal → langsung siap disimpan tanpa konfirmasi.
            // Bila ada lebih dari satu santri bernama sama, atau kelas/kamar
            // menunjuk kandidat lain, tetap perlu dikonfirmasi petugas.
            $suggestion = $this->matchResidents($residents, $namaSantri, $kelasKamar, $activeMassal);

            if ($suggestion['type'] === 'exact' && $suggestion['resident'] !== null) {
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

                if (! $permit) {
                    $entry['status'] = 'error';
                    $entry['message'] = 'Tidak ada izin massal aktif untuk santri ini.';
                    $plan[] = $entry;
                    $stats['error']++;

                    continue;
                }

                if (isset($usedStudentIds[$resident->student_id])) {
                    $entry['status'] = 'error';
                    $entry['message'] = 'Santri ini sudah dicocokkan pada baris lain (baris '.$usedStudentIds[$resident->student_id].').';
                    $plan[] = $entry;
                    $stats['error']++;

                    continue;
                }
                $usedStudentIds[$resident->student_id] = $line;

                $entry['permit_id'] = $permit->id;
                $entry['status'] = 'ok';
                $entry['message'] = 'Nama persis: '.($resident->student?->name ?? '—').($permit->companion_name ? ' (mengganti: '.$permit->companion_name.')' : '');
                $plan[] = $entry;
                $stats['ok']++;

                continue;
            }

            $entry['status'] = 'uncertain';
            $entry['message'] = 'Cocokkan dengan nama santri yang benar (✓) atau tolak (✗).';
            $plan[] = $entry;
            $stats['uncertain']++;
        }

        return ['rows' => $plan, 'summary' => $stats];
    }

    /**
     * Simpan hasil rencana ke izin massal terkait.
     *
     * Mengembalikan daftar `permit_ids` yang benar-benar diperbarui supaya
     * impor terakhir bisa dibatalkan (dikembalikan ke nilai semula).
     *
     * @param  array<int, array<string, mixed>>  $planRows
     * @return array{saved: int, skipped: int, failed: array<int, string>, permit_ids: array<int, string>}
     */
    public function commit(array $planRows, string $dormitoryId): array
    {
        $saved = 0;
        $failed = [];
        $updatedIds = [];

        foreach ($planRows as $row) {
            $status = $row['status'] ?? '';
            if (! in_array($status, ['ok', 'confirmed'], true) || empty($row['permit_id'])) {
                continue;
            }

            try {
                $didUpdate = false;
                TransaksiKunci::jalankan(function () use ($row, $dormitoryId, &$didUpdate) {
                    $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->find($row['permit_id']);
                    if (! $permit || ! $permit->isMassal() || $permit->pickup_scanned_at) {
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

                if ($didUpdate) {
                    $updatedIds[] = (string) $row['permit_id'];
                }
                $saved++;
            } catch (\Throwable $e) {
                $failed[] = $row['nama_santri'].' ('.$e->getMessage().')';
            }
        }

        return [
            'saved' => $saved,
            'skipped' => count(array_filter($planRows, fn ($r) => ($r['status'] ?? '') !== 'ok')),
            'failed' => $failed,
            'permit_ids' => $updatedIds,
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
     * Kandidat santri untuk satu baris, terurut: cocok persis dulu, lalu mirip,
     * lalu terdekat (kemiripan nama). Maksimal 3 kandidat.
     *
     * @return array<int, array{student_id:string,name:string,kelas:?string,kamar:?string,confidence:string,has_massal:bool}>
     */
    private function suggestCandidates($residents, string $namaSantri, string $kelasKamar, $activeMassal): array
    {
        $needle = $this->normalizeName($namaSantri);
        $tokens = $this->tokens($needle);

        $scored = $residents->map(function (DormitoryResident $r) use ($needle, $tokens, $kelasKamar, $activeMassal) {
            $name = $this->normalizeName((string) ($r->student?->name ?? ''));
            if ($name === '') {
                return null;
            }

            $hasMassal = $activeMassal->has($r->student_id);
            $score = 0.0;
            $confidence = 'rendah';

            if ($name === $needle) {
                $score = 100.0;
                $confidence = 'persis';
            } elseif (str_contains($name, $needle) || str_contains($needle, $name)) {
                $score = 80.0 + ($this->similarity($needle, $name) * 10);
                $confidence = 'mirip';
            } else {
                $nameTokens = $this->tokens($name);
                $shared = array_filter(array_intersect($tokens, $nameTokens), fn ($t) => mb_strlen($t) >= 3);
                $sim = $this->similarity($needle, $name);
                if ($shared !== []) {
                    $score = 55.0 + (count($shared) / max(1, count($tokens))) * 20 + $sim * 10;
                    $confidence = 'mirip';
                } elseif ($sim >= 0.45) {
                    $score = 45.0 + $sim * 30;
                    $confidence = 'rendah';
                } else {
                    return null;
                }
            }

            if ($kelasKamar !== '' && $this->matchesClassOrRoom($r, $kelasKamar)) {
                $score += 5;
            }

            // Kecocokan persis nama + kelas/kamar eksplisit didahulukan di atas
            // kandidat mirip (mis. "Fatimah" persis vs "Fatimah Azzahra").
            if ($confidence === 'persis' && $kelasKamar !== '' && $this->matchesClassOrRoom($r, $kelasKamar)) {
                $score += 15;
            }

            // Utamakan santri yang punya izin massal aktif.
            if ($hasMassal) {
                $score += 3;
            }

            return [
                'resident' => $r,
                'score' => $score,
                'confidence' => $confidence,
                'has_massal' => $hasMassal,
            ];
        })->filter();

        return $scored
            ->sortByDesc('score')
            ->take(3)
            ->map(fn ($x) => [
                'student_id' => $x['resident']->student_id,
                'name' => $x['resident']->student?->name ?? '—',
                'kelas' => $x['resident']->student?->class_name,
                'kamar' => $x['resident']->room?->name,
                'confidence' => $x['confidence'],
                'has_massal' => $x['has_massal'],
            ])
            ->values()
            ->all();
    }

    /**
     * Cocokkan santri berdasarkan nama (dan kelas/kamar bila diisi).
     *
     * @return array{type:string, exact:bool, resident:?mixed, candidates:\Illuminate\Support\Collection<int, DormitoryResident>}
     *   type: exact | fuzzy | multi | none
     */
    private function matchResidents($residents, string $namaSantri, string $kelasKamar, $activeMassal)
    {
        $needle = $this->normalizeName($namaSantri);
        $tokens = $this->tokens($needle);

        // 1. Cocok persis (setelah normalisasi).
        $exact = $residents->filter(fn (DormitoryResident $r) => $this->normalizeName((string) ($r->student?->name ?? '')) === $needle);

        if ($exact->count() > 0) {
            $narrowSpecial = $exact->filter(fn (DormitoryResident $r) => $activeMassal->has($r->student_id));
            if ($narrowSpecial->count() === 1) {
                return ['type' => 'exact', 'exact' => true, 'resident' => $narrowSpecial->first(), 'candidates' => $narrowSpecial];
            }

            $narrowed = $this->narrowByClassOrRoom($narrowSpecial->isNotEmpty() ? $narrowSpecial : $exact, $kelasKamar);
            if ($narrowed->count() === 1) {
                return ['type' => 'exact', 'exact' => true, 'resident' => $narrowed->first(), 'candidates' => $narrowed];
            }
            if ($narrowed->count() > 1) {
                return ['type' => 'multi', 'exact' => false, 'resident' => null, 'candidates' => $narrowed];
            }

            // Nama sama tapi kelas/kamar tidak cocok — tetap perlu konfirmasi.
            return ['type' => 'multi', 'exact' => false, 'resident' => null, 'candidates' => $exact];
        }

        // 2. Nama mengandung / mirip (berdasarkan token & kemiripan string).
        $fuzzy = $residents->filter(function (DormitoryResident $r) use ($needle, $tokens) {
            $name = $this->normalizeName((string) ($r->student?->name ?? ''));
            if ($name === '') {
                return false;
            }

            if (str_contains($name, $needle) || str_contains($needle, $name)) {
                return true;
            }

            $nameTokens = $this->tokens($name);
            $shared = array_intersect($tokens, $nameTokens);

            // Minimal satu token sama (min 3 huruf) atau kemiripan ≥ 75%.
            if (array_filter($shared, fn ($t) => mb_strlen($t) >= 3) !== []) {
                return true;
            }

            return $this->similarity($needle, $name) >= 0.75;
        });

        // Santri yang punya izin massal aktif didahulukan.
        $withPermit = $fuzzy->filter(fn (DormitoryResident $r) => $activeMassal->has($r->student_id));

        if ($withPermit->count() === 1) {
            $narrowed = $this->narrowByClassOrRoom($withPermit, $kelasKamar);
            $pick = $narrowed->first() ?? $withPermit->first();

            return ['type' => 'fuzzy', 'exact' => false, 'resident' => $pick, 'candidates' => collect([$pick])];
        }

        if ($fuzzy->count() === 1) {
            $narrowed = $this->narrowByClassOrRoom($fuzzy, $kelasKamar);
            $pick = $narrowed->first() ?? $fuzzy->first();

            return ['type' => 'fuzzy', 'exact' => false, 'resident' => $pick, 'candidates' => collect([$pick])];
        }

        $pool = $withPermit->isNotEmpty() ? $withPermit : $fuzzy;
        $narrowed = $this->narrowByClassOrRoom($pool, $kelasKamar);

        if ($narrowed->count() === 1) {
            return ['type' => 'fuzzy', 'exact' => false, 'resident' => $narrowed->first(), 'candidates' => $narrowed];
        }

        if ($narrowed->count() > 1) {
            return ['type' => 'multi', 'exact' => false, 'resident' => null, 'candidates' => $narrowed->take(5)->values()];
        }

        if ($pool->count() > 1) {
            return ['type' => 'multi', 'exact' => false, 'resident' => null, 'candidates' => $pool->take(5)->values()];
        }

        // 3. Tidak ada kandidat mirip — beri saran santri dengan inisial/nama terdekat.
        $closest = $residents
            ->map(fn (DormitoryResident $r) => ['r' => $r, 'score' => $this->similarity($needle, $this->normalizeName((string) ($r->student?->name ?? '')))])
            ->sortByDesc('score')
            ->filter(fn ($x) => $x['score'] >= 0.45)
            ->take(3)
            ->pluck('r')
            ->values();

        return ['type' => 'none', 'exact' => false, 'resident' => null, 'candidates' => $closest];
    }

    private function narrowByClassOrRoom($residents, string $kelasKamar)
    {
        if ($kelasKamar === '') {
            return $residents;
        }

        $filtered = $residents->filter(fn (DormitoryResident $r) => $this->matchesClassOrRoom($r, $kelasKamar));

        return $filtered->values();
    }

    /** @return array<int, string> */
    private function tokens(string $normalized): array
    {
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', $normalized) ?: [], fn ($t) => $t !== ''));
    }

    private function similarity(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }

        if (function_exists('similar_text')) {
            similar_text($a, $b, $percent);

            return $percent / 100;
        }

        $max = max(strlen($a), strlen($b));
        if ($max === 0) {
            return 0.0;
        }
        $lev = levenshtein($a, $b);

        return max(0.0, 1 - ($lev / $max));
    }

    private function matchesClassOrRoom(DormitoryResident $resident, string $kelasKamar): bool
    {
        $target = $this->normalizeName($kelasKamar);
        if ($target === '') {
            return false;
        }

        $className = $this->normalizeName((string) ($resident->student?->class_name ?? ''));
        $roomName = $this->normalizeName((string) ($resident->room?->name ?? ''));

        if ($this->labelsMatch($className, $target) || $this->labelsMatch($roomName, $target)) {
            return true;
        }

        // Dukung format template "Kelas/Kamar" (mis. "7A/22" atau "7 7A/22")
        // dan token terpisah ("7/22", "7A/22").
        $grade = $this->normalizeName((string) ($resident->student?->currentClassHistory?->studyGroup?->gradeLevel?->name ?? ''));
        $group = $this->normalizeName((string) ($resident->student?->currentClassHistory?->studyGroup?->name ?? ''));

        foreach (preg_split('/[\/|,]+/', $target) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if ($this->labelsMatch($roomName, $part) || $this->labelsMatch($className, $part)) {
                return true;
            }

            // "7A" vs grade "7" + group "A".
            $digits = preg_replace('/[^0-9]/', '', $part);
            $letters = trim((string) preg_replace('/[^a-z]/', '', $part));
            if ($letters !== '' && $digits !== '' && $grade !== '' && $group !== ''
                && $this->labelsMatch($grade, $digits) && $this->labelsMatch($group, $letters)) {
                return true;
            }
        }

        return false;
    }

    private function labelsMatch(string $label, string $needle): bool
    {
        if ($label === '' || $needle === '') {
            return false;
        }

        if ($label === $needle || str_contains($label, $needle) || str_contains($needle, $label)) {
            return true;
        }

        // Cocokkan per token huruf/angka: "7a" cocok dengan "kelas 7 a".
        $labelTokens = $this->tokens($label);
        $needleTokens = $this->tokens($needle);
        if ($labelTokens === [] || $needleTokens === []) {
            return false;
        }

        // "7a" dipecah menjadi 7 + a bila perlu.
        $expanded = $needleTokens;
        foreach ($needleTokens as $tok) {
            if (preg_match('/^([0-9]+)([a-z]+)$/', $tok, $m)) {
                $expanded[] = $m[1];
                $expanded[] = $m[2];
            }
        }

        return array_diff($expanded, $labelTokens) === [];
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

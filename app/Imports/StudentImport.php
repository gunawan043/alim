<?php

namespace App\Imports;

use App\Support\TransaksiKunci;

use App\Events\StudentAssignedToRombel;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudentMahrom;
use App\Models\StudyGroup;
use App\Services\Uks\StudentHealthSyncService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;

class StudentImport implements ToCollection
{
    private array $errors = [];

    private int $successCount = 0;

    /** Jumlah data mahrom/orang tua yang dibuat dari file import. */
    private int $mahromCount = 0;

    private array $duplicates = [];

    /** Jumlah santri lama yang datanya diperbarui dari file. */
    private int $updatedCount = 0;

    /** Rincian santri yang diperbarui: [nama, nis_lama, nis_baru, nisn]. */
    private array $updated = [];

    /** Penanda NISN/NIK yang sudah diproses di file ini: key => nomor baris. */
    private array $seenInFile = [];

    private ?string $schoolId;

    private ?string $academicYearId;

    /** Fallback: rombel from form dropdown (overrides file column) */
    private ?string $overrideStudyGroupId;

    private StudentHealthSyncService $healthSync;

    /** Cache: [school_id][normalized_rombel_name] => study_group_id */
    private array $rombelCache = [];

    // Kolom Excel (0-indexed) tanpa rombel:
    //  0=No  1=Nama  2=NIPD  3=JK  4=NISN  5=Tempat Lahir  6=Tanggal Lahir
    //  7=NIK  8=Agama  9=Alamat  10=RT  11=RW  12=Dusun  13=Kelurahan
    // 14=Kecamatan  15=Kode Pos  16=Jenis Tinggal  17=Alat Transportasi
    // 18=Telepon  19=HP  20=E-Mail  21=SKHUN  22=Penerima KPS  23=No. KPS
    // 24=Nama Ayah  25=Thn Lahir  26=Pendidikan  27=Pekerjaan  28=Penghasilan  29=NIK
    // 30=Nama Ibu  31=Thn Lahir  32=Pendidikan  33=Pekerjaan  34=Penghasilan  35=NIK
    // 36=Nama Wali  37=Thn Lahir  38=Pendidikan  39=Pekerjaan  40=Penghasilan  41=NIK
    // 42=No Peserta Ujian  43=No Seri Ijazah  44=Penerima KIP
    // 45=Nomor KIP  46=Nama di KIP  47=Nomor KKS  48=No Registrasi Akta Lahir
    // 49=Bank  50=Nomor Rekening  51=Rekening Atas Nama  52=Layak PIP  53=Alasan PIP
    // 54=Kebutuhan Khusus  55=Sekolah Asal  56=Anak ke-berapa
    // 57=Lintang  58=Bujur  59=No KK
    // 60=Berat Badan  61=Tinggi Badan  62=Lingkar Kepala
    // 63=Jml Saudara Kandung  64=Jarak ke Sekolah (KM)
    // 66=No. HP Ayah  67=No. HP Ibu  68=No. HP Wali (opsional, di akhir template)

    public function __construct(?string $schoolId = null, ?string $overrideStudyGroupId = null, ?StudentHealthSyncService $healthSync = null)
    {
        $this->schoolId = $schoolId;
        $this->overrideStudyGroupId = $overrideStudyGroupId;
        $this->healthSync = $healthSync ?? app(StudentHealthSyncService::class);
        $activeYear = AcademicYear::where('is_active', true)->first();
        $this->academicYearId = $activeYear?->id;
    }

    /**
     * Scan header rows to find the "Rombel Saat Ini" column index.
     * Accepts: "Rombel Saat Ini", "Rombel", "Kelas", "Rombongan Belajar"
     */
    private function findRombelColumnIndex(Collection $rows): int
    {
        for ($idx = 0; $idx < min(8, $rows->count()); $idx++) {
            $row = $rows->get($idx);
            if (! $row) {
                continue;
            }
            $row = $row instanceof Collection ? $row : collect($row);

            foreach ($row as $colIdx => $cell) {
                if ($cell === null) {
                    continue;
                }
                $header = strtolower(trim((string) $cell));

                if (in_array($header, ['rombel saat ini', 'rombel sekarang', 'rombel', 'rombongan belajar', 'kelas', 'kelas saat ini'])) {
                    Log::info('[StudentImport] Rombel column found at col '.$colIdx.' ("'.$cell.'")');

                    return (int) $colIdx;
                }
            }
        }

        return -1;
    }

    /**
     * Normalize a raw rombel cell value to DB format.
     * "Kelas 6C"  → "VI-C"
     * "6C"        → "VI-C"
     * "VI C"      → "VI-C"
     */
    private function normalizeRombelName(string $raw): string
    {
        // Strip "Kelas " prefix
        $s = preg_replace('/^Kelas\s+/i', '', trim($raw));
        // Remove all spaces
        $s = preg_replace('/\s+/', '', $s);
        $s = strtoupper($s);

        // Buang semua pemisah agar "XI A", "XI-A", dan "XIA" setara.
        $s = preg_replace('/[^A-Z0-9]/', '', $s);

        // Format angka: "9A", "11 B", "12C" → grade + sisa kelas.
        if (preg_match('/^(\d{1,2})(.*)$/', $s, $m)) {
            $grade = (int) $m[1];
            $rest = $m[2];

            return ($grade >= 1 && $grade <= 12) ? $grade.'-'.$rest : $s;
        }

        // Format Romawi: "IXA", "XI-B", "XII IPA 1" → angka + sisa kelas.
        foreach (['XII' => 12, 'XI' => 11, 'X' => 10, 'IX' => 9, 'VIII' => 8, 'VII' => 7, 'VI' => 6, 'V' => 5, 'IV' => 4, 'III' => 3, 'II' => 2, 'I' => 1] as $roman => $grade) {
            if (str_starts_with($s, $roman)) {
                return $grade.'-'.substr($s, strlen($roman));
            }
        }

        return $s;
    }

    /**
     * Pre-build rombel name → study_group_id cache for the active academic year.
     */
    private function buildRombelCache(): void
    {
        if (! $this->academicYearId) {
            return;
        }

        $studyGroups = StudyGroup::where('academic_year_id', $this->academicYearId)->get();
        foreach ($studyGroups as $sg) {
            // Exact name match
            $this->rombelCache[$sg->school_id][$sg->name] = $sg->id;
            // Normalized match
            $normalized = $this->normalizeRombelName($sg->name);
            $this->rombelCache[$sg->school_id][$normalized] = $sg->id;
        }
    }

    /**
     * Resolve study_group_id for a given row.
     * Priority: 1) from "Rombel Saat Ini" column  2) fallback dropdown override
     */
    private function resolveStudyGroupId(Collection $row, int $rombelColIdx): ?string
    {
        // Pilihan eksplisit di form adalah target final. Ini memungkinkan file
        // lama (mis. 9A) dimasukkan ke rombel tujuan saat ini (mis. XI A).
        if ($this->overrideStudyGroupId) {
            return $this->overrideStudyGroupId;
        }

        if ($rombelColIdx >= 0) {
            $raw = $this->cell($row, $rombelColIdx);
            if ($raw !== '') {
                $normalized = $this->normalizeRombelName($raw);

                // First, try exact school match if schoolId is known
                if ($this->schoolId && isset($this->rombelCache[$this->schoolId][$normalized])) {
                    Log::debug("[StudentImport] Rombel '{$raw}' → sg={$this->rombelCache[$this->schoolId][$normalized]}");

                    return $this->rombelCache[$this->schoolId][$normalized];
                }

                // Fallback: search all schools
                foreach ($this->rombelCache as $schoolId => $map) {
                    if (isset($map[$normalized])) {
                        Log::debug("[StudentImport] Rombel '{$raw}' (school={$schoolId}) → sg={$map[$normalized]}");

                        return $map[$normalized];
                    }
                }

                $this->errors[] = "Rombel tidak ditemukan di database: '{$raw}' — pastikan rombel sudah dibuat di menu rombel.";
            }
        }

        return $this->overrideStudyGroupId;
    }

    public function collection(Collection $rows): void
    {
        Log::info('[StudentImport] collection() — total rows: '.$rows->count());

        // ── Pre-scan: detect rombel column + build lookup cache ─────────────
        $rombelColIdx = $this->findRombelColumnIndex($rows);
        $shiftFrom = $rombelColIdx >= 0 ? $rombelColIdx : null;
        $this->buildRombelCache();

        $activeYearId = $this->academicYearId;

        foreach ($rows as $idx => $row) {
            if ($idx < 5) {
                continue;
            }

            $row = $row instanceof Collection ? $row : collect($row);
            $rowNumber = $idx + 1;
            $nama = $this->cell($row, 1);
            if ($nama === '') {
                continue;
            }

            $nis = $this->cell($row, 2);
            $gender = $this->normalizeGender($this->cell($row, 3));
            $nisn = $this->identifier($this->cell($row, 4));
            $nik = $this->identifier($this->cell($row, 7));

            // ── Kolom wajib (NOT NULL di DB) — beri error yang jelas, bukan 500 ──
            if ($nisn === '') {
                $this->errors[] = "Baris {$rowNumber} ({$nama}): NISN wajib diisi.";

                continue;
            }
            if ($gender === null) {
                $this->errors[] = "Baris {$rowNumber} ({$nama}): jenis kelamin tidak valid (isi L/P).";

                continue;
            }

            // ── Duplikat di dalam file yang sama ──
            $fileKeys = array_values(array_filter(array_unique([
                'nisn:'.$nisn,
                $nik !== '' ? 'nik:'.$nik : null,
            ])));

            $seenKey = collect($fileKeys)->first(fn ($key) => isset($this->seenInFile[$key]));
            if ($seenKey !== null) {
                $this->errors[] = "Baris {$rowNumber} ({$nama}): data ganda di file yang sama (baris {$this->seenInFile[$seenKey]}) — hanya baris pertama yang diproses.";

                continue;
            }
            foreach ($fileKeys as $key) {
                $this->seenInFile[$key] = $rowNumber;
            }

            // ── Cari santri lama: kunci utama NISN/NIK/NIS, cadangan nama+tgl lahir ──
            $birthDate = $this->parseDate($this->cell($row, 6));
            [$existing, $matchedBy] = $this->findExistingStudent($nama, $nisn, $nik, $nis, $birthDate);

            if ($existing) {
                // Santri sudah tercatat → perbarui datanya dari file. Ini jalur
                // normal saat sekolah memperbaiki NIS/NISN/NIK atau menyegarkan
                // data santri lewat impor ulang.
                try {
                    $updated = $this->updateExisting($existing, $row, $shiftFrom, $rowNumber, $matchedBy);
                } catch (\Throwable $e) {
                    Log::error('[StudentImport] Gagal memperbarui santri', [
                        'row' => $rowNumber,
                        'student_id' => $existing->id,
                        'error' => $e->getMessage(),
                    ]);
                    $this->errors[] = "Baris {$rowNumber} ({$nama}): gagal memperbarui data — ".$this->failureHint($e);

                    continue;
                }

                $synced = $this->createMahroms($existing, $row, $shiftFrom);
                $this->mahromCount += $synced;
                $healthSynced = $this->syncHealth($existing, $row, $shiftFrom);

                // Santri pindah satuan pendidikan lewat NISN/NIK: penempatan
                // rombel lama (di sekolah lama) tidak berlaku lagi, jadi
                // rombel dari file dipakai untuk menempatkannya di sekolah baru.
                $pindahSekolah = in_array($matchedBy, ['nisn', 'nik'], true)
                    && $existing->wasChanged('school_id');

                // Rombel dari kolom/file hanya dipakai bila santri belum punya
                // penempatan aktif di tahun ajaran ini (atau baru pindah
                // satuan pendidikan) — jangan memindahkan santri yang sudah
                // ditempatkan lewat menu rombel di sekolah yang sama.
                $placed = $this->resolveStudyGroupId($row, $rombelColIdx);
                if ($placed) {
                    $this->ensurePlacement($existing, $placed, $rowNumber, $pindahSekolah);
                }

                if (! $updated) {
                    $this->duplicates[] = [
                        'nisn' => $nisn ?: '-',
                        'nik' => $nik ?: '-',
                        'nama' => $existing->name,
                        'sekolah' => $existing->school?->name ?? '-',
                        'catatan' => $synced > 0
                            ? 'Sudah ada — '.$synced.' data mahrom disinkronkan'.($healthSynced ? ' + data UKS' : '')
                            : ($healthSynced ? 'Sudah ada — data UKS disinkronkan' : 'Sudah ada — tidak ada perubahan'),
                    ];
                }

                continue;
            }

            // ── Rombel + kapasitas diperiksa SEBELUM siswa dibuat ──
            $sgId = $this->resolveStudyGroupId($row, $rombelColIdx);
            $studyGroup = $sgId ? StudyGroup::find($sgId) : null;

            if ($sgId && $activeYearId && $studyGroup) {
                $currentCount = StudentClassHistory::where('study_group_id', $sgId)
                    ->where('academic_year_id', $activeYearId)
                    ->where('is_active', true)
                    ->count();

                if ($studyGroup->capacity > 0 && $currentCount >= $studyGroup->capacity) {
                    $this->errors[] = "Baris {$rowNumber} ({$nama}): kapasitas {$studyGroup->name} penuh ({$currentCount}/{$studyGroup->capacity}) — baris dilewati.";

                    continue;
                }
            }

            try {
                // Atomik per baris: siswa + riwayat rombel dibuat bersama,
                // jika salah satu gagal tidak meninggalkan data parsial.
                [$student, $history, $mahromCreated] = TransaksiKunci::jalankan(function () use ($row, $sgId, $activeYearId, $rowNumber, $shiftFrom) {
                    $student = Student::create($this->parseRow($row, $shiftFrom));

                    // Import Excel = jalur masuk non-mutasi; catat sumbernya.
                    app(\App\Services\StudentEnrollmentService::class)->recordEntry(
                        $student,
                        \App\Services\StudentEnrollmentService::SOURCE_IMPORT,
                        $student->entry_date?->toDateString(),
                        auth()->id(),
                        ['row' => $rowNumber],
                    );

                    // Tinggi/berat/lingkar kepala dari file juga masuk ke
                    // data kesehatan UKS (record + riwayat antropometri).
                    $this->syncHealth($student, $row, $shiftFrom);

                    // Data Ayah/Ibu/Wali pada file ikut tersimpan sebagai mahrom.
                    $mahromCreated = $this->createMahroms($student, $row, $shiftFrom);

                    $history = null;
                    if ($sgId && $activeYearId) {
                        $nextNumber = StudentClassHistory::where('study_group_id', $sgId)
                            ->where('academic_year_id', $activeYearId)
                            ->where('is_active', true)
                            ->count() + 1;

                        $history = StudentClassHistory::updateOrCreate(
                            [
                                'student_id' => $student->id,
                                'academic_year_id' => $activeYearId,
                            ],
                            [
                                'study_group_id' => $sgId,
                                'is_active' => true,
                                'join_date' => now()->toDateString(),
                                'attendance_number' => $nextNumber,
                            ]
                        );
                    }

                    return [$student, $history, $mahromCreated];
                });

                $this->successCount++;
                $this->mahromCount += $mahromCreated;

                if ($history) {
                    StudentAssignedToRombel::dispatch($history);
                }
            } catch (\Throwable $e) {
                Log::error('[StudentImport] Baris gagal', [
                    'row' => $rowNumber,
                    'nama' => $nama,
                    'error' => $e->getMessage(),
                ]);

                $this->errors[] = "Baris {$rowNumber} ({$nama}): ".$this->failureHint($e);
            }
        }

        Log::info('[StudentImport] DONE: success='.$this->successCount
            .' errors='.count($this->errors)
            .' duplicates='.count($this->duplicates));
    }

    /**
     * Cari santri lama yang cocok dengan baris file.
     *
     * Kunci: NISN → NIK → NIS (per sekolah). Bila ketiganya tidak cocok,
     * dipakai kunci cadangan nama + tanggal lahir agar sekolah tetap dapat
     * memperbaiki NISN/NIK lewat impor ulang tanpa membuat santri ganda.
     * Kunci cadangan hanya dipakai bila hasilnya satu santri.
     *
     * Nilai identitas yang tersimpan mungkin masih memuat apostrof dari
     * impor lama (mis. "'3143614726"); perbandingan membandingkan versi bersih
     * di kedua sisi agar tidak dianggap santri baru.
     *
     * @return array{0: ?Student, 1: ?string}
     */
    private function findExistingStudent(string $nama, string $nisn, string $nik, string $nis, ?string $birthDate): array
    {
        // Cari lintas satuan pendidikan: NISN/NIK unik secara nasional, jadi
        // santri yang tercatat di sekolah lain harus tetap ditemukan walaupun
        // permintaan berjalan dalam konteks sekolah tujuan (global scope
        // 'school_context' menyaring Student ke sekolah aktif).
        $matches = [];

        if ($nisn !== '') {
            $matches['nisn'] = Student::withoutGlobalScope('school_context')
                ->whereRaw("ltrim(nisn, '''`\" \t') = ?", [$nisn])
                ->orderByRaw('case when school_id = ? then 0 else 1 end', [(string) $this->schoolId])
                ->first();
        }
        if ($nik !== '') {
            $matches['nik'] = Student::withoutGlobalScope('school_context')
                ->whereRaw("ltrim(nik, '''`\" \t') = ?", [$nik])
                ->orderByRaw('case when school_id = ? then 0 else 1 end', [(string) $this->schoolId])
                ->first();
        }
        if ($nis !== '' && $this->schoolId) {
            $matches['nis'] = Student::withoutGlobalScope('school_context')
                ->where('school_id', $this->schoolId)
                ->whereRaw("ltrim(nis, '''`\" \t') = ?", [$nis])
                ->first();
        }

        foreach (['nisn', 'nik', 'nis'] as $key) {
            if (! empty($matches[$key])) {
                return [$matches[$key], $key];
            }
        }

        if ($nama !== '' && $birthDate && $this->schoolId) {
            $candidates = Student::withoutGlobalScope('school_context')
                ->where('school_id', $this->schoolId)
                ->where('birth_date', $birthDate)
                ->whereRaw('upper(trim(name)) = ?', [mb_strtoupper(trim($nama))])
                ->limit(2)
                ->get();

            if ($candidates->count() === 1) {
                return [$candidates->first(), 'nama+tanggal lahir'];
            }
        }

        return [null, null];
    }

    /**
     * Pastikan nilai identitas baru tidak menabrak santri lain.
     *
     * Aturan produksi: NISN dan NIK unik global, NIS unik per sekolah.
     * Kolom yang bentrok tidak diubah (dan dilaporkan), kolom lain tetap
     * diperbarui sehingga impor tidak gagal total.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function guardIdentityUniqueness(array $fields, Student $student, int $rowNumber, string $nama, ?string $targetSchoolId = null): array
    {
        // NIS unik per sekolah: diperiksa terhadap sekolah tujuan bila santri
        // dipindahkan, bukan sekolah lamanya.
        $nisSchoolId = $targetSchoolId ?: $student->school_id;

        $checks = [
            'nisn' => ['rule' => 'NISN unik nasional', 'query' => fn ($q) => $q->whereRaw("ltrim(nisn, '''`\" \t') = ?", [$fields['nisn']])],
            'nik' => ['rule' => 'NIK unik nasional', 'query' => fn ($q) => $q->whereRaw("ltrim(nik, '''`\" \t') = ?", [$fields['nik']])],
            'nis' => ['rule' => 'NIS unik per sekolah', 'query' => fn ($q) => $q->where('school_id', $nisSchoolId)->whereRaw("ltrim(nis, '''`\" \t') = ?", [$fields['nis']])],
        ];

        foreach ($checks as $field => $meta) {
            if (! array_key_exists($field, $fields) || (string) ($fields[$field] ?? '') === '') {
                continue;
            }

            // Konflik dicari lintas sekolah (global scope 'school_context'
            // akan menyembunyikan santri sekolah lain yang memegang NISN/NIK).
            $conflict = Student::withoutGlobalScope('school_context')
                ->where('id', '!=', $student->id)
                ->where($meta['query'])
                ->first(['id', 'name', 'school_id']);

            if (! $conflict) {
                continue;
            }

            $value = $fields[$field];
            unset($fields[$field]);

            $this->errors[] = "Baris {$rowNumber} ({$nama}): {$field} {$value} sudah dipakai santri lain"
                .' ('.($conflict->name ?: '-')
                .', '.($conflict->school?->name ?? 'sekolah lain').')'
                ." — aturan {$meta['rule']}. Kolom {$field} tidak diubah, kolom lain tetap diperbarui.";
        }

        return $fields;
    }

    /**
     * Perbarui santri yang sudah ada dengan data dari file.
     *
     * Hanya kolom yang terisi di file yang menimpa data lama; kolom kosong
     * tidak mengosongkan data yang sudah tersimpan.
     *
     * @return bool true bila ada perubahan tersimpan.
     */
    private function updateExisting(Student $student, Collection $row, ?int $shiftFrom, int $rowNumber, ?string $matchedBy = null): bool
    {
        $nama = $this->logicalCell($row, 1, $shiftFrom);
        $fields = $this->parseRow($row, $shiftFrom);

        // Nama kosong atau JK tidak valid tidak boleh menghapus/merusak data.
        unset($fields['status'], $fields['school_id']);
        if ($nama === '') {
            unset($fields['name']);
        }
        if (! array_key_exists('gender', $fields)) {
            unset($fields['gender']);
        }

        // NISN/NIK cocok lintas satuan pendidikan: santri itu pindah sekolah,
        // jadi ikut diperbarui (riwayat & relasi lain tetap menempel ke ID yang sama).
        if ($matchedBy === 'nisn' || $matchedBy === 'nik') {
            $fields['school_id'] = $this->schoolId;
        }

        $oldNis = (string) ($student->nis ?? '');
        $oldNisn = (string) ($student->nisn ?? '');
        $oldNik = (string) ($student->nik ?? '');

        $fields = $this->guardIdentityUniqueness(
            $fields,
            $student,
            $rowNumber,
            $nama,
            isset($fields['school_id']) ? (string) $fields['school_id'] : null,
        );

        $changes = [];
        foreach ($fields as $key => $value) {
            $current = $student->getAttribute($key);
            if ($current instanceof \DateTimeInterface) {
                $current = $current->format('Y-m-d');
            }

            if ($key === 'school_id') {
                if ((string) ($current ?? '') !== (string) $value) {
                    $changes[$key] = $value;
                }

                continue;
            }

            if ((string) ($current ?? '') === (string) $value) {
                continue;
            }

            $changes[$key] = $value;
        }

        if ($changes === []) {
            return false;
        }

        $student->fill($changes);
        $student->save();

        $this->updatedCount++;
        $this->updated[] = [
            'nama' => $student->name,
            'nis_lama' => $oldNis,
            'nis_baru' => (string) ($student->nis ?? ''),
            'nisn_lama' => $oldNisn,
            'nisn_baru' => (string) ($student->nisn ?? ''),
            'nik_lama' => $oldNik,
            'nik_baru' => (string) ($student->nik ?? ''),
            'nisn' => (string) ($student->nisn ?? ''),
            'dicocokkan' => $matchedBy ?? '-',
            'kolom' => count($changes),
        ];

        Log::info('[StudentImport] Santri diperbarui', [
            'student_id' => $student->id,
            'matched_by' => $matchedBy,
            'nis' => [$oldNis, $student->nis],
            'nisn' => [$oldNisn, $student->nisn],
            'nik' => [$oldNik, $student->nik],
            'fields' => array_keys($changes),
        ]);

        return true;
    }

    /**
     * Tempatkan santri lama ke rombel.
     *
     * Normal: hanya jika belum punya riwayat kelas aktif di tahun ajaran
     * berjalan — jangan memindahkan santri yang sudah ditempatkan lewat menu
     * rombel. Saat santri pindah satuan pendidikan ($paksa = true), penempatan
     * lama di sekolah lama diganti dengan rombel di sekolah baru dari file.
     */
    private function ensurePlacement(Student $student, string $studyGroupId, int $rowNumber, bool $paksa = false): void
    {
        if (! $this->academicYearId) {
            return;
        }

        $studyGroup = StudyGroup::find($studyGroupId);
        if (! $studyGroup) {
            return;
        }

        $active = StudentClassHistory::where('student_id', $student->id)
            ->where('academic_year_id', $this->academicYearId)
            ->where('is_active', true);

        if (! $paksa && (clone $active)->exists()) {
            return;
        }

        // Pindah sekolah: rombel aktif saat ini di sekolah lain → lepas,
        // lalu tempatkan ulang di rombel sekolah baru.
        if ($paksa) {
            $sudahDiSekolahBaru = (clone $active)->where('study_group_id', $studyGroupId)->exists();
            if ($sudahDiSekolahBaru) {
                return;
            }
            (clone $active)->update(['is_active' => false]);
        }

        $currentCount = StudentClassHistory::where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $this->academicYearId)
            ->where('is_active', true)
            ->count();

        if ($studyGroup->capacity > 0 && $currentCount >= $studyGroup->capacity) {
            $this->errors[] = "Baris {$rowNumber} ({$student->name}): kapasitas {$studyGroup->name} penuh ({$currentCount}/{$studyGroup->capacity}) — penempatan rombel dilewati.";

            return;
        }

        try {
            $history = TransaksiKunci::jalankan(fn () => StudentClassHistory::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'academic_year_id' => $this->academicYearId,
                ],
                [
                    'study_group_id' => $studyGroupId,
                    'is_active' => true,
                    'join_date' => now()->toDateString(),
                    'attendance_number' => $currentCount + 1,
                ]
            ));

            StudentAssignedToRombel::dispatch($history);
        } catch (\Throwable $e) {
            Log::warning('[StudentImport] Gagal menempatkan santri lama ke rombel', [
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{height: ?float, weight: ?float, head_circumference: ?float}
     */
    private function healthData(Collection $row, ?int $shiftFrom = null): array
    {
        return [
            'height' => $this->parseDecimal($this->logicalCell($row, 61, $shiftFrom)),
            'weight' => $this->parseDecimal($this->logicalCell($row, 60, $shiftFrom)),
            'head_circumference' => $this->parseDecimal($this->logicalCell($row, 62, $shiftFrom)),
        ];
    }

    private function syncHealth(Student $student, Collection $row, ?int $shiftFrom = null): bool
    {
        $data = $this->healthData($row, $shiftFrom);

        if (array_filter($data, fn ($value) => $value !== null) === []) {
            return false;
        }

        try {
            $this->healthSync->sync($student, $data, $this->academicYearId);

            return true;
        } catch (\Throwable $e) {
            Log::warning('[StudentImport] Gagal sinkronisasi data UKS', [
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Baca kolom logis. File Dapodik menambahkan kolom "Rombel Saat Ini"
     * sehingga kolom setelahnya bergeser satu. Template lama tidak bergeser.
     */
    private function logicalCell(Collection $row, int $index, ?int $shiftFrom = null): string
    {
        $actual = ($shiftFrom !== null && $index >= $shiftFrom) ? $index + 1 : $index;

        return $this->cell($row, $actual);
    }

    private function cell(Collection $row, int $index): string
    {
        $val = $row->get($index);

        return is_null($val) ? '' : trim((string) $val);
    }

    private function parseRow(Collection $row, ?int $shiftFrom = null): array
    {
        $v = fn (int $i) => $this->logicalCell($row, $i, $shiftFrom);

        return array_filter([
            'school_id' => $this->schoolId,
            'name' => $v(1) ?: null,
            'nis' => $this->identifier($v(2)) ?: null,
            'nisn' => $this->identifier($v(4)) ?: null,
            'gender' => $this->normalizeGender($v(3)),
            'nik' => $this->identifier($v(7)) ?: null,
            'birth_place' => $v(5) ?: null,
            'birth_date' => $this->parseDate($v(6)),
            'religion' => $v(8) ?: 'Islam',
            'address' => $v(9) ?: null,
            'rt' => $v(10) ?: null,
            'rw' => $v(11) ?: null,
            'hamlet' => $v(12) ?: null,
            'postal_code' => $v(15) ?: null,
            'phone' => $v(18) ?: null,
            'mobile_phone' => $v(19) ?: null,
            'email' => $v(20) ?: null,
            'residence_type' => $this->mapResidenceType($v(16)),
            'transportation' => $this->mapTransportation($v(17)),
            'skhun' => $v(21) ?: null,
            'latitude' => $this->parseDecimal($v(57)),
            'longitude' => $this->parseDecimal($v(58)),
            'no_kk' => $v(59) ?: null,
            'distance_to_school' => $this->parseDecimal($v(64)),
            'is_kps_receiver' => $this->mapBool($v(22)),
            'kps_number' => $v(23) ?: null,
            'father_name' => $v(24) ?: null,
            'father_birth_year' => $this->parseInt($v(25)),
            'father_education' => $v(26) ?: null,
            'father_occupation' => $v(27) ?: null,
            'father_income' => $this->parseDecimal($v(28)),
            'father_nik' => $v(29) ?: null,
            'mother_name' => $v(30) ?: null,
            'mother_birth_year' => $this->parseInt($v(31)),
            'mother_education' => $v(32) ?: null,
            'mother_occupation' => $v(33) ?: null,
            'mother_income' => $this->parseDecimal($v(34)),
            'mother_nik' => $v(35) ?: null,
            'guardian_name' => $v(36) ?: null,
            'guardian_birth_year' => $this->parseInt($v(37)),
            'guardian_education' => $v(38) ?: null,
            'guardian_occupation' => $v(39) ?: null,
            'guardian_income' => $this->parseDecimal($v(40)),
            'guardian_nik' => $v(41) ?: null,
            'ujian_national_number' => $v(42) ?: null,
            'certificate_number' => $v(43) ?: null,
            'is_kip_receiver' => $this->mapBool($v(44)),
            'kip_number' => $v(45) ?: null,
            'kip_name' => $v(46) ?: null,
            'kks_number' => $v(47) ?: null,
            'birth_certificate_number' => $v(48) ?: null,
            'bank_name' => $v(49) ?: null,
            'bank_account_number' => $v(50) ?: null,
            'bank_account_name' => $v(51) ?: null,
            'is_pip_eligible' => $this->mapBool($v(52)),
            'pip_reason' => $v(53) ?: null,
            'special_needs' => $this->mapSpecialNeeds($v(54)),
            'previous_school' => $v(55) ?: null,
            'child_number' => $this->parseInt($v(56)),
            'weight' => $this->parseDecimal($v(60)),
            'height' => $this->parseDecimal($v(61)),
            'head_circumference' => $this->parseDecimal($v(62)),
            'sibling_count' => $this->parseInt($v(63)),
            'status' => 'active',
        ], fn ($val) => $val !== null && $val !== '');
    }

    private function normalizeGender(?string $v): ?string
    {
        if (! $v) {
            return null;
        }
        $v = strtoupper(trim($v));

        return in_array($v, ['L', 'P']) ? $v : null;
    }

    private function parseDate(?string $v): ?string
    {
        if (! $v) {
            return null;
        }
        try {
            return Carbon::parse($v)->format('Y-m-d');
        } catch (\Throwable) {
            try {
                return Carbon::createFromFormat('d/m/Y', $v)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }
    }

    private function parseDecimal(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $v = str_replace(',', '.', (string) $v);
        $v = preg_replace('/[^\d.]/', '', $v);

        return $v === '' ? null : (float) $v;
    }

    /**
     * Bersihkan nilai identitas dari apostrof/tab pembawa Excel.
     * Data lama yang tersimpan dengan kutip (mis. "'3143614726")
     * harus tetap bisa dibandingkan dengan angka bersih di file.
     */
    private function identifier(?string $v): string
    {
        $v = (string) $v;
        $v = ltrim($v, "'`\t ");

        return trim($v);
    }

    /**
     * Ubah pesan exception database menjadi petunjuk yang bisa ditindaklanjuti
     * di hasil impor: sebutkan kolom dan nilai yang bentrok, bukan "data tidak valid".
     */
    private function failureHint(\Throwable $e): string
    {
        $message = $e->getMessage();
        $isUnique = stripos($message, 'UNIQUE constraint failed') !== false
            || stripos($message, 'Duplicate entry') !== false
            || stripos($message, 'Integrity constraint violation') !== false;

        if (! $isUnique) {
            return 'periksa format kolom (tanggal/angka/pilihan).';
        }

        $fields = [];
        if (preg_match_all('/(?:students\.)?\b(nisn|nik|nis|school_id)\b/i', $message, $m)) {
            $fields = array_values(array_unique(array_map(fn ($f) => strtolower($f), $m[1])));
        }

        if (in_array('nisn', $fields, true)) {
            return 'NISN sudah terdaftar di database (bentrok dengan data santri lain).';
        }
        if (in_array('nik', $fields, true)) {
            return 'NIK sudah terdaftar di database (bentrok dengan data santri lain).';
        }
        if (in_array('nis', $fields, true)) {
            return 'NIS sudah dipakai santri lain di sekolah ini (termasuk data yang sudah dinonaktifkan).';
        }

        return 'data bentrok dengan santri lain (NISN/NIK/NIS sudah terdaftar).';
    }

    private function parseInt(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $v = preg_replace('/[^\d]/', '', (string) $v);
        if ($v === '' || $v === '0') {
            return null;
        }

        return (int) $v;
    }

    private function mapBool(?string $v): ?bool
    {
        if (! $v) {
            return null;
        }
        $v = strtolower(trim((string) $v));
        if (in_array($v, ['1', 'ya', 'yes', 'true'])) {
            return true;
        }
        if (in_array($v, ['0', 'tidak', 'no', 'false'])) {
            return false;
        }

        return null;
    }

    private function mapSpecialNeeds(?string $v): ?string
    {
        if (! $v) {
            return null;
        }
        $v = strtolower(trim($v));
        $map = [
            'tidak ada' => 'tidak', 'tidak' => 'tidak',
            'tuna daksa' => 'fisik', 'tuna rungu' => 'fisik',
            'tuna netra' => 'fisik', 'tuna grahita' => 'intelektual',
            'tuna laras' => 'mental', 'down syndrome' => 'fisik',
            'autis' => 'mental', 'hiperaktif' => 'mental',
        ];

        return $map[$v] ?? match ($v) {
            'fisik', 'intelektual', 'mental', 'sosial' => $v,
            default => 'tidak',
        };
    }

    private function mapResidenceType(?string $v): ?string
    {
        if (! $v) {
            return null;
        }
        $v = strtolower(trim($v));
        $map = [
            'bersama orang tua' => 'milik_orangtua',
            'milik sendiri' => 'milik_orangtua',
            'kontrak / sewa' => 'sewa',
            'sewa' => 'sewa',
            'kos' => 'sewa',
            'asrama' => 'asrama',
            'pesantren' => 'asrama',
            'panti' => 'panti',
            'lainnya' => 'lainnya',
        ];

        return $map[$v] ?? match ($v) {
            'milik_orangtua', 'sewa', 'asrama', 'panti', 'lainnya' => $v,
            default => 'lainnya',
        };
    }

    private function mapTransportation(?string $v): ?string
    {
        if (! $v) {
            return null;
        }
        $v = strtolower(trim($v));
        $map = [
            'jalan kaki' => 'jalan_kaki',
            'sepeda' => 'sepeda',
            'motor' => 'motor',
            'mobil' => 'mobil',
            'mobil pribadi' => 'mobil',
            'antar jemput' => 'antar_jemput',
            'antar jemput sekolah' => 'antar_jemput',
            'mobil/bus antar jemput' => 'antar_jemput',
            'angkot / mikrolet' => 'angkutan_umum',
            'angkot' => 'angkutan_umum',
            'bus' => 'angkutan_umum',
            'transportasi umum' => 'angkutan_umum',
            'andong/bendi/sado/dokar/delman/becak' => 'angkutan_umum',
            'sepeda motor' => 'motor',
            'ojek' => 'motor',
            'mobil pribadi' => 'mobil',
            'kendaraan pribadi' => 'mobil',
            'bentor' => 'angkutan_umum',
        ];

        // Kolom transportation tidak memiliki nilai 'lainnya'. Jangan kirim
        // nilai di luar enum karena MySQL akan menolak seluruh baris.
        return $map[$v] ?? match ($v) {
            'jalan_kaki', 'sepeda', 'motor', 'mobil',
            'angkutan_umum', 'antar_jemput' => $v,
            default => 'jalan_kaki',
        };
    }

    /**
     * Simpan data Ayah/Ibu/Wali dari file import sebagai mahrom santri.
     * Hanya membuat peran yang belum ada — data lama tidak ditimpa.
     */
    private function createMahroms(Student $student, Collection $row, ?int $shiftFrom = null): int
    {
        $maxMahrom = (int) config('alim.max_mahrom', StudentMahrom::MAX_PER_STUDENT);

        $existingRelationships = StudentMahrom::where('student_id', $student->id)
            ->pluck('relationship')->all();
        $existingCount = StudentMahrom::where('student_id', $student->id)->count();
        $hasPrimary = StudentMahrom::where('student_id', $student->id)
            ->where('is_primary', true)->exists();
        $usedNik = StudentMahrom::where('student_id', $student->id)
            ->whereNotNull('id_number')->pluck('id_number')->all();

        $created = 0;

        foreach ($this->parentRows($row, $shiftFrom) as $parent) {
            $name = trim($parent['name']);
            $phone = trim((string) ($parent['phone'] ?? ''));

            // Sudah ada peran yang sama → jangan duplikasi, tetapi lengkapi
            // nomor HP yang masih kosong dari file terbaru (sinkron kontak).
            if (in_array($parent['relationship'], $existingRelationships, true)) {
                if ($phone !== '') {
                    StudentMahrom::where('student_id', $student->id)
                        ->where('relationship', $parent['relationship'])
                        ->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', ''))
                        ->update(['phone' => mb_substr($phone, 0, 20)]);
                }

                continue;
            }

            if ($existingCount >= $maxMahrom) {
                break;
            }

            if ($name === '') {
                continue;
            }

            $nik = trim($parent['nik']);
            if ($nik !== '' && in_array($nik, $usedNik, true)) {
                $nik = '';
            }

            $notes = array_filter([
                $parent['birth_year'] !== '' ? 'Tahun lahir: '.$parent['birth_year'] : null,
                $parent['education'] !== '' ? 'Pendidikan: '.$parent['education'] : null,
                $parent['occupation'] !== '' ? 'Pekerjaan: '.$parent['occupation'] : null,
            ]);

            StudentMahrom::create([
                'student_id' => $student->id,
                'name' => mb_substr($name, 0, 191),
                'id_number' => $nik !== '' ? mb_substr($nik, 0, 30) : null,
                'relationship' => $parent['relationship'],
                'phone' => $phone !== '' ? mb_substr($phone, 0, 20) : null,
                'is_active' => true,
                'is_primary' => ! $hasPrimary,
                'notes' => $notes ? implode(' · ', $notes) : null,
            ]);

            $hasPrimary = true;
            $existingRelationships[] = $parent['relationship'];
            $existingCount++;
            $created++;

            if ($nik !== '') {
                $usedNik[] = $nik;
            }
        }

        return $created;
    }

    /**
     * Kolom orang tua pada template: Ayah 24-29, Ibu 30-35, Wali 36-41.
     *
     * @return array<int, array<string, string>>
     */
    private function parentRows(Collection $row, ?int $shiftFrom = null): array
    {
        return [
            [
                'relationship' => 'ayah',
                'name' => $this->logicalCell($row, 24, $shiftFrom),
                'birth_year' => $this->logicalCell($row, 25, $shiftFrom),
                'education' => $this->logicalCell($row, 26, $shiftFrom),
                'occupation' => $this->logicalCell($row, 27, $shiftFrom),
                'nik' => $this->logicalCell($row, 29, $shiftFrom),
                'phone' => $this->logicalCell($row, 66, $shiftFrom),
            ],
            [
                'relationship' => 'ibu',
                'name' => $this->logicalCell($row, 30, $shiftFrom),
                'birth_year' => $this->logicalCell($row, 31, $shiftFrom),
                'education' => $this->logicalCell($row, 32, $shiftFrom),
                'occupation' => $this->logicalCell($row, 33, $shiftFrom),
                'nik' => $this->logicalCell($row, 35, $shiftFrom),
                'phone' => $this->logicalCell($row, 67, $shiftFrom),
            ],
            [
                'relationship' => 'wali',
                'name' => $this->logicalCell($row, 36, $shiftFrom),
                'birth_year' => $this->logicalCell($row, 37, $shiftFrom),
                'education' => $this->logicalCell($row, 38, $shiftFrom),
                'occupation' => $this->logicalCell($row, 39, $shiftFrom),
                'nik' => $this->logicalCell($row, 41, $shiftFrom),
                'phone' => $this->logicalCell($row, 68, $shiftFrom),
            ],
        ];
    }

    public function getMahromCount(): int
    {
        return $this->mahromCount;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getDuplicates(): array
    {
        return $this->duplicates;
    }

    public function getUpdatedCount(): int
    {
        return $this->updatedCount;
    }

    public function getUpdated(): array
    {
        return $this->updated;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }
}

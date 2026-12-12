<?php

namespace App\Services\Arsip;

use App\Models\AcademicYear;
use App\Models\DocumentSignature;
use App\Models\NilaiSumatif;
use App\Models\RaporDistributionSetting;
use App\Models\RaporPredicateNote;
use App\Models\RaportRegistration;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\TeacherAdminBook;
use App\Services\ArabicName\ArabicNameResolver;
use App\Services\ArabicName\Contracts\ArabicNameGeneratorContract;
use App\Services\Documents\DocumentSigningService;
use App\Services\Documents\DocumentVisualService;
use App\Services\Documents\SchoolLeaderService;
use App\Services\Ljk\LjkPdfFonts;
use App\Services\Nilai\LegerDatasetService;
use App\Services\RaporSubjectOrderService;
use App\Services\SchoolUnitService;
use App\Services\TahfidzRaporService;
use App\Support\AcademicNilai;
use App\Support\ArabicText;
use App\Support\NilaiRounding;
use App\Support\NoteTemplate;
use App\Support\StudentNameFormatter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Renderer dokumen Rapor (PDF) — SATU sumber untuk:
 *  - cetak per-santri & cetak massal (NilaiKelasController), dan
 *  - arsip dokumen periode (ArsipkanRaporRombelJob).
 *
 * Perilaku identik dengan cetak manual: nilai final SAS disimpan ke
 * raport_registrations HANYA untuk TA aktif (TA arsip tidak pernah ditulis).
 */
class RaporPdfService
{
    public const BAHASA_ID = 'id';

    public const BAHASA_AR = 'ar';

    /** Satu lembar berisi dua bahasa: Indonesia (kiri) dan Arab (kanan). */
    public const BAHASA_BILINGUAL = 'id-ar';

    /**
     * Normalisasi kode bahasa dari request.
     */
    public static function normalizeBahasa(?string $bahasa): string
    {
        return in_array($bahasa, [self::BAHASA_AR, self::BAHASA_BILINGUAL], true)
            ? $bahasa
            : self::BAHASA_ID;
    }

    /**
     * Label dokumen per bahasa. Teks Arab di-shape saat dirender oleh view.
     *
     * @return array<string, string>
     */
    public function labels(string $bahasa): array
    {
        if ($bahasa === self::BAHASA_AR) {
            return [
                'title_sts' => 'تقرير نتائج التعلم لمنتصف الفصل الدراسي',
                'title_sas' => 'كشف درجات أعمال السنة',
                'nama' => 'الاسم',
                'semester' => 'المستوى',
                'semester_ganjil' => ' الأول',
                'semester_genap' => ' الثاني',
                'kelas' => 'الفصل',
                'tahun_ajaran' => 'السنة الدراسية',
                'nis_nisn' => 'رقم الطالب / رقم الهوية',
                'no' => 'الرقم',
                'mapel' => 'المادة الدراسية',
                'kktp' => 'الحد الأدنى',
                'bobot' => 'الوزن',
                'nilai' => 'الدرجة',
                'jumlah_bobot_nilai' => 'حاصل الضرب',
                'total_bobot' => 'مجموع الأوزان',
                'nilai_tertimbang' => 'مجموع الدرجات الموزونة',
                'keterangan' => 'الملاحظة',
                'jumlah_nilai' => 'مجموع الدرجات',
                'predikat' => 'التقدير',
                'rata_rata' => 'المعدل',
                'catatan_kehadiran' => 'ملاحظات الحضور',
                'catatan_wali' => 'ملاحظات ولي الفصل',
                'catatan_umum' => 'ملاحظات عامة',
                'sakit' => 'المرض',
                'izin' => 'الإذن',
                'alpa' => 'الغياب',
                'hari' => 'يوم',
                'orang_tua' => 'الوالد / الولي',
                'wali_kelas' => 'ولي الفصل',
                'mengetahui_kepala' => 'مدير المدرسة',
                'nip' => 'NUPY.',
                'halaman' => 'الصفحة',
                'dari' => 'من',
                'tanggal' => 'التاريخ',
                'diberikan_di' => 'حرر',
            ];
        }

        return [
            'title_sts' => 'Laporan Hasil Belajar Tengah Semester',
            'title_sas' => 'Laporan Hasil Belajar Akhir Semester',
            'nama' => 'Nama',
            'semester' => 'Semester',
            'semester_ganjil' => 'Ganjil',
            'semester_genap' => 'Genap',
            'kelas' => 'Kelas',
            'tahun_ajaran' => 'Tahun Ajaran',
            'nis_nisn' => 'NIS / NISN',
            'no' => 'No',
            'mapel' => 'Mata Pelajaran',
            'kktp' => 'KKTP',
            'bobot' => 'Bobot',
            'nilai' => 'Nilai',
            'jumlah_bobot_nilai' => 'Jumlah (Bobot × Nilai)',
            'total_bobot' => 'Jumlah Bobot',
            'nilai_tertimbang' => 'Jumlah (Bobot × Nilai)',
            'keterangan' => 'Keterangan',
            'jumlah_nilai' => 'Jumlah Nilai',
            'predikat' => 'Predikat',
            'rata_rata' => 'Nilai Rata-Rata',
            'catatan_kehadiran' => 'Catatan Kehadiran',
            'catatan_wali' => 'Catatan Wali Kelas',
            'catatan_umum' => 'Catatan Umum',
            'sakit' => 'Sakit',
            'izin' => 'Izin',
            'alpa' => 'Alpa',
            'hari' => 'Hari',
            'orang_tua' => 'Orang Tua / Wali',
            'wali_kelas' => 'Wali Kelas',
            'mengetahui_kepala' => 'Kepala Sekolah',
            'nip' => 'NUPY.',
            'halaman' => 'Halaman',
            'dari' => 'dari',
            'tanggal' => 'Tanggal',
            'diberikan_di' => 'Diberikan di',
        ];
    }

    /**
     * Mapel + buku yang dipakai rapor, sudah difilter dan diurutkan
     * berdasarkan pengaturan rapor TINGKAT (Peta Kurikulum).
     *
     * Urutan cetak persis mengikuti nomor urut Peta Kurikulum. Mapel yang tidak
     * punya baris di Peta tidak dicetak (tidak bisa diatur urutannya). Daftar
     * mapel juga berasal dari tingkat, bukan dari rombel, sehingga semua rombel
     * di tingkat yang sama mencetak susunan yang sama.
     *
     * @return array{0: Collection, 1: Collection}
     */
    private function subjectBooks(
        ?string $schoolId,
        string $studyGroupId,
        string $selectedAyId,
        string $selectedSem,
    ): array {
        $gradeLevelId = StudyGroup::query()->whereKey($studyGroupId)->value('grade_level_id');
        $peminatan = StudyGroup::query()->whereKey($studyGroupId)->value('peminatan');

        $subjectMap = TeacherAdminBook::with('subject')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSem)
            ->get()
            ->groupBy('subject_id')
            ->map(fn ($books, $subjectId) => $books->first())
            ->values()
            ->pluck('subject')
            ->filter()
            ->values();

        $orderService = app(RaporSubjectOrderService::class);

        // Kelas 11 & 12: mapel bertanda jurusan hanya ikut bila jurusannya
        // sama dengan jurusan rombel. Tanpa ini, mapel jurusan lain ikut
        // tercetak (mis. mapel jurusan Bahasa muncul di rapor rombel IPA).
        $subjectMap = $orderService->filterByTrack($subjectMap, $gradeLevelId, $selectedAyId, $peminatan);
        $subjectMap = $orderService->sortSubjects($subjectMap, $gradeLevelId, $selectedAyId, $peminatan);

        // Kelas 11 & 12 memakai daftar per rombel (penjurusan), tingkat lain per tingkat.
        $reportSubjectIds = $orderService->reportSubjectIds($schoolId, $selectedAyId, $selectedSem, $gradeLevelId, $studyGroupId);

        if ($reportSubjectIds !== null) {
            $subjectMap = $subjectMap
                ->filter(fn ($subject) => in_array($subject->id, $reportSubjectIds, true))
                ->values();
        }

        $bookMap = $subjectMap->mapWithKeys(fn ($s) => [
            $s->id => TeacherAdminBook::with('subject', 'kktp')
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('subject_id', $s->id)
                ->where('study_group_id', $studyGroupId)
                ->where('academic_year_id', $selectedAyId)
                ->where('semester', $selectedSem)
                ->first(),
        ]);

        return [$subjectMap, $bookMap];
    }

    /**
     * Mapel yang tercetak di rapor rombel ini.
     *
     * Hanya mapel milik TINGKAT/JURUSAN rombel yang ikut (punya baris di Peta
     * Kurikulum). Buku aktif yang tidak punya baris Peta — mis. mapel tingkat
     * lain yang belum dilepas, atau mapel yang belum disusun di Peta — tidak
     * ditampilkan agar daftar tidak bercampur dengan mapel yang bukan miliknya.
     *
     * @return Collection
     */
    public function availableSubjects(
        ?string $schoolId,
        StudyGroup $studyGroup,
        string $selectedAyId,
        string $selectedSem,
    ) {
        // Semua mapel yang punya buku aktif — termasuk yang sedang tidak
        // dicentang, agar form pengaturan rapor tetap bisa mencentangnya.
        $subjects = TeacherAdminBook::with('subject')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('study_group_id', $studyGroup->id)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSem)
            ->get()
            ->groupBy('subject_id')
            ->map(fn ($books) => $books->first())
            ->values()
            ->pluck('subject')
            ->filter()
            ->values();

        $order = app(RaporSubjectOrderService::class);

        // filterByTrack lalu sortSubjects: yang bertahan hanya mapel yang punya
        // baris Peta dan sesuai jurusan rombel.
        $subjects = $order->filterByTrack($subjects, $studyGroup->grade_level_id, $selectedAyId, $studyGroup->peminatan);

        return $order->sortSubjects($subjects, $studyGroup->grade_level_id, $selectedAyId, $studyGroup->peminatan);
    }

    /**
     * Ringkasan nilai/predikat/peringkat untuk tabel daftar santri.
     * Nilai dihitung dari mapel yang dicetak rapor tingkat ini (nilai akhir SAS).
     *
     * @param  iterable<int, Student>  $students
     * @return array<string, array{nilai: float|null, predikat: string, rank: int|null}>
     */
    public function summariesForStudents(
        ?string $schoolId,
        StudyGroup $studyGroup,
        string $selectedAyId,
        string $selectedSem,
        string $jenis,
        iterable $students,
    ): array {
        [$subjectMap, $bookMap] = $this->subjectBooks(
            $schoolId, $studyGroup->id, $selectedAyId, $selectedSem
        );

        $bobotMap = $this->bobotMap($studyGroup->grade_level_id, $selectedAyId, $subjectMap->pluck('id')->all());

        // Nilai tampil dibulatkan sesuai pengaturan sekolah (sama dengan leger),
        // bukan dibiarkan berkoma, agar rapor & leger tidak berbeda angka.
        $nilaiRounding = NilaiRounding::forSchool($schoolId);
        $nilaiDecimals = 1;

        $students = collect($students)->filter(fn ($s) => $s instanceof Student)->values();
        $studentIds = $students->pluck('id')->all();

        $nilaiRows = NilaiSumatif::query()
            ->whereIn('admin_book_id', $bookMap->pluck('id'))
            ->whereIn('student_id', $studentIds)
            ->where('semester', $selectedSem)
            ->get()
            ->groupBy('student_id');

        $tahfidz = app(TahfidzRaporService::class);
        $summaries = [];

        foreach ($students as $student) {
            $nilaiMap = $nilaiRows->get($student->id, collect())->keyBy('admin_book_id');
            $total = 0.0;
            $count = 0;
            $totalBobot = 0.0;
            $tertimbang = 0.0;

            foreach ($subjectMap as $subject) {
                $book = $bookMap[$subject->id] ?? null;
                if (! $book) {
                    continue;
                }

                $score = $tahfidz->scoreFor(
                    $student->id,
                    $book,
                    $selectedAyId,
                    $selectedSem,
                    $jenis,
                    $nilaiMap[$book->id] ?? null,
                );

                // Sebelum SAS diisi, tampilkan nilai STS sebagai ringkasan sementara
                // agar tabel data tidak kosong saat guru baru menyiapkan rapor.
                if ($score === null && $jenis === 'sas') {
                    $score = $tahfidz->scoreFor(
                        $student->id,
                        $book,
                        $selectedAyId,
                        $selectedSem,
                        'sts',
                        $nilaiMap[$book->id] ?? null,
                    );
                }

                if ($score !== null) {
                    $score = (float) NilaiRounding::round((float) $score, $nilaiRounding, $nilaiDecimals);
                    $bobot = (float) ($bobotMap[$subject->id] ?? 0);
                    $total += $score;
                    $count++;
                    $totalBobot += $bobot;
                    $tertimbang += $bobot * $score;
                }
            }

            $average = $totalBobot > 0
                ? NilaiRounding::round($tertimbang / $totalBobot, $nilaiRounding, $nilaiDecimals)
                : ($count > 0 ? NilaiRounding::round($total / $count, $nilaiRounding, $nilaiDecimals) : null);
            $summaries[$student->id] = [
                'nilai' => $average,
                'predikat' => AcademicNilai::predikat($average),
                'rank' => null,
            ];
        }

        $rank = 1;
        foreach (collect($summaries)->filter(fn ($row) => $row['nilai'] !== null)->sortByDesc('nilai') as $studentId => $row) {
            $summaries[$studentId]['rank'] = $rank++;
        }

        return $summaries;
    }

    /**
     * @return array<string, mixed> peta studentId => data santri (format view rapor)
     */
    public function buildSantriData(
        ?string $schoolId,
        StudyGroup $studyGroup,
        ?AcademicYear $selectedAy,
        string $selectedAyId,
        string $selectedSem,
        string $jenis,
        Student $student,
        ?string $studentNameCase = null,
        int $rataDecimals = 0,
    ): array {
        $studentId = $student->id;
        $studyGroupId = $studyGroup->id;

        [$subjectMap, $bookMap] = $this->subjectBooks(
            $schoolId, $studyGroupId, $selectedAyId, $selectedSem
        );

        $bobotMap = $this->bobotMap($studyGroup->grade_level_id, $selectedAyId, $subjectMap->pluck('id')->all());

        // Pembulatan tampilan mengikuti pengaturan sekolah (leger & rapor sama).
        $nilaiRounding = NilaiRounding::forSchool($schoolId);
        $nilaiDecimals = 1;

        // Rata-rata rapor punya format sendiri (pengaturan tata letak): tetap
        // memakai aturan pembulatan sekolah, hanya jumlah desimalnya berbeda.
        // Mode DECIMAL supaya 2 desimal tidak ikut dibulatkan ke bulat.
        $rataDecimals = RaporDistributionSetting::normalizeRataDecimals($rataDecimals);
        $rataRounding = $rataDecimals === 2 ? NilaiRounding::DECIMAL : $nilaiRounding;

        $nilaiMap = [];
        $studentNilaiRows = NilaiSumatif::whereIn('admin_book_id', $bookMap->pluck('id'))
            ->where('student_id', $studentId)
            ->where('semester', $selectedSem)
            ->get();

        foreach ($studentNilaiRows as $n) {
            $nilaiMap[$n->admin_book_id] = $n;
        }

        // Catatan kehadiran memakai rekap yang SAMA dengan leger: S = hadir +
        // terlambat, I = izin + sakit, A = alpa, dan angka rekap yang diisi
        // manual di leger (admin_leger_presensi) menang atas absensi harian.
        // Absensi harian menyimpan status "hadir/terlambat/izin/sakit/alpa",
        // bukan huruf "S/I/A", sehingga hitungan lama selalu nol dan rapor
        // menampilkan "—" walau absensi maupun leger sudah terisi.
        $presensiRekap = app(LegerDatasetService::class)
            ->presensiMap((string) $studyGroupId, (string) $selectedAyId, (string) $selectedSem)[$studentId] ?? null;

        $sCount = $presensiRekap['s'] ?? null;
        $iCount = $presensiRekap['i'] ?? null;
        $aCount = $presensiRekap['a'] ?? null;

        $mapelRows = [];
        $jumlahNilai = 0;
        $jumlahMapel = 0;
        $jumlahBobot = 0.0;
        $bobotTerisi = 0.0;
        $jumlahTertimbang = 0.0;

        foreach ($subjectMap as $idx => $subject) {
            $book = $bookMap[$subject->id] ?? null;
            $n = $book ? ($nilaiMap[$book->id] ?? null) : null;
            $nilai = $book
                ? app(TahfidzRaporService::class)->scoreFor($studentId, $book, $selectedAyId, $selectedSem, $jenis, $n)
                : AcademicNilai::resolveTampil($jenis, $n);

            // Angka cetak dibulatkan sesuai pengaturan sekolah; total & rata-rata
            // dihitung dari angka yang tampil agar kolom tidak bertentangan.
            $nilai = NilaiRounding::round($nilai, $nilaiRounding, $nilaiDecimals);

            $bobot = (float) ($bobotMap[$subject->id] ?? 0);
            $jumlahBobot += $bobot;

            if ($nilai !== null) {
                $jumlahNilai += $nilai;
                $jumlahMapel++;
                $bobotTerisi += $bobot;
                $jumlahTertimbang += $bobot * $nilai;
            }

            $mapelRows[] = [
                'no' => $idx + 1,
                'mapel' => $subject->name,
                // Rapor Arab: nama mapel tanpa harakat agar tidak memecah
                // penyambungan huruf saat di-shape oleh Dompdf.
                'mapel_ar' => ArabicText::stripHarakat(
                    app(ArabicNameResolver::class)->subjectName($subject)
                ),
                'kkm' => AcademicNilai::kkmLabel($book),
                'bobot' => $this->formatBobot($bobot),
                'nilai' => NilaiRounding::format($nilai, $nilaiRounding, $nilaiDecimals, ''),
                'jumlah' => $nilai !== null
                    ? NilaiRounding::formatTrimmed($bobot * $nilai, NilaiRounding::DECIMAL, $nilaiDecimals, '')
                    : '',
                'keterangan' => AcademicNilai::keterangan($nilai, $book),
            ];
        }

        // SAS memakai rata-rata berbobot (Σ bobot×nilai ÷ Σ bobot).
        // Bila bobot belum tersedia sama sekali, kembali ke rata-rata biasa.
        $rata = null;
        if ($jenis === 'sas' && $bobotTerisi > 0) {
            $rata = NilaiRounding::round($jumlahTertimbang / $bobotTerisi, $rataRounding, $rataDecimals);
        } elseif ($jumlahMapel > 0) {
            $rata = NilaiRounding::round($jumlahNilai / $jumlahMapel, $rataRounding, $rataDecimals);
        }
        $predikat = AcademicNilai::predikat($rata);

        $registration = RaportRegistration::where('student_id', $studentId)
            ->where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSem)
            ->first();

        $catatanWali = $registration?->homeroom_note;
        $catatanWaliAr = $registration?->homeroom_note_ar;

        // Catatan per predikat (per rombel) dipakai bila catatan wali kosong.
        $catatanPredikat = RaporPredicateNote::mapFor(
            (string) $studyGroupId,
            (string) $selectedAyId,
            (string) $selectedSem,
        )[$predikat] ?? null;

        $catatanPredikatAr = RaporPredicateNote::mapForArabic(
            (string) $studyGroupId,
            (string) $selectedAyId,
            (string) $selectedSem,
        )[$predikat] ?? null;

        // Final score & predikat hanya disimpan untuk dokumen SAS (nilai akhir) pada TA aktif
        // — cetak/arsip TA arsip tidak menulis apa pun ke data periode lama.
        if ($jenis === 'sas') {
            $activeYearId = AcademicYear::where('is_active', true)->value('id');
            $isArchivedAy = $activeYearId && (string) $selectedAyId !== (string) $activeYearId;

            if (! $isArchivedAy) {
                RaportRegistration::updateOrCreate(
                    [
                        'student_id' => $studentId,
                        'study_group_id' => $studyGroupId,
                        'academic_year_id' => $selectedAyId,
                        'semester' => $selectedSem,
                    ],
                    [
                        'final_score' => $rata,
                        'predicate' => $predikat,
                    ]
                );
            }
        }

        $namaAr = filled($student->name_ar)
            ? $student->name_ar
            : (app(ArabicNameResolver::class)->studentName($student)
                ?? app(ArabicNameGeneratorContract::class)->generate($student->name));

        // Placeholder {nama} diisi saat cetak: nama Latin untuk catatan Indonesia,
        // nama Arab untuk catatan Arab.
        // Format nama mengikuti pengaturan sekolah. Dipakai juga untuk
        // placeholder {nama} pada catatan agar isi catatan tidak berbeda
        // dari nama yang tercetak.
        $namaTampil = StudentNameFormatter::format($student->name, $studentNameCase);

        $catatanWali = NoteTemplate::render($catatanWali, $namaTampil);
        $catatanWaliAr = NoteTemplate::render($catatanWaliAr, $namaAr);
        $catatanPredikat = NoteTemplate::render($catatanPredikat, $namaTampil);
        $catatanPredikatAr = NoteTemplate::render($catatanPredikatAr, $namaAr);

        return [
            $studentId => [
                'Nama' => $namaTampil,
                'NamaAr' => $namaAr,
                'NIS' => $student->nis ?? '-',
                'NISN' => $student->nisn ?? '-',
                'Kelas' => $studyGroup->name,
                'KelasAr' => ArabicText::className($studyGroup->name),
                'Semester' => ucfirst($selectedSem),
                'TahunAjaran' => $selectedAy?->name ?? '-',
                'Jenis' => $jenis,
                'Mapel' => $mapelRows,
                'Jumlah' => $jumlahMapel > 0
                    ? NilaiRounding::formatTrimmed($jumlahNilai, NilaiRounding::DECIMAL, $nilaiDecimals, '-')
                    : '-',
                'JumlahBobot' => $this->formatBobot($jumlahBobot),
                'JumlahTertimbang' => $jumlahMapel > 0
                    ? NilaiRounding::formatTrimmed($jumlahTertimbang, NilaiRounding::DECIMAL, $nilaiDecimals, '-')
                    : '-',
                'Rata' => NilaiRounding::format($rata, $rataRounding, $rataDecimals, '-'),
                'Predikat' => $predikat,
                'Sakit' => $sCount,
                'Izin' => $iCount,
                'Alpa' => $aCount,
                'CatatanWali' => $catatanWali,
                'CatatanWaliAr' => $catatanWaliAr,
                'CatatanPredikat' => $catatanPredikat,
                'CatatanPredikatAr' => $catatanPredikatAr,
            ],
        ];
    }

    /**
     * Bobot efektif per subject_id: override manual (study_group_subjects.bobot),
     * atau JP rombel (weekly_hours) sebagai default.
     *
     * @param  array<int, string>  $subjectIds
     * @return array<string, float>
     */
    /**
     * Bobot rapor per mapel — dibaca dari TINGKAT (Peta Kurikulum), sehingga
     * semua rombel mencetak bobot yang sama. Kosong = JP ÷ 2.
     */
    private function bobotMap(?string $gradeLevelId, string $selectedAyId, array $subjectIds): array
    {
        $subjectIds = array_values(array_filter($subjectIds));

        if ($subjectIds === [] || ! $gradeLevelId) {
            return [];
        }

        return app(RaporSubjectOrderService::class)
            ->bobotForGradeLevel($gradeLevelId, $selectedAyId, $subjectIds);
    }

    /**
     * Tampilkan bobot tanpa nol desimal yang tidak perlu: 2 → "2", 2,5 → "2.5".
     */
    private function formatBobot(float $bobot): string
    {
        $text = rtrim(rtrim(number_format($bobot, 2, '.', ''), '0'), '.');

        return $text === '' || $text === '-' ? '0' : $text;
    }

    /**
     * Nama Arab dari field tersimpan, atau transliterasi best-effort dari nama Latin.
     */
    private function arabicName(?string $stored, ?string $latin): ?string
    {
        if (filled($stored)) {
            return $stored;
        }

        if (! filled($latin)) {
            return null;
        }

        return app(ArabicNameGeneratorContract::class)->generate($latin);
    }

    /**
     * Buang gelar/awalan akademik dari nama agar rapor Arab menampilkan nama
     * bersih. Contoh: "Gunawan Trianto, M.Pd." → "Gunawan Trianto".
     */
    private function withoutDegrees(?string $name): ?string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        $tokens = [
            'S.Pd', 'M.Pd', 'S.Pd.I', 'M.Pd.I', 'S.Ag', 'M.Ag', 'S.Th', 'M.Th',
            'S.E', 'M.M', 'S.Kom', 'M.Kom', 'S.H', 'M.H', 'S.Ak', 'M.Si',
            'S.T', 'M.T', 'S.S', 'M.A', 'S.Sos', 'M.Sos', 'S.IP', 'M.IP',
            'S.Psi', 'M.Psi', 'S.Farm', 'M.Farm', 'S.Ked', 'M.Ked',
            'S.Kep', 'M.Kep', 'Ners', 'Bd', 'Amd', 'Ph.D', 'Drs', 'Dra',
            'Dr', 'Prof', 'Ir', 'Hj', 'H',
        ];

        $pattern = '/(?<![\p{L}])('.implode('|', array_map(
            static fn (string $token) => preg_quote($token, '/'),
            $tokens
        )).')\.?(?![\p{L}])/iu';

        $name = preg_replace($pattern, ' ', $name) ?? $name;
        $name = preg_replace('/\s*,\s*(?=,|$)/u', '', $name) ?? $name;
        $name = preg_replace('/\s*,\s*/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return trim($name, " \t\n\r\0\x0B,.");
    }

    /**
     * HTML rapor satu santri (dipakai untuk PDF & pengujian konten).
     */
    public function renderHtml(
        ?string $schoolId,
        StudyGroup $studyGroup,
        ?AcademicYear $selectedAy,
        string $selectedAyId,
        string $selectedSem,
        string $jenis,
        Student $student,
        string $bahasa = self::BAHASA_ID,
        ?array $layout = null,
        array $verificationByStudent = [],
    ): string {
        $bahasa = self::normalizeBahasa($bahasa);
        $isBilingual = $bahasa === self::BAHASA_BILINGUAL;

        $distributionSetting = RaporDistributionSetting::forContext($studyGroup->school_id, $selectedAyId, $selectedSem);
        $layoutSetting = RaporDistributionSetting::forContext(
            $studyGroup->school_id, $selectedAyId, $selectedSem, $studyGroup->grade_level_id
        );
        $layoutExplicit = $layout !== null;
        $layout = $layout ?? ($layoutSetting?->variantLayoutSettings($jenis, $bahasa) ?? RaporDistributionSetting::defaultLayout());
        LjkPdfFonts::useArabicFont($layout['arabic_font'] ?? null);
        $santri = $this->buildSantriData(
            $schoolId, $studyGroup, $selectedAy, $selectedAyId, $selectedSem, $jenis, $student,
            $layoutSetting?->student_name_case ?? $distributionSetting?->student_name_case,
            (int) ($layout['rata_decimals'] ?? 0),
        );

        $resolver = app(ArabicNameResolver::class);
        $ownerSchool = app(SchoolUnitService::class)->dataOwnerSchool($studyGroup->school_id) ?? $studyGroup->school;

        // Nama kepala sekolah berbahasa Arab khusus dokumen (pengaturan rapor).
        $documentLeaderNameAr = $ownerSchool?->document_visual_settings['leader_ar'] ?? null;
        $withDegrees = (bool) ($layout['arabic_leader_with_degrees'] ?? false);
        $leader = app(SchoolLeaderService::class)->forSchool($ownerSchool);

        $waliNameLatin = $studyGroup->homeroomDisplayName() ?? $studyGroup->homeroomTeacher?->name;
        $waliNameArStored = $studyGroup->homeroomDisplayNameAr() ?? $studyGroup->homeroomTeacher?->name_ar;
        $kspNameLatin = $withDegrees
            ? ($leader['display_name'] ?? $ownerSchool?->principal_full_name)
            : ($leader['name'] ?? $ownerSchool?->principal_full_name);
        $kspNameArStored = $documentLeaderNameAr ?? $ownerSchool?->principal_name_ar;

        return view($isBilingual ? 'nilai-kelas.rapor-cetak-bilingual' : 'nilai-kelas.rapor-cetak', [
            'santri' => $santri,
            'studyGroup' => $studyGroup,
            'kopBase64' => $this->schoolKopBase64($ownerSchool),
            'bahasa' => $isBilingual ? self::BAHASA_ID : $bahasa,
            'labels' => $this->labels($isBilingual ? self::BAHASA_ID : $bahasa),
            'labelsId' => $this->labels(self::BAHASA_ID),
            'labelsAr' => $this->labels(self::BAHASA_AR),
            'distributionDate' => $distributionSetting?->distribution_date,
            'distributionCity' => $distributionSetting?->city,
            'distributionNote' => $distributionSetting?->notes,
            'layout' => $layout,
            'layoutVariantCustomized' => $layoutExplicit
                || ($layoutSetting?->hasVariantLayout($jenis, $bahasa) ?? false),
            'ttdKspBase64' => $this->imageDataUri($ownerSchool?->ttd_ksp_path),
            'stampBase64' => $this->imageDataUri($ownerSchool?->stamp_path),
            'ttdWaliBase64' => $this->imageDataUri($studyGroup->homeroomTeacher?->ttd_path),
            'waliName' => $studyGroup->homeroomDisplayName(),
            // Nama Arab khusus rombel menang; bila kosong, nama GTK Arab,
            // lalu transliterasi otomatis dari nama yang tercetak. Gelar
            // dibuang kecuali pengaturan memintanya ditampilkan.
            'waliNameAr' => $this->arabicName(
                $withDegrees ? $waliNameArStored : $this->withoutDegrees($waliNameArStored),
                $withDegrees ? $waliNameLatin : $this->withoutDegrees($waliNameLatin)
            ),
            // Nama Arab khusus dokumen (pengaturan rapor) menang; bila kosong,
            // nama Arab sekolah, lalu transliterasi otomatis.
            'kspNameAr' => $this->arabicName(
                $withDegrees ? $kspNameArStored : $this->withoutDegrees($kspNameArStored),
                $withDegrees ? $kspNameLatin : $this->withoutDegrees($kspNameLatin)
            ),
            'verificationByStudent' => $verificationByStudent,
            'principal' => $leader,
            'hideTtdStamp' => ($layout['show_qr'] ?? false)
                && in_array(config('documents.modes.rapor', 'qr'), ['qr', 'pades'], true),
        ])->render();
    }

    /**
     * PDF rapor satu santri (bytes).
     */
    public function renderSingle(
        ?string $schoolId,
        StudyGroup $studyGroup,
        ?AcademicYear $selectedAy,
        string $selectedAyId,
        string $selectedSem,
        string $jenis,
        Student $student,
        string $bahasa = self::BAHASA_ID,
    ): string {
        $layoutSetting = RaporDistributionSetting::forContext(
            $studyGroup->school_id, $selectedAyId, $selectedSem, $studyGroup->grade_level_id
        );
        $layout = $layoutSetting?->variantLayoutSettings($jenis, $bahasa) ?? RaporDistributionSetting::defaultLayout();
        LjkPdfFonts::useArabicFont($layout['arabic_font'] ?? null);
        $verification = $this->issueVerification($studyGroup, $selectedAyId, $selectedSem, $jenis, $student);
        $pdf = $this->renderPdf($this->renderHtml(
            $schoolId, $studyGroup, $selectedAy, $selectedAyId, $selectedSem, $jenis, $student, $bahasa, $layout,
            $verification ? [$student->id => $verification] : []
        ), (string) $layout['paper_size']);

        if ($verification) {
            app(DocumentSigningService::class)->finalize($verification['document'], $pdf);
        }

        return $pdf;
    }

    /**
     * PDF rapor massal (satu berkas, satu halaman per santri).
     *
     * @param  iterable<int, Student>  $students
     */
    public function renderMassal(
        ?string $schoolId,
        StudyGroup $studyGroup,
        ?AcademicYear $selectedAy,
        string $selectedAyId,
        string $selectedSem,
        string $jenis,
        iterable $students,
        string $bahasa = self::BAHASA_ID,
    ): string {
        $bahasa = self::normalizeBahasa($bahasa);
        $isBilingual = $bahasa === self::BAHASA_BILINGUAL;

        $distributionSetting = RaporDistributionSetting::forContext($studyGroup->school_id, $selectedAyId, $selectedSem);
        $layoutSetting = RaporDistributionSetting::forContext(
            $studyGroup->school_id, $selectedAyId, $selectedSem, $studyGroup->grade_level_id
        );
        $students = collect($students)->filter(fn ($student) => $student instanceof Student)->values();
        $santri = [];
        $rataDecimals = (int) (($layoutSetting?->variantLayoutSettings($jenis, $bahasa)
            ?? RaporDistributionSetting::defaultLayout())['rata_decimals'] ?? 0);

        foreach ($students as $student) {
            if (! $student instanceof Student) {
                continue;
            }

            $santri += $this->buildSantriData(
                $schoolId, $studyGroup, $selectedAy, $selectedAyId, $selectedSem, $jenis, $student,
                $layoutSetting?->student_name_case ?? $distributionSetting?->student_name_case,
                $rataDecimals,
            );
        }

        $layout = $layoutSetting?->variantLayoutSettings($jenis, $bahasa) ?? RaporDistributionSetting::defaultLayout();
        LjkPdfFonts::useArabicFont($layout['arabic_font'] ?? null);

        $verificationByStudent = [];
        foreach ($students as $student) {
            if (! $student instanceof Student) {
                continue;
            }
            $verification = $this->issueVerification($studyGroup, $selectedAyId, $selectedSem, $jenis, $student);
            if ($verification) {
                $verificationByStudent[$student->id] = $verification;
            }
        }

        $resolver = app(ArabicNameResolver::class);
        $ownerSchool = app(SchoolUnitService::class)->dataOwnerSchool($studyGroup->school_id) ?? $studyGroup->school;

        // Nama kepala sekolah berbahasa Arab khusus dokumen (pengaturan rapor).
        $documentLeaderNameAr = $ownerSchool?->document_visual_settings['leader_ar'] ?? null;
        $withDegrees = (bool) ($layout['arabic_leader_with_degrees'] ?? false);
        $leader = app(SchoolLeaderService::class)->forSchool($ownerSchool);
        $waliNameLatin = $studyGroup->homeroomDisplayName() ?? $studyGroup->homeroomTeacher?->name;
        $waliNameArStored = $studyGroup->homeroomDisplayNameAr() ?? $studyGroup->homeroomTeacher?->name_ar;
        $kspNameLatin = $withDegrees
            ? ($leader['display_name'] ?? $ownerSchool?->principal_full_name)
            : ($leader['name'] ?? $ownerSchool?->principal_full_name);
        $kspNameArStored = $documentLeaderNameAr ?? $ownerSchool?->principal_name_ar;

        $html = view($isBilingual ? 'nilai-kelas.rapor-cetak-bilingual' : 'nilai-kelas.rapor-cetak', [
            'santri' => $santri,
            'studyGroup' => $studyGroup,
            'kopBase64' => $this->schoolKopBase64($ownerSchool),
            'bahasa' => $isBilingual ? self::BAHASA_ID : $bahasa,
            'labels' => $this->labels($isBilingual ? self::BAHASA_ID : $bahasa),
            'labelsId' => $this->labels(self::BAHASA_ID),
            'labelsAr' => $this->labels(self::BAHASA_AR),
            'distributionDate' => $distributionSetting?->distribution_date,
            'distributionCity' => $distributionSetting?->city,
            'distributionNote' => $distributionSetting?->notes,
            'layout' => $layout,
            'layoutVariantCustomized' => $layoutSetting?->hasVariantLayout($jenis, $bahasa) ?? false,
            'ttdKspBase64' => $this->imageDataUri($ownerSchool?->ttd_ksp_path),
            'stampBase64' => $this->imageDataUri($ownerSchool?->stamp_path),
            'ttdWaliBase64' => $this->imageDataUri($studyGroup->homeroomTeacher?->ttd_path),
            'waliName' => $studyGroup->homeroomDisplayName(),
            // Nama Arab khusus rombel menang; bila kosong, nama GTK Arab,
            // lalu transliterasi otomatis dari nama yang tercetak. Gelar
            // dibuang kecuali pengaturan memintanya ditampilkan.
            'waliNameAr' => $this->arabicName(
                $withDegrees ? $waliNameArStored : $this->withoutDegrees($waliNameArStored),
                $withDegrees ? $waliNameLatin : $this->withoutDegrees($waliNameLatin)
            ),
            // Nama Arab khusus dokumen (pengaturan rapor) menang; bila kosong,
            // nama Arab sekolah, lalu transliterasi otomatis.
            'kspNameAr' => $this->arabicName(
                $withDegrees ? $kspNameArStored : $this->withoutDegrees($kspNameArStored),
                $withDegrees ? $kspNameLatin : $this->withoutDegrees($kspNameLatin)
            ),
            'verificationByStudent' => $verificationByStudent,
            'principal' => $leader,
            'hideTtdStamp' => ($layout['show_qr'] ?? false)
                && in_array(config('documents.modes.rapor', 'qr'), ['qr', 'pades'], true),
        ])->render();

        $pdf = $this->renderPdf($html, (string) $layout['paper_size']);

        foreach ($verificationByStudent as $verification) {
            app(DocumentSigningService::class)->finalize($verification['document'], $pdf);
        }

        return $pdf;
    }

    /**
     * @return array{document: DocumentSignature, token: string, url: string, qr_data_uri: string}|null
     */
    private function issueVerification(
        StudyGroup $studyGroup,
        string $selectedAyId,
        string $selectedSem,
        string $jenis,
        Student $student,
    ): ?array {
        try {
            $ownerSchool = app(SchoolUnitService::class)->dataOwnerSchool($studyGroup->school_id) ?? $studyGroup->school;
            $mode = app(DocumentVisualService::class)->modeForPrinting($studyGroup->school, 'rapor');

            if ($mode === 'visual') {
                return null;
            }

            $leader = app(SchoolLeaderService::class)->forSchool($ownerSchool);
            $signers = [];

            if (! empty($leader['display_name'])) {
                $signers[] = [
                    'name' => $leader['display_name'],
                    'role' => 'Kepala Satuan Pendidikan',
                    'signer_order' => 1,
                ];
            }

            if ($studyGroup->homeroomTeacher?->name) {
                $signers[] = [
                    'user_id' => $studyGroup->homeroomTeacher->id,
                    'name' => $studyGroup->homeroomDisplayName() ?? $studyGroup->homeroomTeacher->name,
                    'role' => 'Wali Kelas',
                    'signer_order' => 2,
                ];
            }

            return app(DocumentSigningService::class)->issue([
                'document_type' => 'rapor',
                'document_number' => 'RAPOR-'.strtoupper(substr(hash('sha256', $student->id.$selectedAyId.$selectedSem.$jenis), 0, 12)),
                'title' => 'Laporan Hasil Belajar Santri',
                'school_id' => $ownerSchool?->id ?? $studyGroup->school_id,
                'academic_year_id' => $selectedAyId,
                'semester' => $selectedSem,
                'subject_type' => 'student',
                'subject_id' => $student->id,
                'issued_by' => auth()->id(),
                'validation_mode' => $mode,
                'metadata' => [
                    'jenis' => $jenis,
                    'study_group_id' => $studyGroup->id,
                ],
            ], $signers);
        } catch (\Throwable $e) {
            Log::warning('Gagal menerbitkan registry rapor: '.$e->getMessage());

            return null;
        }
    }

    public function renderPdf(string $html, string $paperSize = 'a4'): string
    {
        $paper = in_array(strtolower($paperSize), ['a4', 'folio', 'letter'], true)
            ? strtolower($paperSize)
            : 'a4';

        $options = new Options;
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        LjkPdfFonts::configure($options);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper($paper, 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Ubah gambar di storage publik menjadi data URI agar aman dirender Dompdf.
     */
    public function imageDataUri(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $absolute = storage_path('app/public/'.$path);
        if (! is_file($absolute)) {
            return null;
        }

        $mime = mime_content_type($absolute) ?: 'image/png';
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($absolute));
    }

    /**
     * Kop surat sekolah (base64) untuk dokumen PDF.
     */
    public function schoolKopBase64(?School $school): ?string
    {
        if (! $school || ! $school->kop_path) {
            return null;
        }

        $kopAbsolute = storage_path('app/public/'.$school->kop_path);
        if (! file_exists($kopAbsolute)) {
            return null;
        }

        $ext = strtolower(pathinfo($kopAbsolute, PATHINFO_EXTENSION) ?: 'png');
        $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($kopAbsolute));
    }
}

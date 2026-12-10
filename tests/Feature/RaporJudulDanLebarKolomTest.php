<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\RaporDistributionSetting;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Services\Arsip\RaporPdfService;
use App\Support\RaporColumnWidths;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Judul rapor per bahasa & lebar kolom tabel nilai.
 *
 * - Judul Arab dipakai rapor Arab, Judul Indonesia dipakai rapor Indonesia,
 *   bilingual memakai keduanya.
 * - Lebar kolom yang diatur dipakai tabel nilai, dan tabel predikat/catatan
 *   mengikuti grid yang sama sehingga garisnya sejajar.
 */
class RaporJudulDanLebarKolomTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $group;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji', 'code' => 'UJI',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'name' => 'Sekolah Uji',
            'npsn' => '12345678',
        ]);

        $this->ay = AcademicYear::create([
            'id' => (string) Str::uuid(),
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A', 'code' => '7A-UJI', 'capacity' => 30, 'is_active' => true,
        ]);

        $this->student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Uji',
            'nis' => 'UJI-01',
            'nisn' => '1111100001',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $this->student->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function simpanPengaturan(array $extra = []): void
    {
        RaporDistributionSetting::create(array_merge([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'title_ar_text' => 'كشف درجات أعمال السنة',
            'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
            'variant_layouts' => [
                'sts:id' => ['title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER'],
                'sts:ar' => ['title_ar_text' => 'كشف درجات أعمال السنة'],
                'sts:id-ar' => [
                    'title_ar_text' => 'كشف درجات أعمال السنة',
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                ],
            ],
        ], $extra));
    }

    private function render(string $bahasa, string $jenis = 'sts'): string
    {
        return app(RaporPdfService::class)->renderHtml(
            $this->school->id,
            $this->group->fresh(),
            $this->ay,
            (string) $this->ay->id,
            'ganjil',
            $jenis,
            $this->student->fresh(),
            $bahasa,
        );
    }

    /**
     * Judul Arab di HTML di-shape per kata (span per segmen), jadi yang
     * diperiksa tiap kata yang sudah di-shape.
     */
    private function assertJudulArabTerpasang(string $html): void
    {
        foreach (['كشف', 'درجات', 'أعمال', 'السنة'] as $kata) {
            $this->assertStringContainsString(
                \App\Support\ArabicText::shape($kata),
                $html,
                'Rapor Arab harus memakai Judul Arab (kata: '.$kata.').'
            );
        }
    }

    public function test_judul_arab_dan_indonesia_dipakai_per_bahasa(): void
    {
        $this->simpanPengaturan();

        $htmlAr = $this->render('ar');
        $this->assertJudulArabTerpasang($htmlAr);
        $this->assertStringNotContainsString('LAPORAN HASIL BELAJAR AKHIR SEMESTER', $htmlAr);

        $htmlId = $this->render('id');
        $this->assertStringContainsString('LAPORAN HASIL BELAJAR AKHIR SEMESTER', $htmlId);
        $this->assertStringNotContainsString(\App\Support\ArabicText::shape('كشف'), $htmlId);
    }

    public function test_bilingual_memakai_judul_arab_dan_indonesia_sekaligus(): void
    {
        $this->simpanPengaturan();

        $html = $this->render('id-ar');

        $this->assertStringContainsString('LAPORAN HASIL BELAJAR AKHIR SEMESTER', $html);
        $this->assertJudulArabTerpasang($html);
    }

    public function test_judul_diambil_dari_varian_lain_bila_varian_ini_kosong(): void
    {
        // Hanya varian Indonesia yang diisi; rapor Arab tetap memakai judul
        // Arab sekolah, bukan judul Latin.
        RaporDistributionSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'variant_layouts' => [
                'sts:id' => ['title_id_text' => 'JUDUL INDONESIA SAJA'],
            ],
        ]);

        $htmlAr = $this->render('ar');
        $this->assertStringNotContainsString('JUDUL INDONESIA SAJA', $htmlAr);
    }

    public function test_lebar_kolom_pengaturan_dipakai_tabel_nilai_dan_ringkasan(): void
    {
        $this->simpanPengaturan([
            'variant_layouts' => [
                'sas:id' => [
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                    'col_no_width' => 4,
                    'col_mapel_width' => 30,
                    'col_kktp_width' => 8,
                    'col_bobot_width' => 8,
                    'col_nilai_width' => 8,
                    'col_jumlah_width' => 12,
                    'col_ket_width' => 30,
                ],
            ],
        ]);

        $html = $this->render('id', 'sas');

        // Lebar kolom ditulis dalam persen (sama dengan nilai pengaturan):
        // Dompdf hanya menghormati lebar persen pada table-layout: fixed.
        $this->assertStringContainsString('table.nilai.sas-layout td.mapel', $html);
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.sas-layout td\.mapel\s*\{\s*width: 30%/s',
            $html,
            'Lebar kolom mapel harus mengikuti pengaturan.'
        );
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.sas-layout td\.ket-col\s*\{\s*width: 30%/s',
            $html,
            'Lebar kolom keterangan harus mengikuti pengaturan.'
        );

        // Predikat mulai di kolom Nilai: No + Mapel + KKTP + Bobot = 50%.
        $widths = RaporColumnWidths::resolve([
            'col_no_width' => 4, 'col_mapel_width' => 30, 'col_kktp_width' => 8,
            'col_bobot_width' => 8, 'col_nilai_width' => 8, 'col_jumlah_width' => 12,
            'col_ket_width' => 30,
        ]);
        $this->assertEqualsWithDelta(50.0, RaporColumnWidths::edge($widths, 'bobot'), 0.01);
    }

    public function test_lebar_kolom_total_tidak_100_dipakai_apa_adanya(): void
    {
        $defaults = RaporDistributionSetting::defaultLayout();

        // Layout lama tanpa kunci lebar sama sekali: tetap memakai default.
        $resolved = RaporColumnWidths::resolve(['font_size' => 9.0]);
        $this->assertEqualsWithDelta(31.6, $resolved['mapel'], 0.01);

        // Sudah diubah tetapi totalnya bukan 100%: lebar tetap dipakai
        // (garis tabel predikat memakai grid yang sama, jadi tetap sejajar).
        $resolved = RaporColumnWidths::resolve(array_merge($defaults, ['col_ket_width' => 40.0]));
        $this->assertEqualsWithDelta(40.0, $resolved['ket'], 0.01);
    }

    public function test_ringkasan_sts_sejajar_dengan_tabel_nilai(): void
    {
        $this->simpanPengaturan();

        $html = $this->render('id', 'sts');

        // Label ringkasan = No + Mapel tabel STS. STS memakai pengaturan
        // yang sama dengan SAS; lebar Bobot ditambahkan ke Mapel
        // (5,1 + 31,6 + 8,2 = 44,9%).
        $setting = RaporDistributionSetting::forContext($this->school->id, (string) $this->ay->id, 'ganjil');
        $layoutSts = $setting->variantLayoutSettings('sts', 'id');
        $stsWidths = RaporColumnWidths::resolve($layoutSts);
        $labelPersen = (string) round($stsWidths['no'] + $stsWidths['mapel'] + $stsWidths['bobot'], 2);
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.sts-layout tbody\.ringkasan-sts td\.r-label\s*\{[^}]*width: '.preg_quote($labelPersen, '/').'%/s',
            $html
        );
        $this->assertStringContainsString('table-layout: fixed', $html);
    }

    public function test_ringkasan_sas_menyatu_di_dalam_tabel_nilai(): void
    {
        $this->simpanPengaturan();

        $html = $this->render('id', 'sas');

        // Ringkasan SAS menyatu di dalam tabel nilai (satu tabel).
        $this->assertStringNotContainsString('tr.summary', $html);
        $this->assertStringContainsString('<tbody class="ringkasan-sas">', $html);
        $this->assertStringNotContainsString('<table class="ringkasan-sas ', $html);

        // Grid ringkasan mengikuti lebar kolom tabel nilai.
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.sas-layout tbody\.ringkasan-sas td\.r-label\s*\{[^}]*width: 36\.7%/s',
            $html,
            'Label ringkasan = No + Mapel (5,1 + 31,6)% lebar tabel.'
        );
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.sas-layout tbody\.ringkasan-sas td\.pred-blok\s*\{[^}]*width: 46\.9%/s',
            $html,
            'Blok predikat = Nilai + Jumlah + Keterangan (8,2 + 13,3 + 25,4)%.'
        );
    }

    public function test_ringkasan_sas_arab_punya_sel_label_terpisah_per_baris(): void
    {
        $this->simpanPengaturan();

        $html = $this->render('ar', 'sas');

        // Dua baris ringkasan, masing-masing dengan sel label sendiri —
        // tidak ada label yang digabung (rowspan) menjadi satu blok.
        $this->assertSame(
            2,
            preg_match_all('/class="r-label"/', $html),
            'Jumlah nilai dan rata-rata masing-masing punya sel label sendiri.'
        );
        $this->assertStringContainsString('tbody class="ringkasan-sas"', $html);

        // Label Arab = Mapel + No (tabel dibaca kiri→kanan, No paling kanan).
        // Lebarnya mengikuti pengaturan kolom dalam persen (default
        // 5,1 + 31,6 = 36,7%) — persen dipakai Dompdf pada fixed layout,
        // sedangkan mm diabaikan.
        $setting = RaporDistributionSetting::forContext($this->school->id, (string) $this->ay->id, 'ganjil');
        $layoutAr = $setting->variantLayoutSettings('sas', 'ar');
        $labelPersen = (string) round(
            (float) $layoutAr['col_no_width'] + (float) $layoutAr['col_mapel_width'],
            2
        );
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.sas-layout tbody\.ringkasan-sas td\.r-label\s*\{[^}]*width: '.preg_quote($labelPersen, '/').'%/s',
            $html
        );
    }

    public function test_satu_pengaturan_jarak_dipakai_semua_blok(): void
    {
        $this->simpanPengaturan([
            'variant_layouts' => [
                'sas:id' => [
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                    'table_gap' => 6.5,
                ],
            ],
        ]);

        $html = $this->render('id', 'sas');

        // Ringkasan dan catatan menyatu di tabel nilai, jadi jarak antar
        // tabel hanya tersisa untuk blok tanda tangan.
        $this->assertMatchesRegularExpression(
            '/\.ttd-grid\s*\{[^}]*margin-top: 6\.5mm/s',
            $html,
            'Tanda tangan memakai Jarak Antar Tabel.'
        );
    }

    public function test_jarak_antar_bagian_tabel_mengikuti_pengaturan(): void
    {
        $this->simpanPengaturan([
            'variant_layouts' => [
                'sas:id' => [
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                    'section_gap' => 5,
                ],
            ],
        ]);

        $html = $this->render('id', 'sas');

        // Satu tabel, tiga bagian: tinggi baris pemisah = Jarak Antar Bagian.
        $this->assertMatchesRegularExpression(
            '/table\.nilai tbody\.blok-separator tr\s*\{\s*height: 5mm/s',
            $html,
            'Baris pemisah harus setinggi pengaturan Jarak Antar Bagian Tabel.'
        );
        $this->assertMatchesRegularExpression(
            '/table\.nilai tbody\.blok-separator td\s*\{[^}]*height: 5mm/s',
            $html
        );
    }

    public function test_jarak_antar_bagian_tabel_bawaan_2mm(): void
    {
        $this->simpanPengaturan();

        $html = $this->render('id', 'sas');

        $this->assertMatchesRegularExpression(
            '/table\.nilai tbody\.blok-separator tr\s*\{\s*height: 2mm/s',
            $html
        );
    }

    public function test_jarak_lama_tetap_dipakai_bila_pengaturan_baru_kosong(): void
    {
        // Pengaturan lama hanya punya table_to_attendance_gap.
        $this->simpanPengaturan([
            'variant_layouts' => [
                'sas:id' => [
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                    'table_to_attendance_gap' => 3.5,
                ],
            ],
        ]);

        $html = $this->render('id', 'sas');

        $this->assertMatchesRegularExpression(
            '/\.ttd-grid\s*\{[^}]*margin-top: 3\.5mm/s',
            $html,
            'Nilai lama dipakai agar rapor yang sudah diatur tidak berubah.'
        );
    }

    public function test_kolom_catatan_sas_mengikuti_lebar_kolom_nilai(): void
    {
        $this->simpanPengaturan([
            'variant_layouts' => [
                'sas:id' => [
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                    'col_no_width' => 4,
                    'col_mapel_width' => 30,
                    'col_kktp_width' => 10,
                    'col_bobot_width' => 6,
                    'col_nilai_width' => 8,
                    'col_jumlah_width' => 12,
                    'col_ket_width' => 30,
                ],
            ],
        ]);

        $html = $this->render('id', 'sas');

        // Catatan Kehadiran berakhir di tepi KKTP (4 + 30 + 10 = 44%).
        // Ditulis persen agar Dompdf memakainya (lebar mm diabaikan).
        $this->assertMatchesRegularExpression(
            '/\.catatan-box td\.lbl-col\s*\{[^}]*width: 44%/s',
            $html
        );
        // Catatan Wali = BOBOT + NILAI + JUMLAH + KETERANGAN
        // (6 + 8 + 12 + 30 = 56%). Tidak ada kolom pengisi.
        $this->assertMatchesRegularExpression(
            '/\.catatan-box td\.wali-col\s*\{[^}]*width: 56%/s',
            $html
        );
        $this->assertStringNotContainsString('gap-col', $html);
    }

    /**
     * Inti keselarasan: tabel nilai, ringkasan, dan catatan harus memakai
     * lebar kolom (mm) yang identik, dan totalnya sama dengan lebar tabel.
     * Bila salah satu memakai persen atau angka berbeda, garis vertikalnya
     * akan bergeser.
     *
     * @dataProvider gridSejajarProvider
     */
    public function test_garis_ketiga_tabel_memakai_lebar_mm_yang_sama(string $bahasa, string $jenis): void
    {
        $this->simpanPengaturan([
            'variant_layouts' => [
                'sas:id' => [
                    'title_id_text' => 'LAPORAN HASIL BELAJAR AKHIR SEMESTER',
                    'col_no_width' => 4,
                    'col_mapel_width' => 30,
                    'col_kktp_width' => 10,
                    'col_bobot_width' => 6,
                    'col_nilai_width' => 8,
                    'col_jumlah_width' => 12,
                    'col_ket_width' => 30,
                ],
                'sas:ar' => [
                    'title_ar_text' => 'كشف درجات أعمال السنة',
                    'col_no_width' => 4,
                    'col_mapel_width' => 30,
                    'col_kktp_width' => 10,
                    'col_bobot_width' => 6,
                    'col_nilai_width' => 8,
                    'col_jumlah_width' => 12,
                    'col_ket_width' => 30,
                ],
            ],
        ]);

        $html = $this->render($bahasa, $jenis);

        // Lebar tabel (mm) harus eksplisit, bukan 100%. Margin kiri/kanan
        // berlaku untuk kedua varian bahasa (15/15 → 180mm), jadi tabel Arab
        // juga selebar isi halaman yang sama.
        $setting = RaporDistributionSetting::forContext($this->school->id, (string) $this->ay->id, 'ganjil');
        $layout = $setting->variantLayoutSettings($jenis, $bahasa);
        // Template memakai satu margin untuk kedua varian (margin Arab diambil
        // dari pengaturan yang sama), jadi lebar tabel = lebar isi halaman.
        $paperMm = match ($layout['paper_size'] ?? 'a4') {
            'folio' => 215.0,
            'letter' => 215.9,
            default => 210.0,
        };
        $lebarIdMm = (string) round($paperMm - (float) $layout['margin_left'] - (float) $layout['margin_right'], 2);
        $lebarArMm = $lebarIdMm;

        $this->assertMatchesRegularExpression(
            '/table\.nilai\s*\{[^}]*width: '.preg_quote($lebarIdMm, '/').'mm/s',
            $html,
            'Tabel nilai harus memakai lebar mm eksplisit ('.$lebarIdMm.'mm).'
        );
        if ($bahasa === 'ar') {
            $this->assertMatchesRegularExpression(
                '/body\.ar table\.nilai,\s*body\.ar table\.nilai\.sas-layout\s*\{[^}]*width: '.preg_quote($lebarArMm, '/').'mm/s',
                $html,
                'Tabel nilai Arab harus memakai lebar isi halaman Arab ('.$lebarArMm.'mm).'
            );
        }
        // Kolom tabel nilai WAJIB persen: Dompdf mengabaikan lebar mm pada
        // table-layout: fixed sehingga semua kolom dibagi rata.
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.(sas|sts)-layout td\.(no|mapel|kkm|ket-col)\s*\{[^}]*width: [0-9.]+%/s',
            $html,
            'Lebar kolom tabel nilai harus persen agar dipakai Dompdf.'
        );

        // Ringkasan dan catatan juga wajib persen agar garis vertikalnya
        // jatuh di posisi yang sama dengan tabel nilai.
        $this->assertMatchesRegularExpression(
            '/table\.nilai\.(sas|sts)-layout tbody\.ringkasan-(sas|sts) td\.r-label\s*\{[^}]*width: [0-9.]+%/s',
            $html,
            'Ringkasan harus memakai persen yang sama dengan tabel nilai.'
        );
        $this->assertMatchesRegularExpression(
            '/\.catatan-box td\.(lbl|wali)-col\s*\{[^}]*width: [0-9.]+%/s',
            $html,
            'Catatan harus memakai persen yang sama dengan tabel nilai.'
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function gridSejajarProvider(): array
    {
        return [
            'sas indonesia' => ['id', 'sas'],
            'sas arab' => ['ar', 'sas'],
            'sts indonesia' => ['id', 'sts'],
            'sts arab' => ['ar', 'sts'],
        ];
    }
}

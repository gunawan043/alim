<?php

namespace Tests\Feature;

use App\Http\Controllers\NilaiKelasController;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\RaporDistributionSetting;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\Arsip\RaporPdfService;
use App\Services\Ljk\LjkPdfFonts;
use App\Support\ArabicText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pengaturan rapor berbahasa Arab: pilihan font Arab serta nama Arab
 * wali kelas (rombel) dan kepala sekolah (dokumen).
 */
class RaporPengaturanArabTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $group;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Arab', 'code' => 'UAR',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '99887766',
            'name' => 'Sekolah Arab',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7,
            'name' => 'Kelas VII', 'fase' => 'D', 'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A', 'code' => '7A-AR', 'capacity' => 30, 'is_active' => true,
        ]);

        $this->user = User::create([
            'name' => 'Wakil Arab',
            'email' => 'wakil.arab@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->user->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Kependidikan',
            'jabatan' => 'Wakil Kepala Satuan Pendidikan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function layoutPayload(array $extra = []): array
    {
        return $extra + [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'margin_top' => 10, 'margin_right' => 15, 'margin_bottom' => 15, 'margin_left' => 15,
            'font_size' => 11, 'title_font_size' => 14,
            'info_font_size' => 10, 'footer_font_size' => 8, 'line_height' => 1.4,
            'paper_size' => 'a4',
            'doc_jenis' => 'sas',
            'doc_bahasa' => 'ar',
        ];
    }

    private function postLayout(array $payload)
    {
        $request = Request::create(
            route('user.schools.nilai-kelas.rapor.layout', [
                'userId' => $this->user->id,
                'studyGroupId' => $this->group->id,
            ]),
            'POST',
            $payload
        );
        $request->setUserResolver(fn () => $this->user);
        $request->attributes->set('schoolContextId', $this->school->id);

        return app(NilaiKelasController::class)
            ->raporLayoutSettings($request, $this->user->id, $this->group->id);
    }

    private function postMedia(array $payload)
    {
        $request = Request::create(
            route('user.schools.nilai-kelas.rapor.media', [
                'userId' => $this->user->id,
                'studyGroupId' => $this->group->id,
            ]),
            'POST',
            $payload
        );
        $request->setUserResolver(fn () => $this->user);
        $request->attributes->set('schoolContextId', $this->school->id);

        return app(NilaiKelasController::class)
            ->raporMediaSettings($request, $this->user->id, $this->group->id);
    }

    public function test_pilihan_font_arab_tersimpan_dan_berlaku_semua_varian(): void
    {
        $this->postLayout($this->layoutPayload(['arabic_font' => 'noto-naskh']));

        $setting = RaporDistributionSetting::forContext($this->school->id, $this->ay->id, 'ganjil');

        $this->assertSame('noto-naskh', $setting->arabic_font);
        $this->assertSame('noto-naskh', $setting->variantLayoutSettings('sas', 'ar')['arabic_font']);
        $this->assertSame('noto-naskh', $setting->variantLayoutSettings('sts', 'id')['arabic_font']);
    }

    public function test_font_arab_tidak_dikenal_kembali_ke_otomatis(): void
    {
        $this->assertSame('lateef', RaporDistributionSetting::normalizeArabicFont('Lateef'));
        $this->assertSame('arial', RaporDistributionSetting::normalizeArabicFont('ARIAL'));
        $this->assertSame('times-new-roman', RaporDistributionSetting::normalizeArabicFont('Times New Roman'));
        $this->assertNull(RaporDistributionSetting::normalizeArabicFont('ngawur'));
        $this->assertNull(RaporDistributionSetting::normalizeArabicFont(''));
        $this->assertSame('amiri', RaporDistributionSetting::normalizeArabicFont('AMIRI'));
        $this->assertSame('times-new-roman', RaporDistributionSetting::defaultLayout()['arabic_font']);
    }

    public function test_font_arab_dipaksa_sesuai_pengaturan(): void
    {
        LjkPdfFonts::useArabicFont('amiri');
        $this->assertStringContainsString('Amiri-Regular', (string) LjkPdfFonts::arabicFontPath());

        LjkPdfFonts::useArabicFont('noto-naskh');
        $this->assertStringContainsString('NotoNaskhArabic', (string) LjkPdfFonts::arabicFontPath());

        LjkPdfFonts::useArabicFont('arial');
        $this->assertStringEndsWith('Arial.ttf', (string) LjkPdfFonts::arabicFontPath());

        LjkPdfFonts::useArabicFont('times-new-roman');
        $this->assertStringContainsString('TimesNewRoman', (string) LjkPdfFonts::arabicFontPath());

        // Lateef belum memuat bentuk presentasi Arab; berkas itu tidak boleh
        // dipakai langsung oleh Dompdf. Penggantinya Noto Naskh.
        LjkPdfFonts::useArabicFont('lateef');
        $this->assertStringContainsString('NotoNaskhArabic', (string) LjkPdfFonts::arabicFontPath());

        // Varian tebal harus dari berkas yang sama (bukan Amiri-Bold).
        $this->assertStringNotContainsString('Amiri-Bold', LjkPdfFonts::arabicFaceCss());

        LjkPdfFonts::useArabicFont(null);
    }

    public function test_line_height_dan_tinggi_tabel_arab_tersimpan_di_varian(): void
    {
        $this->postLayout($this->layoutPayload([
            'line_height' => 0.8,
            'table_line_height' => 0.5,
            'table_row_padding' => 0.2,
        ]));

        $setting = RaporDistributionSetting::forContext($this->school->id, $this->ay->id, 'ganjil');
        $layout = $setting->variantLayoutSettings('sas', 'ar');

        $this->assertTrue($setting->hasVariantLayout('sas', 'ar'));
        $this->assertEqualsWithDelta(0.8, $layout['line_height'], 0.001);
        $this->assertEqualsWithDelta(0.5, $layout['table_line_height'], 0.001);
        $this->assertEqualsWithDelta(0.2, $layout['table_row_padding'], 0.001);
    }

    public function test_line_height_di_bawah_0_2_ditolak(): void
    {
        $this->expectException(ValidationException::class);

        $this->postLayout($this->layoutPayload([
            'line_height' => 0.1,
            'table_line_height' => 0.1,
        ]));
    }

    public function test_tampilan_pdf_arab_memakai_line_height_varian(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Arab',
            'nis' => 'AR-01',
            'nisn' => '1234500001',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->postLayout($this->layoutPayload([
            'line_height' => 0.8,
            'table_line_height' => 0.5,
            'table_row_padding' => 0.2,
        ]));

        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar',
        );

        $this->assertStringContainsString('line-height: 0.8', $html);
        $this->assertStringContainsString('line-height: 0.5', $html);
        $this->assertStringContainsString('padding: 0.2mm 3px', $html);
        // Tinggi baris = Font Isi × 0,3528 × line-height + 2 × padding.
        // Varian Arab disimpan eksplisit: Font Isi 11pt, padding 0,2mm →
        // 11 × 0,3528 × 0,5 + 0,4 = 2,34mm.
        $this->assertStringContainsString('height: 2.34mm', $html);
    }

    public function test_tampilan_pdf_arab_memakai_pengaturan_judul_dan_identitas(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Judul',
            'nis' => 'AR-02',
            'nisn' => '1234500002',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $layout = array_merge(RaporDistributionSetting::defaultLayout(), [
            'title_margin_top' => 7.0,
            'title_margin_bottom' => 9.0,
            'title_gap' => 3.0,
            'title_line_height' => 1.8,
            'title_font_size' => 17.0,
            'ident_row_padding' => 1.2,
            'ident_line_height' => 2.0,
            'info_font_size' => 12.0,
            'paper_size' => 'a4',
        ]);

        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar', $layout,
        );

        $this->assertStringContainsString('font-size: 17pt', $html);
        $this->assertStringContainsString('line-height: 1.8', $html);
        $this->assertStringContainsString('margin: 7mm 0 12mm', $html);
        $this->assertStringContainsString('padding: 1.2mm 2px', $html);
        $this->assertStringContainsString('font-size: 12pt', $html);
        $this->assertStringContainsString('line-height: 2', $html);
    }

    public function test_jarak_antar_tabel_dan_lebar_nama_arab_tersimpan_dan_dipakai(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Jarak',
            'nis' => 'AR-03',
            'nisn' => '1234500003',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->postLayout($this->layoutPayload([
            'ident_name_width' => 60,
            'ident_to_table_gap' => 6,
            // Satu jarak untuk semua blok setelah tabel nilai.
            'table_gap' => 7,
            'date_line_gap' => 0.5,
            'date_to_title_gap' => 2,
        ]));

        $setting = RaporDistributionSetting::forContext($this->school->id, $this->ay->id, 'ganjil');
        $layout = $setting->variantLayoutSettings('sas', 'ar');

        $this->assertEqualsWithDelta(60, $layout['ident_name_width'], 0.001);
        $this->assertEqualsWithDelta(6, $layout['ident_to_table_gap'], 0.001);
        $this->assertEqualsWithDelta(7, $layout['table_gap'], 0.001);
        $this->assertEqualsWithDelta(0.5, $layout['date_line_gap'], 0.001);
        $this->assertEqualsWithDelta(2, $layout['date_to_title_gap'], 0.001);

        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar',
        );

        $this->assertStringContainsString('width: 60%', $html);
        $this->assertStringContainsString('margin-top: 6mm', $html);
        // Ringkasan dan catatan menyatu di tabel nilai; jarak antar tabel
        // kini dipakai blok tanda tangan setelah tabel.
        $this->assertGreaterThanOrEqual(
            1,
            substr_count($html, 'margin-top: 7mm'),
            'Tanda tangan memakai Jarak Antar Tabel.'
        );
        // Jarak baris tanggal di rapor Arab ditulis sebagai padding-bottom
        // pada sel tanggal (bukan margin-top).
        $this->assertStringContainsString('padding-bottom: 0.5mm', $html);
        $this->assertStringContainsString('padding-bottom: 2mm', $html);
    }

    public function test_identitas_kepala_sekolah_tersimpan_dan_tidak_terhapus_saat_simpan_tata_letak(): void
    {
        $mediaPayload = $this->layoutPayload([
            'apply_scope' => 'all',
            'show_kop' => 1,
            'show_ttd_ksp' => 0,
            'show_ttd_wali' => 0,
            'show_stamp' => 0,
            'show_qr' => 0,
            'kop_height' => 25,
            'ttd_ksp_width' => 30,
            'ttd_ksp_height' => 15,
            'ttd_ksp_margin' => 2,
            'ttd_wali_width' => 30,
            'ttd_wali_height' => 15,
            'ttd_wali_margin' => 2,
            'stamp_width' => 30,
            'stamp_height' => 30,
            'stamp_margin' => 2,
            'document_leader_name' => 'Drs. H. Kepala Khusus, M.Pd',
            'document_leader_nupy' => '999888',
            'document_leader_name_ar' => 'مدير مخصص',
        ]);

        $this->postMedia($mediaPayload);

        $visual = $this->school->fresh()->document_visual_settings;
        $this->assertSame('Drs. H. Kepala Khusus, M.Pd', $visual['leader']['name'] ?? null);
        $this->assertSame('999888', $visual['leader']['nupy'] ?? null);
        $this->assertSame('مدير مخصص', $visual['leader_ar'] ?? null);

        // Simpan tata letak tidak mengirim field identitas kepala sekolah.
        // Nilai yang sudah disimpan tidak boleh ikut terhapus.
        $this->postLayout($this->layoutPayload());

        $visual = $this->school->fresh()->document_visual_settings;
        $this->assertSame('Drs. H. Kepala Khusus, M.Pd', $visual['leader']['name'] ?? null);
        $this->assertSame('999888', $visual['leader']['nupy'] ?? null);
        $this->assertSame('مدير مخصص', $visual['leader_ar'] ?? null);
    }

    public function test_identitas_kepala_sekolah_muncul_di_pdf_arab(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri KSP',
            'nis' => 'AR-04',
            'nisn' => '1234500004',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->postMedia($this->layoutPayload([
            'apply_scope' => 'all',
            'show_kop' => 1, 'show_ttd_ksp' => 0, 'show_ttd_wali' => 0,
            'show_stamp' => 0, 'show_qr' => 0,
            'kop_height' => 25,
            'ttd_ksp_width' => 30, 'ttd_ksp_height' => 15, 'ttd_ksp_margin' => 2,
            'ttd_wali_width' => 30, 'ttd_wali_height' => 15, 'ttd_wali_margin' => 2,
            'stamp_width' => 30, 'stamp_height' => 30, 'stamp_margin' => 2,
            'document_leader_name' => 'Drs. H. Kepala Khusus, M.Pd',
            'document_leader_nupy' => '999888',
            'document_leader_name_ar' => 'مدير مخصص',
        ]));

        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar',
        );

        $this->assertStringContainsString(
            ArabicText::toHtml('مدير مخصص', false),
            $html
        );
        $this->assertStringContainsString(
            ArabicText::digits('999888'),
            $html
        );
    }

    public function test_tinggi_kop_arab_mengikuti_pengaturan(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Kop',
            'nis' => 'AR-05',
            'nisn' => '1234500005',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $layout = array_merge(RaporDistributionSetting::defaultLayout(), [
            'kop_height' => 31.0,
            'paper_size' => 'a4',
        ]);

        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar', $layout,
        );

        $this->assertStringContainsString('height: 31mm', $html);
    }

    public function test_footer_rapor_bisa_ditampilkan_atau_disembunyikan(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Footer',
            'nis' => 'AR-06',
            'nisn' => '1234500006',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $base = RaporDistributionSetting::defaultLayout();

        $tampil = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'id',
            array_merge($base, ['show_footer' => true, 'paper_size' => 'a4']),
        );
        $this->assertStringContainsString('PAH-KSP-FORM', $tampil);

        $sembunyi = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'id',
            array_merge($base, ['show_footer' => false, 'paper_size' => 'a4']),
        );
        $this->assertStringNotContainsString('PAH-KSP-FORM', $sembunyi);
    }

    public function test_nama_mapel_arab_dibersihkan_dari_harakat(): void
    {
        $this->assertSame(
            'اللغة العربية',
            ArabicText::stripHarakat('اللُّغَةُ الْعَرَبِيَّةُ')
        );
    }

    public function test_lafal_allah_tetap_utuh_dan_lam_alef_berharakat_terbentuk(): void
    {
        // "الله" tidak boleh kehilangan huruf: alif tidak dicetak, lam kedua
        // memakai bentuk presentasi lam final (U+FEDF), dan heh tetap heh —
        // bukan alif ("لاه"). U+FEDF terbukti menyambung ke heh di Times New
        // Roman, Arial, Amiri, dan Noto Naskh.
        // Hasil visual kiri→kanan: heh, lam kedua, lam pertama.
        $this->assertSame("\u{FEEA}\u{FEDF}\u{FEDF}", ArabicText::shape('الله'));
        $this->assertStringContainsString("\u{FEEA}\u{FEDF}\u{FEDF}", ArabicText::shape('اتقي الله'));
        $this->assertStringNotContainsString("\u{FEFB}", ArabicText::shape('الله'));
        $this->assertStringNotContainsString("\u{0627}", ArabicText::shape('الله'));
        // Lam mentah (U+0644) tidak boleh tersisa di gugus "الله": glyph itu
        // tidak punya bentuk presentasi sehingga terbaca terputus.
        $this->assertStringNotContainsString("\u{0644}", ArabicText::shape('الله'));

        // Lam-alef (U+FEFB/U+FEFC) hanya terbentuk pada lam yang diikuti
        // alif. Alif pada "الله" TIDAK boleh dianggap lam-alef: bila itu
        // terjadi, huruf lam sesudahnya hilang ("الصلوات" → "لاة").
        // Bentuknya dua: isolated (U+FEFB) bila berdiri sendiri, final
        // (U+FEFC) bila huruf sebelumnya menyambung.
        $this->assertStringContainsString("\u{FEFB}", ArabicText::shape('لا'));
        $this->assertStringContainsString("\u{FEFC}", ArabicText::shape('الصلاة'));
        $this->assertStringContainsString("\u{FEFC}", ArabicText::shape('الصَّلَاة'));

        // Lam di akhir kata tetap dicetak sebelum alif lam berikutnya.
        $this->assertStringNotContainsString("\u{FEFB}", ArabicText::shape('الحمدلله'));
        $this->assertStringNotContainsString("\u{FEFB}", ArabicText::shape('الصلوات'));
        $this->assertSame("\u{FE95}\u{FE8D}\u{FEEE}\u{FEE0}\u{FEBC}\u{FEDF}\u{FE8D}", ArabicText::shape('الصلوات'));
    }

    public function test_tanda_baca_latin_diganti_tanda_arab_dan_menempel_ke_kata(): void
    {
        // Kutip ganda → «…», koma → koma Arab. Angka desimal tidak berubah.
        $this->assertSame('تقدير «ممتاز مرتفع»،', ArabicText::arabicPunctuation('تقدير "ممتاز مرتفع"،'));
        $this->assertSame('نilai 8,5، baik', ArabicText::arabicPunctuation('نilai 8,5, baik'));

        // Tanda yang menempel di depan kata ikut ke kata sebelumnya, sehingga
        // kata tidak pernah diawali tanda baca ("تقدير" lalu "»:").
        $words = ArabicText::attachPunctuation(['تقدير', '":ممتاز', 'مرتفع"،']);
        $this->assertSame('تقدير»:', $words[0]);
        $this->assertSame('ممتاز', $words[1]);
        $this->assertSame('مرتفع»،', $words[2]);
    }

    public function test_paragraf_arab_tidak_membalik_urutan_baris(): void
    {
        // Baris pertama harus tetap awal kalimat (paling atas), bukan
        // kebalikan dari baris terakhir.
        $html = \App\Support\ArabicParagraph::html(
            'الحمدلله على حصول الطالبة تقدير ":ممتاز مرتفع"، زيدي على هذا الإنجاز في المستوى القادم اتقي الله واحفظي الصلوات الخمس وبري بوالديك',
            60,
            11
        );

        $this->assertStringContainsString('<br>', $html);

        // Kata terakhir kalimat ("بوالديك") berada di baris TERAKHIR, dan
        // kata pertama ("الحمدلله") di baris pertama.
        $lines = array_values(array_filter(explode('<br>', $html)));
        $this->assertStringContainsString('بوالديك', $lines[count($lines) - 1]);
        $this->assertStringContainsString('الحمدلله', $lines[0]);
    }

    public function test_footer_padding_dan_garis_mengikuti_pengaturan(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Footer Dua',
            'nis' => 'AR-07',
            'nisn' => '1234500007',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $layout = array_merge(RaporDistributionSetting::defaultLayout(), [
            'show_footer' => true,
            'footer_border' => false,
            'footer_padding' => 7.0,
            'paper_size' => 'a4',
        ]);

        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar', $layout,
        );

        $this->assertStringContainsString('padding: 7mm', $html);
        $this->assertStringContainsString('border-top: none', $html);
        $this->assertStringContainsString('Hal. 1 dari 1', $html);
    }

    public function test_gelar_wali_arab_bisa_disembunyikan_atau_ditampilkan(): void
    {
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Gelar',
            'nis' => 'AR-08',
            'nisn' => '1234500008',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->group->update(['homeroom_name_ar' => 'أحمد، M.Pd']);

        $base = RaporDistributionSetting::defaultLayout();

        $tanpaGelar = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group->fresh(), $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar',
            array_merge($base, ['arabic_leader_with_degrees' => false, 'paper_size' => 'a4']),
        );
        $this->assertStringNotContainsString('M.Pd', $tanpaGelar);

        $denganGelar = app(RaporPdfService::class)->renderHtml(
            $this->school->id, $this->group->fresh(), $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'ar',
            array_merge($base, ['arabic_leader_with_degrees' => true, 'paper_size' => 'a4']),
        );
        $this->assertStringContainsString('M.Pd', $denganGelar);
    }

    public function test_nama_arab_wali_kelas_tersimpan_di_rombel(): void
    {
        $request = Request::create(
            route('user.schools.nilai-kelas.rapor.wali-ttd', [
                'userId' => $this->user->id,
                'studyGroupId' => $this->group->id,
            ]),
            'POST',
            ['homeroom_name' => 'Ust. Ahmad', 'homeroom_name_ar' => 'الأستاذ أحمد']
        );
        $request->setUserResolver(fn () => $this->user);
        $request->attributes->set('schoolContextId', $this->school->id);

        app(NilaiKelasController::class)
            ->raporWaliTtd($request, $this->user->id, $this->group->id);

        $group = $this->group->fresh();

        $this->assertSame('Ust. Ahmad', $group->homeroom_name);
        $this->assertSame('الأستاذ أحمد', $group->homeroom_name_ar);
        $this->assertSame('الأستاذ أحمد', $group->homeroomDisplayNameAr());
    }

    public function test_nama_arab_wali_kosong_kembali_otomatis(): void
    {
        $this->group->update(['homeroom_name_ar' => 'الأستاذ أحمد']);

        $request = Request::create(
            route('user.schools.nilai-kelas.rapor.wali-ttd', [
                'userId' => $this->user->id,
                'studyGroupId' => $this->group->id,
            ]),
            'POST',
            ['homeroom_name_ar' => '']
        );
        $request->setUserResolver(fn () => $this->user);
        $request->attributes->set('schoolContextId', $this->school->id);

        app(NilaiKelasController::class)
            ->raporWaliTtd($request, $this->user->id, $this->group->id);

        $this->assertNull($this->group->fresh()->homeroomDisplayNameAr());
    }

    public function test_nama_arab_kepala_sekolah_tersimpan_di_pengaturan_dokumen(): void
    {
        $this->postLayout($this->layoutPayload([
            'document_leader_name_ar' => 'الأستاذ الحاج محمد',
        ]));

        $visual = $this->school->fresh()->document_visual_settings;

        $this->assertSame('الأستاذ الحاج محمد', $visual['leader_ar']);
    }

    public function test_nama_arab_kepala_sekolah_kosong_tidak_menimpa_nama_sekolah(): void
    {
        $this->school->update([
            'principal_name_ar' => 'مدير المدرسة',
            'document_visual_settings' => ['leader_ar' => 'الأستاذ الحاج محمد'],
        ]);

        $this->postLayout($this->layoutPayload(['document_leader_name_ar' => '']));

        $school = $this->school->fresh();

        $this->assertNull($school->document_visual_settings['leader_ar'] ?? null);
        $this->assertSame('مدير المدرسة', $school->principal_name_ar);
    }
}

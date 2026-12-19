<?php

namespace Tests\Feature;

use App\Authorization\ValueObjects\ScopeKey;
use App\Exports\KurikulumImportTemplateExport;
use App\Imports\KurikulumImport;
use App\Models\AcademicYear;
use App\Models\AlurTujuanPembelajaran;
use App\Models\CapaianPembelajaran;
use App\Models\CurriculumProfile;
use App\Models\CurriculumProject;
use App\Models\CurriculumProjectBankItem;
use App\Models\CurriculumProfileMappingLog;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\Kaldik;
use App\Models\KurikulumEditGrant;
use App\Models\PerangkatPembelajaran;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\SchoolCurriculumSetting;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Models\SubjectGroup;
use App\Models\TeachingAssignment;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use App\Services\Ai\AiContentGenerator;
use App\Services\PekanEfektifService;
use App\Services\TeachingHoursResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/**
 * Rantai ekosistem:
 * Kalender → Pekan Efektif → JP Efektif → Kurikulum → CP → TP → ATP → Perangkat.
 */
class KurikulumPembelajaranTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private GradeLevel $grade;

    private StudyGroup $group;

    private Subject $math;

    private Subject $fisika;

    private User $kurikulum;

    private User $guru;

    protected function tearDown(): void
    {
        \App\Observers\StudyGroupSubjectObserver::enable();

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function ($table) {
                $table->uuid('id')->primary();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        $this->seedFixture();
    }

    // ─────────────────────────────────────────────────────────────
    // TAHAP 1 — JP EFEKTIF AKURAT (SATU ATURAN)
    // ─────────────────────────────────────────────────────────────

    public function test_jp_efektif_memakai_fallback_berjenjang_yang_sama(): void
    {
        $resolver = app(TeachingHoursResolver::class);

        // Otoritatif: jadwal kelas (study_group_subjects) → 4 JP.
        $this->assertSame(4, $resolver->resolve($this->group, $this->math));

        // Jenjang: grade_level_subjects → 5 JP.
        $this->assertSame(5, $resolver->resolve(null, $this->math, null, $this->grade->id));

        // Fisika: hanya jenjang → 3 JP.
        $this->assertSame(3, $resolver->resolve($this->group, $this->fisika));

        // Mapel tanpa sumber apa pun → default 2 JP.
        $biologi = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'BIO',
            'name' => 'Biologi',
            'credit_hours' => 0,
            'is_active' => true,
        ]);
        $this->assertSame(2, $resolver->resolve($this->group, $biologi));

        // Assignments weekly_hours=0 tidak menutup fallback.
        $this->assertSame(4, $resolver->resolve($this->group, $this->math, 0));
    }

    public function test_alur_kalender_sampai_jp_efektif_per_kelas(): void
    {
        $this->makeLiburAwalTahun();

        $service = app(PekanEfektifService::class);

        // Pekan efektif dari kalender.
        $summary = $service->summary($this->school->id, $this->ay->id, 1);
        $this->assertSame(25, $summary['minggu_efektif']);

        // JP efektif per kelas: Math 4×25=100, Fisika 3×25=75 (tanpa assignment).
        $jp = collect($service->effectiveJpForStudyGroup(
            $this->school->id,
            $this->group->id,
            $this->ay->id,
            1
        ));

        $math = $jp->firstWhere('subject', 'Matematika');
        $fisika = $jp->firstWhere('subject', 'Fisika');

        $this->assertNotNull($math);
        $this->assertSame(4, $math['weekly_hours']);
        $this->assertSame(100, $math['jp_efektif']);

        $this->assertNotNull($fisika);
        $this->assertSame(3, $fisika['weekly_hours']);
        $this->assertSame(75, $fisika['jp_efektif']);

        // JP efektif per mapel (konteks ATP/jenjang) memakai alokasi jenjang = 5 JP/minggu.
        $this->assertSame(125, $service->effectiveJpForSubject($this->school->id, $this->ay->id, 1, $this->math, $this->grade->id));
    }

    // ─────────────────────────────────────────────────────────────
    // TAHAP 2 — KURIKULUM → CP → TP → ATP
    // ─────────────────────────────────────────────────────────────

    public function test_hub_kurikulum_menghubungkan_semua_sumber(): void
    {
        $this->makeLiburAwalTahun();
        $this->makeCp();

        $this->actingAs($this->kurikulum);
        $this->get("/{$this->kurikulum->id}/kurikulum")
            ->assertOk()
            ->assertSee('Peta Kurikulum')
            ->assertSee('Matematika')
            ->assertSee('Fase')
            ->assertSee('100'); // JP efektif math = 4 × 25
    }

    public function test_filter_mapel_saya_hanya_menampilkan_mapel_diampu(): void
    {
        $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum?mapel=diampu")
            ->assertOk()
            ->assertSee('Mapel Saya')
            ->assertSee('Matematika')
            ->assertDontSee('Fisika');
    }

    public function test_filter_mapel_saya_mengikuti_mapel_dan_tingkat_yang_diampu(): void
    {
        // Matematika juga ada di tingkat lain, tetapi guru hanya mengampu kelas 7.
        $grade8 = GradeLevel::create([
            'school_id' => $this->school->id,
            'level' => 8,
            'name' => 'Kelas 8',
            'code' => 'VIII',
            'fase' => 'D',
            'is_active' => true,
        ]);
        GradeLevelSubject::create([
            'grade_level_id' => $grade8->id,
            'subject_id' => $this->math->id,
            'allocation_hours' => 5,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum?mapel=diampu")
            ->assertOk();

        $table = substr($response->getContent(), (int) strpos($response->getContent(), 'id="kurikulumList"'));

        // Hanya baris Matematika kelas 7 yang boleh muncul.
        $this->assertSame(1, substr_count($table, '<td>Matematika</td>'));
    }

    public function test_tombol_susun_atp_hanya_untuk_mapel_yang_diampu(): void
    {
        $guruPage = $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum")
            ->assertOk();

        // Guru hanya mengampu Matematika; Fisika tidak boleh mendapat tombol.
        $this->assertSame(1, substr_count($guruPage->getContent(), 'Susun ATP'));

        $editorPage = $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum")
            ->assertOk();

        // Editor kurikulum boleh menyiapkan ATP untuk seluruh mapel.
        $this->assertSame(2, substr_count($editorPage->getContent(), 'Susun ATP'));
    }

    public function test_kktp_lama_yang_hanya_punya_kkm_tetap_tampil(): void
    {
        DB::table('subject_kktp')->insert([
            'id' => (string) Str::uuid(),
            'subject_id' => $this->math->id,
            'school_id' => $this->school->id,
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'kktp_score' => null,
            'kkm_score' => 77,
            'created_by' => $this->kurikulum->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum")
            ->assertOk()
            ->assertSee('value="77"', false);
    }

    public function test_akses_kelola_cp_hanya_tim_kurikulum(): void
    {
        // Guru boleh membuat CP untuk mapel yang diampu...
        $this->actingAs($this->guru);
        $this->post("/{$this->guru->id}/kurikulum/cp", [
            'subject_id' => $this->math->id,
            'fase' => 'D',
            'deskripsi' => 'CP oleh guru mapel Matematika.',
        ])->assertStatus(302);
        $this->assertDatabaseHas('capaian_pembelajaran', [
            'subject_id' => $this->math->id,
            'created_by' => $this->guru->id,
        ]);

        // ...tetapi tidak untuk mapel yang tidak diampu.
        $this->actingAs($this->guru);
        $this->post("/{$this->guru->id}/kurikulum/cp", [
            'subject_id' => $this->fisika->id,
            'fase' => 'D',
            'deskripsi' => 'CP oleh guru (tidak sah).',
        ])->assertStatus(403);

        $this->actingAs($this->kurikulum);
        $this->post("/{$this->kurikulum->id}/kurikulum/cp", [
            'subject_id' => $this->math->id,
            'fase' => 'D',
            'elemen' => 'Bilangan',
            'deskripsi' => 'Peserta didik mampu memahami bilangan bulat dan operasinya.',
        ])->assertStatus(302);

        $this->assertDatabaseHas('capaian_pembelajaran', [
            'subject_id' => $this->math->id,
            'fase' => 'D',
            'school_id' => $this->school->id,
        ]);
    }

    public function test_tp_diturunkan_dari_cp_dan_dapat_diurutkan(): void
    {
        $cp = $this->makeCp();

        $this->actingAs($this->kurikulum);

        // TP.01
        $this->post("/{$this->kurikulum->id}/kurikulum/tp", [
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'capaian_pembelajaran_id' => $cp->id,
            'kode_tp' => 'TP.01',
            'deskripsi' => 'Peserta didik mampu memahami bilangan bulat.',
            'alokasi_waktu' => 60,
        ])->assertStatus(302);

        $tp1 = TujuanPembelajaran::where('kode_tp', 'TP.01')->firstOrFail();
        $this->assertSame($cp->id, $tp1->capaian_pembelajaran_id);
        $this->assertSame('D', $tp1->fase); // fase turun dari CP

        // TP.02
        $this->post("/{$this->kurikulum->id}/kurikulum/tp", [
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'capaian_pembelajaran_id' => $cp->id,
            'kode_tp' => 'TP.02',
            'deskripsi' => 'Peserta didik mampu menerapkan operasi bilangan.',
            'alokasi_waktu' => 40,
        ])->assertStatus(302);

        // Kode TP duplikat ditolak.
        $this->post("/{$this->kurikulum->id}/kurikulum/tp", [
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'kode_tp' => 'TP.01',
            'deskripsi' => 'Duplikat.',
            'alokasi_waktu' => 10,
        ])->assertSessionHas('error');

        // Urutkan: TP.02 naik ke atas TP.01.
        $tp2 = TujuanPembelajaran::where('kode_tp', 'TP.02')->firstOrFail();
        $this->post("/{$this->kurikulum->id}/kurikulum/tp/{$tp2->id}/move", ['direction' => 'up'])
            ->assertStatus(302);

        $this->assertSame(1, $tp2->fresh()->urutan);
        $this->assertSame(2, $tp1->fresh()->urutan);
    }

    public function test_guru_hanya_bisa_mengelola_tp_mapel_yang_diampu(): void
    {
        $this->actingAs($this->guru);

        // Mapel yang diampu (Math) → boleh.
        $this->post("/{$this->guru->id}/kurikulum/tp", [
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'kode_tp' => 'TP.G1',
            'deskripsi' => 'TP guru matematika.',
            'alokasi_waktu' => 10,
        ])->assertStatus(302);

        // Mapel yang tidak diampu (Fisika) → ditolak.
        $this->post("/{$this->guru->id}/kurikulum/tp", [
            'subject_id' => $this->fisika->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'kode_tp' => 'TP.G2',
            'deskripsi' => 'TP guru fisika (tidak sah).',
            'alokasi_waktu' => 10,
        ])->assertStatus(403);
    }

    public function test_atp_menunjukkan_alokasi_kurang_pas_atau_lebih(): void
    {
        $this->makeLiburAwalTahun();
        $this->makeCp();

        $this->actingAs($this->kurikulum);

        // Buat TP: 60 + 40 JP.
        $tp1 = $this->makeTp('TP.01', 60);
        $tp2 = $this->makeTp('TP.02', 40);

        // Buat ATP dari UI.
        $this->post("/{$this->kurikulum->id}/kurikulum/atp", [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
        ])->assertStatus(302);

        $atp = AlurTujuanPembelajaran::firstOrFail();
        $this->assertSame('D', $atp->fase);

        // Tambahkan item: 60 + 40 = 100 JP → kurang 25 dari JP efektif jenjang (5 × 25 = 125).
        $this->post("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}/items", [
            'tujuan_pembelajaran_id' => $tp1->id,
            'jp_alokasi' => 60,
        ])->assertStatus(302);
        $this->post("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}/items", [
            'tujuan_pembelajaran_id' => $tp2->id,
            'jp_alokasi' => 40,
        ])->assertStatus(302);

        $atp->refresh();
        $this->assertSame(100, $atp->total_jp);

        $this->get("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}")
            ->assertOk()
            ->assertSee('Kurang 25 JP dari JP efektif')
            ->assertSee('125 JP');

        // Naikkan alokasi → pas (125 JP).
        $item1 = $atp->items()->first();
        $this->put("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}/items/{$item1->id}", [
            'jp_alokasi' => 85,
        ])->assertStatus(302);

        $this->get("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}")
            ->assertOk()
            ->assertSee('Alokasi pas dengan JP efektif');

        // Naikkan lagi → lebih.
        $this->put("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}/items/{$item1->id}", [
            'jp_alokasi' => 95,
        ])->assertStatus(302);

        $this->get("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}")
            ->assertOk()
            ->assertSee('Melebihi JP efektif sebanyak 10 JP');

        // Turunkan → kurang 10 JP.
        $this->put("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}/items/{$item1->id}", [
            'jp_alokasi' => 75,
        ])->assertStatus(302);

        $this->get("/{$this->kurikulum->id}/kurikulum/atp/{$atp->id}")
            ->assertOk()
            ->assertSee('Kurang 10 JP dari JP efektif');
    }

    // ─────────────────────────────────────────────────────────────
    // TAHAP 3 — PERANGKAT PEMBELAJARAN (PEMBELAJARAN MENDALAM)
    // ─────────────────────────────────────────────────────────────

    public function test_perangkat_dari_atp_memuat_desain_pembelajaran_mendalam(): void
    {
        $this->makeLiburAwalTahun();
        $tp = $this->makeTp('TP.01', 100);

        $atp = AlurTujuanPembelajaran::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'fase' => 'D',
            'teacher_id' => $this->guru->id,
            'status' => 'draft',
            'total_jp' => 0,
            'created_by' => $this->kurikulum->id,
        ]);

        $this->actingAs($this->guru);

        $this->post("/{$this->guru->id}/kurikulum/perangkat", [
            'atp_id' => $atp->id,
            'study_group_id' => $this->group->id,
            'judul' => 'Perangkat Matematika 7A',
        ])->assertStatus(302);

        $perangkat = PerangkatPembelajaran::firstOrFail();
        $this->assertSame($atp->id, $perangkat->atp_id);
        $this->assertNull($perangkat->study_group_id);
        $this->assertSame($this->grade->id, $perangkat->grade_level_id);

        // Semua bagian Pembelajaran Mendalam tersedia (bukan sekadar satu field).
        $desain = $perangkat->desain;
        foreach (array_keys(PerangkatPembelajaran::DESAIN_SECTIONS) as $key) {
            $this->assertArrayHasKey($key, $desain);
        }

        // Simpan isian desain (draft — finalisasi bukan hak penyusun).
        $this->put("/{$this->guru->id}/kurikulum/perangkat/{$perangkat->id}", [
            'judul' => 'Perangkat Matematika 7A',
            'status' => 'draft',
            'desain' => [
                'pertanyaan_pemantik' => 'Mengapa bilangan negatif diperlukan dalam kehidupan nyata?',
                'pemahaman_bermakna' => 'Bilangan membantu kita memahami dan menjelaskan dunia.',
                'pengalaman_memahami' => 'Siswa mengeksplorasi pola bilangan.',
                'pengalaman_mengaplikasi' => 'Siswa memecahkan masalah konteks nyata.',
                'pengalaman_refleksi' => 'Siswa merefleksikan strategi belajarnya.',
                'konteks_nyata' => 'Suhu, keuangan, dan ketinggian.',
                'asesmen_formatif' => 'Observasi dan kuis singkat.',
                'asesmen_sumatif' => 'Proyek akhir semester.',
                'diferensiasi' => 'Tingkat tantangan soal berjenjang.',
                'media_sumber' => 'Lembar kerja dan manipulatif bilangan.',
            ],
        ])->assertStatus(302);

        // Final hanya melalui approval kolektif guru serumpun.
        $workflow = app(\App\Services\Evaluasi\ReviewWorkflowService::class);
        $assignments = $workflow->submit($perangkat, $this->kurikulum, [$this->guru->id]);
        $workflow->decide($perangkat, $assignments->first()->id, $this->guru, 'approved');

        $this->actingAs($this->guru);
        $perangkat->refresh();
        $this->assertSame('final', $perangkat->status);
        $this->assertNotNull($perangkat->locked_at);
        $this->assertSame('Mengapa bilangan negatif diperlukan dalam kehidupan nyata?', $perangkat->desainValue('pertanyaan_pemantik'));

        $this->get("/{$this->guru->id}/kurikulum/perangkat/{$perangkat->id}")
            ->assertOk()
            ->assertSee('Pertanyaan Pemantik')
            ->assertSee('Merefleksikan')
            ->assertSee('Koneksi Konteks Nyata');
    }

    public function test_semua_halaman_kurikulum_render(): void
    {
        $this->actingAs($this->kurikulum);
        $this->get("/{$this->kurikulum->id}/kurikulum")->assertOk()->assertSee('Peta Kurikulum');
        $this->get("/{$this->kurikulum->id}/kurikulum/cp")->assertOk()->assertSee('Capaian Pembelajaran');
        $this->get("/{$this->kurikulum->id}/kurikulum/tp")->assertOk()->assertSee('Tujuan Pembelajaran');
        $this->get("/{$this->kurikulum->id}/kurikulum/atp")->assertOk()->assertSee('Alur Tujuan Pembelajaran');
        $this->get("/{$this->kurikulum->id}/kurikulum/prota")->assertOk()->assertSee('Program Tahunan');
        $this->get("/{$this->kurikulum->id}/kurikulum/prosem")->assertOk()->assertSee('Program Semester');
        $this->get("/{$this->kurikulum->id}/kurikulum/perangkat")->assertOk()->assertSee('Perangkat Pembelajaran');
        $this->get("/{$this->kurikulum->id}/kurikulum/realisasi")->assertOk()->assertSee('Realisasi Pembelajaran');

        // Halaman guru (Kurikulum Saya) juga render.
        $this->actingAs($this->guru);
        $this->get("/{$this->guru->id}/kurikulum/tp")->assertOk()->assertSee('Tujuan Pembelajaran');
        $this->get("/{$this->guru->id}/kurikulum/atp")->assertOk()->assertSee('Alur Tujuan Pembelajaran');
        $this->get("/{$this->guru->id}/kurikulum/perangkat")->assertOk()->assertSee('Perangkat Pembelajaran');
    }

    // ─────────────────────────────────────────────────────────────
    // KEBIJAKAN AKSES (menu & dokumen)
    // ─────────────────────────────────────────────────────────────

    public function test_tu_tidak_bisa_akses_modul_kurikulum(): void
    {
        $tu = $this->makeExtraUser('Staf TU Kurikulum', 'tu.kurikulum@test.local', 'Staf Tata Usaha');

        $this->actingAs($tu)
            ->get("/{$tu->id}/kurikulum")
            ->assertStatus(403);

        $this->actingAs($tu)
            ->get("/{$tu->id}/kurikulum/perangkat")
            ->assertStatus(403);

        $this->actingAs($tu)
            ->get("/{$tu->id}/kurikulum/rumpun")
            ->assertStatus(403);
    }

    public function test_ksp_melihat_semua_tetapi_tidak_mengelola(): void
    {
        $ksp = $this->makeExtraUser('Kepala Satuan Pendidikan', 'ksp@test.local', 'Kepala Satuan Pendidikan');

        $this->actingAs($ksp)
            ->get("/{$ksp->id}/kurikulum")
            ->assertOk()
            ->assertSee('Peta Kurikulum')
            ->assertSee('Matematika')
            ->assertSee('Fisika');

        $this->actingAs($ksp)
            ->get("/{$ksp->id}/kurikulum/tp")
            ->assertOk();

        // KSP bukan editor: menambah CP ditolak.
        $this->actingAs($ksp)
            ->post("/{$ksp->id}/kurikulum/cp", [
                'subject_id' => $this->math->id,
                'fase' => 'D',
                'elemen' => 'Bilangan',
                'deskripsi' => 'CP oleh KSP (tidak sah).',
            ])->assertStatus(403);

        // Master rumpun: boleh dilihat, tidak boleh dikelola.
        $this->actingAs($ksp)
            ->get("/{$ksp->id}/kurikulum/rumpun")
            ->assertOk();

        $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/rumpun")
            ->assertStatus(403);
    }

    public function test_peta_kurikulum_guru_melihat_seluruh_kurikulum_tanpa_hak_edit(): void
    {
        // Peta Kurikulum kini menampilkan seluruh struktur jenjang (bukan hanya mapel yang diampu),
        // namun hak edit tetap ditolak untuk guru murni.
        $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum")
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Fisika');

        $this->actingAs($this->guru)
            ->post("/{$this->guru->id}/kurikulum/kktp", [])
            ->assertForbidden();
    }

    public function test_guru_hanya_mendapat_pilihan_mapel_diampu_pada_filter_cp_tp(): void
    {
        $cpPage = $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/cp")
            ->assertOk();
        $cpSelect = substr($cpPage->getContent(), (int) strpos($cpPage->getContent(), 'name="subject_id"'));
        $cpSelect = substr($cpSelect, 0, (int) strpos($cpSelect, '</select>'));
        $this->assertStringContainsString('Matematika', $cpSelect);
        $this->assertStringNotContainsString('Fisika', $cpSelect);

        $tpPage = $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/tp")
            ->assertOk();
        $tpSelect = substr($tpPage->getContent(), (int) strpos($tpPage->getContent(), 'name="subject_id"'));
        $tpSelect = substr($tpSelect, 0, (int) strpos($tpSelect, '</select>'));
        $this->assertStringContainsString('Matematika', $tpSelect);
        $this->assertStringNotContainsString('Fisika', $tpSelect);
    }

    public function test_guru_melihat_cp_serumpun_dan_bukan_mapel_lain(): void
    {
        $umum = SubjectGroup::firstOrCreate(['code' => 'umum'], ['name' => 'Umum', 'sort_order' => 1, 'is_active' => true]);
        $agama = SubjectGroup::firstOrCreate(['code' => 'agama'], ['name' => 'Agama', 'sort_order' => 2, 'is_active' => true]);

        $this->math->update(['subject_group_id' => $umum->id]);
        $this->fisika->update(['subject_group_id' => $umum->id]);

        $hadits = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'HDS',
            'name' => 'Hadits',
            'category' => 'nasional',
            'is_active' => true,
            'subject_group_id' => $agama->id,
        ]);

        // CP dibuat tim kurikulum untuk mapel serumpun (Fisika) & mapel lain (Hadits).
        $this->actingAs($this->kurikulum);
        $this->post("/{$this->kurikulum->id}/kurikulum/cp", [
            'subject_id' => $this->fisika->id,
            'fase' => 'D',
            'elemen' => 'Fisika',
            'deskripsi' => 'CP_FISIKA_SERUMPUN',
        ])->assertStatus(302);
        $this->post("/{$this->kurikulum->id}/kurikulum/cp", [
            'subject_id' => $hadits->id,
            'fase' => 'D',
            'elemen' => 'Hadits',
            'deskripsi' => 'CP_HADITS_LAIN',
        ])->assertStatus(302);

        // Guru Matematika: melihat CP serumpun (Fisika), bukan mapel di luar rumpun (Hadits).
        $this->actingAs($this->guru);
        $this->get("/{$this->guru->id}/kurikulum/cp")
            ->assertOk()
            ->assertSee('CP_FISIKA_SERUMPUN')
            ->assertDontSee('CP_HADITS_LAIN');
    }

    public function test_form_tp_guru_tidak_menampilkan_mapel_serumpun_dan_cp_tanpa_tombol_tambah(): void
    {
        $umum = SubjectGroup::firstOrCreate(['code' => 'umum'], ['name' => 'Umum', 'sort_order' => 1, 'is_active' => true]);
        $this->math->update(['subject_group_id' => $umum->id]);
        $this->fisika->update(['subject_group_id' => $umum->id]);

        // Filter daftar TP boleh memuat mapel serumpun untuk dibaca...
        $tpPage = $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/tp")
            ->assertOk();

        $html = $tpPage->getContent();
        $filterPos = strpos($html, 'name="subject_id"');
        $formPos = strpos($html, 'id="tp-subject"');
        $this->assertNotFalse($filterPos);
        $this->assertNotFalse($formPos);

        $filterSelect = substr($html, $filterPos, strpos($html, '</select>', $filterPos) - $filterPos);
        $this->assertStringContainsString('Fisika', $filterSelect);

        // ...tetapi form Tambah TP hanya menawarkan mapel yang benar-benar diampu.
        $formSelect = substr($html, $formPos, strpos($html, '</select>', $formPos) - $formPos);
        $this->assertStringContainsString('Matematika', $formSelect);
        $this->assertStringNotContainsString('Fisika', $formSelect);

        // Guru murni melihat tombol Tambah CP (CP boleh dikelola guru pengampu),
        // tetapi form hanya menawarkan mapel yang benar-benar diampu.
        $cpPage = $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/cp")
            ->assertOk();
        $this->assertStringContainsString('data-bs-target="#cp-modal"', $cpPage->getContent());
        $cpHtml = $cpPage->getContent();
        $cpFormPos = strpos($cpHtml, 'id="cp-subject"');
        $this->assertNotFalse($cpFormPos);
        $cpFormSelect = substr($cpHtml, $cpFormPos, strpos($cpHtml, '</select>', $cpFormPos) - $cpFormPos);
        $this->assertStringContainsString('Matematika', $cpFormSelect);
        $this->assertStringNotContainsString('Fisika', $cpFormSelect);
    }

    public function test_permintaan_akses_edit_harus_disetujui_sebelum_mengelola(): void
    {
        $umum = SubjectGroup::firstOrCreate(['code' => 'umum'], ['name' => 'Umum', 'sort_order' => 1, 'is_active' => true]);
        $this->math->update(['subject_group_id' => $umum->id]);
        $this->fisika->update(['subject_group_id' => $umum->id]);

        $serumpun = $this->makeExtraUser('Guru Serumpun Fisika', 'serumpun.fisika@test.local', 'Guru Mapel');
        $this->assignTeaching($serumpun, $this->math); // bagian rumpun Umum (tidak mengampu Fisika)

        // Halaman tersedia & sebelum disetujui tidak bisa mengelola TP Fisika.
        $this->actingAs($serumpun)
            ->get("/{$serumpun->id}/kurikulum/akses-edit")
            ->assertOk()
            ->assertSee('Permintaan Akses Edit');

        $this->actingAs($serumpun)
            ->post("/{$serumpun->id}/kurikulum/tp", [
                'subject_id' => $this->fisika->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'kode_tp' => 'TP.FS0',
                'deskripsi' => 'TP fisika sebelum izin (tidak sah).',
                'alokasi_waktu' => 4,
            ])->assertStatus(403);

        // Ajukan permintaan.
        $this->actingAs($serumpun)
            ->post("/{$serumpun->id}/kurikulum/akses-edit", [
                'subject_id' => $this->fisika->id,
                'academic_year_id' => $this->ay->id,
                'reason' => 'Ikut menyusun TP & ATP Fisika serumpun.',
            ])->assertStatus(302);

        $grant = KurikulumEditGrant::firstOrFail();
        $this->assertSame(KurikulumEditGrant::STATUS_PENDING, $grant->status);

        // Guru Matematika (bukan editor, bukan pengampu Fisika) tidak boleh memutuskan.
        $this->actingAs($this->guru)
            ->post("/{$this->guru->id}/kurikulum/akses-edit/{$grant->id}/approve")
            ->assertStatus(403);

        // Tim kurikulum menyetujui.
        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/akses-edit/{$grant->id}/approve")
            ->assertStatus(302);
        $this->assertSame(KurikulumEditGrant::STATUS_APPROVED, $grant->fresh()->status);

        // Setelah disetujui: boleh mengelola TP Fisika.
        $this->actingAs($serumpun)
            ->post("/{$serumpun->id}/kurikulum/tp", [
                'subject_id' => $this->fisika->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'kode_tp' => 'TP.FS1',
                'deskripsi' => 'TP fisika oleh pemegang izin edit.',
                'alokasi_waktu' => 6,
            ])->assertStatus(302);

        // Akses dicabut kembali → tidak bisa mengelola lagi.
        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/akses-edit/{$grant->id}/revoke")
            ->assertStatus(302);
        $this->assertSame(KurikulumEditGrant::STATUS_REVOKED, $grant->fresh()->status);

        $this->actingAs($serumpun)
            ->post("/{$serumpun->id}/kurikulum/tp", [
                'subject_id' => $this->fisika->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'kode_tp' => 'TP.FS2',
                'deskripsi' => 'TP fisika setelah dicabut (tidak sah).',
                'alokasi_waktu' => 4,
            ])->assertStatus(403);
    }

    public function test_pengampu_mapel_dapat_menyetujui_permintaan_mapelnya(): void
    {
        $umum = SubjectGroup::firstOrCreate(['code' => 'umum'], ['name' => 'Umum', 'sort_order' => 1, 'is_active' => true]);
        $this->math->update(['subject_group_id' => $umum->id]);
        $this->fisika->update(['subject_group_id' => $umum->id]);

        $serumpun = $this->makeExtraUser('Guru Serumpun Matematika', 'serumpun.math@test.local', 'Guru Mapel');
        $this->assignTeaching($serumpun, $this->fisika); // bagian rumpun Umum (tidak mengampu Matematika)

        $this->actingAs($serumpun)
            ->post("/{$serumpun->id}/kurikulum/akses-edit", [
                'subject_id' => $this->math->id,
                'academic_year_id' => $this->ay->id,
                'reason' => 'Membantu menyusun ATP Matematika.',
            ])->assertStatus(302);

        $grant = KurikulumEditGrant::firstOrFail();

        // Pengampu Matematika (guru) melihat & menyetujui permintaan mapelnya.
        $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/akses-edit")
            ->assertOk()
            ->assertSee('Guru Serumpun Matematika');

        $this->actingAs($this->guru)
            ->post("/{$this->guru->id}/kurikulum/akses-edit/{$grant->id}/approve")
            ->assertStatus(302);
        $this->assertSame(KurikulumEditGrant::STATUS_APPROVED, $grant->fresh()->status);

        // Pemegang izin dapat mengelola TP Matematika.
        $this->actingAs($serumpun)
            ->post("/{$serumpun->id}/kurikulum/tp", [
                'subject_id' => $this->math->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'kode_tp' => 'TP.MT.X1',
                'deskripsi' => 'TP matematika oleh pemegang izin (keroyokan).',
                'alokasi_waktu' => 8,
            ])->assertStatus(302);
    }

    // ─────────────────────────────────────────────────────────────
    // FIXTURE
    // ─────────────────────────────────────────────────────────────

    private function makeLiburAwalTahun(): Kaldik
    {
        return Kaldik::create([
            'name' => 'Libur Awal Tahun Ajaran',
            'category' => Kaldik::CATEGORY_KALDIK,
            'semester' => 'ganjil',
            'academic_year_id' => $this->ay->id,
            'type' => Kaldik::TYPE_LIBUR,
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-12',
            'is_active' => true,
        ]);
    }

    private function makeCp(): CapaianPembelajaran
    {
        return CapaianPembelajaran::create([
            'school_id' => $this->school->id,
            'subject_id' => $this->math->id,
            'fase' => 'D',
            'elemen' => 'Bilangan',
            'deskripsi' => 'Peserta didik mampu memahami bilangan bulat dan operasinya.',
            'urutan' => 1,
            'is_active' => true,
            'created_by' => $this->kurikulum->id,
        ]);
    }

    private function makeTp(string $kode, int $jp): TujuanPembelajaran
    {
        return TujuanPembelajaran::create([
            'school_id' => $this->school->id,
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'fase' => 'D',
            'kode_tp' => $kode,
            'deskripsi' => "Tujuan pembelajaran {$kode}.",
            'elemen' => 'Bilangan',
            'alokasi_waktu' => $jp,
            'urutan' => (int) substr($kode, -1),
            'is_active' => true,
            'created_by' => $this->kurikulum->id,
        ]);
    }

    private function seedFixture(): void
    {
        // Rombel & mapel tingkat dibuat sesudahnya; observer rombel cukup
        // memakai keadaan bersih supaya baris uji tidak tertimpa sisa uji lain.
        \App\Observers\StudyGroupSubjectObserver::enable();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Test Kurikulum',
            'code' => 'UTKUR',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '77777777',
            'name' => 'Sekolah Uji Kurikulum',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'code' => 'VII',
            'fase' => 'D',
            'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->grade->id,
            'name' => '7A',
            'code' => '7A',
            'room' => '701',
            'is_active' => true,
        ]);

        $this->math = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'MAT',
            'name' => 'Matematika',
            'credit_hours' => 6,
            'is_active' => true,
        ]);

        $this->fisika = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'FIS',
            'name' => 'Fisika',
            'credit_hours' => 2,
            'is_active' => true,
        ]);

        // Beban JP existing: jenjang + rombel (fallback berjenjang).
        GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'subject_id' => $this->math->id,
            'allocation_hours' => 5,
            'is_active' => true,
        ]);
        GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'subject_id' => $this->fisika->id,
            'allocation_hours' => 3,
            'is_active' => true,
        ]);

        $kurikulumRole = Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]);
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web'], ['level' => 12]);

        \App\Models\Permission::firstOrCreate(['name' => 'impersonate_role', 'guard_name' => 'web']);
        \App\Models\Permission::firstOrCreate(['name' => 'teacher-attendance_manual', 'guard_name' => 'web']);
        \App\Models\Permission::firstOrCreate(['name' => 'teacher-attendance_view', 'guard_name' => 'web']);

        $this->kurikulum = User::create([
            'name' => 'Koor Kurikulum',
            'email' => 'koor.kurikulum@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->kurikulum->assignRole($kurikulumRole);

        $this->guru = User::create([
            'name' => 'Guru Matematika',
            'email' => 'guru.matematika@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->guru->assignRole($guruRole);

        $this->seedPermissionSnapshot($this->kurikulum, ['jadwalkbm.read']);
        $this->seedPermissionSnapshot($this->guru, ['jadwalkbm.read']);

        Schema::disableForeignKeyConstraints();

        try {
            foreach ([
                [$this->kurikulum, 'Pimpinan & Struktural Pendidikan', 'Koordinator Kurikulum'],
                [$this->guru, 'Pendidik / Guru', 'Guru Mapel'],
            ] as [$user, $jenis, $jabatan]) {
                DB::table('gtk_employments')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    'school_id' => $this->school->id,
                    'status_kepegawaian' => 'GTY',
                    'jenis_gtk' => $jenis,
                    'jabatan' => $jabatan,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // Beban JP rombel (otoritatif untuk kelas) — math 4 JP.
        // Observer rombel sudah menyusulkan baris tanpa guru; baris di sini
        // hanya melengkapi guru, sehingga tidak bentrok dengan indeks unik
        // (rombel + mapel + TA).
        StudyGroupSubject::updateOrCreate([
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $this->math->id,
        ], [
            'school_id' => $this->school->id,
            'teacher_id' => $this->guru->id,
            'weekly_hours' => 4,
            'is_active' => true,
        ]);

        // Plotting mengajar: weekly_hours 0 → memaksa fallback ke study_group_subjects.
        $decreeId = (string) Str::uuid();
        DB::table('institution_decrees')->insert([
            'id' => $decreeId,
            'decree_number' => 'TEST/KUR/001',
            'decree_type' => 'teaching_assignment',
            'title' => 'SK Pembagian Tugas Mengajar (Uji Kurikulum)',
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'issued_date' => now()->format('Y-m-d'),
            'effective_date' => now()->format('Y-m-d'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        TeachingAssignment::create([
            'decree_id' => $decreeId,
            'teacher_id' => $this->guru->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $this->math->id,
            'weekly_hours' => 0,
            'status' => 'active',
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function seedPermissionSnapshot(User $user, array $permissions): void
    {
        $roleDimension = implode(',', $user->fresh()->effectiveRoles()) ?: 'default';

        $scopeKey = ScopeKey::fromComponents(
            schoolId: $this->school->id,
            academicYearId: 'global',
            roleDimension: $roleDimension,
            tenantId: 'local',
        )->value;

        DB::table('permission_snapshots')->insert([
            'user_id' => $user->id,
            'scope_key' => $scopeKey,
            'scope_school_id' => $this->school->id,
            'fingerprint' => hash('sha256', $user->id.$scopeKey),
            'permissions' => json_encode(array_values($permissions)),
            'revoked' => json_encode([]),
            'is_current' => 1,
            'created_at' => now(),
            'archived_at' => null,
        ]);
    }

    private function assignTeaching(User $user, Subject $subject): void
    {
        $decreeId = DB::table('institution_decrees')->value('id') ?: (string) Str::uuid();

        TeachingAssignment::create([
            'decree_id' => $decreeId,
            'teacher_id' => $user->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $subject->id,
            'weekly_hours' => 0,
            'status' => 'active',
        ]);
    }

    private function makeExtraUser(string $name, string $email, string $jabatan): User
    {
        $role = Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]);

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);
        $this->seedPermissionSnapshot($user, ['jadwalkbm.read']);

        Schema::disableForeignKeyConstraints();

        try {
            DB::table('gtk_employments')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'school_id' => $this->school->id,
                'status_kepegawaian' => 'GTY',
                'jenis_gtk' => 'Pendidik / Guru',
                'jabatan' => $jabatan,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $user;
    }

    public function test_guru_dapat_melihat_info_kurikulum_tanpa_melihat_pengaturan_profil(): void
    {
        $this->actingAs($this->guru)
            ->get("/{$this->guru->id}/kurikulum/profil")
            ->assertOk()
            ->assertSee('Info Pembaruan Kurikulum')
            ->assertSee('Baca sumber:')
            ->assertSee('Alur Lengkap Penyusunan Kurikulum')
            ->assertDontSee('Pengaturan Profil')
            ->assertDontSee('Simpan Profil');
    }

    public function test_tu_dapat_melihat_info_kurikulum_tanpa_mengubah_profil(): void
    {
        $tu = $this->makeExtraUser('Tata Usaha Uji', 'tu.profil@test.local', 'Tata Usaha');

        $this->actingAs($tu)
            ->get("/{$tu->id}/kurikulum/profil")
            ->assertOk()
            ->assertSee('Info Pembaruan Kurikulum')
            ->assertSee('Alur Lengkap Penyusunan Kurikulum')
            ->assertDontSee('Pengaturan Profil');
    }

    public function test_ksp_dapat_mengubah_profil_kurikulum(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();
        $ksp = $this->makeExtraUser('Kepala Satuan Pendidikan Uji', 'ksp.profil@test.local', 'Kepala Satuan Pendidikan');

        $this->actingAs($ksp)
            ->get("/{$ksp->id}/kurikulum/profil")
            ->assertOk()
            ->assertSee('Simpan Profil');

        $this->actingAs($ksp)
            ->post("/{$ksp->id}/kurikulum/profil", [
                'academic_year_id' => $this->ay->id,
                'curriculum_profile_id' => $kbc->id,
                'kokurikuler_type' => 'p5ra',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('school_curriculum_settings', [
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
        ]);
    }

    public function test_profil_kurikulum_kbc_ditetapkan_dan_tp_membawa_nilai_cinta(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();

        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/profil", [
                'academic_year_id' => $this->ay->id,
                'curriculum_profile_id' => $kbc->id,
                'kokurikuler_type' => 'p5ra',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('school_curriculum_settings', [
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
            'kokurikuler_type' => 'p5ra',
        ]);

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/profil")
            ->assertOk()
            ->assertSee('Profil Kurikulum')
            ->assertSee('Kurikulum Berbasis Cinta');

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum")
            ->assertOk()
            ->assertSee('Kurikulum Berbasis Cinta');

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/perangkat")
            ->assertOk()
            ->assertSee('Daftar Modul Ajar')
            ->assertSee('Kurikulum Berbasis Cinta');

        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/tp", [
                'subject_id' => $this->math->id,
                'grade_level_id' => $this->grade->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'kode_tp' => 'TP-KBC-01',
                'deskripsi' => 'Peserta didik mampu membaca ayat dengan penuh cinta kepada Allah.',
                'kbc_values' => ['hubbullah', 'hubbunnaas'],
                'kbc_indicator' => 'Menunjukkan sikap cinta kepada Allah dan sesama saat pembelajaran.',
                'alokasi_waktu' => 2,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $tp = TujuanPembelajaran::where('kode_tp', 'TP-KBC-01')->firstOrFail();
        $this->assertSame(['hubbullah', 'hubbunnaas'], $tp->kbc_values);
        $this->assertSame($kbc->id, $tp->curriculum_profile_id);

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/tp")
            ->assertOk()
            ->assertSee('Cinta kepada Allah')
            ->assertSee('Cinta kepada Sesama');

        $perangkat = new PerangkatPembelajaran(['tipe' => PerangkatPembelajaran::TIPE_UMUM]);
        $perangkat->setRelation('curriculumProfile', $kbc);
        $this->assertArrayHasKey('kbc', $perangkat->groups());
    }

    public function test_projek_p5ra_kbc_disimpan_dengan_dimensi_dan_aktivitas(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();

        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/profil", [
                'academic_year_id' => $this->ay->id,
                'curriculum_profile_id' => $kbc->id,
                'kokurikuler_type' => 'p5ra',
            ])
            ->assertRedirect();

        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/proyek", [
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'type' => 'p5ra',
                'title' => 'Kampung Cinta Lingkungan',
                'theme' => 'Gaya Hidup Berkelanjutan',
                'description' => 'Projek kolaboratif membersihkan lingkungan madrasah.',
                'dimensions' => ['hubbulbiah', 'hubbunnaas'],
                'grade_level_ids' => [$this->grade->id],
                'start_date' => '2026-08-01',
                'end_date' => '2026-08-31',
                'status' => 'active',
                'activities' => [
                    ['judul' => 'Observasi lingkungan', 'deskripsi' => 'Mengamati kondisi kebersihan.', 'tanggal' => '2026-08-05'],
                    ['judul' => 'Aksi bersih-bersih', 'deskripsi' => 'Kerja bakti bersama.', 'tanggal' => '2026-08-12'],
                ],
            ])
            ->assertRedirect();

        $project = CurriculumProject::firstOrFail();
        $this->assertSame('p5ra', $project->type);
        $this->assertSame(['hubbulbiah', 'hubbunnaas'], $project->dimensions);
        $this->assertCount(2, $project->activities);
        $this->assertSame($kbc->id, $project->curriculum_profile_id);

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/proyek")
            ->assertOk()
            ->assertSee('Kampung Cinta Lingkungan')
            ->assertSee('Cinta kepada Lingkungan');

        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'Santri Projek',
            'nis' => 'PRJ-01',
            'nisn' => 'PRJ-01',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/proyek/{$project->id}/nilai", [
                'student_id' => $student->id,
                'scores' => ['hubbulbiah' => 4, 'hubbunnaas' => 3],
                'notes' => 'Aktif dan peduli lingkungan.',
                'evidence_note' => 'Foto aksi kebersihan dan karya poster.',
                'evidence_url' => 'https://contoh.test/bukti-projek',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('curriculum_project_assessments', [
            'project_id' => $project->id,
            'student_id' => $student->id,
            'average' => 3.50,
            'predicate' => 'Sangat Baik',
            'evidence_note' => 'Foto aksi kebersihan dan karya poster.',
        ]);

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/proyek/{$project->id}")
            ->assertOk()
            ->assertSee('Santri Projek')
            ->assertSee('Sangat Baik');

        $cetak = $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/proyek/{$project->id}/cetak");
        $cetak->assertOk();
        $this->assertSame('application/pdf', $cetak->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $cetak->getContent());

        $pdf = $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/proyek/{$project->id}/pdf");
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_prompt_ai_kbc_memuat_profil_nilai_dan_struktur_kbc(): void
    {
        $generator = app(AiContentGenerator::class);
        $method = new \ReflectionMethod($generator, 'rpmMessages');
        $messages = $method->invoke($generator, [
            'subject' => 'Akidah Akhlak',
            'grade' => 'Kelas VIII',
            'fase' => 'D',
            'academic_year' => '2026/2027',
            'semester' => 'ganjil',
            'topik' => 'Adab kepada sesama',
            'jumlah_pertemuan' => 2,
            'bahasa' => 'id',
            'instruksi' => null,
            'curriculum' => [
                'code' => 'kbc_kemenag',
                'name' => 'Kurikulum Berbasis Cinta (KBC) — Kemenag',
                'authority' => 'kemenag',
                'labels' => ['unit_label' => 'Madrasah', 'perangkat_label' => 'Modul Ajar', 'kokurikuler_label' => 'P5RA'],
                'values' => ['hubbullah' => 'Cinta kepada Allah', 'hubbunnaas' => 'Cinta kepada Sesama'],
                'kokurikuler' => 'P5RA',
            ],
        ]);

        $prompt = $messages[0]['content'].' '.$messages[1]['content'];
        $this->assertStringContainsString('Kurikulum Berbasis Cinta', $prompt);
        $this->assertStringContainsString('Cinta kepada Allah', $prompt);
        $this->assertStringContainsString('"kbc"', $prompt);
        $this->assertStringContainsString('P5RA', $prompt);
    }

    public function test_perangkat_kbc_tidak_boleh_final_tanpa_integrasi_nilai_cinta(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();

        SchoolCurriculumSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
            'kokurikuler_type' => 'p5ra',
        ]);

        $this->makeLiburAwalTahun();
        $tp = $this->makeTp('TP.KBC.01', 100);

        $atp = AlurTujuanPembelajaran::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'fase' => 'D',
            'teacher_id' => $this->guru->id,
            'status' => 'draft',
            'total_jp' => 0,
            'created_by' => $this->kurikulum->id,
        ]);

        $this->actingAs($this->guru);
        $this->post("/{$this->guru->id}/kurikulum/perangkat", [
            'atp_id' => $atp->id,
            'study_group_id' => $this->group->id,
            'judul' => 'Modul Ajar KBC Matematika',
        ])->assertRedirect();

        $perangkat = PerangkatPembelajaran::firstOrFail();
        $perangkat->update(['curriculum_profile_id' => $kbc->id]);

        $this->actingAs($this->kurikulum);
        $this->put("/{$this->kurikulum->id}/kurikulum/perangkat/{$perangkat->id}", [
            'judul' => 'Modul Ajar KBC Matematika',
            'status' => 'final',
        ])->assertSessionHas('error');

        $this->assertSame('draft', $perangkat->fresh()->status);

        $this->put("/{$this->kurikulum->id}/kurikulum/perangkat/{$perangkat->id}", [
            'judul' => 'Modul Ajar KBC Matematika',
            'status' => 'draft',
            'desain' => [
                'tema_kbc' => 'Cinta kepada Allah',
                'materi_insersi' => 'Bilangan sebagai tanda keteraturan ciptaan Allah.',
                'pilar_kbc' => 'Cinta kepada Allah',
                'indikator_kbc' => 'Peserta didik menunjukkan rasa syukur atas keteraturan.',
                'refleksi_kbc' => 'Apa yang membuat saya bersyukur hari ini?',
                'asesmen_kbc' => 'Observasi sikap syukur dan tanggung jawab.',
            ],
        ])->assertRedirect();

        $perangkat->refresh();
        $workflow = app(\App\Services\Evaluasi\ReviewWorkflowService::class);
        $assignments = $workflow->submit($perangkat, $this->kurikulum, [$this->guru->id]);
        $workflow->decide($perangkat, $assignments->first()->id, $this->guru, 'approved');

        $this->assertSame('final', $perangkat->fresh()->status);

        $this->get("/{$this->kurikulum->id}/kurikulum/perangkat/{$perangkat->id}")
            ->assertOk()
            ->assertSee('Checklist Integrasi KBC')
            ->assertSee('100% lengkap');
    }

    public function test_bank_tema_dan_aktivitas_p5ra_dapat_disimpan(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();

        SchoolCurriculumSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
            'kokurikuler_type' => 'p5ra',
        ]);

        $this->actingAs($this->kurikulum)
            ->post("/{$this->kurikulum->id}/kurikulum/proyek/bank", [
                'academic_year_id' => $this->ay->id,
                'type' => 'p5ra',
                'kind' => 'theme',
                'title' => 'Cinta Lingkungan Sekolah',
                'description' => 'Tema internal untuk aksi kebersihan lingkungan.',
                'dimensions' => ['hubbulbiah'],
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('curriculum_project_bank_items', [
            'school_id' => $this->school->id,
            'type' => 'p5ra',
            'kind' => 'theme',
            'title' => 'Cinta Lingkungan Sekolah',
        ]);

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/proyek/bank")
            ->assertOk()
            ->assertSee('Cinta Lingkungan Sekolah')
            ->assertSee('Cinta kepada Lingkungan');
    }

    public function test_daftar_cp_mengikuti_filter_profil_aktif_dan_arsip(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();
        $merdeka = CurriculumProfile::where('code', 'merdeka_dinas')->firstOrFail();

        SchoolCurriculumSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
            'kokurikuler_type' => 'p5ra',
        ]);

        CapaianPembelajaran::create([
            'school_id' => $this->school->id,
            'subject_id' => $this->math->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
            'fase' => 'D',
            'elemen' => 'Bilangan',
            'deskripsi' => 'CP KBC Matematika',
            'is_active' => true,
        ]);

        CapaianPembelajaran::create([
            'school_id' => $this->school->id,
            'subject_id' => $this->fisika->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $merdeka->id,
            'fase' => 'D',
            'elemen' => 'Pengukuran',
            'deskripsi' => 'CP Merdeka Fisika',
            'is_active' => true,
        ]);

        // Lingkup jabatan (bukan Menu Guru): tampilkan CP semua mapel sekolah.
        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/cp?lingkup=semua&profile_scope=active")
            ->assertOk()
            ->assertSee('CP KBC Matematika')
            ->assertDontSee('CP Merdeka Fisika');

        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/cp?lingkup=semua&profile_scope=all")
            ->assertOk()
            ->assertSee('CP KBC Matematika')
            ->assertSee('CP Merdeka Fisika');
    }

    public function test_pemetaan_massal_profil_sekolah_oleh_super_admin(): void
    {
        $this->seed(\Database\Seeders\CurriculumProfileSeeder::class);
        $kbc = CurriculumProfile::where('code', 'kbc_kemenag')->firstOrFail();

        $admin = User::create([
            'name' => 'Super Admin Pemetaan',
            'email' => 'superadmin.pemetaan@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_system_admin' => true,
        ]);
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'], ['level' => 1]);
        $admin->assignRole($role);

        $this->actingAs($admin)
            ->get("/{$admin->id}/schools-global/kurikulum-profile")
            ->assertOk()
            ->assertSee('Dashboard & Pemetaan Profil Kurikulum')
            ->assertSee($this->school->name)
            ->assertSee('Riwayat Batch Pemetaan');

        $this->actingAs($admin)
            ->post("/{$admin->id}/schools-global/kurikulum-profile", [
                'academic_year_id' => $this->ay->id,
                'assignments' => [
                    $this->school->id => [
                        'curriculum_profile_id' => $kbc->id,
                        'kokurikuler_type' => 'p5ra',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('school_curriculum_settings', [
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'curriculum_profile_id' => $kbc->id,
            'kokurikuler_type' => 'p5ra',
        ]);

        $batchId = CurriculumProfileMappingLog::firstOrFail()->batch_id;

        $this->actingAs($admin)
            ->post("/{$admin->id}/schools-global/kurikulum-profile/{$batchId}/rollback")
            ->assertRedirect();

        $this->assertDatabaseMissing('school_curriculum_settings', [
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
        ]);
    }

    public function test_halaman_import_kurikulum_dan_template_tersedia(): void
    {
        $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/import")
            ->assertOk()
            ->assertSee('Import Kurikulum')
            ->assertSee('CP')
            ->assertSee('ATP_ITEM');

        $response = $this->actingAs($this->kurikulum)
            ->get("/{$this->kurikulum->id}/kurikulum/import/template?academic_year_id={$this->ay->id}&semester=ganjil");

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type')
        );
    }

    // ─────────────────────────────────────────────────────────────
    // IMPORT PER GURU MAPEL
    // ─────────────────────────────────────────────────────────────

    public function test_import_kurikulum_guru_mapel_dibatasi_ke_mapel_yang_diamput(): void
    {
        $path = $this->makeCpWorkbook([
            ['2026/2027', 'FIS', 'Fisika', 'D', 'Pemahaman', 'CP Fisika uji', 1, 1],
            ['2026/2027', 'MAT', 'Matematika', 'D', 'Pemahaman', 'CP Matematika uji', 1, 1],
        ]);

        $result = (new KurikulumImport(
            $this->school,
            $this->ay,
            'ganjil',
            true,
            $this->guru,
            [$this->math->id]          // hanya Matematika yang diampu
        ))->import(new UploadedFile($path, 'uji_import.xlsx', null, null, true));

        $this->assertSame(1, $result['stats']['cp_created']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('tidak mengampu', $result['errors'][0]);

        $this->assertDatabaseHas('capaian_pembelajaran', [
            'subject_id' => $this->math->id,
            'fase' => 'D',
        ]);
        $this->assertDatabaseMissing('capaian_pembelajaran', [
            'subject_id' => $this->fisika->id,
        ]);

        @unlink($path);
    }

    public function test_import_kurikulum_tim_tetap_bisa_semua_mapel(): void
    {
        $path = $this->makeCpWorkbook([
            ['2026/2027', 'FIS', 'Fisika', 'D', 'Pemahaman', 'CP Fisika uji', 1, 1],
            ['2026/2027', 'MAT', 'Matematika', 'D', 'Pemahaman', 'CP Matematika uji', 1, 1],
        ]);

        // allowedSubjectIds = null → tim kurikulum (tanpa batas mapel).
        $result = (new KurikulumImport($this->school, $this->ay, 'ganjil', true, $this->kurikulum, null))
            ->import(new UploadedFile($path, 'uji_import.xlsx', null, null, true));

        $this->assertSame(2, $result['stats']['cp_created']);
        $this->assertSame([], $result['errors']);

        @unlink($path);
    }

    public function test_template_import_guru_mapel_hanya_memuat_mapel_dan_guru_yang_diamput(): void
    {
        $filename = 'uji_template_per_mapel.xlsx';

        (new KurikulumImportTemplateExport(
            $this->school,
            $this->ay,
            'ganjil',
            [$this->math->id],
            $this->guru
        ))->download($filename);

        $path = storage_path("app/templates/{$filename}");
        $this->assertFileExists($path);

        $book = IOFactory::load($path);

        $mapelSheet = $book->getSheetByName('REF_MAPEL');
        $mapel = array_values(array_filter(array_map(
            fn ($row) => trim((string) ($row[1] ?? '')),
            $mapelSheet->rangeToArray('A2:B'.$mapelSheet->getHighestRow(), null, true, false, false)
        )));
        $this->assertContains('Matematika', $mapel);
        $this->assertNotContains('Fisika', $mapel);

        $guruSheet = $book->getSheetByName('REF_GURU');
        $guru = array_values(array_filter(array_map(
            fn ($row) => trim((string) ($row[0] ?? '')),
            $guruSheet->rangeToArray('A2:A'.$guruSheet->getHighestRow(), null, true, false, false)
        )));
        $this->assertSame([$this->guru->name], $guru);

        @unlink($path);
    }

    public function test_import_perangkat_satu_baris_per_pertemuan(): void
    {
        $this->makeTp('TP.01', 4);

        AlurTujuanPembelajaran::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'subject_id' => $this->math->id,
            'grade_level_id' => $this->grade->id,
            'fase' => 'D',
            'teacher_id' => $this->guru->id,
            'status' => 'draft',
            'total_jp' => 0,
            'created_by' => $this->kurikulum->id,
        ]);


        $path = $this->makePerangkatWorkbook([
            ['2026/2027', 'ganjil', 'Matematika', 'Kelas 7', $this->guru->name, 'RPM Bilangan Bulat',
                1, 'Santri kelas 7', 'Bilangan bulat', 'Bernalar kritis', 'CP uji', 'TP uji', 'Bilangan negatif',
                'IPA', 'Pembelajaran berbasis masalah', 'Orang tua', 'Kelas berkelompok', 'Kuis daring',
                'Apersepsi', 'Kerja kelompok', 'Simpulan bersama', 'Kuis lisan', 'Observasi', 'Tes tulis'],
            [null, null, null, null, null, null,
                2, null, 'Penjumlahan bilangan bulat', null, null, null, null,
                null, null, null, null, null,
                'Mengulas pertemuan 1', 'Permainan garis bilangan', 'Penugasan rumah', 'Tanya jawab', 'Lembar kerja', 'Soal cerita'],
        ]);

        $result = (new KurikulumImport($this->school, $this->ay, 'ganjil', true, $this->guru, [$this->math->id]))
            ->import(new UploadedFile($path, 'perangkat.xlsx', null, null, true));


        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['stats']['perangkat_created']);

        $perangkat = PerangkatPembelajaran::firstOrFail();
        $this->assertSame('RPM Bilangan Bulat', $perangkat->judul);
        $this->assertSame($this->grade->id, $perangkat->grade_level_id);
        $this->assertSame(PerangkatPembelajaran::TIPE_UMUM, $perangkat->tipe);
        $this->assertSame($this->guru->id, $perangkat->teacher_id);

        // Isian di pertemuan 1 saja → dipakai apa adanya; isian di beberapa
        // pertemuan → digabung berlabel pertemuan.
        $this->assertSame('Bernalar kritis', $perangkat->desainValue('profil_lulusan'));
        $this->assertSame('Bilangan negatif', $perangkat->desainValue('topik'));
        $this->assertStringContainsString('Pertemuan 1 — Bilangan bulat', $perangkat->desainValue('identifikasi_materi'));
        $this->assertStringContainsString('Pertemuan 2 — Penjumlahan bilangan bulat', $perangkat->desainValue('identifikasi_materi'));
        $this->assertStringContainsString('Pertemuan 2 — Permainan garis bilangan', $perangkat->desainValue('kegiatan_inti'));

        // Asesmen masuk baris matriks yang tepat dan jenisnya terisi.
        $matrix = $perangkat->assessmentMatrix();
        $this->assertStringContainsString('Pertemuan 2 — Soal cerita', $matrix['akhir']['instrumen']);
        $this->assertSame('Awal Pembelajaran', $matrix['awal']['jenis']);

        // Simpan ulang dari editor tidak menghapus isian hasil import.
        $perangkat->update(['desain' => $perangkat->mergeDesain(['topik' => 'Topik dari editor'])]);

        $perangkat->refresh();
        $this->assertSame('Topik dari editor', $perangkat->desainValue('topik'));
        $this->assertStringContainsString('Pertemuan 2 — Permainan garis bilangan', $perangkat->desainValue('kegiatan_inti'));

        @unlink($path);
    }

    /**
     * Workbook minimal berisi sheet PERANGKAT format per pertemuan.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makePerangkatWorkbook(array $rows): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('PERANGKAT');
        $sheet->fromArray([
            'Tahun Ajaran', 'Semester', 'Mapel', 'Kelas', 'Guru', 'Judul RPM',
            'Pertemuan', 'Peserta Didik', 'Materi Pelajaran', 'Dimensi Profil Lulusan',
            'Capaian Pembelajaran:', 'Tujuan Pembelajaran', 'Topik Pembelajaran',
            'Lintas Disiplin Ilmu', 'Praktik Pedagogik', 'Kemitraan Pembelajaran',
            'Lingkungan Pembelajaran', 'Pemanfaatan Digital',
            'Kegiatan Awal', 'Kegiatan Inti', 'Kegiatan Penutup',
            'Asesmen Awal:', 'Asesmen Proses', 'Asesmen Akhir',
        ], null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        $path = tempnam(sys_get_temp_dir(), 'perangkat_import_').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return $path;
    }

    /**
     * Workbook minimal berisi sheet CP untuk uji import.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeCpWorkbook(array $rows): string
    {        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('CP');
        $sheet->fromArray([
            'Tahun Ajaran', 'Kode Mapel', 'Mapel', 'Fase', 'Elemen', 'Deskripsi', 'Urutan', 'Aktif',
        ], null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        $path = tempnam(sys_get_temp_dir(), 'cp_import_').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return $path;
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\NilaiFormatif;
use App\Models\NilaiSumatif;
use App\Models\PembiasaanPagi;
use App\Models\PenghargaanAkademik;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TahfidzJuzProgress;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Services\SumatifHarianService;
use App\Support\AcademicNilai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SumatifHarianDinamisTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $studyGroup;

    private Subject $subject;

    private User $teacher;

    private TeacherAdminBook $book;

    private string $gradeLevelId;

    /** @var array<int, Student> */
    private array $students = [];

    private int $baseObLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->baseObLevel = ob_get_level();

        // Permission yang dicek langsung oleh layout sidebar.
        Permission::firstOrCreate(['name' => 'impersonate_role', 'guard_name' => 'web']);

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Nilai', 'code' => 'UUN',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '88888888',
            'name' => 'Sekolah Uji Nilai',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2025/2026',
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $this->gradeLevelId = (string) Str::uuid();
        DB::table('grade_levels')->insert([
            'id' => $this->gradeLevelId, 'school_id' => $this->school->id, 'level' => 8, 'name' => 'Kelas 8',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->studyGroup = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->gradeLevelId,
            'name' => '8A', 'code' => '8A', 'is_active' => true,
        ]);

        $this->subject = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'MAT',
            'name' => 'Matematika',
            'credit_hours' => 4,
            'is_active' => true,
        ]);

        $role = Role::create(['name' => 'Satuan Pendidikan', 'guard_name' => 'web', 'level' => 3]);

        $this->teacher = User::create([
            'name' => 'Guru Nilai',
            'email' => 'guru.nilai@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->teacher->assignRole($role);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->teacher->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Pendidik / Guru',
            'jabatan' => 'Guru Umum',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        for ($i = 1; $i <= 2; $i++) {
            $student = Student::create([
                'school_id' => $this->school->id,
                'nisn' => '99900000'.$i,
                'name' => 'Santri '.$i,
                'gender' => 'L',
            ]);
            $this->students[] = $student;

            DB::table('student_class_histories')->insert([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'study_group_id' => $this->studyGroup->id,
                'academic_year_id' => $this->ay->id,
                'is_active' => 1,
                'attendance_number' => $i,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->book = TeacherAdminBook::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->studyGroup->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        // Modul leger kini dibatasi: guru pada fixture ini adalah wali kelas rombel uji.
        $this->studyGroup->forceFill(['homeroom_teacher_id' => $this->teacher->id])->save();
    }

    protected function tearDown(): void
    {
        // Bersihkan buffer yang mungkin tertinggal dari render halaman legacy/grid.
        while (ob_get_level() > $this->baseObLevel) {
            ob_end_clean();
        }

        parent::tearDown();
    }

    // ─────────────────────────────────────────────────────────────
    // SERVICE: kolom dinamis + aturan RS yang sama
    // ─────────────────────────────────────────────────────────────

    public function test_dynamic_columns_added_and_rs_uses_all_filled_values(): void
    {
        $service = app(SumatifHarianService::class);

        // Default = S1–S6 legacy
        $columns = $service->columnsFor($this->book);
        $this->assertSame(SumatifHarianService::LEGACY_IDS, array_column($columns, 'id'));

        // Tambah 2 kolom baru + rename label S1
        $newId1 = (string) Str::uuid();
        $newId2 = (string) Str::uuid();
        $saved = $service->saveColumns($this->book, [
            ['id' => 's1', 'label' => 'Sumatif Harian 1'],
            ...array_map(fn ($id, $label) => ['id' => $id, 'label' => $label], array_slice(SumatifHarianService::LEGACY_IDS, 1), ['Sumatif 2', 'Sumatif 3', 'Sumatif 4', 'Sumatif 5', 'Sumatif 6']),
            ['id' => $newId1, 'label' => 'Praktik'],
            ['id' => $newId2, 'label' => 'Proyek'],
        ]);

        $this->assertCount(8, $saved);
        $this->assertSame('Praktik', $saved[6]['label']);
        $this->assertFalse($saved[6]['legacy']);

        // Isi nilai: s1=80, s2=90, kolom baru=100 & 70 → RS = 85
        $row = $service->upsertSumatif($this->book, $this->students[0]->id, [
            'sh' => ['s1' => 80, 's2' => 90, $newId1 => 100, $newId2 => 70],
            'sts' => 88,
            'sas' => 92,
        ]);

        $this->assertSame('80.00', $row->s1);
        $this->assertSame('90.00', $row->s2);
        $this->assertSame(85.0, (float) $row->rs);
        $this->assertSame(100.0, (float) $row->sumatif_harian[$newId1]);
        $this->assertSame(70.0, (float) $row->sumatif_harian[$newId2]);

        // Nilai turunan terisi seragam
        $this->assertNotNull($row->rsa);
        $this->assertNotNull($row->nr_murni);
        $this->assertNotNull($row->nr_final);
    }

    public function test_delete_dynamic_column_prunes_values_and_recalcs(): void
    {
        $service = app(SumatifHarianService::class);
        $newId = (string) Str::uuid();

        $service->saveColumns($this->book, [
            ['id' => 's1', 'label' => 'S1'],
            ['id' => $newId, 'label' => 'Praktik'],
        ]);

        $row = $service->upsertSumatif($this->book, $this->students[0]->id, [
            'sh' => ['s1' => 80, $newId => 100],
        ]);
        $this->assertSame(90.0, (float) $row->rs);

        // Hapus kolom dinamis → nilai ikut terhapus & RS dihitung ulang
        $service->saveColumns($this->book, [
            ['id' => 's1', 'label' => 'S1'],
        ]);

        $row->refresh();
        $this->assertNull($row->sumatif_harian);
        $this->assertSame(80.0, (float) $row->rs);
    }

    public function test_legacy_values_readable_and_partial_update_does_not_wipe_sh(): void
    {
        $service = app(SumatifHarianService::class);

        // Data legacy: hanya kolom fisik s1..s6 yang terisi (JSON null)
        $legacy = NilaiSumatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            's1' => 70, 's2' => 90,
        ]);

        $columns = $service->columnsFor($this->book);
        $values = $service->valuesFor($legacy, $columns);
        $this->assertSame(70.0, $values['s1']);
        $this->assertSame(90.0, $values['s2']);

        // Partial update (hanya SAS) tidak boleh menghapus SH
        $updated = $service->upsertSumatif($this->book, $this->students[0]->id, ['sas' => 95]);
        $this->assertSame('70.00', $updated->s1);
        $this->assertSame('90.00', $updated->s2);
        $this->assertSame(80.0, (float) $updated->rs);
        $this->assertSame('95.00', $updated->sas);
    }

    // ─────────────────────────────────────────────────────────────
    // HTTP: wizard, autosave, grid wali kelas, legacy → RS sama
    // ─────────────────────────────────────────────────────────────

    public function test_all_input_paths_use_same_rs_rule(): void
    {
        $this->actingAs($this->teacher);
        $studentId = $this->students[0]->id;

        // 1) Wizard3 (Buku Administrasi) — sh map
        $this->post("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3", [
            'sumatif' => [
                $studentId => [
                    'sh' => ['s1' => 80, 's2' => 100],
                    'sts_murni' => 90,
                    'sts' => 90,
                    'sas_murni' => 85,
                    'sas' => 85,
                ],
            ],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)->where('student_id', $studentId)->first();
        $this->assertSame(90.0, (float) $row->rs);

        // 2) Autosave — payload sama
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $studentId => ['sh' => ['s1' => 80, 's2' => 100], 'sts_murni' => 90, 'sts' => 90, 'sas_murni' => 85, 'sas' => 85],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row->refresh();
        $this->assertSame(90.0, (float) $row->rs);

        // 3) Grid wali kelas (nilai-kelas sts store, tab mapel)
        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $studentId => ['sh' => ['s1' => 80, 's2' => 100], 'sts_murni' => 90, 'sts' => 90],
            ],
        ])->assertRedirect();

        $row->refresh();
        $this->assertSame(90.0, (float) $row->rs);

        // 4) Halaman legacy (nilai sts store) — format lama s1/s2 tanpa sh[]
        $this->post("/{$this->teacher->id}/schools/nilai/{$this->book->id}/sts", [
            'nilai' => [
                $studentId => ['s1' => 80, 's2' => 100, 'sts' => 90],
            ],
        ])->assertRedirect();

        $row->refresh();
        $this->assertSame(90.0, (float) $row->rs, 'RS harus sama di semua jalur input');
        $this->assertNotNull($row->nr_final, 'NR Final kini terisi di semua jalur (unified).');
    }

    // ─────────────────────────────────────────────────────────────
    // LEGER & RAPOR tetap membaca STS + aturan predikat sama
    // ─────────────────────────────────────────────────────────────

    public function test_columns_endpoint_saves_definitions(): void
    {
        $this->actingAs($this->teacher);

        $newId = (string) Str::uuid();

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/kolom", [
            'columns' => [
                ['id' => 's1', 'label' => 'Sumatif Harian 1'],
                ['id' => 's2', 'label' => 'Sumatif 2'],
                ['id' => 's3', 'label' => 'Sumatif 3'],
                ['id' => 's4', 'label' => 'Sumatif 4'],
                ['id' => 's5', 'label' => 'Sumatif 5'],
                ['id' => 's6', 'label' => 'Sumatif 6'],
                ['id' => $newId, 'label' => 'Praktik'],
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $columns = app(SumatifHarianService::class)->columnsFor($this->book->fresh());
        $this->assertCount(7, $columns);
        $this->assertSame('Praktik', $columns[6]['label']);
        $this->assertFalse($columns[6]['legacy']);
    }

    public function test_wizard3_and_grid_pages_render_with_dynamic_columns(): void
    {
        $service = app(SumatifHarianService::class);
        $newId = (string) Str::uuid();

        $service->saveColumns($this->book, [
            ['id' => 's1', 'label' => 'Sumatif Harian 1'],
            ['id' => $newId, 'label' => 'Praktik'],
        ]);

        $service->upsertSumatif($this->book, $this->students[0]->id, [
            'sh' => ['s1' => 80, $newId => 95],
            'sts' => 90,
        ]);

        $this->actingAs($this->teacher);

        // Wizard3 (Buku Administrasi) — kolom dinamis + tombol kelola kolom + modal murni
        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3")
            ->assertOk()
            ->assertSee('Kelola Kolom')
            ->assertSee('murniModalW3')
            ->assertSee('Praktik')
            ->assertSee('unsavedChangesModal')
            ->assertSee('unsavedChangesSave')
            ->assertSee('UnsavedChangesGuard')
            // Regresi: CSS kolom beku tidak boleh terjebak di dalam @if(session('success'))
            ->assertSee('.nilai-scroll { max-height: 72vh', false)
            ->assertSee('#sumatif-table thead tr:first-child th:nth-child(-n+3)', false)
            ->assertSee('#sumatif-table tbody td:nth-child(-n+3)', false);

        // Grid wali kelas — kolom dinamis ikut tampil (tab mapel)
        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts?tab=mapel&admin_book_id={$this->book->id}")
            ->assertOk()
            ->assertSee('Praktik')
            ->assertSee('unsavedChangesModal')
            ->assertSee('unsavedChangesSave')
            ->assertSee('UnsavedChangesGuard');

        // Halaman legacy kini dialihkan ke leger baru (sheet per-mapel buku tsb)
        $legacy = $this->get("/{$this->teacher->id}/schools/nilai/{$this->book->id}/sts");
        $legacy->assertRedirect();
        $this->get($legacy->headers->get('Location'))
            ->assertOk()
            ->assertSee('Praktik');
    }

    public function test_rapor_note_saved_and_leger_uses_kktp_term(): void
    {
        $service = app(SumatifHarianService::class);
        $service->upsertSumatif($this->book, $this->students[0]->id, ['sh' => ['s1' => 80], 'sts' => 90, 'sas' => 90]);

        $this->actingAs($this->teacher);

        // Kebijakan Tahap 3: catatan rapor = wali kelas. Tetapkan guru sebagai wali rombel.
        $this->studyGroup->forceFill(['homeroom_teacher_id' => $this->teacher->id])->save();

        // Halaman rapor index + tombol catatan wali kelas
        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor?academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('Catatan');

        // Simpan catatan wali kelas (kolom existing homeroom_note)
        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/{$this->students[0]->id}/catatan", [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'homeroom_note' => 'Pertahankan semangat belajar.',
        ])->assertRedirect();

        $this->assertDatabaseHas('raport_registrations', [
            'student_id' => $this->students[0]->id,
            'homeroom_note' => 'Pertahankan semangat belajar.',
        ]);

        // Rapor SAS render PDF dan menyimpan final_score/predicate (nilai akhir).
        // nr_final = (80×50 + 90×25 + 90×25)/100 = 85
        $rapor = $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/{$this->students[0]->id}/cetak?academic_year_id={$this->ay->id}&semester=ganjil&jenis=sas");
        $rapor->assertOk();

        $this->assertDatabaseHas('raport_registrations', [
            'student_id' => $this->students[0]->id,
            'predicate' => AcademicNilai::predikat(85.0),
        ]);

        // Leger langsung PDF. Istilah seragam KKTP diverifikasi dari view yang sama.
        $leger = $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/leger/cetak?academic_year_id={$this->ay->id}&semester=ganjil");
        $leger->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $leger->getContent());

        $legerHtml = view('nilai-kelas.leger-cetak', app(\App\Services\Arsip\LegerPdfService::class)->buildData(
            $this->studyGroup->school_id,
            $this->studyGroup,
            $this->ay,
            (string) $this->ay->id,
            'ganjil',
            'sts',
        ) + ['userId' => $this->teacher->id])->render();
        $this->assertStringContainsString('KKTP', $legerHtml);
        $this->assertStringNotContainsString('KKM', $legerHtml);
    }

    public function test_leger_sas_menyimpan_kolom_sas_dan_tidak_menimpa_sts(): void
    {
        $this->actingAs($this->teacher);
        $student = $this->students[0];

        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", [
            'tab' => 'leger',
            'leger_mode' => 'sas',
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'leger_sts' => [
                $student->id => [
                    $this->book->id => ['sas' => 88],
                ],
            ],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $student->id)
            ->first();

        $this->assertNotNull($row, 'Baris nilai harus terbentuk dari leger SAS.');
        $this->assertSame(88.0, (float) $row->sas, 'Nilai SAS dari leger harus masuk ke kolom sas.');
        $this->assertSame(88.0, (float) $row->sas_murni, 'Nilai Murni SAS otomatis diisi bila masih kosong.');
        $this->assertNull($row->sts, 'Menyimpan SAS tidak boleh menimpa kolom STS.');

        // Nilai SAS harus terbaca rapor SAS.
        $html = app(\App\Services\Arsip\RaporPdfService::class)->renderHtml(
            $this->school->id,
            $this->studyGroup,
            $this->ay,
            (string) $this->ay->id,
            'ganjil',
            'sas',
            $student,
        );
        $this->assertStringContainsString('88.0', $html);
    }

    public function test_leger_sas_and_sts_show_different_scores(): void
    {
        $service = app(SumatifHarianService::class);
        // nr_final = (80×50 + 90×25 + 80×25)/100 = 82.5
        $service->upsertSumatif($this->book, $this->students[0]->id, ['sh' => ['s1' => 80], 'sts' => 90, 'sas' => 80]);

        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/leger/cetak?academic_year_id={$this->ay->id}&semester=ganjil";

        // Leger STS → PDF; isi diverifikasi dari view sumber yang sama.
        $sts = $this->get($base.'&jenis=sts');
        $sts->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $sts->getContent());

        $stsHtml = view('nilai-kelas.leger-cetak', app(\App\Services\Arsip\LegerPdfService::class)->buildData(
            $this->studyGroup->school_id,
            $this->studyGroup,
            $this->ay,
            (string) $this->ay->id,
            'ganjil',
            'sts',
        ) + ['userId' => $this->teacher->id])->render();
        $this->assertStringContainsString('SUMATIF TENGAH SEMESTER (STS)', $stsHtml);
        $this->assertStringContainsString('90', $stsHtml);

        // Leger SAS → Nilai Akhir / NR Final (82.5 → dibulatkan 83).
        $sas = $this->get($base.'&jenis=sas');
        $sas->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $sas->getContent());

        $sasHtml = view('nilai-kelas.leger-cetak', app(\App\Services\Arsip\LegerPdfService::class)->buildData(
            $this->studyGroup->school_id,
            $this->studyGroup,
            $this->ay,
            (string) $this->ay->id,
            'ganjil',
            'sas',
        ) + ['userId' => $this->teacher->id])->render();
        $this->assertStringContainsString('AKHIR SEMESTER (SAS)', $sasHtml);
        $this->assertStringContainsString('83', $sasHtml);

        // Rapor SAS pakai nilai akhir; Rapor STS tetap jalan
        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/{$this->students[0]->id}/cetak?academic_year_id={$this->ay->id}&semester=ganjil&jenis=sas")
            ->assertOk();

        $this->assertDatabaseHas('raport_registrations', [
            'student_id' => $this->students[0]->id,
            'final_score' => 82.5,
        ]);
    }

    public function test_kktp_single_value_writes_both_columns(): void
    {
        $this->actingAs($this->teacher);

        // Halaman KKTP admin lama sudah dihapus — KKTP diatur di Peta Kurikulum (kolom N-KKTP).
        // Jalur berikut menguji halaman grade-levels: satu nilai KKTP → kedua kolom mirror.
        $this->post("/{$this->teacher->id}/grade-levels/{$this->gradeLevelId}/kktp", [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'kktp' => [$this->subject->id => 82],
        ])->assertRedirect();

        $row = DB::table('subject_kktp')
            ->where('subject_id', $this->subject->id)
            ->where('grade_level_id', $this->gradeLevelId)
            ->first();

        $this->assertEquals(82.0, (float) $row->kktp_score);
        $this->assertEquals(82.0, (float) $row->kkm_score);
    }

    public function test_leger_and_rapor_render_with_shared_rules(): void
    {
        $service = app(SumatifHarianService::class);

        foreach ($this->students as $i => $student) {
            $service->upsertSumatif($this->book, $student->id, [
                'sh' => ['s1' => 80],
                'sts' => $i === 0 ? 95 : 70,
            ]);
        }

        $this->actingAs($this->teacher);

        // Leger cetak langsung PDF
        $leger = $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/leger/cetak");
        $leger->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $leger->getContent());

        // Rapor cetak (PDF)
        $rapor = $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/{$this->students[0]->id}/cetak");
        $rapor->assertOk();
        $this->assertStringContainsString('application/pdf', $rapor->headers->get('Content-Type'));

        // Aturan predikat sama di dua tempat
        $this->assertSame("Mumtaz Murtafi'", AcademicNilai::predikat(96.0));
        $this->assertSame('Roosib', AcademicNilai::predikat(70.0));
        $this->assertSame('—', AcademicNilai::predikat(null));
    }

    public function test_sheet_leger_sas_dan_kolom_lengkap_mapel_render(): void
    {
        $service = app(SumatifHarianService::class);
        $service->upsertSumatif($this->book, $this->students[0]->id, [
            'sh' => ['s1' => 80, 's2' => 90],
            'sts' => 88,
            'sas' => 92,
        ]);

        NilaiFormatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'skor_lkpd' => 3.5,
            'skor_diskusi' => 4,
            'skor_kuis' => 3,
            'skor_antarteman' => 3.5,
        ]);

        PenghargaanAkademik::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'jujur' => 4, 'disiplin' => 4, 'peduli' => 4, 'adab' => 4, 'kehadiran' => 4, 'keaktifan' => 4,
        ]);

        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";

        // Sheet Leger SAS — judul dinamis + tabel read-only (tanpa input leger_sts)
        $this->get($base."?tab=leger&leger=sas&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('Leger Nilai SAS')
            ->assertDontSee('leger_sts[', false);

        // Sheet Leger STS kini baca-saja juga (input nilai di tab Mapel)
        $this->get($base."?tab=leger&leger=sts&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('Leger Nilai STS')
            ->assertSee('baca-saja')
            ->assertDontSee('leger_sts[', false);

        // Halaman leger: JS (urut/cari/autosave) dirender oleh layout — dan TIDAK ganda
        $legerPage = $this->get($base."?tab=leger&leger=sts&academic_year_id={$this->ay->id}&semester=ganjil");
        $legerPage->assertOk()->assertSee('initSortableTable', false);
        $this->assertSame(1, substr_count($legerPage->getContent(), 'const kolomColumnsUrl'), 'Skrip kolom tidak boleh dirender ganda.');
        $this->assertLegerGridRapi($legerPage->getContent());

        // Sheet per-mapel: kolom SAS/RSA/NR Murni/Penghargaan/Formatif ikut tampil
        $this->get($base."?tab=mapel&admin_book_id={$this->book->id}&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('Penghargaan Akademik')
            ->assertSee('NR Murni')
            ->assertSee('NR Final')
            ->assertSee('RATA-')
            ->assertSee('Penilaian Asesmen Formatif');
    }

    public function test_data_nilai_kewenangan_waka_dan_alur_wali_guru(): void
    {
        // Wali kelas → langsung ke Leger kelasnya (bukan Data Nilai umum)
        $this->actingAs($this->teacher)
            ->get("/{$this->teacher->id}/schools/nilai")
            ->assertRedirect(route('user.schools.nilai-kelas.sts', [
                'userId' => $this->teacher->id,
                'studyGroupId' => $this->studyGroup->id,
            ]));

        // Waka (kewenangan jabatan) → melihat seluruh rombel satuan pendidikan
        $waka = $this->makeSatuanUser('Wakil Kepala Satuan Pendidikan', 'waka.nilai@test.local');
        $this->actingAs($waka)
            ->get("/{$waka->id}/schools/nilai")
            ->assertOk()
            ->assertSee('8A');

        // Guru mapel non-wali → diarahkan ke Buku Nilai Saya
        $guru = $this->makeSatuanUser('Guru Umum', 'guru.mapel.nilai@test.local');
        TeacherAdminBook::create([
            'teacher_id' => $guru->id,
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->studyGroup->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);
        $this->actingAs($guru)
            ->get("/{$guru->id}/schools/nilai")
            ->assertRedirect(route('user.schools.guru-mapel.index', ['userId' => $guru->id]));

        // Sidebar: menu Data Nilai hanya untuk KSP/Waka/Kurikulum/TU
        $this->actingAs($guru)
            ->get("/{$guru->id}/todos")
            ->assertOk()
            ->assertDontSee('Data Nilai');
        $this->actingAs($waka)
            ->get("/{$waka->id}/todos")
            ->assertOk()
            ->assertSee('Data Nilai');
    }

    private function makeSatuanUser(string $jabatan, string $email): User
    {
        $role = Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 3]);
        $user = User::create([
            'name' => 'Uji '.$jabatan,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Kependidikan',
            'jabatan' => $jabatan,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Pastikan grid tabel leger konsisten: seluruh baris selebar sama (tidak ada kolom ekstra/kurang). */
    private function assertLegerGridRapi(string $html): void
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();
        $xp = new \DOMXPath($dom);
        $table = $xp->query('//table[@id="tab-leger"]')->item(0);
        $this->assertNotNull($table, 'Tabel leger tidak ditemukan.');

        $occupied = [];
        $rowIndex = 0;
        foreach ($xp->query('./thead/tr | ./tbody/tr', $table) as $tr) {
            $col = 0;
            foreach ($xp->query('./th | ./td', $tr) as $cell) {
                while (isset($occupied[$rowIndex][$col])) { $col++; }
                $cs = max(1, (int) $cell->getAttribute('colspan'));
                $rs = max(1, (int) $cell->getAttribute('rowspan'));
                for ($r = $rowIndex; $r < $rowIndex + $rs; $r++) {
                    for ($c = $col; $c < $col + $cs; $c++) { $occupied[$r][$c] = true; }
                }
                $col += $cs;
            }
            $rowIndex++;
        }

        $maxCols = 0;
        for ($r = 0; $r < $rowIndex; $r++) { $maxCols = max($maxCols, count($occupied[$r] ?? [])); }
        $this->assertGreaterThan(0, $maxCols, 'Grid leger kosong.');
        for ($r = 0; $r < $rowIndex; $r++) {
            $this->assertSame($maxCols, count($occupied[$r] ?? []),
                'Baris tabel leger ke-'.($r + 1).' tidak selebar baris lain (indikasi kolom ekstra/kurang).');
        }
    }

    public function test_leger_sas_menampilkan_grup_agama_umum_pembiasaan_tahfidz(): void
    {
        // Mapel Agama (Fiqih) agar grup AGAMA tampil berdampingan dengan UMUM
        $agamaSubject = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'FQH',
            'name' => 'Fiqih',
            'credit_hours' => 2,
            'is_active' => true,
        ]);
        TeacherAdminBook::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => $agamaSubject->id,
            'study_group_id' => $this->studyGroup->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        // Pembiasaan Pagi (per buku mapel — agregasi per santri di leger)
        PembiasaanPagi::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'skor_doa' => 90,
            'skor_hiwar' => 85,
            'skor_conversation' => 88,
        ]);

        // Progres juz tertinggi
        TahfidzJuzProgress::create([
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'juz_number' => 5,
            'status' => 'sedang',
            'percentage' => 60,
        ]);

        // Halaqoh aktif
        $workUnitId = DB::table('work_units')->value('id');
        $groupId = (string) Str::uuid();
        DB::table('tahfidz_groups')->insert([
            'id' => $groupId,
            'work_unit_id' => $workUnitId,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'name' => 'Halaqah Umar',
            'gender' => 'putra',
            'teacher_id' => $this->teacher->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tahfidz_group_members')->insert([
            'id' => (string) Str::uuid(),
            'tahfidz_group_id' => $groupId,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'join_date' => now()->format('Y-m-d'),
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";

        // Leger SAS: grup PEMBIASAAN PAGI + TAHFIDZ + AGAMA/UMUM + nilai
        $sasPage = $this->get($base."?tab=leger&leger=sas&academic_year_id={$this->ay->id}&semester=ganjil");
        $sasPage->assertOk()
            ->assertSee('PEMBIASAAN PAGI')
            ->assertSee('TAHFIDZ')
            ->assertSee('Hiwar')
            ->assertSee('Conversation')
            ->assertSee('Halaqoh')
            ->assertSee('AGAMA')
            ->assertSee('UMUM')
            ->assertSee('Halaqah Umar')
            ->assertSee('90.0')
            ->assertDontSee('leger_sts[', false);
        $this->assertLegerGridRapi($sasPage->getContent());

        // Leger STS: header grup AGAMA/UMUM tampil, tanpa kolom Pembiasaan/Tahfidz
        $this->get($base."?tab=leger&leger=sts&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('AGAMA')
            ->assertSee('UMUM')
            ->assertDontSee('PEMBIASAAN PAGI');
    }

    public function test_index_mengarah_ke_leger_rombel_untuk_wali_kelas(): void
    {
        $this->studyGroup->forceFill(['homeroom_teacher_id' => $this->teacher->id])->save();

        $this->actingAs($this->teacher)
            ->get("/{$this->teacher->id}/schools/nilai-kelas")
            ->assertRedirect(route('user.schools.nilai-kelas.sts', [
                'userId' => $this->teacher->id,
                'studyGroupId' => $this->studyGroup->id,
            ]));
    }

    public function test_guru_non_wali_ditolak_akses_leger(): void
    {
        $guruLain = User::create([
            'name' => 'Guru Non Wali',
            'email' => 'guru.nonwali@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $guruLain->assignRole(Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]));

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $guruLain->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Pendidik / Guru',
            'jabatan' => 'Guru Umum',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($guruLain)
            ->get("/{$guruLain->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts")
            ->assertStatus(403);

        $this->actingAs($guruLain)
            ->get("/{$guruLain->id}/schools/nilai-kelas/{$this->studyGroup->id}/leger/cetak")
            ->assertStatus(403);
    }

    public function test_mapel_tab_wajib_nilai_murni_sebelum_kolom_sts_sas(): void
    {
        $this->actingAs($this->teacher);
        $url = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";
        $sid = $this->students[0]->id;

        // STS tanpa Nilai Murni → ditolak
        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [$sid => ['sts' => 80]],
        ])->assertSessionHasErrors("nilai.{$sid}.sts");

        // SAS tanpa Nilai Murni SAS → ditolak
        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [$sid => ['sas' => 82]],
        ])->assertSessionHasErrors("nilai.{$sid}.sas");

        // Isi Nilai Murni lebih dahulu → tersimpan
        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [$sid => ['sts_murni' => 85, 'sts' => 85, 'sas_murni' => 88, 'sas' => 88]],
        ])->assertSessionHasNoErrors();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->first();
        $this->assertNotNull($row);
        $this->assertSame(85.0, (float) $row->sts_murni);
        $this->assertSame(88.0, (float) $row->sas_murni);

        // Kolom Nilai Murni & input spreadsheet tampil di tab Mapel
        $this->get($url."?tab=mapel&admin_book_id={$this->book->id}&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('N. Murni')
            ->assertSee('sheet-input', false)
            ->assertSee('murniModal');
    }

    public function test_tab_mapel_menyimpan_penghapusan_sts_sas_meski_nilai_murni_ada(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;
        $url = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";

        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 85,
                    'sts' => 85,
                    'sas_murni' => 88,
                    'sas' => 88,
                ],
            ],
        ])->assertRedirect();

        // Hapus STS/SAS; Nilai Murni tetap tersimpan.
        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 85,
                    'sts' => '',
                    'sas_murni' => 88,
                    'sas' => '',
                ],
            ],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        $this->assertSame(85.0, (float) $row->sts_murni);
        $this->assertSame(88.0, (float) $row->sas_murni);
        $this->assertNull($row->sts);
        $this->assertNull($row->sas);
    }

    public function test_nilai_murni_mengisi_otomatis_sts_sas_dan_tetap_bisa_dikoreksi(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;
        $url = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";

        // Hanya Nilai Murni yang dikirim → kolom STS/SAS ikut terisi.
        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 85,
                    'sas_murni' => 88,
                ],
            ],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        $this->assertSame(85.0, (float) $row->sts, 'STS otomatis mengikuti Nilai Murni STS.');
        $this->assertSame(88.0, (float) $row->sas, 'SAS otomatis mengikuti Nilai Murni SAS.');
        // NR Murni = (RS 80 + RSA 86,5) / 2 = 83,25; RSA = (STS 85 + SAS 88) / 2.
        // NR Final = (NR Murni 83,25×50 + STS 85×25 + SAS 88×25) / 100 = 84,88,
        // dibulatkan ke terdekat sesuai aturan sekolah menjadi 85.
        $this->assertSame(83.25, (float) $row->nr_murni);
        $this->assertSame(85.0, (float) $row->nr_final, 'NR Final dihitung dari NR Murni dan dibulatkan.');

        // Koreksi manual STS/SAS tidak ditimpa walau Nilai Murni tetap ada.
        $this->post($url, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 85,
                    'sts' => 70,
                    'sas_murni' => 88,
                    'sas' => 75,
                ],
            ],
        ])->assertRedirect();

        $row->refresh();
        $this->assertSame(70.0, (float) $row->sts, 'Koreksi manual STS harus dipertahankan.');
        $this->assertSame(75.0, (float) $row->sas, 'Koreksi manual SAS harus dipertahankan.');
    }

    public function test_autosave_buku_nilai_menyimpan_penghapusan_semua_nilai_baris(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        app(SumatifHarianService::class)->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 80, 's2' => 90],
            'sts_murni' => 85,
            'sts' => 85,
            'sas_murni' => 88,
            'sas' => 88,
        ]);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '', 's2' => '', 's3' => '', 's4' => '', 's5' => '', 's6' => ''],
                    'sts_murni' => '',
                    'sts' => '',
                    'sas_murni' => '',
                    'sas' => '',
                    'raport_sts' => '',
                    'ket' => '',
                ],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        $this->assertNull($row->s1, 'Penghapusan SH harus tersimpan.');
        $this->assertNull($row->s2);
        $this->assertNull($row->sts_murni);
        $this->assertNull($row->sts);
        $this->assertNull($row->sas_murni);
        $this->assertNull($row->sas);
        $this->assertNull($row->rs);
        $this->assertNull($row->nr_final);
    }

    public function test_autosave_buku_nilai_menyimpan_komponen_sts_berbobot(): void
    {
        // Autosave adalah jalur tulis utama wizard3. Komponen praktik/tulis
        // yang diketik guru harus tersimpan dan dinilai memakai bobotnya.
        $this->actingAs($this->teacher);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sts',
            'columns' => [
                ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 30],
                ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 70],
            ],
        ])->assertOk();
        $this->book->refresh();

        $sid = $this->students[0]->id;

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '87', 's2' => '89'],
                    'sts_murni' => '90',
                    'sts_components' => ['praktik' => '100', 'tulis' => '80'],
                    'sas_murni' => '90',
                    'sas' => '90',
                ],
            ],
        ])->assertOk()
            ->assertJson(['saved' => true])
            // Nilai akhir STS/SAS dikirim balik agar sel di halaman ikut
            // berubah tanpa guru perlu memuat ulang.
            ->assertJsonPath('saved_rows.0.sts', 86)
            ->assertJsonPath('saved_rows.0.sas', 90);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        $this->assertSame(100.0, (float) $row->sts_components['praktik']);
        $this->assertSame(80.0, (float) $row->sts_components['tulis']);
        $this->assertSame('86.00', $row->sts);
    }

    public function test_nr_final_manual_bertahan_saat_komponen_sts_aktif(): void
    {
        // Regresi: nilai komponen STS pernah menimpa daftar nilai SH di
        // upsertSumatif(), sehingga RS hilang dan NR Final manual dihitung
        // ulang dari rumus — angka guru kembali setelah halaman dimuat ulang.
        $this->actingAs($this->teacher);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sts',
            'columns' => [
                ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 30],
                ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 70],
            ],
        ])->assertOk();
        $this->book->refresh();

        $sid = $this->students[0]->id;

        // Simpan dasar: SH 87 & 89 (RS 88), STS 86, SAS 90 → RSA 88,
        // NR Murni = (88 + 88) / 2 = 88.
        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 87, 's2' => 89],
                    'sts_murni' => 90,
                    'sts_components' => ['praktik' => 100, 'tulis' => 80],
                    'sas_murni' => 90,
                    'sas' => 90,
                ],
            ],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();
        $this->assertSame(88.0, (float) $row->rs);
        $this->assertSame(88.0, (float) $row->nr_murni);

        // Guru mengoreksi NR Final ke 90 (di atas NR Murni 88).
        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 87, 's2' => 89],
                    'sts_murni' => 90,
                    'sts_components' => ['praktik' => 100, 'tulis' => 80],
                    'sas_murni' => 90,
                    'sas' => 90,
                    'nr_final' => 90,
                ],
            ],
        ])->assertRedirect();

        $row->refresh();
        $this->assertTrue((bool) $row->nr_final_manual);
        $this->assertSame(90.0, (float) $row->nr_final);
        $this->assertSame(88.0, (float) $row->rs);
        $this->assertSame(88.0, (float) $row->nr_murni);
    }

    public function test_mengosongkan_sts_sas_tidak_diisi_ulang_dari_nilai_murni(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        app(SumatifHarianService::class)->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 80],
            'sts_murni' => 85,
            'sts' => 85,
            'sas_murni' => 88,
            'sas' => 88,
        ]);

        // Guru mengosongkan STS/SAS; Nilai Murni tetap ada.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 85,
                    'sts' => '',
                    'sas_murni' => 88,
                    'sas' => '',
                ],
            ],
        ])->assertOk();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        $this->assertSame(85.0, (float) $row->sts_murni);
        $this->assertSame(88.0, (float) $row->sas_murni);
        $this->assertNull($row->sts, 'STS yang dikosongkan tidak boleh diisi ulang dari Nilai Murni.');
        $this->assertNull($row->sas, 'SAS yang dikosongkan tidak boleh diisi ulang dari Nilai Murni.');
    }

    public function test_sync_s6_formatif_tidak_menghapus_nilai_sumatif_harian(): void
    {
        $sid = $this->students[0]->id;
        $service = app(SumatifHarianService::class);

        $service->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 80, 's2' => 90],
        ]);

        // Sinkronisasi S6 (formatif) hanya boleh mengubah S6.
        $service->upsertSumatif($this->book, $sid, ['s6' => 85]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        $this->assertSame(80.0, (float) $row->s1, 'S1 tidak boleh terhapus saat sync S6.');
        $this->assertSame(90.0, (float) $row->s2, 'S2 tidak boleh terhapus saat sync S6.');
        $this->assertSame(85.0, (float) $row->s6);
        $this->assertSame(85.0, (float) $row->rs, 'RS = rata-rata S1, S2, dan S6.');
    }

    public function test_mapel_s6_otomatis_dari_formatif_dan_nilai_turunan_terupdate(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        // Formatif (wizard 4) tersimpan dengan rata-rata 90
        \App\Models\NilaiFormatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $sid,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'skor_lkpd' => 90,
            'skor_diskusi' => 90,
            'skor_kuis' => 90,
            'skor_antarteman' => 90,
            'nr_final' => 90,
        ]);

        $res = $this->withHeaders(['Accept' => 'application/json'])->post(
            "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts",
            [
                'tab' => 'mapel',
                'admin_book_id' => $this->book->id,
                'nilai' => [$sid => ['sh' => ['s1' => 80]]],
            ]
        );

        $res->assertOk()->assertJson(['success' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(90.0, (float) $row->s6, 'S6 otomatis dari rata-rata formatif.');
        $this->assertSame(85.0, (float) $row->rs, 'RS = rata-rata S1 dan S6.');

        $json = $res->json();
        $this->assertSame(85.0, (float) $json['saved_rows'][0]['rs']);
        $this->assertArrayHasKey('rsa', $json['saved_rows'][0]);
        $this->assertArrayHasKey('nr_murni', $json['saved_rows'][0]);
        $this->assertArrayHasKey('nr_final', $json['saved_rows'][0]);
    }

    public function test_kelola_kolom_sumatif_dari_tab_mapel(): void
    {
        $this->actingAs($this->teacher);

        $columns = [
            ['id' => 's1', 'label' => 'S1'],
            ['id' => 's2', 'label' => 'S2'],
            ['id' => 's3', 'label' => 'S3'],
            ['id' => 's4', 'label' => 'S4'],
            ['id' => 's5', 'label' => 'S5'],
            ['id' => 's6', 'label' => 'S6'],
            ['id' => 'kolom-baru-1', 'label' => 'Praktik Lapangan'],
        ];

        $this->postJson("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts/kolom", [
            'admin_book_id' => $this->book->id,
            'columns' => $columns,
        ])->assertOk()->assertJson(['success' => true]);

        $saved = app(SumatifHarianService::class)->columnsFor($this->book->fresh());
        $this->assertCount(7, $saved);
        $this->assertSame('Praktik Lapangan', $saved[6]['label']);

        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts?tab=mapel&admin_book_id={$this->book->id}&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('Praktik Lapangan');
    }

    public function test_formatif_sub_kolom_rata_per_aspek_tersinkron_ke_s6(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        $this->post("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w4", [
            'formatif' => [
                $sid => [
                    'lkpd_scores' => [80, 90, 70, 100],
                    'diskusi_scores' => [90, 90],
                    'kuis_scores' => [100, 80, 60],
                    'antarteman_scores' => [70, 70, 70, 70],
                ],
            ],
        ])->assertRedirect();

        $fmt = \App\Models\NilaiFormatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->first();

        $this->assertNotNull($fmt);
        // Satu-satunya baris berisi: pembagi = jumlah kolom terisi tiap aspek.
        $this->assertSame(85.0, (float) $fmt->skor_lkpd);          // (80+90+70+100)/4
        $this->assertSame(90.0, (float) $fmt->skor_diskusi);       // (90+90)/2
        $this->assertSame(80.0, (float) $fmt->skor_kuis);          // (100+80+60)/3
        $this->assertSame(70.0, (float) $fmt->skor_antarteman);    // (70×4)/4
        $this->assertSame(81.25, (float) $fmt->nr_final, 'NR Final = rata-rata rata aspek.');
        $this->assertCount(4, $fmt->lkpd_scores);

        $sumatif = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->first();
        $this->assertNotNull($sumatif);
        $this->assertSame(81.25, (float) $sumatif->s6, 'S6 tersinkron dari rata-rata formatif.');

        // Halaman wizard 4 menampilkan grid sub-kolom + tombol tambah kolom
        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w4")
            ->assertOk()
            ->assertSee('data-name-prefix="formatif[', false)
            ->assertSee('tf-col-add-aspect')
            ->assertSee('tf-avg-cell" data-aspect="lkpd" data-divisor="4"', false)
            ->assertSee('unsavedChangesModal')
            ->assertSee('UnsavedChangesGuard');
    }

    public function test_kelola_kolom_formatif_dari_buku_nilai(): void
    {
        $this->actingAs($this->teacher);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w4/kolom", [
            'columns' => [
                'lkpd' => ['P1', 'P2', 'P3', 'P4', 'P5'],
                'diskusi' => ['1', '2', '3', '4'],
                'kuis' => ['1', '2', '3', '4'],
                'antarteman' => ['1', '2', '3', '4'],
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertCount(5, $this->book->fresh()->formatif_columns['lkpd']);

        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w4")
            ->assertOk()
            ->assertSee('tf-col-add-aspect')
            ->assertSee('P5');
    }

    public function test_autosave_sh_tidak_menghapus_s6_dan_rs_menyertakan_s6(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        // Formatif → S6 = 90
        \App\Models\NilaiFormatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $sid,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'skor_lkpd' => 90, 'skor_diskusi' => 90, 'skor_kuis' => 90, 'skor_antarteman' => 90,
            'nr_final' => 90,
        ]);

        // Autosave SH dari Buku Nilai (hanya S1) — tidak boleh menghapus S6
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [$sid => ['sh' => ['s1' => 80]]],
        ])->assertOk()->assertJson(['saved' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(90.0, (float) $row->s6, 'S6 tidak terhapus oleh autosave SH.');
        $this->assertSame(85.0, (float) $row->rs, 'RS = rata-rata S1 dan S6.');
    }

    public function test_rs_pembagi_seragam_maksimum_kolom_kelas(): void
    {
        $service = app(SumatifHarianService::class);

        // Santri 1 mengisi 4 kolom → pembagi kelas = 4
        $service->upsertSumatif($this->book, $this->students[0]->id, [
            'sh' => ['s1' => 10, 's2' => 10, 's3' => 10, 's4' => 10],
        ]);

        // Santri 2 hanya 1 kolom → tetap dibagi 4 (bukan 1)
        $rowB = $service->upsertSumatif($this->book, $this->students[1]->id, [
            'sh' => ['s1' => 80],
        ]);

        $this->assertSame(20.0, (float) $rowB->rs, 'RS santri 2 = 80 / 4 (pembagi seragam kelas).');

        $rowA = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $this->students[0]->id)
            ->first();
        $this->assertSame(10.0, (float) $rowA->rs, 'RS santri 1 = 40 / 4.');
    }

    public function test_hapus_kolom_formatif_dinomori_ulang(): void
    {
        $this->actingAs($this->teacher);

        // 5 kolom → hapus kolom ke-3 → server menomori ulang otomatis (1,2,3,4)
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w4/kolom", [
            'columns' => [
                'lkpd' => ['1', '2', '4', '5'],
                'diskusi' => ['1', '2', '3', '4'],
                'kuis' => ['1', '2', '3', '4'],
                'antarteman' => ['1', '2', '3', '4'],
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(['1', '2', '3', '4'], $this->book->fresh()->formatif_columns['lkpd']);
    }

    public function test_presensi_buku_nilai_terlambat_dengan_keterangan(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        $this->post("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w1", [
            'attendance_date' => now()->toDateString(),
            'status' => [$sid => 'terlambat'],
            'notes' => [$sid => 'Datang terlambat 10 menit'],
        ])->assertRedirect();

        $this->assertDatabaseHas('admin_presensi_siswa', [
            'student_id' => $sid,
            'status' => 'terlambat',
            'notes' => 'Datang terlambat 10 menit',
        ]);

        // Desain presensi memakai kelas Velzon (btn-icon + btn-soft-*) + fungsi klik tersedia
        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w1")
            ->assertOk()
            ->assertSee('btn-icon', false)
            ->assertSee('btn-soft-', false)
            ->assertSee('setW1Status', false)
            ->assertSee('__w1AutoSave', false)
            ->assertSee('w1-autosave-indicator', false)
            ->assertSee('w1SetAll', false)
            ->assertSee('w1-count-hadir', false);
    }

    public function test_autosave_formatif_wizard4_berhasil(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        $res = $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'formatif',
            'formatif' => [
                $sid => [
                    'lkpd_scores' => [80, 90],
                    'diskusi_scores' => [70, 70],
                    'kuis_scores' => [100],
                    'antarteman_scores' => [80, 80, 80],
                ],
            ],
        ]);

        $res->assertOk()->assertJson(['saved' => true]);

        $fmt = \App\Models\NilaiFormatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)->first();

        $this->assertNotNull($fmt);
        // Satu baris berisi → tiap aspek dibagi jumlah kolom terisinya.
        $this->assertSame(85.0, (float) $fmt->skor_lkpd);        // (80+90)/2
        $this->assertSame(70.0, (float) $fmt->skor_diskusi);     // (70+70)/2
        $this->assertSame(100.0, (float) $fmt->skor_kuis);       // 100/1
        $this->assertSame(80.0, (float) $fmt->skor_antarteman);  // (80×3)/3
        // overall = (85 + 70 + 100 + 80) / 4 = 83.75
        $this->assertSame(83.75, (float) $fmt->nr_final);

        $sumatif = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)->first();
        $this->assertNotNull($sumatif);
        $this->assertSame(83.75, (float) $sumatif->s6);
    }

    public function test_formatif_pembagi_pakai_kolom_terbanyak(): void
    {
        $this->actingAs($this->teacher);
        $a = $this->students[0]->id;
        $b = $this->students[1]->id;

        // A mengisi 3 kolom LKPD, B hanya 2 kolom.
        // Pembagi = yang terbanyak (3), dipakai SEMUA santri.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'formatif',
            'formatif' => [
                $a => ['lkpd_scores' => ['80', '80', '80', '']],
                $b => ['lkpd_scores' => ['90', '90', '', '']],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $nilai = \App\Models\NilaiFormatif::where('admin_book_id', $this->book->id)
            ->get()->keyBy('student_id');

        $this->assertSame(80.0, (float) $nilai[$a]->skor_lkpd); // 240 ÷ 3
        $this->assertSame(60.0, (float) $nilai[$b]->skor_lkpd); // 180 ÷ 3
    }

    public function test_formatif_pembagi_terpisah_tiap_aspek(): void
    {
        $this->actingAs($this->teacher);
        $a = $this->students[0]->id;
        $b = $this->students[1]->id;

        // LKPD: paling sedikit terisi 2 → dibagi 2.
        // Kuis: paling sedikit terisi 3 → dibagi 3.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'formatif',
            'formatif' => [
                $a => [
                    'lkpd_scores' => ['60', '60', '60', ''],
                    'kuis_scores' => ['90', '90', '90', ''],
                ],
                $b => [
                    'lkpd_scores' => ['80', '80', '', ''],
                    'kuis_scores' => ['60', '60', '60', ''],
                ],
            ],
        ])->assertOk();

        $nilai = \App\Models\NilaiFormatif::where('admin_book_id', $this->book->id)
            ->get()->keyBy('student_id');

        // LKPD: terbanyak 3 kolom → semua ÷3. Kuis: semua 3 kolom → ÷3.
        $this->assertSame(60.0, (float) $nilai[$a]->skor_lkpd); // 180 ÷ 3
        $this->assertSame(53.33, (float) $nilai[$b]->skor_lkpd); // 160 ÷ 3
        $this->assertSame(90.0, (float) $nilai[$a]->skor_kuis); // 270 ÷ 3
        $this->assertSame(60.0, (float) $nilai[$b]->skor_kuis); // 180 ÷ 3
    }

    public function test_formatif_semua_santri_satu_kolom_berarti_bagi_satu(): void
    {
        $this->actingAs($this->teacher);
        $a = $this->students[0]->id;
        $b = $this->students[1]->id;

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'formatif',
            'formatif' => [
                $a => ['lkpd_scores' => ['70']],
                $b => ['lkpd_scores' => ['85']],
            ],
        ])->assertOk();

        $nilai = \App\Models\NilaiFormatif::where('admin_book_id', $this->book->id)
            ->get()->keyBy('student_id');

        $this->assertSame(70.0, (float) $nilai[$a]->skor_lkpd); // ÷1
        $this->assertSame(85.0, (float) $nilai[$b]->skor_lkpd); // ÷1
    }

    public function test_formatif_slot_null_tidak_dihitung_sebagai_kolom_terisi(): void
    {
        $this->actingAs($this->teacher);
        $a = $this->students[0]->id;

        // Data lama menyimpan slot kosong sebagai null.
        \App\Models\NilaiFormatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $a,
            'semester' => 'ganjil',
            'academic_year_id' => $this->book->academic_year_id,
            'skor_lkpd' => 89.5,
            'lkpd_scores' => [84, 95, null, null],
            'nr_final' => 89.5,
        ]);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'formatif',
            'formatif' => [
                $a => ['lkpd_scores' => ['84', '95', '', '']],
            ],
        ])->assertOk();

        $row = \App\Models\NilaiFormatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $a)->first();

        $this->assertSame(89.5, (float) $row->skor_lkpd); // (84+95) ÷ 2
    }

    public function test_autosave_presensi_wizard1_json(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w1", [
            'attendance_date' => now()->toDateString(),
            'status' => [$sid => 'izin'],
            'notes' => [$sid => 'Acara keluarga'],
        ])->assertOk()->assertJson(['saved' => true]);

        $this->assertDatabaseHas('admin_presensi_siswa', [
            'student_id' => $sid,
            'status' => 'izin',
            'notes' => 'Acara keluarga',
        ]);
    }

    public function test_penyingkatan_nama_mapel_otomatis(): void
    {
        // Pendek → utuh
        $this->assertSame('Matematika', \App\Support\AcademicNilai::shortSubjectName('Matematika'));
        $this->assertSame('Bahasa Arab', \App\Support\AcademicNilai::shortSubjectName('Bahasa Arab'));

        // Panjang → diringkas per kata umum
        $this->assertSame('Haf. Hadits', \App\Support\AcademicNilai::shortSubjectName('Hafalan Hadits'));

        // Sangat panjang → dipotong rapi
        $this->assertStringEndsWith('…', \App\Support\AcademicNilai::shortSubjectName('Pendidikan Agama dan Budi Pekerti'));
    }

    public function test_autosave_leger_dan_mapel_mengembalikan_json(): void
    {
        $this->actingAs($this->teacher);

        // Persis seperti fetch() front-end: Accept JSON (tanpa X-Requested-With).
        $leger = $this->withHeaders(['Accept' => 'application/json'])->post(
            "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts",
            [
                'tab' => 'leger',
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'leger_sts' => [$this->students[0]->id => [$this->book->id => ['sts' => 82]]],
            ]
        );

        $leger->assertOk()->assertJson(['success' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $this->students[0]->id)
            ->first();
        $this->assertNotNull($row);
        $this->assertSame(82.0, (float) $row->sts);

        // Autosave tab mapel
        $mapel = $this->withHeaders(['Accept' => 'application/json'])->post(
            "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts",
            [
                'tab' => 'mapel',
                'admin_book_id' => $this->book->id,
                'nilai' => [$this->students[0]->id => ['sh' => ['s1' => 80], 'sts_murni' => 85, 'sts' => 85]],
            ]
        );

        $mapel->assertOk()->assertJson(['success' => true]);
    }

    public function test_kktp_tab_leger_tersimpan_tanpa_leger_sts(): void
    {
        $this->actingAs($this->teacher);

        // Sesuai aturan akses: KKTP/Bobot hanya untuk TU/Waka/KSP.
        DB::table('gtk_employments')
            ->where('user_id', $this->teacher->id)
            ->update(['jabatan' => 'KEPALA TATA USAHA']);

        // Persis seperti autosave front-end tab leger saat KKTP diubah
        // (tanpa leger_sts — tabel leger kini baca-saja).
        $res = $this->withHeaders(['Accept' => 'application/json'])->post(
            "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts",
            [
                'tab' => 'leger',
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'leger_kkm' => [$this->book->id => 88],
            ]
        );

        $res->assertOk()->assertJson(['success' => true, 'message' => 'KKTP disimpan untuk seluruh rombel di tingkat ini.']);

        $row = DB::table('subject_kktp')
            ->where('subject_id', $this->subject->id)
            ->where('grade_level_id', $this->gradeLevelId)
            ->first();
        $this->assertNotNull($row, 'KKTP harus tersimpan dari tab leger walau tanpa leger_sts.');
        $this->assertEquals(88.0, (float) $row->kkm_score);
        $this->assertSame($row->id, $this->book->fresh()->kktp_id);

        // Sel KKTP (sejajar No/NIS/Nama) ikut beku horizontal
        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts?tab=leger&leger=sts&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('#tab-leger thead th[data-col="name"]', false);
    }

    public function test_catatan_predikat_per_rombel_tersimpan_dan_tercetak_saat_catatan_wali_kosong(): void
    {
        $this->actingAs($this->teacher);

        $catatan = 'Pertahankan prestasi, tingkatkan mutu hafalan.';

        $this->withHeaders(['Accept' => 'application/json'])->post(
            "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts",
            [
                'tab' => 'leger',
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'predicate_notes' => ['Mumtaz' => $catatan],
            ]
        )->assertOk()->assertJson(['success' => true, 'message' => 'Catatan predikat disimpan.']);

        $this->assertDatabaseHas('rapor_predicate_notes', [
            'study_group_id' => $this->studyGroup->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'predicate' => 'Mumtaz',
            'note' => $catatan,
        ]);

        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts?tab=leger&leger=sas&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->assertSee('Catatan Rapor per Predikat')
            ->assertSee($catatan);

        // Nilai SAS 92 -> predikat Mumtaz.
        NilaiSumatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'sas' => 92,
            'sas_murni' => 92,
        ]);

        $service = app(\App\Services\Arsip\RaporPdfService::class);
        $student = $this->students[0]->fresh();

        $data = $service->buildSantriData(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student,
        )[$student->id];

        $this->assertSame('Mumtaz', $data['Predikat']);
        $this->assertSame($catatan, $data['CatatanPredikat']);

        // Catatan wali kosong -> catatan predikat tercetak.
        $html = $service->renderHtml(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'id',
        );
        $this->assertStringContainsString($catatan, $html);

        // Catatan wali terisi -> catatan wali yang dipakai, catatan predikat tidak.
        \App\Models\RaportRegistration::updateOrCreate(
            [
                'student_id' => $student->id,
                'study_group_id' => $this->studyGroup->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
            ],
            [
                'status' => 'draft',
                'homeroom_note' => 'Catatan wali asli.',
            ]
        );

        $htmlWali = $service->renderHtml(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student, 'id',
        );
        $this->assertStringContainsString('Catatan wali asli.', $htmlWali);
        $this->assertStringNotContainsString($catatan, $htmlWali);
    }

    public function test_catatan_wali_arab_dan_placeholder_nama(): void
    {
        $this->actingAs($this->teacher);

        $student = $this->students[0];
        $noteId = 'Ananda {nama} rajin belajar.';
        $noteAr = 'الطالب {nama} مجتهد.';

        $url = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/{$student->id}/catatan";

        $this->withHeaders(['Accept' => 'application/json'])->post($url, [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'homeroom_note' => $noteId,
            'homeroom_note_ar' => $noteAr,
        ])->assertOk()->assertJson([
            'success' => true,
            'homeroom_note' => $noteId,
            'homeroom_note_ar' => $noteAr,
        ]);

        $this->assertDatabaseHas('raport_registrations', [
            'student_id' => $student->id,
            'study_group_id' => $this->studyGroup->id,
            'homeroom_note' => $noteId,
            'homeroom_note_ar' => $noteAr,
        ]);

        // Simpan cepat dari tabel hanya mengirim catatan Indonesia; catatan Arab
        // tidak boleh terhapus.
        $this->withHeaders(['Accept' => 'application/json'])->post($url, [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'homeroom_note' => 'Catatan baru {nama}.',
        ])->assertOk();

        $registration = \App\Models\RaportRegistration::where('student_id', $student->id)
            ->where('study_group_id', $this->studyGroup->id)
            ->where('semester', 'ganjil')
            ->first();

        $this->assertSame('Catatan baru {nama}.', $registration->homeroom_note);
        $this->assertSame($noteAr, $registration->homeroom_note_ar);

        // Placeholder diganti saat cetak: nama Latin untuk catatan Indonesia,
        // nama Arab untuk catatan Arab.
        $service = app(\App\Services\Arsip\RaporPdfService::class);
        $data = $service->buildSantriData(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student->fresh(),
        )[$student->id];

        $this->assertSame("Catatan baru {$student->name}.", $data['CatatanWali']);
        $this->assertStringNotContainsString('{nama}', (string) $data['CatatanWali']);
        $this->assertStringContainsString($data['NamaAr'], (string) $data['CatatanWaliAr']);
        $this->assertStringNotContainsString('{nama}', (string) $data['CatatanWaliAr']);

        // Rapor Arab memakai catatan Arab (bukan catatan Indonesia).
        $htmlAr = $service->renderHtml(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $student->fresh(), 'ar',
        );
        $this->assertStringNotContainsString('Catatan baru', $htmlAr);
    }

    public function test_nama_wali_kelas_rapor_kapital_dan_bisa_diatur_per_rombel(): void
    {
        $this->actingAs($this->teacher);

        // Default: nama GTK ditampilkan kapital di awal kata.
        $this->teacher->forceFill(['name' => 'AHMAD FAUZI'])->save();
        $this->studyGroup->forceFill([
            'homeroom_teacher_id' => $this->teacher->id,
            'homeroom_name' => null,
        ])->save();

        $this->assertSame('Ahmad Fauzi', $this->studyGroup->fresh()->homeroomDisplayName());

        // Nama khusus rombel (dengan gelar) — data pribadi wali tidak berubah.
        $this->post(
            "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/ttd-wali",
            ['homeroom_name' => 'Ahmad Fauzi, S.Pd.']
        )->assertRedirect();

        $this->assertSame('Ahmad Fauzi, S.Pd.', $this->studyGroup->fresh()->homeroom_name);
        $this->assertSame('AHMAD FAUZI', $this->teacher->fresh()->name);

        $html = app(\App\Services\Arsip\RaporPdfService::class)->renderHtml(
            $this->school->id, $this->studyGroup->fresh(), $this->ay,
            (string) $this->ay->id, 'ganjil', 'sas', $this->students[0]->fresh(), 'id',
        );

        $this->assertStringContainsString('Ahmad Fauzi, S.Pd.', $html);
    }

    public function test_semester_genap_otomatis_dibuatkan_buku(): void
    {
        $this->assertFalse(
            TeacherAdminBook::where('study_group_id', $this->studyGroup->id)
                ->where('semester', 'genap')
                ->exists(),
            'Fixture awal hanya punya buku ganjil.'
        );

        $this->actingAs($this->teacher);

        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts?academic_year_id={$this->ay->id}&semester=genap")
            ->assertOk()
            ->assertSee('otomatis disiapkan')
            ->assertSee('Matematika');

        $this->assertTrue(
            TeacherAdminBook::where('study_group_id', $this->studyGroup->id)
                ->where('semester', 'genap')
                ->where('subject_id', $this->subject->id)
                ->exists(),
            'Buku semester genap dibuat otomatis dari semester ganjil.'
        );
    }

    public function test_cetak_rapor_massal_menghasilkan_satu_pdf(): void
    {
        $service = app(SumatifHarianService::class);

        foreach ($this->students as $student) {
            $service->upsertSumatif($this->book, $student->id, [
                'sh' => ['s1' => 80],
                'sts_murni' => 85,
                'sts' => 85,
                'sas_murni' => 88,
                'sas' => 88,
            ]);
        }

        $this->actingAs($this->teacher);

        $res = $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/cetak-massal?academic_year_id={$this->ay->id}&semester=ganjil&jenis=sas");

        $res->assertOk();
        $this->assertStringContainsString('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_hak_akses_leger_wali_tu_dan_wali_lain(): void
    {
        // Rombel kedua (bakal diwalikan ke guru lain)
        $groupB = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->gradeLevelId,
            'name' => '8B',
            'code' => '8B',
            'is_active' => true,
        ]);

        $waliB = User::create([
            'name' => 'Wali Rombel B',
            'email' => 'wali.b@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $waliB->assignRole(Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]));
        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $waliB->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Pendidik / Guru',
            'jabatan' => 'Guru Umum',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $groupB->forceFill(['homeroom_teacher_id' => $waliB->id])->save();

        // Wali B: kelasnya OK, kelas lain ditolak
        $this->actingAs($waliB)
            ->get("/{$waliB->id}/schools/nilai-kelas/{$groupB->id}/sts")
            ->assertOk();

        $this->actingAs($waliB)
            ->get("/{$waliB->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts")
            ->assertStatus(403);

        // TU: semua kelas OK + index mengarah ke rombel pertama
        $tu = User::create([
            'name' => 'Staf TU Uji Leger',
            'email' => 'tu.leger@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $tu->assignRole(Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]));
        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $tu->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Kependidikan',
            'jabatan' => 'Staf Tata Usaha',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($tu)
            ->get("/{$tu->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts")
            ->assertOk();

        $this->actingAs($tu)
            ->get("/{$tu->id}/schools/nilai-kelas/{$groupB->id}/sts")
            ->assertOk();

        $this->actingAs($tu)
            ->get("/{$tu->id}/schools/nilai-kelas")
            ->assertRedirect();
    }

    // ─────────────────────────────────────────────────────────────
    // NR FINAL MANUAL
    // ─────────────────────────────────────────────────────────────

    public function test_nr_final_manual_dari_tab_mapel_dan_reset_ke_otomatis(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        $payload = [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 80, 's2' => 90],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                    'nr_final' => 78.5,
                ],
            ],
        ];

        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", $payload)
            ->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        // Koreksi guru dipakai apa adanya, termasuk di bawah NR Murni (85).
        $this->assertSame(78.5, (float) $row->nr_final);
        $this->assertTrue((bool) $row->nr_final_manual);

        // Isi ulang tanpa nr_final (kosong) → kembali ke rumus otomatis.
        $payload['nilai'][$sid]['nr_final'] = '';
        $this->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", $payload)
            ->assertRedirect();

        $row->refresh();
        $this->assertFalse((bool) $row->nr_final_manual);
        // RS = 85; NR Final = 85×50% + 80×25% + 90×25% = 85
        $this->assertSame(85.0, (float) $row->nr_final);
    }

    public function test_nr_final_manual_tidak_ditimpa_rumus_saat_bobot_berubah_dan_autosave(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;
        $autosave = "/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave";

        $payload = [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => 80, 's2' => 90],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                    'nr_final' => 77,
                ],
            ],
        ];

        $this->postJson($autosave, $payload)->assertOk()->assertJson(['saved' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        // Isian 77 dipakai apa adanya walau di bawah NR Murni 85.
        $this->assertSame(77.0, (float) $row->nr_final);
        $this->assertTrue((bool) $row->nr_final_manual);

        // Perubahan bobot menghitung ulang seluruh buku — manual harus menang.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/bobot", [
            'nr_final_weight_rs' => 30,
            'nr_final_weight_sts' => 40,
            'nr_final_weight_sas' => 30,
        ])->assertOk();

        $row->refresh();
        $this->assertSame(77.0, (float) $row->nr_final, 'Rumus tidak boleh menimpa NR Final manual.');
        $this->assertTrue((bool) $row->nr_final_manual);

        // Autosave lanjutan tanpa field nr_final tetap mempertahankan isian manual.
        $withoutNrFinal = $payload;
        unset($withoutNrFinal['sumatif'][$sid]['nr_final']);
        $this->postJson($autosave, $withoutNrFinal)->assertOk();

        $row->refresh();
        $this->assertSame(77.0, (float) $row->nr_final);
        $this->assertTrue((bool) $row->nr_final_manual);

        // Mengosongkan isian mengembalikan NR Final ke rumus dengan bobot baru.
        $reset = $payload;
        $reset['sumatif'][$sid]['nr_final'] = '';
        $this->postJson($autosave, $reset)->assertOk();

        $row->refresh();
        $this->assertFalse((bool) $row->nr_final_manual);
        // Lantai NR Murni dinonaktifkan (2026-12-12): rumus berbobot 84,5
        // dipakai apa adanya walau di bawah NR Murni 85, lalu dibulatkan.
        $this->assertSame(85.0, (float) $row->nr_final, 'NR Final otomatis mengikuti rumus dan aturan pembulatan.');
        $this->assertSame(85.0, (float) $row->nr_murni);
    }

    public function test_nr_final_manual_dari_buku_nilai_dan_formatif_penghargaan(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        $this->post("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3", [
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => 80, 's2' => 90],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                    'nr_final' => 81.25,
                ],
            ],
        ])->assertRedirect();

        $sumatif = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();
        // Isian 81,25 dipakai apa adanya walau di bawah NR Murni 85.
        $this->assertSame(81.25, (float) $sumatif->nr_final);
        $this->assertTrue((bool) $sumatif->nr_final_manual);

        $this->post("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w4", [
            'formatif' => [
                $sid => [
                    'lkpd_scores' => [80, 90, 70, 100],
                    'diskusi_scores' => [90, 90],
                    'kuis_scores' => [100, 80, 60],
                    'antarteman_scores' => [70, 70, 70, 70],
                    'nr_final' => 92.5,
                ],
            ],
        ])->assertRedirect();

        $formatif = NilaiFormatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();
        $this->assertSame(92.5, (float) $formatif->nr_final);
        $this->assertTrue((bool) $formatif->nr_final_manual);
        // S6 ikut NR Final manual agar seluruh turunan konsisten.
        $this->assertSame(92.5, (float) $sumatif->fresh()->s6);

        $this->post("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w5", [
            'penghargaan' => [
                $sid => [
                    'jujur' => 90,
                    'disiplin' => 80,
                    'peduli' => 85,
                    'adab' => 95,
                    'kehadiran' => 100,
                    'keaktifan' => 90,
                    'nr_final' => 88.75,
                ],
            ],
        ])->assertRedirect();

        $penghargaan = PenghargaanAkademik::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();
        $this->assertSame(88.75, (float) $penghargaan->nr_final);
        $this->assertTrue((bool) $penghargaan->nr_final_manual);

        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w5")
            ->assertOk()
            ->assertSee('unsavedChangesModal')
            ->assertSee('UnsavedChangesGuard');
    }

    /** @test */
    public function test_nr_final_otomatis_mengikuti_pembulatan_sekolah(): void
    {
        // RS 92, STS 88, SAS 82 → (92×50 + 88×25 + 82×25) / 100 = 88,5.
        // Mode "terdekat" menampilkan 89 (88,5 dibulatkan ke atas); angka
        // tersimpan juga disamakan ke 89 oleh penyamaan NR Final otomatis.
        $this->school->forceFill(['nilai_rounding' => 'nearest'])->save();
        $sid = $this->students[0]->id;

        $this->actingAs($this->teacher);
        app(SumatifHarianService::class)->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 92],
            'sts_murni' => 88,
            'sts' => 88,
            'sas_murni' => 82,
            'sas' => 82,
        ]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();
        // RS 92 (sudah bulat) + RSA 85 → NR Murni 88,5;
        // rumus berbobot = 86,75. Lantai NR Murni dinonaktifkan (2026-12-12),
        // jadi 86,75 dipakai apa adanya lalu dibulatkan ke terdekat menjadi 87.
        $this->assertSame(88.5, (float) $row->nr_murni, 'NR Murni tetap presisi.');
        $this->assertSame(87.0, (float) $row->nr_final, 'NR Final otomatis mengikuti rumus & aturan pembulatan sekolah.');
        $this->assertFalse((bool) $row->nr_final_manual);

        // Angka sisa rumus lama (masih desimal) ikut disamakan oleh penyamaan
        // NR Final otomatis yang berjalan saat halaman nilai dibuka.
        $row->forceFill(['nr_final' => 86.75])->saveQuietly();
        app(\App\Services\Nilai\SinkronNrFinalService::class)->terapkan();
        $this->assertSame(87.0, (float) $row->fresh()->nr_final);
        $this->assertFalse((bool) $row->fresh()->nr_final_manual, 'NR Final yang disamakan tetap otomatis.');

        // Nilai tersimpan yang hanya berbeda pembulatan (75,75 vs 76) tetap
        // ditulis sebagai angka tampil, bukan dikembalikan ke angka mentah.
        $row->forceFill(['nr_final' => 86.75])->saveQuietly();
        app(\App\Services\Nilai\SinkronNrFinalService::class)->terapkan();
        $this->assertSame(87.0, (float) $row->fresh()->nr_final);
        app(\App\Services\Nilai\SinkronNrFinalService::class)->terapkan();
        $this->assertSame(87.0, (float) $row->fresh()->nr_final, 'Penyamaan berulang tidak mengembalikan desimal.');

        // Koreksi manual guru TIDAK ikut dibulatkan.
        $row->forceFill(['nr_final_manual' => true, 'nr_final' => 90.25])->saveQuietly();
        app(\App\Services\Nilai\SinkronNrFinalService::class)->terapkan();
        $this->assertSame(90.25, (float) $row->fresh()->nr_final);
        $this->assertTrue((bool) $row->fresh()->nr_final_manual);
    }

    public function test_autosave_tidak_mengunci_nr_murni_yang_hanya_dikirim_balik(): void
    {
        // Halaman mengirim balik angka otomatis NR Murni/NR Final apa adanya.
        // Angka itu BUKAN koreksi guru: kalau dianggap manual, nilai berhenti
        // dihitung ulang saat RS/STS/SAS berubah (kasus NR Final turun).
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        app(SumatifHarianService::class)->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 75, 's2' => 99],
            'sts_murni' => 52,
            'sts' => 75,
            'sas_murni' => 52,
            'sas' => 80,
        ]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)->where('student_id', $sid)->firstOrFail();
        // RS = rata-rata SH terisi: (75 + 99) / 2 = 87.
        $this->assertSame('87.00', $row->rs);
        $this->assertFalse((bool) $row->nr_murni_manual);
        $this->assertFalse((bool) $row->nr_final_manual);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '75', 's2' => '99'],
                    'sts_murni' => '52',
                    'sts' => '75',
                    'sas_murni' => '52',
                    'sas' => '80',
                    'nr_murni' => (string) $row->nr_murni,
                    'nr_final' => (string) $row->nr_final,
                ],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row->refresh();
        $this->assertFalse((bool) $row->nr_murni_manual, 'NR Murni tetap otomatis.');
        $this->assertFalse((bool) $row->nr_final_manual, 'NR Final tetap otomatis.');
    }

    public function test_nr_final_dihitung_ulang_saat_rs_berubah_walau_halaman_mengirim_angka_lama(): void
    {
        // RS berubah dari 89,19 menjadi 100; NR Final lama (83,35) masih
        // dikirim halaman. Nilai harus dihitung ulang, bukan dikunci.
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        app(SumatifHarianService::class)->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 75, 's2' => 99],
            'sts_murni' => 52,
            'sts' => 75,
            'sas_murni' => 52,
            'sas' => 80,
        ]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)->where('student_id', $sid)->firstOrFail();
        $nrFinalLama = (string) $row->nr_final;

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '100', 's2' => '100'],
                    'sts_murni' => '52',
                    'sts' => '75',
                    'sas_murni' => '52',
                    'sas' => '80',
                    'nr_murni' => (string) $row->nr_murni,
                    'nr_final' => $nrFinalLama,
                ],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row->refresh();
        // RS 100 → NR Murni = (100 + 77,5) / 2 = 88,75;
        // rumus berbobot = 83,13. Lantai NR Murni dinonaktifkan (2026-12-12),
        // jadi 83,13 dipakai apa adanya lalu dibulatkan menjadi 83.
        $this->assertSame('100.00', $row->rs);
        $this->assertSame(88.75, (float) $row->nr_murni);
        $this->assertSame(83.0, (float) $row->nr_final);
        $this->assertFalse((bool) $row->nr_final_manual);
    }

    public function test_rsa_dari_sts_dan_sas_serta_raport_sts_otomatis(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        // Raport STS yang dikirim diabaikan; RSA tetap dari STS & SAS.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '80'],
                    'sts_murni' => '85',
                    'sts' => '90',
                    'sas_murni' => '88',
                    'sas' => '80',
                    'raport_sts' => '99',
                ],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        // RSA = (STS 90 + SAS 80) / 2 = 85 (bukan memakai Raport STS 99).
        $this->assertSame(85.0, (float) $row->rsa);
        // NR Murni = (RS 80 + RSA 85) / 2 = 82,5.
        $this->assertSame(82.5, (float) $row->nr_murni);
        // Raport STS = (NR Murni 82,5 + STS 90) / 2 = 86,25.
        $this->assertSame(86.25, (float) $row->raport_sts);
    }

    public function test_nr_murni_selalu_otomatis_tetapi_nr_final_bisa_dikoreksi(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;
        $autosave = "/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave";

        // Kiriman NR Murni manual harus diabaikan: NR Murni tetap rumus.
        $this->postJson($autosave, [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '80'],
                    'sts_murni' => '85',
                    'sts' => '85',
                    'sas_murni' => '88',
                    'sas' => '88',
                    'nr_murni' => '95',
                    'nr_final' => '70',
                ],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();

        // NR Murni = (RS 80 + RSA 86,5) / 2 = 83,25 — bukan 95.
        $this->assertSame(83.25, (float) $row->nr_murni);
        $this->assertFalse((bool) $row->nr_murni_manual);

        // NR Final menerima koreksi guru apa adanya, termasuk di bawah
        // NR Murni — isian 70 tetap 70.
        $this->assertSame(70.0, (float) $row->nr_final);
        $this->assertTrue((bool) $row->nr_final_manual);

        // Kolom NR Murni di buku nilai terkunci (readonly).
        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3")
            ->assertOk()
            ->assertSee('id="nrm-'.$sid.'"', false)
            ->assertSee('readonly tabindex="-1"', false);
    }

    public function test_nr_final_manual_guru_tetap_dipertahankan(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;

        app(SumatifHarianService::class)->upsertSumatif($this->book, $sid, [
            'sh' => ['s1' => 75, 's2' => 99],
            'sts_murni' => 52,
            'sts' => 75,
            'sas_murni' => 52,
            'sas' => 80,
            'nr_final' => 83,
        ]);

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)->where('student_id', $sid)->firstOrFail();
        $this->assertTrue((bool) $row->nr_final_manual);

        // Guru mengetik angka berbeda → tetap koreksi manual.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/autosave", [
            'type' => 'sumatif',
            'sumatif' => [
                $sid => [
                    'sh' => ['s1' => '75', 's2' => '99'],
                    'sts_murni' => '52',
                    'sts' => '75',
                    'sas_murni' => '52',
                    'sas' => '80',
                    'nr_murni' => '',
                    'nr_final' => '85',
                ],
            ],
        ])->assertOk()->assertJson(['saved' => true]);

        $row->refresh();
        $this->assertSame(85.0, (float) $row->nr_final);
        $this->assertTrue((bool) $row->nr_final_manual);
    }

    public function test_pratinjau_nr_final_di_layar_memakai_pembulatan_sekolah(): void
    {
        // Pratinjau otomatis di halaman tidak boleh menulis angka mentah
        // (88.5): aturan sekolah "terdekat" menampilkan 89, "ke atas" 90.
        $this->actingAs($this->teacher);

        $html = $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("NILAI_ROUNDING === 'nearest' ? Math.floor(hasil + 0.5)", $html);
        $this->assertStringContainsString("NILAI_ROUNDING === 'up' ? Math.ceil(hasil)", $html);
        // Angka yang diisi pratinjau dari sel kosong bukan koreksi manual.
        $this->assertStringContainsString("otomatis === '' && String(el.value).trim() !== ''", $html);
    }

    /** @test */
    public function test_nr_final_bisa_disalin_dan_ditempel_dari_excel(): void
    {
        $this->actingAs($this->teacher);

        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3")
            ->assertOk()
            ->assertSee('nrf-copyable')
            ->assertSee('infoTempelNrf');

        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w5")
            ->assertOk()
            ->assertSee('nrf-copyable')
            ->assertSee('infoTempelNrf');
    }

    public function test_bobot_komponen_sts_tersimpan_dan_mengubah_nilai_akhir(): void
    {
        $this->actingAs($this->teacher);

        $service = app(\App\Services\SumatifKomponenService::class);

        // Aktifkan komponen STS tanpa bobot: nilai akhir = rata-rata biasa.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sts',
            'columns' => [
                ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => null],
                ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => null],
            ],
        ])->assertOk()->assertJsonPath('success', true);

        $this->book->refresh();
        $this->assertNull($service->columnsFor($this->book, 'sts')[0]['bobot']);

        $row = NilaiSumatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'sts_components' => ['praktik' => 80, 'tulis' => 70],
        ]);
        $service->recalcRow($row, $this->book, 'sts');
        $row->save();
        $this->assertSame('75.00', $row->fresh()->sts);

        // Isi bobot 40 / 60: (80×40 + 70×60) ÷ 100 = 74
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sts',
            'columns' => [
                ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 40],
                ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 60],
            ],
        ])->assertOk()->assertJsonPath('columns.0.bobot', 40);

        $this->assertSame('74.00', $row->fresh()->sts);

        // Header buku nilai menampilkan bobot per komponen.
        $this->get("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3")
            ->assertOk()
            ->assertSee('40%')
            ->assertSee('komponen-bobot-info');

        // Leger kelas ikut menampilkan bobot pada header komponen.
        $this->get("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts?tab=mapel&admin_book_id={$this->book->id}")
            ->assertOk()
            ->assertSee('·40%')
            ->assertSee('komponen-bobot-info');
    }

    public function test_simpan_nilai_komponen_memakai_bobot(): void
    {
        // Contoh guru: Praktik 100 (bobot 30%) + Tulis 80 (bobot 70%) = 86.
        $this->actingAs($this->teacher);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sts',
            'columns' => [
                ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 30],
                ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 70],
            ],
        ])->assertOk();

        $this->book->refresh();

        $row = app(SumatifHarianService::class)->upsertSumatif($this->book, $this->students[0]->id, [
            'sts_components' => ['praktik' => 100, 'tulis' => 80],
        ]);

        $this->assertSame('86.00', $row->sts);

        // Tanpa komponen: kolom tunggal STS dipakai apa adanya.
        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sas',
            'columns' => [],
        ])->assertOk();

        $this->book->refresh();
        $row = app(SumatifHarianService::class)->upsertSumatif($this->book, $this->students[0]->id, [
            'sas' => 91,
        ]);

        $this->assertSame('91.00', $row->sas);
    }

    public function test_bobot_komponen_ditolak_bila_di_luar_rentang(): void
    {
        $this->actingAs($this->teacher);

        $this->postJson("/{$this->teacher->id}/schools/guru-mapel/{$this->book->id}/w3/komponen", [
            'jenis' => 'sas',
            'columns' => [
                ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 150],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('columns.0.bobot');
    }

    // ─────────────────────────────────────────────────────────────
    // CATATAN PER PREDIKAT: cakupan rombel / tingkat / sekolah
    // ─────────────────────────────────────────────────────────────

    private function catatanPredikatPayload(array $notes, string $scope = 'rombel'): array
    {
        return [
            'tab' => 'leger',
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'predicate_notes_scope' => $scope,
            'predicate_notes' => $notes,
        ];
    }

    /** Akun TU/Waka/KSP yang lulus validator akses pegawai. */
    private function makePredikatAdmin(): User
    {
        $user = User::create([
            'name' => 'TU Nilai',
            'email' => 'tu.nilai.'.Str::random(6).'@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_system_admin' => true,
        ]);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Kependidikan',
            'jabatan' => 'Kepala Tata Usaha',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_catatan_predikat_cakupan_tingkat_berlaku_untuk_rombel_lain(): void
    {
        $admin = $this->makePredikatAdmin();

        $otherGroup = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->gradeLevelId,
            'name' => '8B', 'code' => '8B', 'is_active' => true,
        ]);

        $catatan = 'Tingkat: pertahankan semangat belajar.';

        $this->actingAs($admin)
            ->withHeaders(['Accept' => 'application/json'])
            ->post("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", $this->catatanPredikatPayload(['Mumtaz' => $catatan], 'tingkat'))
            ->assertOk();

        $this->assertDatabaseHas('rapor_predicate_notes', [
            'scope' => 'tingkat',
            'grade_level_id' => $this->gradeLevelId,
            'study_group_id' => null,
            'predicate' => 'Mumtaz',
            'note' => $catatan,
        ]);

        $this->assertSame(
            $catatan,
            \App\Models\RaporPredicateNote::mapFor($otherGroup->id, (string) $this->ay->id, 'ganjil')['Mumtaz'] ?? null,
        );
    }

    public function test_catatan_predikat_rombel_menimpa_tingkat_dan_sekolah(): void
    {
        $admin = $this->makePredikatAdmin();

        foreach ([['Sekolah.', 'sekolah'], ['Tingkat.', 'tingkat'], ['Rombel.', 'rombel']] as [$isi, $cakupan]) {
            $this->actingAs($admin)
                ->withHeaders(['Accept' => 'application/json'])
                ->post("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", $this->catatanPredikatPayload(['Mumtaz' => $isi], $cakupan))
                ->assertOk();
        }

        $map = \App\Models\RaporPredicateNote::mapFor((string) $this->studyGroup->id, (string) $this->ay->id, 'ganjil');
        $this->assertSame('Rombel.', $map['Mumtaz']);

        // Rombel lain di tingkat yang sama tetap memakai catatan tingkat.
        $otherGroup = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->gradeLevelId,
            'name' => '8C', 'code' => '8C', 'is_active' => true,
        ]);
        $other = \App\Models\RaporPredicateNote::mapFor($otherGroup->id, (string) $this->ay->id, 'ganjil');
        $this->assertSame('Tingkat.', $other['Mumtaz']);
    }

    public function test_catatan_predikat_cakupan_luas_hanya_untuk_tu_waka_ksp(): void
    {
        $this->actingAs($this->teacher)
            ->withHeaders(['Accept' => 'application/json'])
            ->post("/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", $this->catatanPredikatPayload(['Mumtaz' => 'Tingkat oleh wali.'], 'tingkat'))
            ->assertStatus(403);

        $this->assertDatabaseMissing('rapor_predicate_notes', [
            'scope' => 'tingkat',
            'predicate' => 'Mumtaz',
        ]);
    }

    public function test_catatan_predikat_form_menampilkan_nilai_cakupan_yang_dipilih(): void
    {
        $admin = $this->makePredikatAdmin();

        foreach ([['Isi tingkat.', 'tingkat'], ['Isi rombel.', 'rombel']] as [$isi, $cakupan]) {
            $this->actingAs($admin)
                ->withHeaders(['Accept' => 'application/json'])
                ->post("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts", $this->catatanPredikatPayload(['Mumtaz' => $isi], $cakupan))
                ->assertOk();
        }

        // Form cakupan rombel hanya memuat isi rombel, bukan isi tingkat.
        $this->assertSame(
            ['Mumtaz' => 'Isi rombel.'],
            \App\Models\RaporPredicateNote::mapForScope((string) $this->studyGroup->id, null, (string) $this->ay->id, 'ganjil'),
        );

        $this->assertSame(
            ['Mumtaz' => 'Isi tingkat.'],
            \App\Models\RaporPredicateNote::mapForScope(null, $this->gradeLevelId, (string) $this->ay->id, 'ganjil'),
        );
    }

    // ─────────────────────────────────────────────────────────────
    // RATA-RATA RAPOR: dibulatkan atau dua desimal
    // ─────────────────────────────────────────────────────────────

    /** Simpan nilai STS untuk santri pertama, kembalikan data rapor-nya. */
    private function raporRataData(int $rataDecimals, float $sts): array
    {
        // Mapel harus ada di Peta Kurikulum tingkat ini agar ikut tercetak rapor.
        \App\Models\GradeLevelSubject::create([
            'grade_level_id' => $this->gradeLevelId,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->ay->id,
            'sort_order' => 1,
            'track' => 'umum',
        ]);

        NilaiSumatif::create([
            'admin_book_id' => $this->book->id,
            'student_id' => $this->students[0]->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'sts' => $sts,
        ]);

        $student = $this->students[0]->fresh();

        return app(\App\Services\Arsip\RaporPdfService::class)->buildSantriData(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sts', $student, null, $rataDecimals,
        )[$student->id];
    }

    public function test_rata_rapor_dibulatkan_saat_pengaturan_bulat(): void
    {
        $data = $this->raporRataData(0, 88.4);

        $this->assertSame('88', $data['Rata']);
    }

    public function test_rata_rapor_dua_desimal_saat_pengaturan_dua_desimal(): void
    {
        $data = $this->raporRataData(2, 88);

        // Dua desimal selalu utuh: 88 → "88.00", bukan "88".
        $this->assertSame('88.00', $data['Rata']);
    }

    public function test_rata_rapor_dua_desimal_tidak_kehilangan_pecahan(): void
    {
        // Dua mapel (88 dan 87) → rata-rata 87,5. Bila dibulatkan jadi "88";
        // dengan pengaturan dua desimal harus tetap "87.50".
        \App\Models\GradeLevelSubject::create([
            'grade_level_id' => $this->gradeLevelId,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->ay->id,
            'sort_order' => 1,
            'track' => 'umum',
        ]);

        $subject2 = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'BIN',
            'name' => 'Bahasa Indonesia',
            'credit_hours' => 2,
            'is_active' => true,
        ]);
        \App\Models\GradeLevelSubject::create([
            'grade_level_id' => $this->gradeLevelId,
            'subject_id' => $subject2->id,
            'academic_year_id' => $this->ay->id,
            'sort_order' => 2,
            'track' => 'umum',
        ]);
        $book2 = TeacherAdminBook::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => $subject2->id,
            'study_group_id' => $this->studyGroup->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        foreach ([[$this->book, 88], [$book2, 87]] as [$book, $score]) {
            NilaiSumatif::create([
                'admin_book_id' => $book->id,
                'student_id' => $this->students[0]->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'sts' => $score,
            ]);
        }

        $student = $this->students[0]->fresh();
        $data = app(\App\Services\Arsip\RaporPdfService::class)->buildSantriData(
            $this->school->id, $this->studyGroup, $this->ay,
            (string) $this->ay->id, 'ganjil', 'sts', $student, null, 2,
        )[$student->id];

        $this->assertSame('87.50', $data['Rata']);
        $this->assertSame(AcademicNilai::predikat(87.5), $data['Predikat']);
    }

    public function test_pilihan_rata_desimal_tetap_terpilih_setelah_disimpan(): void
    {
        $admin = $this->makePredikatAdmin();

        $payload = [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'doc_jenis' => 'sts',
            'doc_bahasa' => 'id',
            'apply_scope' => 'all',
            'rata_decimals' => '2',
            'margin_top' => 12.5,
            'margin_right' => 14,
            'margin_bottom' => 16,
            'margin_left' => 13,
            'font_size' => 10.5,
            'title_font_size' => 15,
            'info_font_size' => 9.5,
            'footer_font_size' => 7.5,
            'line_height' => 1.35,
            'paper_size' => 'folio',
        ];

        $this->actingAs($admin)
            ->post("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/layout", $payload)
            ->assertRedirect();

        // Halaman dibuka lagi: pilihan "Dua desimal" harus tetap terpilih.
        $html = $this->actingAs($admin)
            ->get("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor?academic_year_id={$this->ay->id}&semester=ganjil&doc_jenis=sts&doc_bahasa=id")
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<option value="2"\s+selected[^>]*>Dua desimal/',
            $html,
            'Pilihan dua desimal tidak terpilih saat halaman dibuka ulang.',
        );

        // Simpan nilai 0 harus benar-benar mengembalikan ke bulat.
        $payload['rata_decimals'] = '0';
        $this->actingAs($admin)
            ->post("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/layout", $payload)
            ->assertRedirect();

        $setting = \App\Models\RaporDistributionSetting::forContext(
            $this->school->id, (string) $this->ay->id, 'ganjil'
        );

        $this->assertSame(0, (int) $setting->rata_decimals);
    }

    public function test_pengaturan_rata_desimal_tersimpan_untuk_semua_varian(): void
    {
        $admin = $this->makePredikatAdmin();

        $this->actingAs($admin)
            ->post("/{$admin->id}/schools/nilai-kelas/{$this->studyGroup->id}/rapor/layout", [
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'doc_jenis' => 'sts',
                'doc_bahasa' => 'id',
                'apply_scope' => 'all',
                'rata_decimals' => '2',
                'margin_top' => 12.5,
                'margin_right' => 14,
                'margin_bottom' => 16,
                'margin_left' => 13,
                'font_size' => 10.5,
                'title_font_size' => 15,
                'info_font_size' => 9.5,
                'footer_font_size' => 7.5,
                'line_height' => 1.35,
                'paper_size' => 'folio',
            ])->assertRedirect()->assertSessionHas('success');

        $setting = \App\Models\RaporDistributionSetting::forContext(
            $this->school->id, (string) $this->ay->id, 'ganjil'
        );

        $this->assertSame(2, (int) $setting->rata_decimals);
        $this->assertSame(2, $setting->variantLayoutSettings('sas', 'ar')['rata_decimals']);
    }

    // ─────────────────────────────────────────────────────────────
    // LEGER: kolom Rata-rata mengikuti pengaturan rapor
    // ─────────────────────────────────────────────────────────────

    /** Dua mapel bernilai 88 dan 87 → rata-rata 87,5. */
    private function siapkanLegerDuaMapel(): void
    {
        foreach ([1 => 88, 2 => 87] as $urut => $nilai) {
            $subject = $urut === 1 ? $this->subject : Subject::create([
                'school_id' => $this->school->id,
                'code' => 'BIN'.$urut,
                'name' => 'Bahasa Indonesia',
                'credit_hours' => 2,
                'is_active' => true,
            ]);

            \App\Models\GradeLevelSubject::create([
                'grade_level_id' => $this->gradeLevelId,
                'subject_id' => $subject->id,
                'academic_year_id' => $this->ay->id,
                'sort_order' => $urut,
                'track' => 'umum',
            ]);

            $book = $urut === 1 ? $this->book : TeacherAdminBook::create([
                'teacher_id' => $this->teacher->id,
                'subject_id' => $subject->id,
                'study_group_id' => $this->studyGroup->id,
                'school_id' => $this->school->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'is_active' => true,
            ]);

            NilaiSumatif::create([
                'admin_book_id' => $book->id,
                'student_id' => $this->students[0]->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'sts' => $nilai,
            ]);
        }
    }

    private function simpanRataDecimals(int $nilai): void
    {
        $setting = \App\Models\RaporDistributionSetting::query()->firstOrNew([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'grade_level_id' => null,
        ]);
        $setting->rata_decimals = $nilai;
        $setting->save();
    }

    /** Isi kolom Rata-rata leger untuk santri pertama. */
    private function rataLegerSantriPertama(): ?string
    {
        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";
        $html = $this->get($base."?tab=leger&leger=sts&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/data-col="avg">\s*([^<]*?)\s*<\/td>/',
            $html,
            'Sel Rata-rata leger tidak ditemukan.',
        );
        preg_match('/data-col="avg">\s*([^<]*?)\s*<\/td>/', $html, $m);

        return trim($m[1]);
    }

    public function test_leger_rata_dibulatkan_saat_pengaturan_bulat(): void
    {
        $this->siapkanLegerDuaMapel();
        $this->simpanRataDecimals(0);

        // 87,5 dibulatkan setengah ke atas = 88.
        $this->assertSame('88', $this->rataLegerSantriPertama());
    }

    public function test_leger_rata_dua_desimal_saat_pengaturan_dua_desimal(): void
    {
        $this->siapkanLegerDuaMapel();
        $this->simpanRataDecimals(2);

        // Dua desimal utuh: 87,5 → "87.50".
        $this->assertSame('87.50', $this->rataLegerSantriPertama());
    }

    public function test_leger_rata_dua_desimal_tidak_mengubah_kolom_nilai_mapel(): void
    {
        $this->siapkanLegerDuaMapel();
        $this->simpanRataDecimals(2);

        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";
        $html = $this->get($base."?tab=leger&leger=sts&academic_year_id={$this->ay->id}&semester=ganjil")
            ->assertOk()
            ->getContent();

        // Nilai mapel tetap bilangan bulat seperti biasa (bukan 88.00/87.00).
        $this->assertStringNotContainsString('88.00', $html);
        $this->assertStringNotContainsString('87.00', $html);
    }

    /**
     * Tab "Nilai Mapel" di dalam Leger: NR Murni tidak bisa diedit (bukan
     * input), NR Final bisa dikoreksi manual tanpa mengubah NR Murni, dan
     * NR Final kosong = NR Murni.
     */
    public function test_tab_nilai_mapel_di_leger_aturan_nr_murni_dan_nr_final(): void
    {
        $this->actingAs($this->teacher);
        $sid = $this->students[0]->id;
        $this->siapkanLegerDuaMapel();
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";

        // 1. Halaman tab Nilai Mapel tampil dengan kolom NR Murni & NR Final
        //    per mapel; NR Murni berupa teks otomatis (bukan input).
        $html = $this->get($base.'?tab=leger&leger=nilai_mapel&academic_year_id='.$this->ay->id.'&semester=ganjil')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('NR Murni', $html);
        $this->assertStringContainsString('NR Final', $html);
        $this->assertStringContainsString('nr-murni-display', $html);
        $this->assertStringNotContainsString('name="nilai['.$sid.']['.$this->book->id.'][nr_murni]"', $html);

        // 2. NR Final kosong = NR Murni. Isi SH/STS/SAS lewat tab mapel
        //    (tanpa ingin mengubah NR Final).
        $this->post($base, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sid => [
                    'sh' => ['s1' => 80, 's2' => 90],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                ],
            ],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $sid)
            ->firstOrFail();
        $nrMurniAwal = (float) $row->nr_murni;
        $this->assertFalse((bool) $row->nr_final_manual);

        // Tampilan tab Nilai Mapel: input NR Final berisi angka efektif
        // (= NR Final otomatis / NR Murni), ditandai data-otomatis.
        $html = $this->get($base.'?tab=leger&leger=nilai_mapel&academic_year_id='.$this->ay->id.'&semester=ganjil')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="nrf-'.$sid.'-', $html);
        $this->assertStringContainsString('data-otomatis="', $html);

        // 3. Guru mengoreksi NR Final lewat tab Nilai Mapel — NR Murni tetap.
        $this->post($base, [
            'tab' => 'leger',
            'leger_mode' => 'nilai_mapel',
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'nilai' => [
                $sid => [
                    $this->book->id => ['nr_final' => 70],
                ],
            ],
        ])->assertRedirect();

        $row->refresh();
        $this->assertSame(70.0, (float) $row->nr_final, 'NR Final manual dipakai apa adanya.');
        $this->assertTrue((bool) $row->nr_final_manual);
        $this->assertSame($nrMurniAwal, (float) $row->nr_murni, 'NR Murni tidak ikut berubah.');

        // 4. Kosongkan NR Final → kembali ke NR Murni (bukan ke rumus lain).
        $this->post($base, [
            'tab' => 'leger',
            'leger_mode' => 'nilai_mapel',
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'nilai' => [
                $sid => [
                    $this->book->id => ['nr_final' => ''],
                ],
            ],
        ])->assertRedirect();

        $row->refresh();
        $this->assertFalse((bool) $row->nr_final_manual);
        $this->assertSame($nrMurniAwal, (float) $row->nr_murni);
    }

    /**
     * Tab Mapel: NR Murni dapat disalin per blok (klik = jangkar, Shift+klik =
     * blok, tombol Salin NR Murni = seluruh kolom) dan tombol Reset NR Final
     * mengembalikan semua NR Final ke NR Murni.
     */
    public function test_tab_mapel_salin_nr_murni_dan_reset_nr_final(): void
    {
        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";

        // Mapel harus terdaftar di Peta Kurikulum tingkat ini agar halaman
        // memuat nilai (nilaiMap) untuk tabel tab Mapel.
        \App\Models\GradeLevelSubject::create([
            'grade_level_id' => $this->gradeLevelId,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->ay->id,
            'sort_order' => 1,
            'track' => 'umum',
        ]);

        // 1. UI: tombol salin/reset, penanda data-nrm, dan penanganan JS ada.
        $html = $this->get($base.'?tab=mapel&admin_book_id='.$this->book->id.'&academic_year_id='.$this->ay->id.'&semester=ganjil')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="btnCopyNrMurni"', $html);
        $this->assertStringContainsString('id="btnResetNrFinal"', $html);
        $this->assertStringContainsString('id="resetNrFinalModal"', $html);
        $this->assertStringContainsString('id="btnResetNrFinalConfirm"', $html);
        $this->assertStringNotContainsString('window.confirm(\'Reset semua kolom', $html);
        $this->assertStringContainsString('data-nrm="', $html);
        $this->assertStringContainsString('nrm-terpilih', $html);
        $this->assertStringContainsString('Salin NR Murni per blok', $html);
        $this->assertStringContainsString('Reset NR Final', $html);

        // 2. Isi nilai + koreksi manual NR Final pada dua santri.
        $sidA = $this->students[0]->id;
        $sidB = $this->students[1]->id;
        foreach ([$sidA => 60, $sidB => 50] as $sid => $manual) {
            $this->post($base, [
                'tab' => 'mapel',
                'admin_book_id' => $this->book->id,
                'nilai' => [
                    $sid => [
                        'sh' => ['s1' => 80, 's2' => 90],
                        'sts_murni' => 80,
                        'sts' => 80,
                        'sas_murni' => 90,
                        'sas' => 90,
                        'nr_final' => $manual,
                    ],
                ],
            ])->assertRedirect();
        }

        $rows = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->whereIn('student_id', [$sidA, $sidB])
            ->get()
            ->keyBy('student_id');

        $this->assertTrue((bool) $rows[$sidA]->nr_final_manual);
        $this->assertSame(60.0, (float) $rows[$sidA]->nr_final);
        $nrMurniA = (float) $rows[$sidA]->nr_murni;
        $this->assertNotSame(60.0, $nrMurniA, 'NR Murni berbeda dari koreksi manual NR Final.');

        // 3. Aksi tombol Reset NR Final: JS mengisi tiap input NR Final dengan
        //    angka NR Murni dan menandai reset_nr_final=1, lalu form mengirim
        //    angka NR Murni tersebut — bukan nilai kosong.
        $this->post($base, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sidA => [
                    'sh' => ['s1' => 80, 's2' => 90],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                    'nr_final' => (string) $nrMurniA,
                    'reset_nr_final' => '1',
                ],
                $sidB => [
                    'sh' => ['s1' => 70, 's2' => 70],
                    'sts_murni' => 70,
                    'sts' => 70,
                    'sas_murni' => 70,
                    'sas' => 70,
                    'nr_final' => '70',
                    'reset_nr_final' => '1',
                ],
            ],
        ])->assertRedirect();

        $rows = NilaiSumatif::where('admin_book_id', $this->book->id)
            ->whereIn('student_id', [$sidA, $sidB])
            ->get()
            ->keyBy('student_id');


        foreach ([$sidA, $sidB] as $sid) {
            // NR Final tersimpan = salinan NR Murni (koreksi manual lama
            // diganti angka NR Murni), bukan dihitung ulang dari rumus
            // berbobot yang bisa menghasilkan angka lebih kecil.
            $this->assertTrue((bool) $rows[$sid]->nr_final_manual, 'NR Final tersimpan sebagai salinan NR Murni.');
            $this->assertSame(
                (float) $rows[$sid]->nr_murni,
                (float) $rows[$sid]->nr_final,
                'NR Final sama persis dengan NR Murni.',
            );
        }
        $this->assertSame($nrMurniA, (float) $rows[$sidA]->nr_murni, 'NR Murni tidak berubah.');

        // 3b. Reset hanya menyentuh mapel/buku terkait: buku mapel lain
        //     (nilai manualnya) tidak boleh ikut berubah.
        $subjectLain = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'BINRESET',
            'name' => 'Bahasa Indonesia',
            'credit_hours' => 2,
            'is_active' => true,
        ]);
        $bookLain = TeacherAdminBook::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => $subjectLain->id,
            'study_group_id' => $this->studyGroup->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);
        NilaiSumatif::create([
            'admin_book_id' => $bookLain->id,
            'student_id' => $sidA,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'nr_murni' => 80,
            'nr_final' => 65,
            'nr_final_manual' => true,
        ]);

        // Kirim ulang reset untuk buku mapel aktif dengan payload memuat
        // admin_book_id buku aktif saja; record buku lain harus tetap 65.
        $this->post($base, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $sidA => [
                    'nr_final' => (string) $nrMurniA,
                    'reset_nr_final' => '1',
                ],
            ],
        ])->assertRedirect();

        $lain = NilaiSumatif::where('admin_book_id', $bookLain->id)
            ->where('student_id', $sidA)
            ->firstOrFail();
        $this->assertTrue((bool) $lain->nr_final_manual, 'Mapel lain tidak ikut di-reset.');
        $this->assertSame(65.0, (float) $lain->nr_final, 'NR Final mapel lain tidak berubah.');

        // 4. Halaman menampilkan angka NR Murni di kolom NR Final (value =
        //    angka tampil NR Murni, bukan koreksi manual lama).
        $html = $this->get($base.'?tab=mapel&admin_book_id='.$this->book->id.'&academic_year_id='.$this->ay->id.'&semester=ganjil')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('value="'.$this->fmtTampil($nrMurniA).'"', $html);
    }

    /**
     * Reset NR Final tidak menebak dari kesamaan angka: koreksi manual yang
     * kebetulan sama dengan NR Murni tetap dianggap koreksi guru, sedangkan
     * kiriman bertanda reset_nr_final (dari modal Reset NR Final) melepasnya.
     */
    public function test_reset_nr_final_menandai_otomatis_tanpa_mengunci_manual_sama(): void
    {
        $this->actingAs($this->teacher);
        $base = "/{$this->teacher->id}/schools/nilai-kelas/{$this->studyGroup->id}/sts";
        \App\Models\GradeLevelSubject::create([
            'grade_level_id' => $this->gradeLevelId,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->ay->id,
            'sort_order' => 1,
            'track' => 'umum',
        ]);
        $sid = $this->students[0]->id;

        $dasar = [
            'sh' => ['s1' => 80, 's2' => 90],
            'sts_murni' => 80,
            'sts' => 80,
            'sas_murni' => 90,
            'sas' => 90,
        ];

        // Manual NR Final = 60 (berbeda dari NR Murni 85).
        $this->post($base, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [$sid => $dasar + ['nr_final' => 60]],
        ])->assertRedirect();

        $row = NilaiSumatif::where('admin_book_id', $this->book->id)->where('student_id', $sid)->firstOrFail();
        $nrm = (float) $row->nr_murni;
        $this->assertTrue((bool) $row->nr_final_manual);

        // Tanpa tanda reset, angka = NR Murni tetap koreksi manual guru.
        $this->post($base, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [$sid => $dasar + ['nr_final' => (string) $nrm]],
        ])->assertRedirect();

        $row->refresh();
        $this->assertTrue((bool) $row->nr_final_manual, 'Tanpa tanda reset, koreksi manual tetap dipertahankan.');

        // Dengan tanda reset → NR Final disalin dari NR Murni (tidak dihitung
        // ulang dari rumus berbobot yang bisa menghasilkan angka lebih kecil).
        $this->post($base, [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [$sid => $dasar + ['nr_final' => (string) $nrm, 'reset_nr_final' => '1']],
        ])->assertRedirect();

        $row->refresh();
        $this->assertTrue((bool) $row->nr_final_manual);
        $this->assertSame($nrm, (float) $row->nr_final);
    }

    private function fmtTampil(float $nilai): string
    {
        return \App\Support\NilaiRounding::formatTrimmed($nilai, 'nearest', 1, '');
    }
}

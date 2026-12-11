<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TahfidzGradebook;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\TahfidzSubjectResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Halaman nilai-kelas (tab Leger) harus terbuka untuk rombel yang memuat
 * mapel tahfidz — kolom NPT/Ziyadah/Rabt/Tikrar/STS/SAS ikut terender.
 *
 * Regresi: halaman ini pernah 500 "Undefined variable $selectedAy" karena
 * objek tahun ajaran tidak pernah disiapkan di method sts().
 */
class TahfidzLegerPageTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private StudyGroup $class;

    private Student $student;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create(['name' => 'Unit Halaman', 'code' => 'UT-PG', 'type' => 'Unit Akademik', 'is_active' => true]);
        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '80808093', 'name' => 'Sekolah Halaman',
        ]);
        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->user = $this->makeUser('Wali Kelas Halaman', 'wali.halaman@test.local');

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7, 'name' => 'Kelas 7',
            'fase' => 'D', 'is_active' => true,
        ]);
        $this->class = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade->id, 'name' => '7A', 'code' => '7A',
            'homeroom_teacher_id' => $this->user->id, 'is_active' => true,
        ]);

        $this->student = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Halaman',
            'nis' => 'PG-1', 'nisn' => 'PG-1', 'gender' => 'L', 'status' => 'active',
        ]);
        StudentClassHistory::create([
            'student_id' => $this->student->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'is_active' => true,
        ]);
    }

    public function test_tab_leger_terbuka_dengan_kolom_tahfidz(): void
    {
        $tahfidz = $this->makeSubject('THF', "Tahfidzul Qur'an", TahfidzSubjectResolver::FORMAT_TAHFIDZ);
        $umum = $this->makeSubject('MTK', 'Matematika', TahfidzSubjectResolver::FORMAT_UMUM);

        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);
        TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $umum->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        // Leger hanya memuat mapel yang punya nomor urut di Peta Kurikulum.
        foreach ([$tahfidz, $umum] as $i => $subject) {
            \App\Models\GradeLevelSubject::create([
                'academic_year_id' => $this->year->id, 'grade_level_id' => $this->class->grade_level_id,
                'subject_id' => $subject->id, 'sort_order' => $i + 1,
                'track' => 'umum', 'is_active' => true,
            ]);
        }

        $group = TahfidzGroup::create([
            'work_unit_id' => $this->school->work_unit_id, 'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id, 'name' => 'Halaqah Halaman',
            'gender' => 'putra', 'teacher_id' => $this->user->id, 'is_active' => true,
        ]);
        TahfidzGradebook::create([
            'school_id' => $this->school->id, 'tahfidz_group_id' => $group->id,
            'subject_id' => $tahfidz->id, 'academic_year_id' => $this->year->id,
            'semester' => 'ganjil', 'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('user.schools.nilai-kelas.sts', [
            'userId' => $this->user->id,
            'studyGroupId' => $this->class->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'tab' => 'leger',
            'admin_book_id' => $book->id,
            'leger' => 'sts',
        ]));

        $response->assertOk();

        // Tahfidz tampil seperti mapel umum: satu kolom nilai, bukan sub-kolom
        // NPT/Ziyadah/Rabt/Tikrar/STS/SAS.
        $response->assertDontSee('data-col="thf-', false);
        $response->assertSee('Mapel tahfidz menampilkan');
        $response->assertSee('NR Final');
    }


    public function test_tab_mapel_tahfidz_memakai_enam_kolom_dan_menyimpan_ke_halaqah(): void
    {
        \App\Models\TahfidzWeightSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
        ] + ['weight_npt' => 25, 'weight_ziyadah' => 20, 'weight_rabt' => 20, 'weight_tikrar' => 10, 'weight_sts' => 25, 'weight_sas' => 0]);

        $tahfidz = $this->makeSubject('THF', "Tahfidzul Qur'an", TahfidzSubjectResolver::FORMAT_TAHFIDZ);
        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        $group = TahfidzGroup::create([
            'work_unit_id' => $this->school->work_unit_id, 'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id, 'name' => 'Halaqah Mapel',
            'gender' => 'putra', 'teacher_id' => $this->user->id, 'is_active' => true,
        ]);
        $gradebook = TahfidzGradebook::create([
            'school_id' => $this->school->id, 'tahfidz_group_id' => $group->id,
            'subject_id' => $tahfidz->id, 'academic_year_id' => $this->year->id,
            'semester' => 'ganjil', 'is_active' => true,
        ]);

        $student = Student::where('nis', 'PG-1')->first();
        TahfidzGroupMember::create([
            'tahfidz_group_id' => $group->id, 'student_id' => $student->id,
            'academic_year_id' => $this->year->id, 'status' => 'aktif', 'join_date' => '2026-07-15',
        ]);

        // Halaman tab Mapel: format tahfidz, bukan Sumatif Harian S1–S6.
        $response = $this->actingAs($this->user)->get(route('user.schools.nilai-kelas.sts', [
            'userId' => $this->user->id,
            'studyGroupId' => $this->class->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'tab' => 'mapel',
            'admin_book_id' => $book->id,
        ]));

        $response->assertOk()
            ->assertSee('Bobot diatur Departemen Tahfidz')
            ->assertDontSee('Kelola Bobot')
            ->assertSee('Nilai Tahfidz')
            ->assertSee('NR Final')
            ->assertDontSee('Asesmen Sumatif Harian');

        // Tampilan & fitur sama dengan mapel umum: tabel spreadsheet yang
        // bisa tempel dari Excel (pemicu Undo/Redo dan pencarian nama).
        $response->assertSee('id="tab-mapel" data-paste-grid', false);
        $response->assertSee('title="Jumlah = NR Final × Bobot"', false);

        // Enam kolom, sama dengan leger.
        foreach (['NPT', 'Ziyadah', 'Rabt', 'Tikrar', 'STS', 'SAS'] as $label) {
            $response->assertSee($label);
        }
        // Guru tidak dapat mengirim bobot: tidak ada input bobot di halaman.
        $response->assertDontSee('name="weights[', false);

        // Simpan nilai: masuk ke buku halaqah santri tersebut.
        $this->actingAs($this->user)->post(
            route('user.schools.nilai-kelas.sts.store', ['userId' => $this->user->id, 'studyGroupId' => $this->class->id]),
            [
                'tab' => 'mapel_tahfidz',
                'admin_book_id' => $book->id,
                'semester' => 'ganjil',
                'academic_year_id' => $this->year->id,
                'weights' => ['npt' => 10, 'ziyadah' => 30, 'rabt' => 15, 'tikrar' => 15, 'sts' => 15, 'sas' => 15],
                'nilai' => [$student->id => [
                    'npt' => 100, 'ziyadah' => 90, 'rabt' => 70, 'tikrar' => 60, 'sts' => 80, 'sas' => 100,
                ]],
            ],
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
        )->assertOk()->assertJson(['success' => true]);

        $score = $gradebook->scores()->where('student_id', $student->id)->first();

        $this->assertNotNull($score, 'Nilai tahfidz harus masuk ke buku halaqah.');
        $this->assertEqualsWithDelta(90, (float) $score->ziyadah, 0.01);
        $this->assertEqualsWithDelta(100, (float) $score->npt, 0.01);
        $this->assertEqualsWithDelta(60, (float) $score->tikrar, 0.01);

        $gradebook->refresh();
        // Bobot kiriman guru diabaikan; yang berlaku bobot Departemen Tahfidz
        // semester ganjil: NPT 25 · Ziyadah 20 · Rabt 20 · Tikrar 10 · STS 25 (SAS 0).
        $this->assertEqualsWithDelta(25, (float) $gradebook->weight_npt, 0.01);
        $this->assertEqualsWithDelta(20, (float) $gradebook->weight_ziyadah, 0.01);
        $this->assertEqualsWithDelta(10, (float) $gradebook->weight_tikrar, 0.01);
        $this->assertEqualsWithDelta(0, (float) $gradebook->weight_sas, 0.01);
        // (100×25 + 90×20 + 70×20 + 60×10 + 80×25) ÷ 100 = 83.0
        $this->assertEqualsWithDelta(83.0, (float) $score->fresh()->nr_final, 0.01);
    }

    public function test_mapel_tahfidz_tanpa_halaqah_tetap_bisa_disimpan(): void
    {
        \App\Models\TahfidzWeightSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
        ] + ['weight_npt' => 25, 'weight_ziyadah' => 20, 'weight_rabt' => 20, 'weight_tikrar' => 10, 'weight_sts' => 25, 'weight_sas' => 0]);

        // Mapel tahfidz TANPA buku halaqah sama sekali — kasus yang membuat
        // guru tidak bisa menyimpan nilai.
        $tahfidz = $this->makeSubject('THF', "Tahfizhul Qur'an", TahfidzSubjectResolver::FORMAT_TAHFIDZ);
        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        $this->actingAs($this->user)->post(
            route('user.schools.nilai-kelas.sts.store', ['userId' => $this->user->id, 'studyGroupId' => $this->class->id]),
            [
                'tab' => 'mapel_tahfidz',
                'admin_book_id' => $book->id,
                'semester' => 'ganjil',
                'academic_year_id' => $this->year->id,
                'nilai' => [$this->student->id => [
                    'npt' => 100, 'ziyadah' => 90, 'rabt' => 70, 'tikrar' => 60, 'sts' => 80, 'sas' => 100,
                ]],
            ],
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
        )->assertOk()->assertJson(['success' => true]);

        // Nilai tersimpan per rombel, tanpa buku halaqah.
        $score = \App\Models\TahfidzGradebookScore::query()
            ->whereNull('tahfidz_gradebook_id')
            ->where('student_id', $this->student->id)
            ->where('study_group_id', $this->class->id)
            ->first();

        $this->assertNotNull($score, 'Nilai tahfidz harus tersimpan walau tanpa halaqah.');
        $this->assertEqualsWithDelta(90, (float) $score->ziyadah, 0.01);
        $this->assertEqualsWithDelta(100, (float) $score->npt, 0.01);
        // (100×25 + 90×20 + 70×20 + 60×10 + 80×25) ÷ 100 = 83.0
        $this->assertEqualsWithDelta(83.0, (float) $score->nr_final, 0.01);

        // Angka yang sama terbaca di halaman leger (tab Mapel).
        $data = app(\App\Services\Nilai\MapelDatasetService::class)
            ->tahfidzData($book, [$this->student->id], $this->year->id, 'ganjil');
        $this->assertEqualsWithDelta(90, (float) $data['rows'][$this->student->id]['ziyadah'], 0.01);

        // Dan terbaca oleh leger/rapor.
        $this->assertEqualsWithDelta(
            83.0,
            (float) app(\App\Services\TahfidzRaporService::class)
                ->scoreFor($this->student->id, $book, $this->year->id, 'ganjil', 'sas'),
            0.01,
        );
    }

    public function test_halaqah_ada_tetapi_kosong_tetap_bisa_menyimpan_nilai(): void
    {
        \App\Models\TahfidzWeightSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
        ] + ['weight_npt' => 25, 'weight_ziyadah' => 10, 'weight_rabt' => 10, 'weight_tikrar' => 10, 'weight_sts' => 20, 'weight_sas' => 25]);

        $tahfidz = $this->makeSubject('THF', "Tahfizhul Qur'an", TahfidzSubjectResolver::FORMAT_TAHFIDZ);
        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        // Buku halaqah SUDAH ada, tetapi anggotanya belum ditarik sama sekali.
        $group = TahfidzGroup::create([
            'work_unit_id' => $this->school->work_unit_id, 'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id, 'name' => 'Halaqah Kosong',
            'gender' => 'putra', 'teacher_id' => $this->user->id, 'is_active' => true,
        ]);
        TahfidzGradebook::create([
            'school_id' => $this->school->id, 'tahfidz_group_id' => $group->id,
            'subject_id' => $tahfidz->id, 'academic_year_id' => $this->year->id,
            'semester' => 'ganjil', 'is_active' => true,
        ]);

        $this->actingAs($this->user)->post(
            route('user.schools.nilai-kelas.sts.store', ['userId' => $this->user->id, 'studyGroupId' => $this->class->id]),
            [
                'tab' => 'mapel_tahfidz',
                'admin_book_id' => $book->id,
                'semester' => 'ganjil',
                'academic_year_id' => $this->year->id,
                'nilai' => [$this->student->id => [
                    'npt' => 90, 'ziyadah' => 98, 'rabt' => 90, 'tikrar' => 80,
                    'sts' => 90, 'sas' => 90, 'nr_final' => '',
                ]],
            ],
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
        )->assertOk()->assertJson(['success' => true]);

        // Nilai masuk jalur rombel, bukan ditolak.
        $score = \App\Models\TahfidzGradebookScore::query()
            ->whereNull('tahfidz_gradebook_id')
            ->where('student_id', $this->student->id)
            ->first();

        $this->assertNotNull($score, 'Halaqah kosong tidak boleh menghalangi penyimpanan nilai.');
        $this->assertEqualsWithDelta(89.8, (float) $score->nr_final, 0.01);

        // Dan angka itu tampil di leger.
        $data = app(\App\Services\Nilai\MapelDatasetService::class)
            ->tahfidzData($book, [$this->student->id], $this->year->id, 'ganjil');
        $this->assertEqualsWithDelta(89.8, (float) $data['rows'][$this->student->id]['nr_final'], 0.01);
    }

    public function test_nr_final_tahfidz_mengikuti_bobot_dan_tidak_terkunci_manual(): void
    {
        \App\Models\TahfidzWeightSetting::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
        ] + ['weight_npt' => 25, 'weight_ziyadah' => 10, 'weight_rabt' => 10, 'weight_tikrar' => 10, 'weight_sts' => 20, 'weight_sas' => 25]);

        $tahfidz = $this->makeSubject('THF', "Tahfizhul Qur'an", TahfidzSubjectResolver::FORMAT_TAHFIDZ);
        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        $kirim = function () use ($book) {
            return $this->actingAs($this->user)->post(
                route('user.schools.nilai-kelas.sts.store', ['userId' => $this->user->id, 'studyGroupId' => $this->class->id]),
                [
                    'tab' => 'mapel_tahfidz',
                    'admin_book_id' => $book->id,
                    'semester' => 'ganjil',
                    'academic_year_id' => $this->year->id,
                    'nilai' => [$this->student->id => [
                        'npt' => 90, 'ziyadah' => 98, 'rabt' => 90, 'tikrar' => 80,
                        'sts' => 90, 'sas' => 90,
                        // Halaman selalu mengirim kolom ini; kosong = ikut rumus.
                        'nr_final' => '',
                    ]],
                ],
                ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
            )->assertOk()->assertJson(['success' => true]);
        };

        $kirim();

        $score = \App\Models\TahfidzGradebookScore::query()
            ->whereNull('tahfidz_gradebook_id')
            ->where('student_id', $this->student->id)
            ->firstOrFail();

        // (90×25 + 98×10 + 90×10 + 80×10 + 90×20 + 90×25) ÷ 100 = 89,8
        $this->assertEqualsWithDelta(89.8, (float) $score->nr_final, 0.01);
        $this->assertFalse((bool) $score->nr_final_manual, 'Kolom kosong tidak boleh mengunci baris.');

        // Autosave berulang tetap menghasilkan angka yang sama.
        $kirim();
        $score->refresh();
        $this->assertEqualsWithDelta(89.8, (float) $score->nr_final, 0.01);
        $this->assertFalse((bool) $score->nr_final_manual);

        // Isian guru tetap menang dan menandai baris sebagai manual.
        $this->actingAs($this->user)->post(
            route('user.schools.nilai-kelas.sts.store', ['userId' => $this->user->id, 'studyGroupId' => $this->class->id]),
            [
                'tab' => 'mapel_tahfidz',
                'admin_book_id' => $book->id,
                'semester' => 'ganjil',
                'academic_year_id' => $this->year->id,
                'nilai' => [$this->student->id => [
                    'npt' => 90, 'ziyadah' => 98, 'rabt' => 90, 'tikrar' => 80,
                    'sts' => 90, 'sas' => 90, 'nr_final' => 95,
                ]],
            ],
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
        )->assertOk();

        $score->refresh();
        $this->assertEqualsWithDelta(95, (float) $score->nr_final, 0.01);
        $this->assertTrue((bool) $score->nr_final_manual);
    }

    public function test_mapel_umum_tetap_memakai_sumatif_harian(): void
    {
        $umum = $this->makeSubject('MTK', 'Matematika', TahfidzSubjectResolver::FORMAT_UMUM);
        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $umum->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        $this->actingAs($this->user)->get(route('user.schools.nilai-kelas.sts', [
            'userId' => $this->user->id,
            'studyGroupId' => $this->class->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'tab' => 'mapel',
            'admin_book_id' => $book->id,
        ]))
            ->assertOk()
            ->assertSee('Asesmen Sumatif Harian')
            ->assertDontSee('Format Tahfidz — nilai per halaqah');
    }

    private function makeSubject(string $code, string $name, string $format): Subject
    {
        return Subject::create([
            'school_id' => $this->school->id, 'code' => $code, 'name' => $name,
            'category' => 'nasional', 'is_active' => true, 'penilaian_format' => $format,
        ]);
    }

    public function test_rekap_tahfidz_tampil_di_halaman_w3_dengan_kolom_format(): void
    {
        $tahfidz = $this->makeSubject('THF', "Tahfidzul Qur'an", TahfidzSubjectResolver::FORMAT_TAHFIDZ);
        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->user->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        // Santri kedua dengan nilai STS/SAS mentah di tabel rombel (w3).
        $lain = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Nilai Rombel',
            'nis' => 'PG-2', 'nisn' => 'PG-2', 'gender' => 'L', 'status' => 'active',
        ]);
        StudentClassHistory::create([
            'student_id' => $lain->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'is_active' => true,
        ]);

        $this->actingAs($this->user)->post(route('user.schools.guru-mapel.w3.store', [
            'userId' => $this->user->id, 'adminBookId' => $book->id,
        ]), [
            'semester' => 'ganjil',
            'scores' => [
                $lain->id => ['npt' => 90, 'ziyadah' => 85, 'rabt' => 80, 'tikrar' => 88, 'sts' => 82, 'sas' => 86],
            ],
        ]);

        // Satu halaman: tabel isian + rekap tujuh tabel. Tidak ada halaman lain.
        $response = $this->actingAs($this->user)->get(route('user.schools.guru-mapel.w3', [
            'userId' => $this->user->id, 'adminBookId' => $book->id,
        ]));

        $response->assertOk();
        $response->assertSee('id="rekap-tahfidz"', false);

        // Tujuh tab rekap di halaman w3: judul persis seperti yang diminta.
        foreach (['ziyadah', 'rabt', 'tikrar', 'npt-sts', 'rapor-sts', 'npt-sas', 'rapor-sas', 'rekap'] as $kode) {
            $response->assertSee('tab='.$kode);
        }
        foreach (['Nilai Ziadah', 'Nilai Rabt', 'Nilai Tikrar', 'NPT STS', 'Nilai Rapor STS', 'NPT SAS', 'Nilai Rapor SAS', 'Rekap Nilai'] as $judul) {
            $response->assertSee($judul);
        }

        // Setiap tab membuka tabelnya sendiri.
        $sas = $this->actingAs($this->user)->get(route('user.schools.guru-mapel.w3', [
            'userId' => $this->user->id, 'adminBookId' => $book->id, 'tab' => 'rapor-sas',
        ]));
        $sas->assertOk()->assertSee('Nilai Ziyadah Harian (NZH)')->assertSee('Total Pencapaian Target (TPT)');
        $sas->assertDontSee('Target Hafalan STS (Halaman)');

        // Kolom rekap sesuai format per tab — santri dari rombel yang sama
        // dengan tabel isian.
        $this->actingAs($this->user)->get(route('user.schools.guru-mapel.w3', [
            'userId' => $this->user->id, 'adminBookId' => $book->id, 'tab' => 'ziyadah',
        ]))->assertOk()
            ->assertSee('Pengampu')
            ->assertSee('rekap-tabs', false)
            ->assertSee('nav-link active', false)
            // Tanpa setoran belum ada pekan, jadi tabel hanya memuat kolom dasar.
            ->assertDontSee('Target Hafalan STS (Halaman)');

        $this->actingAs($this->user)->get(route('user.schools.guru-mapel.w3', [
            'userId' => $this->user->id, 'adminBookId' => $book->id, 'tab' => 'npt-sts',
        ]))->assertOk()
            ->assertSee('Target Hafalan STS (Halaman)')
            ->assertSee('Kredit')->assertSee('PTS')->assertSee('NPT');

        $this->actingAs($this->user)->get(route('user.schools.guru-mapel.w3', [
            'userId' => $this->user->id, 'adminBookId' => $book->id, 'tab' => 'rapor-sas',
        ]))->assertOk()
            ->assertSee('Nilai Ziyadah Harian (NZH)')
            ->assertSee('Nilai Rabth Pekanan (NRP)')
            ->assertSee('Nilai Tikror (NTKR)')
            ->assertSee('Total Pencapaian Target (TPT)')
            ->assertSee('Nilai Rata-rata')->assertSee('Rapor')
            ->assertSee('Total Hafalan')->assertSee('KKM');

        // Default halaman w3 = tab Rekap Nilai: tabel isian ada DI DALAM kartu
        // rekap (satu kartu), bukan tabel terpisah di atasnya.
        $response->assertSee('id="form-nilai"', false);
        $response->assertSee('id="tahfidz-table"', false);
        $this->assertLessThan(
            strpos($response->getContent(), 'id="form-nilai"'),
            strpos($response->getContent(), 'id="rekap-tahfidz"'),
            'Tabel isian harus berada di dalam kartu rekap.',
        );

        // Nilai STS/SAS mentah dari tabel isian terbawa ke rekap.
        $response->assertSee('82');
        $response->assertSee('86');

        // REGRESI: partial rekap sempat menimpa variabel $rows milik tabel
        // isian, sehingga semua nama jadi "—" dan input kehilangan student_id
        // (name="scores[][npt]") — nilai tersimpan hilang dari layar.
        $html = $response->getContent();
        $table = substr($html, strpos($html, 'id="tahfidz-table"'));
        // Batasi ke tabel isian saja — tabel rekap di bawahnya memang boleh
        // berisi sel kosong bertanda "—".
        $table = substr($table, 0, strpos($table, '</table>'));

        $this->assertStringNotContainsString('scores[][', $table, 'Input nilai kehilangan student_id.');
        // Sel nama ada di kolom ketiga: <td><span>NAMA</span></td>.
        $this->assertDoesNotMatchRegularExpression(
            '/<td><span>—<\/span><\/td>/',
            $table,
            'Nama santri kosong di tabel isian.',
        );

        foreach ([$this->student, $lain] as $santri) {
            $this->assertStringContainsString(
                'scores['.$santri->id.'][npt]',
                $table,
                'Baris santri '.$santri->name.' tidak tampil di tabel isian.',
            );
            $this->assertStringContainsString(
                mb_strtoupper($santri->name),
                $table,
                'Nama santri '.$santri->name.' tidak tampil di tabel isian.',
            );
        }

        // Nilai tersimpan tampil kembali di kolomnya.
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="scores\\['.preg_quote($lain->id, '/').'\\]\\[ziyadah\\]"[^>]*value="85"/s',
            $table,
            'Nilai Ziyadah tersimpan tidak tampil.',
        );

        // Halaman leger terpisah tidak ada lagi.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('user.schools.guru-mapel.w3.leger'));
    }

    private function makeUser(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email,
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        $roleId = DB::table('roles')->where('name', 'Satuan Pendidikan')->value('id');
        if (! $roleId) {
            $roleId = (string) Str::uuid();
            DB::table('roles')->insert([
                'id' => $roleId, 'name' => 'Satuan Pendidikan',
                'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('model_has_roles')->insert([
            'role_id' => $roleId, 'model_id' => $user->id, 'model_type' => User::class,
        ]);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $user->id,
            'school_id' => $this->school->id, 'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Pendidik', 'jabatan' => 'Guru',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\Role;
use App\Models\NilaiSumatif;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Models\SubjectKktp;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Services\RaporSubjectOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Tests\TestCase;

/**
 * Leger, buku nilai, dan rapor WAJIB memakai pengaturan Peta Kurikulum
 * (urutan, KKTP, bobot per TINGKAT). Mengubahnya dari leger/rapor menulis
 * balik ke Peta dan berlaku untuk semua rombel di tingkat yang sama.
 */
class PetaSebagaiSumberNilaiTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

    private School $school;

    private GradeLevel $grade;

    private StudyGroup $groupA;

    private StudyGroup $groupB;

    private User $user;

    /** @var array<string, Subject> */
    private array $subjects = [];

    /** @var array<string, TeacherAdminBook> */
    private array $booksA = [];

    /** @var array<string, TeacherAdminBook> */
    private array $booksB = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'SMP IT Uji',
            'code' => 'SMP-UJI-NILAI',
            'type' => 'Unit Akademik',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '70000003',
            'name' => 'SMP IT Uji',
            'school_level' => 'SMP',
            'is_active' => true,
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'code' => 'VII',
            'fase' => 'D',
            'is_active' => true,
        ]);

        $this->groupA = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->grade->id,
            'name' => '7A',
            'code' => '7A',
            'is_active' => true,
        ]);

        $this->groupB = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->grade->id,
            'name' => '7B',
            'code' => '7B',
            'is_active' => true,
        ]);

        $this->user = User::create([
            'name' => 'Uji Nilai',
            'email' => 'nilai-'.random_int(1000, 9999).'@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_system_admin' => false,
        ]);
        $this->user->assignRole(Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web']));

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->user->id,
            'school_id' => $this->school->id,
            'jabatan' => 'KEPALA TATA USAHA',
            'status_kepegawaian' => 'PTT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['Matematika' => 'MTK', 'Fiqih' => 'FQH', 'Bahasa Arab' => 'BAR'] as $name => $code) {
            $subject = Subject::create([
                'school_id' => $this->school->id,
                'code' => $code,
                'name' => $name,
                'is_active' => true,
            ]);
            $this->subjects[$code] = $subject;

            GradeLevelSubject::create([
                'academic_year_id' => $this->ay->id,
                'grade_level_id' => $this->grade->id,
                'subject_id' => $subject->id,
                'allocation_hours' => 4,
                'is_active' => true,
            ]);

            foreach ([$this->groupA, $this->groupB] as $index => $group) {
                $book = TeacherAdminBook::create([
                    'school_id' => $this->school->id,
                    'teacher_id' => $this->user->id,
                    'subject_id' => $subject->id,
                    'study_group_id' => $group->id,
                    'academic_year_id' => $this->ay->id,
                    'semester' => 'ganjil',
                    'is_active' => true,
                ]);

                if ($index === 0) {
                    $this->booksA[$code] = $book;
                } else {
                    $this->booksB[$code] = $book;
                }

                StudyGroupSubject::firstOrCreate(
                    [
                        'academic_year_id' => $this->ay->id,
                        'study_group_id' => $group->id,
                        'subject_id' => $subject->id,
                    ],
                    [
                        'school_id' => $this->school->id,
                        'weekly_hours' => 4,
                        'is_active' => true,
                    ],
                );
            }
        }
    }

    private function legerPayload(array $extra): array
    {
        return array_merge([
            'tab' => 'leger',
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'leger_mode' => 'sas',
        ], $extra);
    }

    public function test_kktp_dari_leger_tersimpan_ke_tingkat_dan_semua_buku_nilai(): void
    {
        $response = $this->actingAs($this->user)->post(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts',
            $this->legerPayload([
                'leger_kkm' => [$this->booksA['MTK']->id => 78],
            ]),
        );

        $response->assertRedirect();

        $kktp = SubjectKktp::where('subject_id', $this->subjects['MTK']->id)
            ->where('grade_level_id', $this->grade->id)
            ->first();

        $this->assertNotNull($kktp, 'KKTP harus tersimpan pada tingkat.');
        $this->assertSame(78.0, (float) $kktp->kkm_score);

        // Buku nilai rombel lain ikut tertaut supaya Leger/rapor rombel itu sama.
        $this->assertSame($kktp->id, $this->booksB['MTK']->fresh()->kktp_id);
    }

    public function test_bobot_dari_leger_menjadi_bobot_tingkat_untuk_semua_rombel(): void
    {
        $this->actingAs($this->user)->post(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts',
            $this->legerPayload([
                'leger_bobot' => [$this->subjects['MTK']->id => '3,5'],
            ]),
        )->assertRedirect()->assertSessionMissing('error');


        $structure = GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->first();
        $this->assertSame(3.5, (float) $structure->bobot);

        $bobot = app(RaporSubjectOrderService::class)->bobotForGradeLevel(
            $this->grade->id,
            $this->ay->id,
            [$this->subjects['MTK']->id],
        );

        $this->assertSame(3.5, $bobot[$this->subjects['MTK']->id]);

        // Rombol lain membaca bobot yang sama (bukan bobot per rombel).
        $rombelB = StudyGroupSubject::where('study_group_id', $this->groupB->id)
            ->where('subject_id', $this->subjects['MTK']->id)
            ->first();

        $this->assertSame(3.5, $rombelB->effectiveBobot());
    }

    public function test_bobot_kosong_kembali_ke_jp_dibagi_dua(): void
    {
        GradeLevelSubject::where('subject_id', $this->subjects['BAR']->id)->update(['bobot' => 9]);

        app(RaporSubjectOrderService::class)->saveBobotGradeLevel(
            $this->grade->id,
            $this->ay->id,
            [$this->subjects['BAR']->id => ''],
        );

        $bobot = app(RaporSubjectOrderService::class)->bobotForGradeLevel(
            $this->grade->id,
            $this->ay->id,
            [$this->subjects['BAR']->id],
        );

        // JP 4 → 4 ÷ 2 = 2
        $this->assertSame(2.0, $bobot[$this->subjects['BAR']->id]);
    }

    public function test_halaman_rapor_memakai_urutan_dan_bobot_dari_tingkat(): void
    {
        GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->update(['subject_source' => 'dinas', 'sort_order' => 3, 'bobot' => 4]);
        GradeLevelSubject::where('subject_id', $this->subjects['FQH']->id)->update(['subject_source' => 'pondok', 'sort_order' => 2, 'bobot' => 2]);
        GradeLevelSubject::where('subject_id', $this->subjects['BAR']->id)->update(['subject_source' => 'pondok', 'sort_order' => 1, 'bobot' => 1]);

        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/rapor'
        );

        $response->assertOk();

        // Halaman rapor menampilkan nomor urut dari Peta (BAR 1, FQH 2, MTK 3).
        $response->assertSeeInOrder(['Bahasa Arab', 'Fiqih', 'Matematika']);
    }

    public function test_filter_leger_pondok_menghitung_rata_rata_dari_mapel_pondok_saja(): void
    {
        // Pondok: Bahasa Arab; Pondok + Dinas: Fiqih; Dinas: Matematika.
        GradeLevelSubject::where('subject_id', $this->subjects['BAR']->id)->update(['subject_source' => 'pondok']);
        GradeLevelSubject::where('subject_id', $this->subjects['FQH']->id)->update(['subject_source' => 'pondok_dinas']);
        GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->update(['subject_source' => 'dinas']);

        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'SANTRI FILTER',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        $nilai = [
            ['BAR', 60],
            ['FQH', 90],
            ['MTK', 30],
        ];

        foreach ($nilai as [$code, $score]) {
            NilaiSumatif::create([
                'admin_book_id' => $this->booksA[$code]->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'sts' => $score,
            ]);
        }

        $avg = function (string $sumber) use ($student): float {
            $response = $this->actingAs($this->user)->get(
                '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts'
                .'?tab=leger&leger=sts&sumber='.$sumber
            )->assertOk();

            return (float) $response->viewData('legerAggMap')[$student->id];
        };

        // Filter juga menentukan mapel yang tampil di tabel.
        $this->assertSame(['Bahasa Arab', 'Fiqih'], $this->filteredSubjectNames('pondok'));
        $this->assertSame(['Fiqih', 'Matematika'], $this->filteredSubjectNames('dinas'));
        $this->assertSame(['Bahasa Arab', 'Fiqih', 'Matematika'], $this->filteredSubjectNames('semua'));

        // Pondok: BAR 60 + FQH 90 (pondok+dinas) = 75; Matematika tidak ikut.
        $this->assertSame(75.0, $avg('pondok'));
        // Dinas: FQH 90 + MTK 30 = 60; Bahasa Arab tidak ikut.
        $this->assertSame(60.0, $avg('dinas'));
        // Semua: (60 + 90 + 30) ÷ 3 = 60.
        $this->assertSame(60.0, $avg('semua'));
    }

    public function test_sumber_mapel_diatur_di_peta_lalu_terbaca_di_filter_leger(): void
    {
        // Peta Kurikulum disimpan oleh koordinator kurikulum; pengguna fixture
        // default adalah TU untuk menguji hak KKTP/Bobot.
        DB::table('gtk_employments')
            ->where('user_id', $this->user->id)
            ->update(['jabatan' => 'KOORDINATOR KURIKULUM']);

        // Belum ada yang ditandai → kedua filter kosong.
        $this->assertSame([], $this->filteredSubjectNames('dinas'));

        // Ditandai dari Peta Kurikulum (satu pengaturan untuk seluruh tingkat).
        $this->actingAs($this->user)->post(route('user.kurikulum.peta.save', ['userId' => $this->user->id]), [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'struktur' => [
                $this->grade->id => [
                    $this->subjects['BAR']->id => ['sumber' => 'pondok', 'rapor' => '1'],
                    $this->subjects['FQH']->id => ['sumber' => 'pondok_dinas', 'rapor' => '1'],
                    $this->subjects['MTK']->id => ['sumber' => 'dinas', 'rapor' => '1'],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Bahasa Arab', 'Fiqih'], $this->filteredSubjectNames('pondok'));
        $this->assertSame(['Fiqih', 'Matematika'], $this->filteredSubjectNames('dinas'));
    }

    public function test_leger_sts_tidak_terpengaruh_nilai_sas(): void
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'SANTRI STS SAJA',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        // Nilai STS 80, tetapi sudah ada NR Final 90 (jalur SAS) dengan SAS 95.
        NilaiSumatif::create([
            'admin_book_id' => $this->booksA['MTK']->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'sts' => 80,
            'sas' => 95,
            'nr_final' => 90,
        ]);

        GradeLevelSubject::where('subject_id', $this->booksA['MTK']->subject_id)->update(['bobot' => 1]);

        $leger = fn (string $mode) => $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger='.$mode
        )->assertOk();

        $sts = $leger('sts');
        $this->assertSame(80.0, $sts->viewData('legerValueMap')[$student->id][$this->booksA['MTK']->id]);
        $this->assertSame(80.0, (float) $sts->viewData('legerAggMap')[$student->id]);
        $this->assertSame(80.0, (float) $sts->viewData('legerJumlahMap')[$student->id]);
        $this->assertSame(1, $sts->viewData('rankMap')[$student->id]);

        $sas = $leger('sas');
        $this->assertSame(90.0, $sas->viewData('legerValueMap')[$student->id][$this->booksA['MTK']->id]);
        $this->assertSame(90.0, (float) $sas->viewData('legerAggMap')[$student->id]);
    }

    public function test_kolom_jumlah_leger_sts_tanpa_pengali_bobot(): void
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'SANTRI JUMLAH',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        foreach (['BAR' => 60, 'FQH' => 90, 'MTK' => 30] as $code => $score) {
            NilaiSumatif::create([
                'admin_book_id' => $this->booksA[$code]->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'sts' => $score,
                'sas' => $score,
            ]);
        }

        GradeLevelSubject::whereIn('subject_id', collect($this->booksA)->pluck('subject_id'))
            ->update(['bobot' => 2]);

        // Uji mode nilai koma: nol desimal yang tidak perlu dibuang (180).
        $this->school->forceFill(['nilai_rounding' => 'decimal'])->save();

        // STS tanpa pengali: 60 + 90 + 30 = 180, walaupun bobot 2.
        $sts = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger=sts'
        )->assertOk();
        $this->assertSame(180.0, (float) $sts->viewData('legerJumlahMap')[$student->id]);
        $this->assertMatchesRegularExpression(
            '/data-col="total"[^>]*>\s*180\s*</',
            str_replace('.', ',', $sts->getContent())
        );

        // SAS tetap berbobot: (60 + 90 + 30) × 2 = 360.
        $sas = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger=sas'
        )->assertOk();
        $this->assertSame(360.0, (float) $sas->viewData('legerJumlahMap')[$student->id]);

        // Kolom "Jumlah" tetap Σ nilai (180); kolom "Jumlah B×N" yang berbobot (360).
        $sasHtml = $sas->getContent();
        $this->assertMatchesRegularExpression('/data-col="total"[^>]*>\s*180\s*</', $sasHtml);
        $this->assertMatchesRegularExpression('/data-col="total_bobot"[^>]*>\s*360\s*</', $sasHtml);
    }

    private function filteredSubjectNames(string $sumber): array
    {
        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts'
            .'?tab=leger&leger=sts&sumber='.$sumber
        )->assertOk();

        return $response->viewData('legerSubjectMap')
            ->map(fn ($subject) => $subject->name)
            ->values()
            ->all();
    }

    public function test_filter_kosong_memberi_arahan_ke_peta_kurikulum(): void
    {
        // Tidak ada mapel yang ditandai Pondok/Dinas untuk tingkat ini.
        GradeLevelSubject::where('grade_level_id', $this->grade->id)->update(['subject_source' => null]);

        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts'
            .'?tab=leger&leger=sts&sumber=dinas'
        )->assertOk();

        $response->assertSee('Belum ada mapel yang ditandai');
        $response->assertSee('Peta Kurikulum');
    }

    public function test_filter_tidak_kosong_tanpa_pemberitahuan(): void
    {
        GradeLevelSubject::where('subject_id', $this->subjects['BAR']->id)->update(['subject_source' => 'pondok']);
        GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->update(['subject_source' => 'dinas']);

        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts'
            .'?tab=leger&leger=sts&sumber=pondok'
        )->assertOk();

        $response->assertDontSee('Belum ada mapel yang ditandai');
    }

    public function test_kktp_dan_bobot_tetap_tersimpan_walau_ada_buku_sudah_dipublikasikan(): void
    {
        // Buku nilai lain di rombel yang sama sudah dipublikasikan. Autosave
        // leger mengirim SEMUA input KKTP/bobot, jadi satu buku terkunci tidak
        // boleh menggagalkan perubahan pengaturan tingkat.
        $this->booksA['MTK']->forceFill([
            'published_at' => now(),
            'published_by' => $this->user->id,
        ])->save();

        $response = $this->actingAs($this->user)->post(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts',
            $this->legerPayload([
                'leger_kkm' => [
                    $this->booksA['MTK']->id => 78,
                    $this->booksA['FQH']->id => 80,
                ],
                'leger_bobot' => [
                    $this->subjects['MTK']->id => '2',
                ],
            ]),
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertSame(78.0, (float) SubjectKktp::where('subject_id', $this->subjects['MTK']->id)->first()?->kkm_score);
        $this->assertSame(2.0, (float) GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->first()?->bobot);
    }

    public function test_nilai_dan_jumlah_leger_sas_memakai_angka_yang_sama(): void
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'SANTRI NILAI KOMA',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        // Nilai akhir 100 untuk semua mapel, bobot 1.
        foreach (['MTK', 'FQH', 'BAR'] as $code) {
            NilaiSumatif::create([
                'admin_book_id' => $this->booksA[$code]->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'sas' => 100,
                'nr_final' => 100,
            ]);
        }

        GradeLevelSubject::where('grade_level_id', $this->grade->id)->update(['bobot' => 1]);

        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger=sas'
        )->assertOk();

        $this->assertSame(100.0, $response->viewData('legerValueMap')[$student->id][$this->booksA['MTK']->id]);

        $content = $response->getContent();
        $this->assertMatchesRegularExpression(
            '/data-col="subject-'.$this->subjects['MTK']->id.'-bn"[^>]*>.*?100/s',
            $content,
            'Jumlah B×N harus 100 saat nilai 100 dan bobot 1.'
        );

        // Hook untuk recalculation langsung di browser.
        $this->assertStringContainsString('data-student="'.$student->id.'"', $content);
        $this->assertStringContainsString('data-subject="'.$this->subjects['MTK']->id.'"', $content);
        $this->assertStringContainsString('data-nilai="100"', $content);
        $this->assertStringContainsString('function recalcLeger', $content);
    }

    public function test_pembulatan_nilai_mengikuti_pengaturan_sekolah(): void
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'SANTRI PEMBULATAN',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        // Nilai 98,3 dengan bobot 1.
        foreach (['MTK', 'FQH', 'BAR'] as $code) {
            NilaiSumatif::create([
                'admin_book_id' => $this->booksA[$code]->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'sas' => 98.3,
                'nr_final' => 98.3,
            ]);
        }

        GradeLevelSubject::where('grade_level_id', $this->grade->id)->update(['bobot' => 1]);

        $setMode = function (string $mode): void {
            $this->school->forceFill(['nilai_rounding' => $mode])->save();
        };

        $render = function (): string {
            return $this->actingAs($this->user)->get(
                '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger=sas'
            )->assertOk()->getContent();
        };

        // Default / terdekat: 98,3 → 98. Jumlah B×N memakai angka yang sama.
        $setMode('nearest');
        $nearest = $render();
        $this->assertMatchesRegularExpression('/data-col="subject-'.$this->subjects['MTK']->id.'"[^>]*>.*?98\s*</s', $nearest);
        $this->assertMatchesRegularExpression('/data-col="subject-'.$this->subjects['MTK']->id.'-bn"[^>]*>.*?98(?:\.0)?\s*</s', $nearest);

        // Nilai koma: 98,3 tetap 98,3 di kolom Nilai dan Jumlah.
        $setMode('decimal');
        $decimal = $render();
        $this->assertMatchesRegularExpression('/data-col="subject-'.$this->subjects['MTK']->id.'"[^>]*>.*?98\.3\s*</s', $decimal);
        $this->assertMatchesRegularExpression('/data-col="subject-'.$this->subjects['MTK']->id.'-bn"[^>]*>.*?98\.3\s*</s', $decimal);

        // Ke atas: 98,3 → 99 di kedua kolom.
        $setMode('up');
        $up = $render();
        $this->assertMatchesRegularExpression('/data-col="subject-'.$this->subjects['MTK']->id.'"[^>]*>.*?99\s*</s', $up);
        $this->assertMatchesRegularExpression('/data-col="subject-'.$this->subjects['MTK']->id.'-bn"[^>]*>.*?99(?:\.0)?\s*</s', $up);
    }

    public function test_pengaturan_pembulatan_hanya_boleh_diubah_tu_waka_ksp(): void
    {
        $payload = [
            'nilai_rounding' => 'up',
        ];

        // Jadikan pengguna sebagai koordinator kurikulum dulu: boleh membuka
        // leger, tetapi TIDAK boleh mengubah KKTP/Bobot/pembulatan.
        DB::table('gtk_employments')
            ->where('user_id', $this->user->id)
            ->update(['jabatan' => 'KOORDINATOR KURIKULUM']);

        $this->actingAs($this->user)
            ->post('/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/leger/pengaturan', $payload)
            ->assertForbidden();

        $this->actingAs($this->user)
            ->post('/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts', $this->legerPayload([
                'leger_kkm' => [$this->booksA['MTK']->id => 80],
                'leger_bobot' => [$this->subjects['MTK']->id => '2'],
            ]))
            ->assertForbidden();

        $this->actingAs($this->user)
            ->get('/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger=sas')
            ->assertOk()
            ->assertDontSee('name="nilai_rounding"', false)
            ->assertDontSee('name="leger_kkm[', false)
            ->assertDontSee('name="leger_bobot[', false);

        // Ubah jabatan menjadi Kepala Tata Usaha → boleh mengubah semuanya.
        DB::table('gtk_employments')
            ->where('user_id', $this->user->id)
            ->update(['jabatan' => 'KEPALA TATA USAHA']);

        $this->actingAs($this->user)
            ->get('/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts?tab=leger&leger=sas')
            ->assertOk()
            ->assertSee('name="nilai_rounding"', false)
            ->assertSee('name="leger_kkm[', false)
            ->assertSee('name="leger_bobot[', false)
            ->assertSee('Pembulatan Nilai');

        $this->actingAs($this->user)
            ->post('/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/sts', $this->legerPayload([
                'leger_kkm' => [$this->booksA['MTK']->id => 80],
                'leger_bobot' => [$this->subjects['MTK']->id => '2'],
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)
            ->post('/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/leger/pengaturan', $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schools', [
            'id' => $this->school->id,
            'nilai_rounding' => 'up',
        ]);
    }

    public function test_jumlah_tab_mapel_memakai_nr_final_yang_tampil_dan_tanpa_nol_desimal(): void
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'SANTRI MAPEL',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        NilaiSumatif::create([
            'admin_book_id' => $this->booksA['MTK']->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'rs' => 82.50,
            'sts_murni' => 90,
            'sts' => 90.00,
            'sas_murni' => 100,
            'sas' => 100.00,
            'rsa' => 95.00,
            'nr_murni' => 90.00,
            'nr_final' => 98.3,
        ]);

        GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->update(['bobot' => 1]);

        $setMode = function (string $mode): void {
            $this->school->forceFill(['nilai_rounding' => $mode])->save();
        };

        $mapelUrl = '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id
            .'/sts?tab=mapel&leger=sas&admin_book_id='.$this->booksA['MTK']->id
            .'&academic_year_id='.$this->ay->id.'&semester=ganjil';

        // Terdekat: NR Final 98,3 tampil 98, Jumlah memakai 98 (bukan 98,3).
        $setMode('nearest');
        $nearest = $this->actingAs($this->user)->get($mapelUrl)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="nrf-'.$student->id.'"[^>]*value="98"/s', $nearest);
        $this->assertMatchesRegularExpression('/id="jml-'.$student->id.'"[^>]*>\s*98\s*</s', $nearest);
        // Mode koma: NR Final 92 dan Jumlah 92 (baris terselaraskan saat
        // halaman dibuka: RS 82,5→83, NR Murni 89, NR Final 92).
        $setMode('decimal');
        $decimal = $this->actingAs($this->user)->get($mapelUrl)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="nrf-'.$student->id.'"[^>]*value="92"/s', $decimal);
        $this->assertMatchesRegularExpression('/id="jml-'.$student->id.'"[^>]*>\s*92\s*</s', $decimal);

        // Kolom lain juga tanpa akhiran nol: RS 82,50 → 82,5; STS 90,00 → 90.
        $this->assertMatchesRegularExpression('/id="rs-'.$student->id.'"[^>]*>\s*82\.5\s*</s', $decimal);
        $this->assertMatchesRegularExpression('/name="nilai\['.$student->id.'\]\[sts\]"[^>]*value="90"/s', $decimal);
        $this->assertMatchesRegularExpression('/name="nilai\['.$student->id.'\]\[sas\]"[^>]*value="100"/s', $decimal);

        // Nilai bulat: Jumlah 100 (bukan 100,0).
        NilaiSumatif::where('admin_book_id', $this->booksA['MTK']->id)
            ->where('student_id', $student->id)
            ->update(['nr_final' => 100]);

        $bulat = $this->actingAs($this->user)->get($mapelUrl)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="jml-'.$student->id.'"[^>]*>\s*100\s*</s', $bulat);

        // Bobot pecahan: 100 × 1,5 = 150 (tetap tanpa ,0).
        GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->update(['bobot' => 1.5]);
        $pecahan = $this->actingAs($this->user)->get($mapelUrl)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="jml-'.$student->id.'"[^>]*>\s*150\s*</s', $pecahan);
    }

    public function test_download_leger_mengikuti_filter_dan_kolom_ui(): void
    {
        // Pondok: BAR; Pondok+Dinas: FQH; Dinas: MTK.
        GradeLevelSubject::where('subject_id', $this->subjects['BAR']->id)->update(['subject_source' => 'pondok']);
        GradeLevelSubject::where('subject_id', $this->subjects['FQH']->id)->update(['subject_source' => 'pondok_dinas']);
        GradeLevelSubject::where('subject_id', $this->subjects['MTK']->id)->update(['subject_source' => 'dinas']);

        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'AHMAD UJI',
            'name_ar' => 'أحمد',
            'gender' => 'L',
            'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->groupA->id,
            'academic_year_id' => $this->ay->id,
            'attendance_number' => 1,
            'is_active' => true,
        ]);

        foreach (['BAR' => 80, 'FQH' => 90, 'MTK' => 70] as $code => $score) {
            NilaiSumatif::create([
                'admin_book_id' => $this->booksA[$code]->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
                'rs' => $score,
                'sts' => $score,
                'sas' => $score,
                'nr_final' => $score,
            ]);
        }

        GradeLevelSubject::where('grade_level_id', $this->grade->id)->update(['bobot' => 1]);

        $download = function (string $jenis, string $sumber): array {
            $response = $this->actingAs($this->user)->get(
                '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/leger/download'
                .'?academic_year_id='.$this->ay->id.'&semester=ganjil&jenis='.$jenis.'&sumber='.$sumber
            )->assertOk();

            $path = $response->getFile()->getPathname();
            $sheet = IOFactory::load($path)->getActiveSheet();

            return collect($sheet->toArray(null, true, true, false))
                ->flatten()
                ->filter(fn ($v) => $v !== null && $v !== '')
                ->map(fn ($v) => (string) $v)
                ->values()
                ->all();
        };

        $sasPondok = $download('sas', 'pondok');
        $sasFlat = implode(' | ', $sasPondok);
        $this->assertStringContainsString('PEMBIASAAN PAGI', $sasFlat);
        $this->assertStringContainsString('TAHFIDZ', $sasFlat);
        $this->assertStringContainsString('Nama Arab', $sasFlat);
        $this->assertStringContainsString('أحمد', $sasFlat);
        $this->assertStringContainsString('Jumlah B×N', $sasFlat);
        $this->assertStringContainsString('KKTP', $sasFlat);
        $this->assertStringContainsString('Bobot', $sasFlat);
        $this->assertStringContainsString('AGAMA', $sasFlat);
        $this->assertStringContainsString('Bahasa Arab', $sasFlat);
        $this->assertStringContainsString('Fiqih', $sasFlat);
        $this->assertStringNotContainsString('Matematika', $sasFlat);

        $sasSemua = $download('sas', 'semua');
        $sasSemuaFlat = implode(' | ', $sasSemua);
        $this->assertStringContainsString('UMUM', $sasSemuaFlat);
        $this->assertStringContainsString('Matematika', $sasSemuaFlat);

        $stsDinas = $download('sts', 'dinas');
        $stsFlat = implode(' | ', $stsDinas);
        $this->assertStringContainsString('Nama Arab', $stsFlat);
        $this->assertStringContainsString('Fiqih', $stsFlat);
        $this->assertStringContainsString('Matematika', $stsFlat);
        $this->assertStringNotContainsString('Bahasa Arab', $stsFlat);
        $this->assertStringNotContainsString('PEMBIASAAN PAGI', $stsFlat);
        $this->assertStringNotContainsString('Jumlah B×N', $stsFlat);
        $this->assertStringNotContainsString('Bobot', $stsFlat);
    }

    public function test_download_leger_memakai_font_cambria_dan_info_rapi(): void
    {
        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/leger/download'
            .'?academic_year_id='.$this->ay->id.'&semester=ganjil&jenis=sas&sumber=semua'
        )->assertOk();

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Cambria', $spreadsheet->getDefaultStyle()->getFont()->getName());
        $this->assertEquals(11, $spreadsheet->getDefaultStyle()->getFont()->getSize());

        $row2 = $sheet->rangeToArray('A2:'.$sheet->getHighestColumn().'2', null, true, false)[0];
        $row3 = $sheet->rangeToArray('A3:'.$sheet->getHighestColumn().'3', null, true, false)[0];
        $row4 = $sheet->rangeToArray('A4:'.$sheet->getHighestColumn().'4', null, true, false)[0];
        $row5 = $sheet->rangeToArray('A5:'.$sheet->getHighestColumn().'5', null, true, false)[0];

        $this->assertContains('Sekolah:', $row2);
        $this->assertContains('Rombel:', $row2);
        $this->assertContains('Wali Kelas:', $row3);
        $this->assertContains('TA:', $row3);
        $this->assertContains('Semester:', $row4);
        $this->assertContains('Sumber:', $row4);
        $this->assertContains('Jumlah Santri:', $row5);
        $this->assertContains('Diunduh:', $row5);

        $this->assertNotSame(
            Border::BORDER_NONE,
            $sheet->getStyle('A2')->getBorders()->getTop()->getBorderStyle(),
            'Blok informasi harus memakai garis tabel.'
        );
        $this->assertSame('Cambria', $sheet->getStyle('A7')->getFont()->getName());
        $this->assertEquals(11, $sheet->getStyle('A7')->getFont()->getSize());
    }

    public function test_leger_sas_merge_dua_kolom_per_mapel(): void
    {
        $response = $this->actingAs($this->user)->get(
            '/'.$this->user->id.'/schools/nilai-kelas/'.$this->groupA->id.'/leger/download'
            .'?academic_year_id='.$this->ay->id.'&semester=ganjil&jenis=sas&sumber=semua'
        )->assertOk();

        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        // SAS: tiap mapel memakai DUA kolom — N dan Jumlah (Bobot × N).
        // Nama mapel, KKTP, dan Bobot harus satu sel gabungan selebar dua
        // kolom itu; bila tidak, kolom "Jumlah" tampak sebagai mapel tak
        // berjudul dan angka KKTP/Bobot jatuh di kolom yang salah.
        $merged = $sheet->getMergeCells();

        // Baris header SAS: 7 grup, 8 nama mapel, 9 N/Jumlah, 10 KKTP, 11 Bobot.
        $this->assertSame('N', $sheet->getCell('K9')->getValue(), 'Kolom pertama tiap mapel berisi N.');
        $this->assertSame('Jumlah', $sheet->getCell('L9')->getValue(), 'Kolom kedua tiap mapel berisi Jumlah.');
        $this->assertSame('Bahasa Arab', $sheet->getCell('K8')->getValue(), 'Nama mapel di sel kiri pasangan.');

        foreach (['K8:L8', 'K10:L10', 'K11:L11'] as $range) {
            $this->assertContains($range, $merged, "Header mapel {$range} harus di-merge selebar dua kolom.");
        }

        // Bobot menempel di sel kiri (top-left) sel gabungan, bukan di kolom Jumlah.
        $this->assertNotNull($sheet->getCell('K11')->getValue(), 'Bobot harus tampil di sel gabungan, bukan kolom N.');
        $this->assertNull($sheet->getCell('L11')->getValue(), 'Kolom Jumlah tidak boleh memuat bobot.');

        // Pasangan berikutnya juga tergabung: Fiqih di M/N, Matematika di O/P.
        $this->assertContains('M8:N8', $merged);
        $this->assertContains('O8:P8', $merged);
    }

    public function test_header_leger_sas_sejajar_tiap_baris(): void
    {
        $data = app(\App\Services\Arsip\LegerPdfService::class)->buildData(
            $this->school->id,
            $this->groupA,
            $this->ay,
            $this->ay->id,
            'ganjil',
            'sas',
        );

        // Render hanya blok <thead> leger: sidebar butuh konteks route yang
        // tidak tersedia di sini, dan yang diuji hanyalah kesejajaran kolom.
        $source = file_get_contents(resource_path('views/nilai-kelas/sts.blade.php'));
        $lines = explode("\n", $source);

        // Cari tabel leger (#tab-leger) dulu, baru <thead>-nya.
        $tableStart = null;
        foreach ($lines as $i => $line) {
            if (str_contains($line, 'id="tab-leger"')) {
                $tableStart = $i;
                break;
            }
        }

        $this->assertNotNull($tableStart, 'Tabel #tab-leger tidak ditemukan.');

        $start = null;
        $end = null;
        foreach ($lines as $i => $line) {
            if ($i < $tableStart) {
                continue;
            }
            if ($start === null && str_contains($line, '<thead')) {
                $start = $i;
            }
            if ($start !== null && $i > $start && str_contains($line, '</thead>')) {
                $end = $i;
                break;
            }
        }

        $this->assertNotNull($start, 'Blok thead leger tidak ditemukan.');

        $fragment = implode("\n", array_slice($lines, $start, $end - $start + 1));
        $path = resource_path('views/nilai-kelas/__thead_test.blade.php');
        file_put_contents($path, $fragment);

        try {
            $html = view('nilai-kelas.__thead_test', $data + ['legerMode' => 'sas'])->render();
        } finally {
            @unlink($path);
        }

        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($doc);
        $rows = $xpath->query('//tr');
        $grid = [];

        foreach ($rows as $rowIndex => $tr) {
            $col = 0;

            foreach ($tr->childNodes as $cell) {
                if (! $cell instanceof \DOMElement || ! in_array($cell->tagName, ['th', 'td'], true)) {
                    continue;
                }

                while (isset($grid[$rowIndex][$col])) {
                    $col++;
                }

                $colspan = max(1, (int) ($cell->getAttribute('colspan') ?: 1));
                $rowspan = max(1, (int) ($cell->getAttribute('rowspan') ?: 1));

                for ($r = $rowIndex; $r < $rowIndex + $rowspan; $r++) {
                    for ($k = 0; $k < $colspan; $k++) {
                        $grid[$r][$col + $k] = true;
                    }
                }

                $col += $colspan;
            }
        }

        $widths = [];
        foreach ($rows as $rowIndex => $tr) {
            $widths[] = count($grid[$rowIndex] ?? []);
        }

        $this->assertCount(1, array_unique($widths), 'Semua baris header leger SAS harus selebar sama: '.json_encode($widths));
    }
}

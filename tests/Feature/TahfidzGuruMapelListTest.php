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
use Tests\TestCase;

/**
 * Guru tahfidz memakai Buku Nilai HALAQAH, bukan buku mapel per rombel.
 *
 * Yang dijaga:
 *  1. Daftar "Buku Nilai Saya" menampilkan halaqah guru tersebut.
 *  2. Guru lain tidak melihat halaqah yang bukan miliknya.
 *  3. Daftar halaqah tidak dicampur blok buku mapel umum.
 *  4. Halaman Data Nilai (departemen) mengarahkan guru halaqah ke buku nilainya.
 */
class TahfidzGuruMapelListTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private WorkUnit $unit;

    private AcademicYear $year;

    private StudyGroup $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = WorkUnit::create(['name' => 'Unit Tahfidz', 'code' => 'UT-GM', 'type' => 'Unit Akademik', 'is_active' => true]);
        $this->school = School::create(['work_unit_id' => $this->unit->id, 'npsn' => '90909091', 'name' => 'Sekolah Halaqah']);
        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7, 'name' => 'Kelas 7',
            'fase' => 'D', 'is_active' => true,
        ]);

        $this->class = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade->id, 'name' => '7A', 'code' => '7A', 'is_active' => true,
        ]);

        Subject::create([
            'school_id' => $this->school->id, 'code' => 'THF', 'name' => "Tahfidzul Qur'an",
            'category' => 'nasional', 'is_active' => true,
            'penilaian_format' => TahfidzSubjectResolver::FORMAT_TAHFIDZ,
        ]);
    }

    public function test_daftar_buku_menampilkan_halaqah_guru(): void
    {
        $teacher = $this->makeTeacher('Guru Halaqah', 'guru.halaqah@test.local');
        $group = $this->makeGroup('Halaqah Umar', $teacher, 2);

        $response = $this->actingAs($teacher)
            ->get(route('user.schools.guru-mapel.index', ['userId' => $teacher->id]));

        $response->assertOk()
            ->assertSee('Buku Nilai Halaqah')
            ->assertSee('Halaqah Umar')
            ->assertSee('2 santri')
            ->assertSee(route('user.tahfidz.attendance.index', ['userId' => $teacher->id, 'group_id' => $group->id]), false);
    }

    public function test_guru_lain_tidak_melihat_halaqah_orang(): void
    {
        $owner = $this->makeTeacher('Pemilik Halaqah', 'owner@test.local');
        $other = $this->makeTeacher('Guru Lain', 'lain@test.local');

        $this->makeGroup('Halaqah Rahasia', $owner, 1);

        $this->actingAs($other)
            ->get(route('user.schools.guru-mapel.index', ['userId' => $other->id]))
            ->assertOk()
            ->assertDontSee('Halaqah Rahasia');
    }

    public function test_guru_tahfidz_tidak_melihat_blok_buku_mapel_umum(): void
    {
        $teacher = $this->makeTeacher('Guru Tahfidz', 'guru.thf@test.local');
        $this->makeGroup('Halaqah Aisyah', $teacher, 1);

        $this->actingAs($teacher)
            ->get(route('user.schools.guru-mapel.index', ['userId' => $teacher->id]))
            ->assertOk()
            ->assertSee('Halaqah Aisyah')
            ->assertDontSee('Total Buku Admin');
    }

    public function test_data_nilai_mengarahkan_guru_halaqah_ke_buku_nilainya(): void
    {
        $teacher = $this->makeTeacher('Guru Halaqah', 'guru.halaqah2@test.local');
        $this->makeGroup('Halaqah Redirect', $teacher, 1);

        $this->actingAs($teacher)
            ->get(route('user.schools.nilai.index', ['userId' => $teacher->id]))
            ->assertRedirect(route('user.schools.guru-mapel.index', ['userId' => $teacher->id]));
    }

    private function makeBook(User $teacher, ?StudyGroup $class = null): TeacherAdminBook
    {
        return TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $teacher->id,
            'subject_id' => Subject::where('code', 'THF')->firstOrFail()->id,
            'study_group_id' => ($class ?? $this->class)->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);
    }

    public function test_satu_buku_langsung_ke_presensi_hanya_anggota_aktif_halaqah_guru(): void
    {
        $teacher = $this->makeTeacher('Pengampu', 'pengampu@test.local');
        $group = $this->makeGroup('Umar', $teacher, 3);
        $other = $this->makeGroup('Asing', $this->makeTeacher('Lain', 'other@test.local'), 4);
        $book = $this->makeBook($teacher);
        $ids = Student::where('name', 'like', 'Umar%')->orderBy('name')->pluck('id');
        $stranger = $other->members()->first()->student_id;
        $group->members()->where('student_id', $ids[1])->update(['status' => 'pindah_halaqah']);
        $classB = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->class->grade_level_id, 'name' => '7B', 'code' => '7B', 'is_active' => true,
        ]);
        StudentClassHistory::where('student_id', $ids[2])->update(['study_group_id' => $classB->id]);

        $params = ['userId' => $teacher->id, 'adminBookId' => $book->id];
        $w1 = route('user.schools.guru-mapel.w1', $params);
        $w3 = route('user.schools.guru-mapel.w3', $params);
        $list = $this->actingAs($teacher)->get(route('user.schools.guru-mapel.index', ['userId' => $teacher->id]));
        $list->assertOk()->assertSee('href="'.$w1.'"', false)
            ->assertSee($w1.'?group_id='.$group->id, false)
            ->assertDontSee('Buku per kelas')->assertDontSee('Asing')
            ->assertDontSee('<span>Absensi Halaqah</span>', false);
        $this->assertSame(1, substr_count($list->getContent(), '<span>Buku Nilai</span>'));

        foreach ([$w1, $w3] as $url) {
            $this->get($url)->assertOk()->assertSee('Umar-0')->assertSee('Umar-2')
                ->assertDontSee('Umar-1')->assertDontSee('Asing-');
            $this->get($url.'?group_id='.$other->id)->assertForbidden();
        }

        $data = ['attendance_date' => '2026-12-02', 'status' => [$ids[2] => 'hadir', $stranger => 'hadir']];
        $this->post($w1, $data)->assertForbidden();
        $this->post($w1, $data + ['tahfidz_group_id' => $other->id])->assertForbidden();
        $this->post($w1, $data + ['tahfidz_group_id' => $group->id])->assertRedirect();
        $this->assertDatabaseHas('tahfidz_group_attendances', ['student_id' => $ids[2], 'tahfidz_group_id' => $group->id]);
        $this->assertDatabaseMissing('tahfidz_group_attendances', ['student_id' => $stranger]);

        $scores = ['scores' => [$ids[2] => ['ziyadah' => 90], $stranger => ['ziyadah' => 70]]];
        $this->post($w3, $scores)->assertForbidden();
        $this->post($w3, $scores + ['tahfidz_group_id' => $group->id])->assertRedirect();
        $this->assertDatabaseHas('tahfidz_gradebook_scores', ['student_id' => $ids[2], 'study_group_id' => $classB->id]);
        $this->assertDatabaseMissing('tahfidz_gradebook_scores', ['student_id' => $stranger]);
        $autosave = route('user.schools.guru-mapel.autosave', $params);
        $this->postJson($autosave, $scores + ['type' => 'tahfidz', 'tahfidz_group_id' => $other->id])->assertForbidden();
        $this->postJson($autosave, $scores + ['type' => 'tahfidz', 'tahfidz_group_id' => $group->id])
            ->assertOk()->assertJsonPath('saved_count', 1)->assertJsonMissing(['student_id' => $stranger]);
    }

    public function test_rekap_halaqah_lintas_rombel_tanpa_anggota_dari_rombel_buku(): void
    {
        $teacher = $this->makeTeacher('Guru lintas rombel', 'lintas@test.local');
        $book = $this->makeBook($teacher); // Buku administratif 7A.
        $group = $this->makeGroup('Halaqah Bilal', $teacher, 3);
        $group->update(['study_group_id' => null, 'grade_level_id' => $this->class->grade_level_id]);
        $this->makeGroup('Halaqah guru lain', $this->makeTeacher('Lain', 'guru_lain@test.local'), 1);
        $ids = Student::where('name', 'like', 'Halaqah Bilal%')->orderBy('name')->pluck('id');
        $classes = [];
        foreach (['7B', '7C'] as $i => $name) {
            $classes[$i] = StudyGroup::create([
                'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
                'grade_level_id' => $this->class->grade_level_id, 'name' => $name, 'code' => $name, 'is_active' => true,
            ]);
            StudentClassHistory::where('student_id', $ids[$i])->update(['study_group_id' => $classes[$i]->id]);
        }
        StudentClassHistory::where('student_id', $ids[2])->update(['is_active' => false]);

        $params = ['userId' => $teacher->id, 'adminBookId' => $book->id, 'group_id' => $group->id];
        $w1 = route('user.schools.guru-mapel.w1', $params);
        $w3 = route('user.schools.guru-mapel.w3', $params);
        $this->actingAs($teacher);
        foreach ($classes as $class) {
            $this->get(route('user.schools.guru-mapel.index', [
                'userId' => $teacher->id, 'study_group_id' => $class->id,
            ]))->assertOk()->assertSee('Rombel 7B, 7C')->assertSee('3 santri')
                ->assertSee($w1, false)->assertDontSee('Kelas 7A');
        }
        $this->get($w1)->assertOk()->assertSee('Rombel 7B, 7C')->assertDontSee('Kelas - 7A')
            ->assertSee('Halaqah Bilal-0')->assertSee('Halaqah Bilal-1');
        $this->get($w3.'&tab=rekap')->assertOk()->assertSee('Rombel 7B, 7C')
            ->assertSee('Rombel 7B</small>', false)->assertSee('Rombel 7C</small>', false)
            ->assertSee('Rombel belum tercatat')->assertDontSee('Kelas - 7A')
            ->assertDontSee('Halaqah guru lain')->assertSee('name="tahfidz_group_id" value="'.$group->id.'"', false);
        $this->get($w3.'&tab=ziyadah')->assertOk()->assertSee('<td>7B</td>', false)
            ->assertSee('<td>7C</td>', false)->assertDontSee('<td>7A</td>', false);

        $this->post($w3, [
            'tahfidz_group_id' => $group->id,
            'scores' => [$ids[0] => ['ziyadah' => 81], $ids[1] => ['ziyadah' => 92]],
        ])->assertRedirect();
        foreach ($classes as $i => $class) {
            $this->assertDatabaseHas('tahfidz_gradebook_scores', [
                'student_id' => $ids[$i], 'study_group_id' => $class->id, 'ziyadah' => [81, 92][$i],
            ]);
        }
    }

    public function test_presensi_lintas_rombel_memisahkan_sesi_dan_membaca_riwayat_yang_sama(): void
    {
        $teacher = $this->makeTeacher('Guru presensi', 'presensi@test.local');
        $group = $this->makeGroup('Salman', $teacher, 2);
        $book = $this->makeBook($teacher);
        $classB = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->class->grade_level_id, 'name' => '7B', 'code' => '7B', 'is_active' => true,
        ]);
        [$first, $second] = Student::orderBy('name')->pluck('id');
        StudentClassHistory::where('student_id', $second)->update(['study_group_id' => $classB->id]);

        $w1 = route('user.schools.guru-mapel.w1', ['userId' => $teacher->id, 'adminBookId' => $book->id]);
        $date = '2026-09-15';
        $payload = [
            'tahfidz_group_id' => $group->id, 'attendance_date' => $date,
            'session_type' => 'murajaah', 'statuses' => [$first => 'hadir', $second => 'sakit'],
            'notes' => [$second => 'Catatan murajaah'],
        ];
        $query = '?group_id='.$group->id.'&date='.$date.'&session_type=murajaah';
        $this->actingAs($teacher)->get($w1.$query)->assertOk()
            ->assertSee('action="'.$w1.'" id="attendanceForm"', false)
            ->assertSee('Rombel 7A, 7B')->assertSee('Riwayat')->assertSee('Rekap Bulanan')
            ->assertSeeInOrder(['Setoran', 'Murajaah', 'Tasmi’', 'Evaluasi', 'Tikror']);
        $this->postJson($w1, $payload)->assertOk()->assertJson(['saved' => true, 'saved_count' => 2]);
        $this->postJson($w1, ['statuses' => [$first => 'izin']] + $payload)->assertOk()->assertJsonPath('saved_count', 1);
        $this->postJson($w1, ['session_type' => 'setoran', 'statuses' => [$first => 'belum_siap']] + $payload)
            ->assertOk()->assertJsonPath('saved_count', 1);
        $this->postJson($w1, ['session_type' => 'tidak-ada'] + $payload)->assertUnprocessable();
        $this->assertDatabaseCount('tahfidz_group_attendances', 3);

        $this->get($w1.$query.'&tab=riwayat')->assertOk()->assertSee('1 pertemuan tercatat')
            ->assertSee($w1.$query.'&month=2026-09&tab=input');
        $this->get($w1.$query.'&tab=rekap')->assertOk()
            ->assertSee('Rekap Bulanan per Santri')->assertSee('Salman-0 · Rombel 7A')
            ->assertSee('Salman-1 · Rombel 7B')->assertSee('title="Izin"', false)
            ->assertSee('title="Sakit"', false)->assertDontSee('title="Belum_siap"', false);
        $this->get($w1.$query.'&tab=rekap&month=2026-10')->assertOk()->assertSee('Belum ada pertemuan');
        $this->get($w1.$query)->assertOk()->assertSee('Catatan murajaah');
        $this->get($w1.'?date='.$date)->assertOk()->assertDontSee('Catatan murajaah');
        $this->get(route('user.tahfidz.attendance.index', ['userId' => $teacher->id]).$query)
            ->assertOk()->assertSee('Catatan murajaah')->assertSee('Rombel 7A, 7B');
    }

    public function test_setoran_riwayat_dan_monitoring_mengikuti_halaqah_yang_dipilih(): void
    {
        $teacher = $this->makeTeacher('Guru Setoran', 'setoran@test.local');
        $group = $this->makeGroup('Saad', $teacher, 2);
        $this->makeGroup('Zaid', $teacher, 1);
        $other = $this->makeGroup('Asing', $this->makeTeacher('Lain', 'lain@test.local'), 1);
        $params = ['userId' => $teacher->id, 'group_id' => $group->id];
        $input = route('user.tahfidz.setoran-bulk.index', $params);
        $history = route('user.tahfidz.setoran.index', $params);
        $sheet = route('user.tahfidz.monitoring.sheet', $params);

        $this->actingAs($teacher)->get($input)->assertOk()->assertSee($history, false)
            ->assertSee($sheet, false)->assertSee('Saad Santri 0')->assertDontSee('Zaid Santri');
        $this->get($history)->assertOk()->assertSee($input, false)->assertSee($sheet, false);
        $this->get($sheet)->assertOk()->assertSee($history, false)->assertSee($input, false)
            ->assertSee('Saad Santri 0')->assertDontSee('Zaid Santri')->assertDontSee('Asing Santri');
        $this->get(route('user.tahfidz.monitoring.sheet', [
            'userId' => $teacher->id, 'group_id' => $other->id,
        ]))->assertForbidden();
    }

    public function test_progres_dan_target_mempertahankan_halaqah_dan_santri(): void
    {
        $teacher = $this->makeTeacher('Guru Progres', 'progres@test.local');
        $group = $this->makeGroup('Hasan', $teacher, 1);
        $params = ['userId' => $teacher->id, 'group_id' => $group->id, 'student_id' => Student::firstOrFail()->id];
        $progress = route('user.tahfidz.progress.index', $params);
        $targets = route('user.tahfidz.targets.index', $params);

        $this->actingAs($teacher)->get($progress)->assertOk()->assertSee($targets)->assertSee('Hasan Santri 0');
        $this->get($targets)->assertOk()->assertSee($progress);
    }

    public function test_buku_terkunci_hanya_menampilkan_presensi_dan_nilai(): void
    {
        $teacher = $this->makeTeacher('Guru Arsip', 'arsip@test.local');
        $group = $this->makeGroup('Arsip', $teacher, 1);
        $book = $this->makeBook($teacher);
        $book->update(['locked_at' => now()]);
        $params = ['userId' => $teacher->id, 'adminBookId' => $book->id, 'group_id' => $group->id];
        $w1 = route('user.schools.guru-mapel.w1', $params);
        $w3 = route('user.schools.guru-mapel.w3', $params);
        $this->actingAs($teacher)->get($w1)->assertOk()->assertSee('Arsip Santri 0')
            ->assertSee('Anda hanya dapat melihat')->assertDontSee('id="attendanceAutosave"', false);
        $this->get($w3)->assertOk()->assertSee('ARSIP SANTRI 0')->assertSee('Hanya lihat')
            ->assertDontSee('Simpan Nilai');
        $this->postJson($w1, ['tahfidz_group_id' => $group->id])->assertForbidden();
        $this->assertDatabaseCount('tahfidz_group_attendances', 0);
    }

    public function test_simpan_otomatis_total_hafalan_mengikuti_semester_buku(): void
    {
        $teacher = $this->makeTeacher('Guru Semester', 'semester@test.local');
        $group = $this->makeGroup('Anas', $teacher, 1);
        $book = $this->makeBook($teacher);
        $studentId = Student::firstOrFail()->id;
        $other = TahfidzGradebook::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'tahfidz_group_id' => $group->id, 'subject_id' => $book->subject_id, 'semester' => 'genap',
        ]);
        $url = route('user.schools.guru-mapel.autosave', ['userId' => $teacher->id, 'adminBookId' => $book->id]);
        $this->actingAs($teacher)->postJson($url, [
            'type' => 'tahfidz', 'tahfidz_group_id' => $group->id, 'scores' => [$studentId => ['total_hafalan' => 12.5]],
        ])->assertOk()->assertJsonPath('saved_count', 1);
        $this->assertDatabaseMissing('tahfidz_gradebook_scores', ['tahfidz_gradebook_id' => $other->id]);
        $this->assertDatabaseHas('tahfidz_gradebook_scores', [
            'tahfidz_gradebook_id' => TahfidzGradebook::where('semester', 'ganjil')->firstOrFail()->id,
            'student_id' => $studentId, 'total_hafalan' => 12.5,
        ]);
    }

    public function test_beberapa_buku_aktif_dipilih_dari_daftar_dan_filter_kelas_tetap_berfungsi(): void
    {
        $teacher = $this->makeTeacher('Pengampu', 'pilih@test.local');
        $this->makeGroup('Halaqah Umar', $teacher, 2);
        $this->makeBook($teacher);
        $classB = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->class->grade_level_id, 'name' => '7B', 'code' => '7B', 'is_active' => true,
        ]);
        $bookB = $this->makeBook($teacher, $classB);
        $list = route('user.schools.guru-mapel.index', ['userId' => $teacher->id]);
        $w1 = route('user.schools.guru-mapel.w1', ['userId' => $teacher->id, 'adminBookId' => $bookB->id]);
        $res = $this->actingAs($teacher)->get($list)->assertOk()->assertSee('Halaqah Umar')
            ->assertSee('Kelas 7B')->assertSee($w1, false);
        $this->assertMatchesRegularExpression('~href="'.preg_quote($list, '~').'">\s*<i[^>]*></i><span>Buku Nilai</span>~', $res->getContent());
        $this->get($list.'?study_group_id='.$classB->id)->assertOk()->assertSee('Kelas 7B')->assertDontSee('Halaqah Umar');
    }

    public function test_pindah_halaqah_tetap_membatasi_daftar_dan_tidak_kembali_ke_seluruh_kelas(): void
    {
        $teacher = $this->makeTeacher('Pengampu', 'switch@test.local');
        $this->makeGroup('Ali', $teacher, 2);
        $second = $this->makeGroup('Zaid', $teacher, 1);
        $book = $this->makeBook($teacher);
        $params = ['userId' => $teacher->id, 'adminBookId' => $book->id, 'group_id' => $second->id];
        $w1 = route('user.schools.guru-mapel.w1', $params);
        $w3 = route('user.schools.guru-mapel.w3', $params);
        $this->actingAs($teacher)->get($w1)->assertOk()->assertSee('Zaid Santri 0')
            ->assertDontSee('Ali Santri')->assertSee($w3, false);
        $this->get($w3)->assertOk()->assertSee('Zaid-0')->assertDontSee('Ali-')->assertSee($w1, false);

        $outsider = $this->makeTeacher('Guru lain', 'outsider@test.local');
        $book->update(['teacher_id' => $outsider->id]);
        $this->actingAs($outsider)->get(route('user.schools.guru-mapel.w1', [
            'userId' => $outsider->id, 'adminBookId' => $book->id,
        ]))->assertOk()->assertDontSee('Ali Santri')->assertDontSee('Zaid Santri')->assertDontSee('id="attendanceForm"', false);
    }

    private function makeTeacher(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email,
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        // Middleware validasi akun mengalihkan pengguna tanpa kepegawaian atau
        // tanpa peran yang dikenali, jadi guru uji dilengkapi keduanya.
        $roleId = \Illuminate\Support\Facades\DB::table('roles')
            ->where('name', 'Satuan Pendidikan')
            ->value('id');

        // Database tes dimulai kosong — peran dasar dibuat bila belum ada.
        if (! $roleId) {
            $roleId = (string) \Illuminate\Support\Str::uuid();
            \Illuminate\Support\Facades\DB::table('roles')->insert([
                'id' => $roleId,
                'name' => 'Satuan Pendidikan',
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        \Illuminate\Support\Facades\DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_id' => $user->id,
            'model_type' => User::class,
        ]);

        \Illuminate\Support\Facades\DB::table('gtk_employments')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Pendidik',
            'jabatan' => 'Guru',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function makeGroup(string $name, User $teacher, int $memberCount): TahfidzGroup
    {
        $group = TahfidzGroup::create([
            'work_unit_id' => $this->unit->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'study_group_id' => $this->class->id,
            'name' => $name, 'gender' => 'putra',
            'teacher_id' => $teacher->id, 'is_active' => true,
        ]);

        for ($i = 0; $i < $memberCount; $i++) {
            $student = Student::create([
                'school_id' => $this->school->id, 'name' => $name.' Santri '.$i,
                'nis' => $name.'-'.$i, 'nisn' => $name.'-'.$i,
                'gender' => 'L', 'status' => 'active',
            ]);

            StudentClassHistory::create([
                'student_id' => $student->id, 'study_group_id' => $this->class->id,
                'academic_year_id' => $this->year->id, 'is_active' => true,
            ]);

            TahfidzGroupMember::create([
                'tahfidz_group_id' => $group->id, 'student_id' => $student->id,
                'academic_year_id' => $this->year->id,
                'status' => 'aktif', 'join_date' => '2026-07-15',
            ]);
        }

        return $group;
    }
}

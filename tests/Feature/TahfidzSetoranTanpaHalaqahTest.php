<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzGroupTeacher;
use App\Models\TahfidzJuzProgress;
use App\Models\TahfidzPackage;
use App\Models\TahfidzSetoran;
use App\Models\TahfidzStudentTarget;
use App\Models\TahfidzSurahMaster;
use App\Models\User;
use App\Models\WorkUnit;
use Database\Seeders\TahfidzFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guru pengganti harus dapat mencatat setoran santri yang bukan anggota
 * halaqahnya — termasuk santri yang belum masuk halaqah mana pun.
 */
class TahfidzSetoranTanpaHalaqahTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private TahfidzGroup $group;

    private User $guruHalaqah;

    private User $guruPengganti;

    private Student $anggota;

    private Student $santriTanpaHalaqah;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create([
            'name' => 'Sekolah Uji Tahfidz',
            'code' => 'SCH-THF-NUL',
            'type' => 'Unit Akademik',
            'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $unit->id,
            'npsn' => '90909090',
            'name' => 'Sekolah Uji Tahfidz',
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7, 'name' => 'Kelas 7',
            'fase' => 'D', 'is_active' => true,
        ]);

        $studyGroup = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade->id,
            'name' => '7A', 'code' => '7A', 'is_active' => true,
        ]);

        $this->seed(TahfidzFoundationSeeder::class);

        $this->guruHalaqah = $this->user('Guru Halaqah', 'halaqah@test.local');
        $this->guruPengganti = $this->user('Guru Pengganti', 'pengganti@test.local');

        foreach ([$this->guruHalaqah, $this->guruPengganti] as $guru) {
            $this->kepegawaian($guru, 'Guru Tahfidz');
            $guru->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));
        }

        $this->group = TahfidzGroup::create([
            'work_unit_id' => $unit->id,
            'school_id' => $this->school->id,
            'study_group_id' => $studyGroup->id,
            'academic_year_id' => $this->year->id,
            'tahfidz_package_id' => TahfidzPackage::firstOrFail()->id,
            'name' => 'Halaqah 7A',
            'code' => '7A-NUL',
            'gender' => 'putra',
            'teacher_id' => $this->guruHalaqah->id,
            'is_active' => true,
        ]);

        $this->anggota = $this->santri('Ahmad Fauzi', 'NUL-01');
        $this->santriTanpaHalaqah = $this->santri('Bilal Rabbani', 'NUL-02');

        TahfidzGroupMember::create([
            'tahfidz_group_id' => $this->group->id,
            'student_id' => $this->anggota->id,
            'academic_year_id' => $this->year->id,
            'join_date' => '2026-07-01',
            'status' => 'aktif',
        ]);
    }

    public function test_guru_pengganti_dapat_membuka_form_santri_tanpa_halaqah(): void
    {
        $response = $this->actingAs($this->guruPengganti)
            ->get(route('user.tahfidz.input.index', [
                'userId' => $this->guruPengganti->id,
                'student_id' => $this->santriTanpaHalaqah->id,
            ]));

        $response->assertOk();
        $response->assertSee($this->santriTanpaHalaqah->name);
    }

    public function test_setoran_santri_tanpa_halaqah_tersimpan_dan_menambah_progres(): void
    {
        $response = $this->actingAs($this->guruPengganti)
            ->post(route('user.tahfidz.setoran.store', ['userId' => $this->guruPengganti->id]), [
                'tahfidz_group_id' => '',
                'student_id' => $this->santriTanpaHalaqah->id,
                'setoran_date' => '2026-12-03',
                'setoran_type' => 'ziyadah',
                'juz' => 1,
                'surah_start_name' => 'Al-Fatihah',
                'ayat_start' => 1,
                'surah_end_name' => 'Al-Fatihah',
                'ayat_end' => 7,
                'hasil_hafalan' => 90,
                'status' => 'lulus',
                'return_to' => 'input',
            ]);

        $response->assertRedirect(route('user.tahfidz.input.index', [
            'userId' => $this->guruPengganti->id,
            'student_id' => $this->santriTanpaHalaqah->id,
        ]));

        $setoran = TahfidzSetoran::where('student_id', $this->santriTanpaHalaqah->id)->firstOrFail();

        $this->assertNull($setoran->tahfidz_group_id, 'Setoran santri tanpa halaqah disimpan tanpa halaqah.');
        $this->assertSame($this->guruPengganti->id, $setoran->teacher_id);
        $this->assertSame($this->year->id, $setoran->academic_year_id);

        $this->assertTrue(
            TahfidzJuzProgress::where('student_id', $this->santriTanpaHalaqah->id)
                ->where('academic_year_id', $this->year->id)
                ->where('juz_number', 1)
                ->exists(),
            'Progres juz tetap dihitung walau setoran tidak menempel ke halaqah.'
        );
    }

    public function test_setoran_santri_anggota_tetap_menempel_ke_halaqah_nya(): void
    {
        $this->actingAs($this->guruPengganti)
            ->post(route('user.tahfidz.setoran.store', ['userId' => $this->guruPengganti->id]), [
                'tahfidz_group_id' => $this->group->id,
                'student_id' => $this->anggota->id,
                'setoran_date' => '2026-12-03',
                'setoran_type' => 'ziyadah',
                'juz' => 1,
                'status' => 'lulus',
                'return_to' => 'input',
            ])
            ->assertRedirect();

        $setoran = TahfidzSetoran::where('student_id', $this->anggota->id)->firstOrFail();

        $this->assertSame($this->group->id, $setoran->tahfidz_group_id);
    }

    public function test_setoran_tanpa_halaqah_tetap_terjaga_bila_halaqah_dihapus(): void
    {
        $setoran = TahfidzSetoran::create([
            'student_id' => $this->anggota->id,
            'teacher_id' => $this->guruHalaqah->id,
            'tahfidz_group_id' => $this->group->id,
            'academic_year_id' => $this->year->id,
            'setoran_date' => '2026-12-01',
            'setoran_type' => 'ziyadah',
            'status' => 'lulus',
            'verification_status' => 'verified',
        ]);

        $this->group->delete();

        $this->assertSame(
            1,
            TahfidzSetoran::whereKey($setoran->id)->count(),
            'Menghapus halaqah tidak boleh ikut menghapus setoran yang tercatat.'
        );
    }

    public function test_guru_bukan_tahfidz_tetap_ditolak(): void
    {
        $luar = $this->user('Guru Umum', 'umum@test.local');
        $this->kepegawaian($luar, 'Guru Mata Pelajaran');
        $luar->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        $this->actingAs($luar)
            ->post(route('user.tahfidz.setoran.store', ['userId' => $luar->id]), [
                'tahfidz_group_id' => '',
                'student_id' => $this->santriTanpaHalaqah->id,
                'setoran_date' => '2026-12-03',
                'setoran_type' => 'ziyadah',
                'status' => 'lulus',
            ])
            ->assertForbidden();

        $this->assertSame(0, TahfidzSetoran::count());
    }

    public function test_target_santri_tanpa_halaqah_tidak_memutus_halaman_input(): void
    {
        TahfidzStudentTarget::create([
            'student_id' => $this->santriTanpaHalaqah->id,
            'tahfidz_group_id' => $this->group->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'target_bulan' => 1,
            'juz_start' => 1,
            'juz_end' => 2,
            'assigned_by' => $this->guruHalaqah->id,
        ]);

        $this->actingAs($this->guruPengganti)
            ->get(route('user.tahfidz.input.index', [
                'userId' => $this->guruPengganti->id,
                'student_id' => $this->santriTanpaHalaqah->id,
            ]))
            ->assertOk();
    }

    public function test_halaman_setoran_tidak_memuat_modal_input_duplikat(): void
    {
        $response = $this->actingAs($this->guruHalaqah)
            ->get(route('user.tahfidz.setoran.index', ['userId' => $this->guruHalaqah->id]));

        $response->assertOk();

        // Satu form input saja: tombol membuka halaman Input Setoran, bukan
        // modal yang menyalin isi form tersebut.
        $response->assertSee(route('user.tahfidz.input.index', ['userId' => $this->guruHalaqah->id]), false);
        $response->assertDontSee('id="setoranModal"', false);
        $response->assertDontSee('openSetoranModal', false);
    }

    private function santri(string $name, string $nis): Student
    {
        return Student::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'nis' => $nis,
            'status' => 'active',
            'gender' => 'L',
            'join_date' => '2026-07-01',
            'entry_year' => '2026',
        ]);
    }

    private function kepegawaian(User $user, string $jabatan): void
    {
        GtkEmployment::create([
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'status_kepegawaian' => 'Tetap',
            'jabatan' => $jabatan,
        ]);
    }

    private function user(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
    }
}

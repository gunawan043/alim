<?php

namespace Tests\Feature;

use App\Http\Controllers\NilaiKelasController;
use App\Models\AcademicYear;
use App\Models\NilaiSumatif;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Support\NilaiTurunanLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Kunci RSA & NR Murni per satuan pendidikan.
 *
 * Saat terkunci, kedua kolom hanya dihitung otomatis. Kiriman manual dari
 * buku nilai guru (W3) maupun tab Mapel di Leger harus diabaikan, sehingga
 * angka tersimpan tetap sama dengan hasil hitungan.
 */
class NilaiTurunanTerkunciTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private StudyGroup $class;

    private Student $student;

    private TeacherAdminBook $book;

    private User $wali;

    protected function setUp(): void
    {
        parent::setUp();

        $unitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $unitId, 'name' => 'Unit Kunci', 'code' => 'UKN',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $unitId, 'npsn' => '80808095', 'name' => 'Sekolah Kunci',
        ]);

        $year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $gradeId = (string) Str::uuid();
        DB::table('grade_levels')->insert([
            'id' => $gradeId, 'school_id' => $this->school->id, 'level' => 7,
            'name' => 'Kelas 7', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->wali = $this->makeUser('Wali Kunci', 'wali.kunci@test.local');

        $this->class = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $gradeId, 'name' => '7A', 'code' => '7A',
            'homeroom_teacher_id' => $this->wali->id, 'is_active' => true,
        ]);

        $this->student = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Kunci',
            'nis' => 'KU-1', 'nisn' => 'KU-1', 'gender' => 'L', 'status' => 'active',
        ]);
        DB::table('student_class_histories')->insert([
            'id' => (string) Str::uuid(), 'student_id' => $this->student->id,
            'study_group_id' => $this->class->id, 'academic_year_id' => $year->id,
            'is_active' => 1, 'attendance_number' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $subject = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MTK',
            'name' => 'Matematika', 'credit_hours' => 4, 'is_active' => true,
        ]);

        $this->book = TeacherAdminBook::create([
            'teacher_id' => $this->wali->id, 'subject_id' => $subject->id,
            'study_group_id' => $this->class->id, 'school_id' => $this->school->id,
            'academic_year_id' => $year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);
    }

    public function test_setelan_kunci_tersimpan_per_sekolah(): void
    {
        $this->assertFalse(NilaiTurunanLock::forSchool($this->school->id));

        NilaiTurunanLock::setForSchool($this->school->id, true);
        $this->assertTrue(NilaiTurunanLock::forSchool($this->school->id));

        NilaiTurunanLock::setForSchool($this->school->id, false);
        $this->assertFalse(NilaiTurunanLock::forSchool($this->school->id));

        // Tanpa sekolah, kunci tidak pernah aktif (mencegah kunci tak sengaja).
        $this->assertFalse(NilaiTurunanLock::forSchool(null));
    }

    public function test_tab_mapel_mengabaikan_rsa_dan_nr_murni_manual_saat_terkunci(): void
    {
        NilaiTurunanLock::setForSchool($this->school->id, true);
        $this->actingAs($this->wali);

        // Dasar: STS 80 & SAS 90 → RSA otomatis 85, NR Murni = (RS+RSA)/2.
        $this->post($this->mapelUrl(), [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $this->student->id => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                ],
            ],
        ])->assertRedirect();

        $row = $this->row();
        $rsaOtomatis = (float) $row->rsa;
        $nrMurniOtomatis = (float) $row->nr_murni;

        // Kiriman manual harus diabaikan sepenuhnya.
        $this->post($this->mapelUrl(), [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $this->student->id => [
                    'rsa' => 10,
                    'nr_murni' => 10,
                ],
            ],
        ])->assertRedirect();

        $row = $this->row();
        $this->assertFalse((bool) $row->rsa_manual, 'RSA manual tidak boleh tersimpan saat terkunci.');
        $this->assertFalse((bool) $row->nr_murni_manual, 'NR Murni manual tidak boleh tersimpan saat terkunci.');
        $this->assertSame($rsaOtomatis, (float) $row->rsa);
        $this->assertSame($nrMurniOtomatis, (float) $row->nr_murni);
    }

    public function test_buku_nilai_guru_mengabaikan_rsa_dan_nr_murni_saat_terkunci(): void
    {
        NilaiTurunanLock::setForSchool($this->school->id, true);
        $this->actingAs($this->wali);

        $this->post($this->wizardUrl(), [
            'sumatif' => [
                $this->student->id => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                ],
            ],
        ])->assertRedirect();

        $row = $this->row();
        $rsaOtomatis = (float) $row->rsa;

        $this->post($this->wizardUrl(), [
            'sumatif' => [
                $this->student->id => ['rsa' => 10, 'nr_murni' => 10],
            ],
        ])->assertRedirect();

        $row = $this->row();
        $this->assertFalse((bool) $row->rsa_manual);
        $this->assertFalse((bool) $row->nr_murni_manual);
        $this->assertSame($rsaOtomatis, (float) $row->rsa);
    }

    public function test_saat_terbuka_rsa_tetap_otomatis_dan_nr_murni_tetap_otomatis(): void
    {
        NilaiTurunanLock::setForSchool($this->school->id, false);
        $this->actingAs($this->wali);

        $this->post($this->mapelUrl(), [
            'tab' => 'mapel',
            'admin_book_id' => $this->book->id,
            'nilai' => [
                $this->student->id => [
                    'sh' => ['s1' => 80],
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 90,
                    'sas' => 90,
                    'rsa' => 70,
                    'nr_murni' => 72,
                ],
            ],
        ])->assertRedirect();

        $row = $this->row();
        $this->assertFalse((bool) $row->rsa_manual, 'RSA selalu otomatis.');
        $this->assertFalse((bool) $row->nr_murni_manual, 'NR Murni selalu otomatis.');
        $this->assertSame(85.0, (float) $row->rsa, 'RSA = (STS + SAS) / 2, isian manual diabaikan.');
    }

    public function test_guru_biasa_tidak_boleh_mengubah_setelan_kunci(): void
    {
        $this->assertFalse(NilaiKelasController::canManageNilaiSettings($this->wali->id));

        $this->expectException(HttpException::class);

        app(NilaiKelasController::class)->nilaiTurunanSettings(
            Request::create('/', 'POST', ['locked' => '1']),
            $this->wali->id,
            $this->class->id,
        );
    }

    private function row(): NilaiSumatif
    {
        return NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $this->student->id)
            ->where('semester', 'ganjil')
            ->firstOrFail();
    }

    private function mapelUrl(): string
    {
        return "/{$this->wali->id}/schools/nilai-kelas/{$this->class->id}/sts";
    }

    private function wizardUrl(): string
    {
        return "/{$this->wali->id}/schools/guru-mapel/{$this->book->id}/w3";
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

        return $user->fresh();
    }
}

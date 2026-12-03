<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzCertificate;
use App\Models\TahfidzTasmianParticipant;
use App\Models\TahfidzTasmianScore;
use App\Models\TahfidzTasmianSession;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahfidzTasmiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private School $school;

    private AcademicYear $year;

    private Student $student;

    private User $mustami;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create([
            'name' => 'Sekolah Tasmi', 'code' => 'SCH-TASMI', 'type' => 'Unit Akademik', 'is_active' => true,
        ]);
        $this->school = School::create(['work_unit_id' => $unit->id, 'npsn' => '90909090', 'name' => 'Sekolah Tasmi']);
        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);
        $this->student = Student::create([
            'school_id' => $this->school->id, 'name' => 'Ahmad Tasmi', 'name_ar' => 'أحمد تسميع',
            'nis' => '999', 'nisn' => '999999', 'gender' => 'L', 'status' => 'active',
        ]);
        $mustami = User::create([
            'name' => 'Ustadz Mustami', 'email' => 'mustami.tasmi@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        $this->admin = User::create([
            'name' => 'Super Admin Tasmi', 'email' => 'superadmin.tasmi@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
        $this->mustami = $mustami;
    }

    public function test_sesi_peserta_nilai_instrumen_dan_syahadah(): void
    {
        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$this->admin->id}/tahfidz/tasmi", [
                'school_id' => $this->school->id,
                'academic_year_id' => $this->year->id,
                'session_name' => 'Tasmi’ Juz 30',
                'session_date' => now()->toDateString(),
                'session_time_start' => '08:00',
                'session_time_end' => '10:00',
                'location' => 'Aula Tahfidz',
                'session_type' => 'reguler',
                'status' => 'terjadwal',
            ])->assertRedirect();

        $session = TahfidzTasmianSession::firstOrFail();
        $this->assertSame($this->school->id, $session->school_id);

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$this->admin->id}/tahfidz/tasmi/{$session->id}/participants", [
                'student_id' => $this->student->id,
                'juz_tasmi' => 30,
                'juz_detail' => '30',
                'materi_detail' => 'Juz 30 halaman 582–604',
                'mustami_id' => $this->mustami->id,
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '08:30',
                'tempat' => 'Aula Tahfidz',
            ])->assertRedirect();

        $participant = TahfidzTasmianParticipant::firstOrFail();
        $this->assertSame([30], $participant->juz_detail);

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$this->admin->id}/tahfidz/tasmi/participants/{$participant->id}/score", [
                'tahfizh_score_raw' => 90,
                'tajwid_score_raw' => 80,
                'fashohah_score_raw' => 70,
                'catatan_penilai' => 'Tartil dan lancar.',
            ])->assertRedirect();

        $score = TahfidzTasmianScore::firstOrFail();
        $this->assertSame('80.00', (string) $score->nilai_akhir);
        $this->assertSame('jayyid_jiddan', $score->predikat);
        $this->assertSame('pending', $participant->fresh()->verification_status);

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$this->admin->id}/tahfidz/tasmi/participants/{$participant->id}/verify")
            ->assertRedirect();
        $this->assertSame('verified', $participant->fresh()->verification_status);

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi")
            ->assertOk()
            ->assertSee('Tasmi’ Juz 30');

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi/flow")
            ->assertOk()
            ->assertSee('Alur Kegiatan Tasmi’')
            ->assertSee('Verifikasi Koordinator');

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi/{$session->id}")
            ->assertOk()
            ->assertSee('Ahmad Tasmi')
            ->assertSee('80.00')
            ->assertSee('Jayyid Jiddan');

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi/participants/{$participant->id}/instrument")
            ->assertOk()
            ->assertSee('Instrumen Penilaian Tasmi')
            ->assertSee('Ahmad Tasmi');

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$this->admin->id}/tahfidz/tasmi/participants/{$participant->id}/certificate")
            ->assertRedirect();

        $certificate = TahfidzCertificate::firstOrFail();
        $this->assertSame('juz_tunggal', $certificate->certificate_type);
        $this->assertSame('jayyid_jiddan', $certificate->predikat);
        $this->assertSame($this->student->id, $certificate->student_id);

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi/certificates")
            ->assertOk()
            ->assertSee('Ahmad Tasmi')
            ->assertSee($certificate->certificate_number);

        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi/certificates/audit")
            ->assertOk()
            ->assertSee('Audit Akhir Syahadah')
            ->assertSee('Semua syahadah lengkap');

        $print = $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$this->admin->id}/tahfidz/tasmi/certificates/{$certificate->id}/print");
        $print->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $print->getContent());
    }

    /**
     * Guru uji dengan peran "Satuan Pendidikan" + kepegawaian, supaya lolos
     * middleware validasi akun — sama seperti guru sungguhan, bukan admin.
     */
    private function makeTeacher(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email,
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        $roleId = \Illuminate\Support\Facades\DB::table('roles')
            ->where('name', 'Satuan Pendidikan')
            ->value('id');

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
            'jabatan' => 'Guru Tahfidz',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /**
     * Guru tahfidz (bukan koordinator/admin) harus bisa mendaftarkan peserta
     * tasmi' dari halaqahnya sendiri. Dulu tombol dan modalnya digerbangi
     * $canManage sehingga guru biasa tidak pernah melihatnya.
     */
    public function test_guru_tahfidz_bisa_mendaftarkan_peserta_tasmi(): void
    {
        $guru = $this->makeTeacher('Guru Tahfidz Uji', 'gurutahfidz.tasmi@test.local');

        $group = \App\Models\TahfidzGroup::create([
            'work_unit_id' => $this->school->work_unit_id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'name' => 'Halaqah Guru Uji',
            'gender' => 'putra',
            'teacher_id' => $guru->id,
            'is_active' => true,
        ]);

        \App\Models\TahfidzGroupMember::create([
            'tahfidz_group_id' => $group->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'join_date' => '2026-07-15',
            'status' => 'aktif',
        ]);

        $session = TahfidzTasmianSession::create([
            'work_unit_id' => $this->school->work_unit_id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'session_name' => 'Tasmi’ Halaqah Uji',
            'session_date' => '2026-12-10',
            'session_type' => 'reguler',
            'status' => 'terjadwal',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($guru)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$guru->id}/tahfidz/tasmi/{$session->id}")
            ->assertOk()
            ->assertSee('Tambah Peserta')
            ->assertSee('Ahmad Tasmi');

        $this->actingAs($guru)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$guru->id}/tahfidz/tasmi/{$session->id}/participants", [
                'student_id' => $this->student->id,
                'juz_tasmi' => 30,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('tahfidz_tasmian_participants', [
            'tasmian_session_id' => $session->id,
            'student_id' => $this->student->id,
            'requested_by' => $guru->id,
        ]);
    }

    /**
     * Halaqah guru tercatat pada tahun ajaran lain: santrinya tetap boleh
     * didaftarkan dan muncul di pilihan, tidak dikunci oleh selisih TA.
     */
    public function test_santri_halaqah_dari_tahun_ajaran_lain_tetap_bisa_didaftarkan(): void
    {
        $guru = $this->makeTeacher('Guru Tahfidz Lain TA', 'guru.ta.lain@test.local');

        $otherYear = AcademicYear::create([
            'name' => '2025/2026', 'semester' => 'genap', 'is_active' => false,
            'start_date' => '2026-01-05', 'end_date' => '2026-06-05',
        ]);

        $group = \App\Models\TahfidzGroup::create([
            'work_unit_id' => $this->school->work_unit_id,
            'school_id' => $this->school->id,
            'academic_year_id' => $otherYear->id,
            'name' => 'Halaqah TA Lalu',
            'gender' => 'putra',
            'teacher_id' => $guru->id,
            'is_active' => true,
        ]);

        \App\Models\TahfidzGroupMember::create([
            'tahfidz_group_id' => $group->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $otherYear->id,
            'join_date' => '2026-01-10',
            'status' => 'aktif',
        ]);

        $session = TahfidzTasmianSession::create([
            'work_unit_id' => $this->school->work_unit_id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'session_name' => 'Tasmi’ TA Baru',
            'session_date' => '2026-12-11',
            'session_type' => 'reguler',
            'status' => 'terjadwal',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($guru)->withSession(['sa_school_id' => $this->school->id])
            ->get("/{$guru->id}/tahfidz/tasmi/{$session->id}")
            ->assertOk()
            ->assertSee('Tambah Peserta')
            ->assertSee('Ahmad Tasmi');

        $this->actingAs($guru)->withSession(['sa_school_id' => $this->school->id])
            ->post("/{$guru->id}/tahfidz/tasmi/{$session->id}/participants", [
                'student_id' => $this->student->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('tahfidz_tasmian_participants', [
            'tasmian_session_id' => $session->id,
            'student_id' => $this->student->id,
        ]);
    }
}

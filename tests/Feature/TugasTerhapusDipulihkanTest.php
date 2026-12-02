<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkWorkUnit;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tugas tambahan yang terhapus lunak bisa dipulihkan dari daftar Satuan Kerja.
 */
class TugasTerhapusDipulihkanTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private WorkUnit $unit;

    private User $admin;

    private OtherTeacherTask $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = WorkUnit::create([
            'name' => 'Sekolah Pulih', 'code' => 'SCH-PLH', 'type' => 'Unit Akademik', 'is_active' => true,
        ]);
        $this->school = School::create([
            'work_unit_id' => $this->unit->id, 'npsn' => '80808080', 'name' => 'SMP Pulih',
            'school_level' => 'SMP', 'is_active' => true,
        ]);
        $year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);
        $this->admin = User::create([
            'name' => 'Admin Personalia', 'email' => 'admin.plh@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
        // Route satuan kerja memeriksa penempatan aktif user, bukan sekadar
        // role — tanpa baris ini permintaannya berakhir 404.
        GtkWorkUnit::create([
            'user_id' => $this->admin->id, 'work_unit_id' => $this->unit->id, 'is_primary' => true,
        ]);
        $guru = User::create([
            'name' => 'Guru Pulih', 'email' => 'guru.plh@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        $this->task = OtherTeacherTask::create([
            'teacher_id' => $guru->id,
            'school_id' => $this->school->id,
            'work_unit_id' => $this->unit->id,
            'academic_year_id' => $year->id,
            'task_name' => 'Petugas UKS',
            'task_code' => 'custom-petugas-uks',
            'weekly_hours' => 2,
            'is_active' => true,
        ]);
        $this->task->delete();
    }

    private function daftarUrl(string $query = ''): string
    {
        return "/{$this->admin->id}/schools/satuan-kerja/{$this->unit->id}/tugas-guru".$query;
    }

    public function test_tugas_terhapus_muncul_di_daftar_terhapus(): void
    {
        $this->actingAs($this->admin)
            ->get($this->daftarUrl('?status=terhapus'))
            ->assertOk()
            ->assertSee('Petugas UKS')
            ->assertSee('Pulihkan');
    }

    public function test_daftar_aktif_tidak_memuat_tugas_terhapus(): void
    {
        $this->actingAs($this->admin)
            ->get($this->daftarUrl())
            ->assertOk()
            ->assertDontSee('Petugas UKS');
    }

    public function test_pulihkan_mengembalikan_tugas(): void
    {
        $this->actingAs($this->admin)
            ->post("/{$this->admin->id}/schools/satuan-kerja/{$this->unit->id}/tugas-guru/{$this->task->id}/pulihkan")
            ->assertRedirect();

        $this->assertNull(OtherTeacherTask::find($this->task->id)?->deleted_at);
        $this->assertTrue(OtherTeacherTask::find($this->task->id)->is_active);
    }
}

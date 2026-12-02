<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\InstitutionDecree;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\InstitutionDecreeMatrixService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Editor SK hanya menampilkan sebagian tugas tambahan. Baris yang tidak
 * terlihat tidak boleh ikut terhapus saat SK disimpan ulang.
 */
class DecreeTugasLainDipertahankanTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private User $guru;

    private InstitutionDecree $decree;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create([
            'name' => 'Sekolah SK', 'code' => 'SCH-SKT', 'type' => 'Unit Akademik', 'is_active' => true,
        ]);
        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '71717171', 'name' => 'SMP SK Tugas',
            'school_level' => 'SMP', 'is_active' => true,
        ]);
        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);
        $this->guru = User::create([
            'name' => 'Guru SK', 'email' => 'guru.skt@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        $this->decree = InstitutionDecree::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'decree_number' => 'SK/TEST/002',
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'SK Uji Tugas Lain',
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'status' => 'active',
        ]);
    }

    private function task(string $name, string $code): OtherTeacherTask
    {
        return OtherTeacherTask::create([
            'teacher_id' => $this->guru->id,
            'school_id' => $this->school->id,
            'work_unit_id' => $this->school->work_unit_id,
            'academic_year_id' => $this->year->id,
            'decree_id' => $this->decree->id,
            'task_name' => $name,
            'task_code' => $code,
            'weekly_hours' => 2,
            'is_active' => true,
        ]);
    }

    public function test_tugas_yang_tidak_dikirim_editor_tidak_terhapus_permanen(): void
    {
        $tersembunyi = $this->task('Petugas UKS', 'custom-petugas-uks');

        app(InstitutionDecreeMatrixService::class)->sync(
            $this->decree,
            [],
            [[
                'teacher_id' => $this->guru->id,
                'task_name' => 'Koordinator Perpustakaan',
                'task_code' => 'custom-koordinator-perpustakaan',
                'weekly_hours' => 3,
            ]],
            $this->school->id,
            true
        );

        // Baris aslinya masih ada (bisa dipulihkan), tetapi tidak lagi dipegang SK ini.
        $baris = OtherTeacherTask::withTrashed()->find($tersembunyi->id);
        $this->assertNotNull($baris, 'Baris tugas lain tidak boleh hilang dari database.');
        $this->assertNull($baris->deleted_at, 'Baris cukup dilepas dari SK, bukan dihapus.');
        $this->assertNull($baris->decree_id);
        $this->assertFalse($baris->is_active);

        // Editor SK tidak lagi menampilkannya sebagai tugas aktif.
        $this->assertSame(
            1,
            OtherTeacherTask::where('decree_id', $this->decree->id)->count()
        );
    }

    public function test_hapus_tugas_lewat_daftar_masih_bisa_dipulihkan(): void
    {
        $task = $this->task('Petugas UKS', 'custom-petugas-uks');

        $task->delete();

        $this->assertNull(OtherTeacherTask::find($task->id));
        $this->assertNotNull(OtherTeacherTask::withTrashed()->find($task->id));
    }
}

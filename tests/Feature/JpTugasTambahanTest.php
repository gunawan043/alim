<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AdditionalTaskType;
use App\Models\AdditionalTaskTypeWorkUnitHour;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\AdditionalTaskHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * JP tugas tambahan (mis. Wali Kelas) hanya bersumber dari pengaturan
 * satuan kerja — tidak ada angka bawaan 12/3 di halaman SK.
 */
class JpTugasTambahanTest extends TestCase
{
    use RefreshDatabase;

    private WorkUnit $workUnit;

    private School $school;

    private AcademicYear $year;

    private User $teacher;

    private AdditionalTaskType $wali;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workUnit = WorkUnit::create([
            'name' => 'Unit JP', 'code' => 'UJP', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $this->workUnit->id, 'npsn' => '10101010',
            'name' => 'Sekolah JP', 'school_level' => 'sd', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        $this->teacher = User::create([
            'name' => 'Guru Wali', 'email' => 'guru.wali@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        $jenisGtk = \App\Models\JenisGtk::firstOrCreate(
            ['nama' => 'Guru Satuan Pendidikan'],
            ['is_active' => true]
        );

        $this->wali = AdditionalTaskType::firstOrCreate(
            ['kode' => 'wali-kelas'],
            ['nama' => 'Wali Kelas', 'jenis_gtk_id' => $jenisGtk->id, 'is_active' => true]
        );
    }

    private function setPengaturan(float $jp): void
    {
        AdditionalTaskTypeWorkUnitHour::updateOrCreate(
            ['work_unit_id' => $this->workUnit->id, 'additional_task_type_id' => $this->wali->id],
            ['weekly_hours' => $jp]
        );
    }

    private function createTask(int $hours): OtherTeacherTask
    {
        return OtherTeacherTask::create([
            'teacher_id' => $this->teacher->id,
            'school_id' => $this->school->id,
            'work_unit_id' => $this->workUnit->id,
            'academic_year_id' => $this->year->id,
            'additional_task_type_id' => $this->wali->id,
            'task_name' => 'Wali Kelas',
            'task_code' => 'wali-kelas',
            'weekly_hours' => $hours,
            'is_active' => true,
        ]);
    }

    public function test_tanpa_pengaturan_jp_bernilai_null_bukan_angka_bawaan(): void
    {
        $svc = app(AdditionalTaskHours::class);

        $this->assertNull($svc->forType($this->workUnit->id, $this->wali));
        $this->assertSame([], $svc->forWorkUnit($this->workUnit->id));
    }

    public function test_jp_dibaca_dari_pengaturan_satuan_kerja(): void
    {
        $this->setPengaturan(3);

        $svc = app(AdditionalTaskHours::class);

        $this->assertSame(3.0, $svc->forType($this->workUnit->id, $this->wali));
    }

    public function test_penyelarasan_mengubah_wali_kelas_12_jadi_3(): void
    {
        $this->setPengaturan(3);
        $task = $this->createTask(12);

        $hasil = app(AdditionalTaskHours::class)->selaraskan(
            $this->school->id,
            $this->year->id,
            $this->workUnit->id,
        );

        $this->assertSame(1, $hasil['diubah']);
        $this->assertSame(12, $hasil['rincian'][0]['lama']);
        $this->assertSame(3, $hasil['rincian'][0]['baru']);
        $this->assertSame(3, $task->fresh()->weekly_hours);
    }

    public function test_penyelarasan_tidak_menebak_saat_pengaturan_kosong(): void
    {
        $task = $this->createTask(12);

        $hasil = app(AdditionalTaskHours::class)->selaraskan(
            $this->school->id,
            $this->year->id,
            $this->workUnit->id,
        );

        $this->assertSame(0, $hasil['diubah']);
        $this->assertSame(1, $hasil['tanpa_pengaturan']);
        $this->assertSame(12, $task->fresh()->weekly_hours, 'Tanpa pengaturan, JP lama tidak boleh ditebak.');
    }

    public function test_penyelarasan_tidak_menyentuh_guru_pendamping(): void
    {
        $this->setPengaturan(3);

        $pendamping = AdditionalTaskType::firstOrCreate(
            ['kode' => 'guru-pendamping'],
            ['nama' => 'Guru Pendamping', 'jenis_gtk_id' => $this->wali->jenis_gtk_id, 'is_active' => true]
        );

        $task = OtherTeacherTask::create([
            'teacher_id' => $this->teacher->id,
            'school_id' => $this->school->id,
            'work_unit_id' => $this->workUnit->id,
            'academic_year_id' => $this->year->id,
            'additional_task_type_id' => $pendamping->id,
            'task_name' => 'Guru Pendamping',
            'task_code' => 'guru-pendamping',
            'weekly_hours' => 7,
            'is_active' => true,
        ]);

        app(AdditionalTaskHours::class)->selaraskan($this->school->id, $this->year->id, $this->workUnit->id);

        $this->assertSame(7, $task->fresh()->weekly_hours, 'JP Guru Pendamping berasal dari Peta Kurikulum.');
    }

    public function test_penyelarasan_tidak_menyentuh_sk_arsip(): void
    {
        $this->setPengaturan(3);

        $current = \App\Models\InstitutionDecree::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'SK Aktif',
            'decree_number' => 'SK-1/JP/2026',
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
        ]);

        $arsip = \App\Models\InstitutionDecree::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'SK Arsip',
            'decree_number' => 'SK-2/JP/2026',
            'issued_date' => '2026-06-01',
            'effective_date' => '2026-06-01',
        ]);

        $task = $this->createTask(12);
        $task->forceFill(['decree_id' => $arsip->id])->save();

        $hasil = app(AdditionalTaskHours::class)->selaraskan(
            $this->school->id,
            $this->year->id,
            $this->workUnit->id,
            $current->id,
        );

        $this->assertSame(0, $hasil['diubah']);
        $this->assertSame(12, $task->fresh()->weekly_hours, 'SK arsip yang sudah terbit tidak boleh diubah.');
    }

    public function test_matriks_sk_menampilkan_jp_hasil_penyelarasan(): void
    {
        $this->setPengaturan(3);
        $task = $this->createTask(12);

        $decree = \App\Models\InstitutionDecree::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'SK Pembagian Tugas JP',
            'decree_number' => 'SK-1/JP/2026',
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
        ]);

        $snapshot = app(\App\Services\InstitutionDecreeMatrixService::class)->buildSnapshot($decree);

        $baris = collect($snapshot['rows'])->firstWhere('teacher_id', $this->teacher->id);
        $this->assertNotNull($baris);
        $this->assertSame(3, $baris['task_hours'], 'Matriks memakai JP dari pengaturan, bukan 12 tersimpan.');
        $this->assertSame(3, $task->fresh()->weekly_hours);
    }

    public function test_simpan_pengaturan_langsung_menyelaraskan_data_sk(): void
    {
        $decree = \App\Models\InstitutionDecree::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'SK Sinkron Otomatis',
            'decree_number' => 'SK-4/JP/2026',
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'status' => 'active',
        ]);

        $task = $this->createTask(12);
        $task->forceFill(['decree_id' => $decree->id])->save();

        // Alur simpan pengaturan: tulis JP, lalu turunkan ke semua SK
        // non-arsip milik satuan kerja ini.
        AdditionalTaskTypeWorkUnitHour::create([
            'work_unit_id' => $this->workUnit->id,
            'additional_task_type_id' => $this->wali->id,
            'weekly_hours' => 3,
        ]);

        $total = app(AdditionalTaskHours::class)->selaraskanSatuanKerja($this->workUnit->id);

        $this->assertSame(1, $total);
        $this->assertSame(3, $task->fresh()->weekly_hours, 'Simpan pengaturan langsung menyelaraskan SK.');
    }

    public function test_editor_sk_menampilkan_jp_dari_pengaturan(): void
    {
        $this->setPengaturan(3);

        // Baris lama: 12 JP tersimpan, pengaturan sudah 3.
        $task = $this->createTask(12);

        // Editor SK memakai hoursTampil(), bukan weekly_hours mentah.
        $this->assertSame(3, app(AdditionalTaskHours::class)->hoursTampil($task));
    }
}

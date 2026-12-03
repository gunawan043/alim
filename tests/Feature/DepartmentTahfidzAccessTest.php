<?php

namespace Tests\Feature;

use App\Http\Controllers\GtkWizardController;
use App\Http\Controllers\UserLaporanController;
use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzGroup;
use App\Models\TahfidzPackage;
use App\Models\User;
use App\Models\WorkUnit;
use Database\Seeders\TahfidzFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Akun Departemen Tahfidz: hanya melihat guru tahfidz, hanya laporan tahfidz,
 * dan data santri bersifat baca-saja.
 */
class DepartmentTahfidzAccessTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private User $departemen;

    private User $guruTahfidz;

    private User $guruMatematika;

    private Student $santri;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['impersonate_role', 'student-all-access'] as $permission) {
            \App\Models\Permission::firstOrCreate([
                'name' => $permission, 'guard_name' => 'web',
            ]);
        }

        $unit = WorkUnit::create([
            'name' => 'Unit Departemen Tahfidz',
            'code' => 'DEP-TAH-UJI',
            'type' => 'Unit Akademik',
            'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $unit->id,
            'npsn' => '70707070',
            'name' => 'Sekolah Uji Departemen',
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->seed(TahfidzFoundationSeeder::class);

        $this->departemen = $this->user('Petugas Departemen', 'departemen@test.local');
        $this->departemen->assignRole(Role::firstOrCreate(['name' => 'Departemen Tahfidz', 'guard_name' => 'web']));

        $this->guruTahfidz = $this->user('Ustadz Tahfidz', 'tahfidz@test.local');
        $this->guruMatematika = $this->user('Guru Matematika', 'matematika@test.local');

        foreach ([$this->guruTahfidz, $this->guruMatematika] as $guru) {
            $this->kepegawaian($guru, $guru === $this->guruTahfidz ? 'Guru Tahfidz' : 'Guru Matematika');
            $guru->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));
        }

        TahfidzGroup::create([
            'work_unit_id' => $unit->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'tahfidz_package_id' => TahfidzPackage::firstOrFail()->id,
            'name' => 'Halaqah Departemen',
            'code' => 'DEP-HQ',
            'gender' => 'putra',
            'teacher_id' => $this->guruTahfidz->id,
            'is_active' => true,
        ]);

        $this->santri = Student::create([
            'school_id' => $this->school->id,
            'name' => 'Santri Departemen',
            'nisn' => '7777777777',
            'nis' => 'DEP-01',
            'gender' => 'L',
            'status' => 'active',
        ]);
    }

    public function test_daftar_guru_departemen_hanya_menampilkan_guru_tahfidz(): void
    {
        $this->actingAs($this->departemen);

        $view = app(GtkWizardController::class)->indexguru($this->request());
        $data = $view->getData();

        $names = collect($data['gtkList']->items())->pluck('name')->all();

        $this->assertContains('Ustadz Tahfidz', $names);
        $this->assertNotContains('Guru Matematika', $names);
        $this->assertSame(1, $data['statistics']['total'] ?? null);
    }

    public function test_laporan_gtk_departemen_hanya_guru_tahfidz(): void
    {
        $this->actingAs($this->departemen);

        $html = app(UserLaporanController::class)->gtk($this->request(), $this->departemen->id)->render();

        $this->assertStringContainsString('Ustadz Tahfidz', $html);
        $this->assertStringNotContainsString('Guru Matematika', $html);
        $this->assertStringContainsString('Data guru tahfidz', $html);
    }

    public function test_dashboard_laporan_departemen_hanya_tautan_tahfidz(): void
    {
        $this->actingAs($this->departemen);

        $html = app(UserLaporanController::class)->index($this->request(), $this->departemen->id)->render();

        $this->assertStringContainsString('Laporan tahfidz', $html);
        $this->assertStringContainsString('Data santri', $html);
        $this->assertStringContainsString('Data GTK', $html);
        $this->assertStringNotContainsString('user.laporan.presensi', $html);
        $this->assertStringNotContainsString('user.laporan.akademik', $html);
        $this->assertStringNotContainsString('user.laporan.asrama', $html);
    }

    public function test_data_santri_departemen_tidak_bisa_menulis(): void
    {
        $this->actingAs($this->departemen);

        $this->get(route('user.students.edit', [
            'userId' => $this->departemen->id,
            'santriUuid' => $this->santri->id,
        ]))->assertForbidden();

        $this->get(route('user.students.create', ['userId' => $this->departemen->id]))
            ->assertForbidden();
    }

    public function test_data_santri_departemen_tetap_bisa_dilihat(): void
    {
        $response = $this->actingAs($this->departemen)
            ->get(route('user.students.index', ['userId' => $this->departemen->id]));

        $response->assertOk();
        $response->assertSee('Santri Departemen');
        $response->assertDontSee('Tambah Santri');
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

    private function kepegawaian(User $user, string $jabatan): void
    {
        GtkEmployment::create([
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'jenis_gtk' => 'guru',
            'jabatan' => $jabatan,
            'status_kepegawaian' => 'tetap',
        ]);
    }

    private function request(array $query = []): Request
    {
        $request = Request::create('/', 'GET', $query);
        $request->setUserResolver(fn () => $this->departemen);

        return $request;
    }
}

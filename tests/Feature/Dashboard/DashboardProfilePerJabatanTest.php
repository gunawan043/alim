<?php

namespace Tests\Feature\Dashboard;

use App\Models\StructuralPosition;
use App\Models\User;
use App\Services\Dashboard\DashboardProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Satu dashboard Satuan Pendidikan, isi berbeda per jabatan: guru melihat
 * kelas yang diajar, kepala melihat ringkasan sekolah; info sistem/SDM
 * tidak tampil ke pegawai biasa.
 */
class DashboardProfilePerJabatanTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    private function withPosition(User $user, string $code, string $name): void
    {
        $position = StructuralPosition::create([
            'code' => $code,
            'name' => $name,
            'level' => 5,
            'hierarchy_level' => 5,
        ]);
        DB::table('gtk_employments')->where('user_id', $user->id)->update(['jabatan_id' => $position->id]);
    }

    private function dashboardFor(User $user): array
    {
        $response = $this->actingAs($user)
            ->get(route('user.dashboard.satuan-pendidikan', ['userId' => $user->id]));
        $response->assertOk();

        return $response->viewData('dashboard');
    }

    public function test_teacher_sees_own_teaching_kpis_not_school_wide_or_system_findings(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');
        $this->withPosition($guru, 'tenaga_kependidikan_satuan_pendidikan_guru_umum', 'Guru Umum');

        // Data sistem yang dulu bocor sebagai temuan ke semua pegawai.
        User::create(['name' => 'Tanpa Role', 'email' => Str::random(8).'@test.local', 'password' => bcrypt('x'), 'is_active' => true]);

        $dashboard = $this->dashboardFor($guru);
        $labels = array_column($dashboard['kpis'], 'label');

        $this->assertSame(['guru'], $dashboard['profiles']);
        $this->assertContains('Buku Ajar', $labels);
        $this->assertNotContains('GTK', $labels);
        $this->assertNotContains('Rombel Tanpa Wali', $labels);
        $this->assertNotContains('Akun tanpa role', array_column($dashboard['findings'], 'title'));
        $this->assertArrayNotHasKey('system', $dashboard['analytics']);
        $this->assertArrayNotHasKey('gtk', $dashboard['analytics']);
        $this->assertSame([], $dashboard['charts']);
    }

    public function test_teacher_follow_up_links_exclude_leader_actions(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');
        $this->withPosition($guru, 'tenaga_kependidikan_satuan_pendidikan_guru_umum', 'Guru Umum');

        $response = $this->actingAs($guru)
            ->get(route('user.dashboard.satuan-pendidikan', ['userId' => $guru->id]));

        $response->assertOk()
            ->assertSee('Buku nilai saya')
            ->assertDontSee('Kirim broadcast')
            ->assertDontSee('Mutasi &amp; populasi', false);
    }

    public function test_principal_kpi_value_is_rendered_without_javascript(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $school->forceFill(['principal_user_id' => $kepala->id])->save();

        $response = $this->actingAs($kepala)
            ->get(route('user.dashboard.satuan-pendidikan', ['userId' => $kepala->id]));

        $response->assertOk()->assertSee('Kirim broadcast');
        // Angka akhir dicetak server; animasi hanya hiasan (tab latar belakang
        // atau JS mati tidak boleh menampilkan 0 palsu).
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-dash-count="[1-9][0-9.]*">\s*[1-9]/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-dash-count="[1-9][0-9.]*">0</', $html);
    }

    public function test_principal_sees_school_summary(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $school->forceFill(['principal_user_id' => $kepala->id])->save();

        $dashboard = $this->dashboardFor($kepala);
        $labels = array_column($dashboard['kpis'], 'label');

        $this->assertSame(['satuan-pendidikan'], $dashboard['profiles']);
        $this->assertContains('Santri Aktif', $labels);
        $this->assertContains('Rombel Tanpa Wali', $labels);
        $this->assertNotEmpty($dashboard['charts']);
    }

    public function test_profile_mapping_per_jabatan(): void
    {
        $this->assertSame(['guru', 'wali-kelas'], DashboardProfile::forSchoolJabatan('tenaga_kependidikan_satuan_pendidikan_guru_kelas', ['Wali Kelas 7A'], false));
        $this->assertSame(['keuangan'], DashboardProfile::forSchoolJabatan('tenaga_kependidikan_satuan_pendidikan_bendah_05e6e', [], false));
        $this->assertSame(['satuan-pendidikan'], DashboardProfile::forSchoolJabatan('tenaga_kependidikan_satuan_pendidikan_wakil__576be', [], false));
        $this->assertSame(['satuan-pendidikan', 'wali-kelas'], DashboardProfile::forSchoolJabatan('tenaga_kependidikan_satuan_pendidikan_tata_usaha', [], true));
    }

    public function test_export_only_for_dashboards_the_user_can_open(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');

        $this->actingAs($guru)
            ->get(route('user.dashboard.export', ['userId' => $guru->id, 'role' => 'pimpinan']))
            ->assertForbidden();
        $this->actingAs($guru)
            ->get(route('user.dashboard.export', ['userId' => $guru->id, 'role' => 'super-admin']))
            ->assertForbidden();
        $this->actingAs($guru)
            ->get(route('user.dashboard.export', ['userId' => $guru->id, 'role' => 'tidak-ada']))
            ->assertNotFound();
        $this->actingAs($guru)
            ->get(route('user.dashboard.export', ['userId' => $guru->id, 'role' => 'satuan-pendidikan']))
            ->assertOk();
    }
}

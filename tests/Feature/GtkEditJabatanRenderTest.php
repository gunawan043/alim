<?php

namespace Tests\Feature;

use App\Http\Controllers\GtkWizardController;
use App\Models\GtkEmployment;
use App\Models\GtkProfile;
use App\Models\JenisGtk;
use App\Models\Role;
use App\Models\StructuralPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi: payload jabatan di halaman edit GTK harus sampai ke JavaScript
 * dalam bentuk UUID yang valid (bukan entitas HTML) agar dropdown jabatan
 * terisi dan form tetap bisa disimpan.
 */
class GtkEditJabatanRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_rendered_edit_view_contains_unescaped_jabatan_payload(): void
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'], ['level' => 1]);

        $admin = User::create([
            'name' => 'Admin Render',
            'email' => 'admin.render@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $admin->assignRole($role);

        $jenis = JenisGtk::create([
            'nama' => 'Tenaga Pelayanan Gizi',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $position = StructuralPosition::create([
            'code' => 'kepala-gizi-'.Str::lower(Str::random(5)),
            'name' => 'Kepala Unit Pelayanan Gizi',
            'level' => 'pondok',
            'hierarchy_level' => 5,
            'is_active' => true,
            'jenis_gtk_id' => $jenis->id,
        ]);

        $target = User::create([
            'name' => 'GTK Gizi',
            'email' => 'gtk.gizi@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        GtkProfile::create([
            'user_id' => $target->id,
            'nik' => '1234567890123456',
            'tempat_lahir' => 'Mataram',
            'tanggal_lahir' => '1990-01-01',
            'jenis_kelamin' => 'L',
        ]);
        GtkEmployment::create([
            'user_id' => $target->id,
            'nupy' => '90000009',
            'status_kepegawaian' => 'PTY',
            'jenis_gtk_id' => $jenis->id,
            'tmt' => '2020-01-01',
            'nomor_sk' => 'SK-009',
            'tanggal_sk' => '2020-01-01',
        ]);

        $this->actingAs($admin);

        $request = Request::create('/', 'GET');
        $request->setUserResolver(fn () => $admin);

        $view = app(GtkWizardController::class)->edit($request, (string) $admin->id, (string) $target->id);
        $html = $view->render();

        // UUID harus muncul mentah di dalam array JS, bukan sebagai &quot;.
        $this->assertStringContainsString('"jenis_gtk_id":"'.$jenis->id.'"', $html);
        $this->assertStringContainsString('const __jenis = "'.$jenis->id.'"', $html);
        $this->assertStringContainsString($position->name, $html);
        $this->assertStringNotContainsString('jabatanByJenis[&quot;', $html);
    }
}

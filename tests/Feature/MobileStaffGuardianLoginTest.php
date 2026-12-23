<?php

namespace Tests\Feature;

use App\Exceptions\ServiceErrorCode;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\WaliSantri;
use App\Models\WorkUnit;
use App\Services\Wali\WaliLinkService;
use App\Support\WaliMobileAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * GTK (guru/karyawan) yang juga orang tua memakai akun ALIM-nya untuk masuk
 * ke aplikasi wali, lalu menghubungkan anak. Token mobile hanya berhak wali.
 */
class MobileStaffGuardianLoginTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $roleName, array $attributes = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['level' => 12]);
        $user = User::factory()->create(array_merge([
            'is_wali' => false,
            'is_active' => true,
            'password' => Hash::make('password123'),
        ], $attributes));
        $user->assignRole($role);

        return $user->fresh();
    }

    private function login(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/mobile/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);
    }

    private function tokenFrom(\Illuminate\Testing\TestResponse $response): string
    {
        $token = $response->json('data.token') ?? $response->json('data.access_token') ?? $response->json('token');
        $this->assertIsString($token, 'Login harus mengembalikan token.');

        return $token;
    }

    public function test_gtk_can_sign_in_with_wali_only_abilities_and_must_link_a_child(): void
    {
        $gtk = $this->staff('Guru', ['email' => 'guru-ortu@example.test']);

        $response = $this->login($gtk)->assertOk();
        $token = $this->tokenFrom($response);

        $issued = $gtk->tokens()->latest('id')->first();
        $this->assertNotNull($issued);
        $this->assertEqualsCanonicalizing(WaliMobileAccess::waliAbilities(), $issued->abilities);
        $this->assertNotContains('*', $issued->abilities);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/mobile/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.requires_child_link', true);

        $this->assertFalse((bool) $gtk->fresh()->is_wali, 'Flag is_wali tidak boleh berubah (portal web GTK).');
    }

    public function test_gtk_mobile_token_reaches_link_endpoints(): void
    {
        $gtk = $this->staff('Guru');
        $token = $this->tokenFrom($this->login($gtk)->assertOk());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/mobile/v1/'.$gtk->id.'/wali/links/children')
            ->assertOk();
    }

    public function test_admin_who_is_wali_gets_only_wali_abilities(): void
    {
        $admin = $this->staff('admin', ['is_wali' => true]);

        $this->login($admin)->assertOk();

        $abilities = $admin->tokens()->latest('id')->first()->abilities;
        $this->assertNotContains('*', $abilities);
        $this->assertEqualsCanonicalizing(WaliMobileAccess::waliAbilities(), $abilities);
    }

    public function test_account_without_roles_or_wali_link_is_still_rejected(): void
    {
        $user = User::factory()->create([
            'is_wali' => false,
            'is_active' => true,
            'password' => Hash::make('password123'),
        ]);
        $user->syncRoles([]); // factory memberi peran "Staff" bawaan

        $this->login($user)
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Aplikasi mobile ini hanya untuk akun wali santri.');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_staff_cannot_approve_own_link_request(): void
    {
        $unit = WorkUnit::factory()->create(['is_active' => true]);
        $school = School::factory()->create(['work_unit_id' => $unit->id, 'is_active' => true]);
        $unique = str_pad((string) random_int(1, 99999999), 10, '0', STR_PAD_LEFT);
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'name' => 'Anak GTK',
            'nik' => '710201'.$unique,
            'nisn' => $unique,
            'gender' => 'L',
            'status' => 'active',
            'birth_place' => 'Mataram',
            'birth_date' => '2012-01-01',
        ]);
        $tu = $this->staff('Tata Usaha');
        $link = WaliSantri::create([
            'user_id' => $tu->id,
            'student_id' => $student->id,
            'school_id' => $school->id,
            'role' => 'paman',
            'is_primary' => false,
            'status' => WaliSantri::STATUS_PENDING,
        ]);

        try {
            app(WaliLinkService::class)->approve($tu, (string) $link->id);
            $this->fail('Persetujuan tautan sendiri harus ditolak.');
        } catch (ServiceErrorCode $e) {
            $this->assertSame(403, $e->getStatus());
            $this->assertSame('WALI_LINK_SELF_APPROVAL', $e->getDetails()['code'] ?? null);
        }

        $this->assertSame(WaliSantri::STATUS_PENDING, $link->fresh()->status);
    }

    public function test_register_with_existing_email_points_to_sign_in(): void
    {
        $gtk = $this->staff('Guru', ['email' => 'sudah-ada@example.test']);

        $response = $this->postJson('/api/mobile/v1/auth/register', [
            'name' => 'Orang Tua',
            'email' => $gtk->email,
            'password' => 'RahasiaKuat#2026',
            'password_confirmation' => 'RahasiaKuat#2026',
        ])->assertStatus(422);

        $this->assertStringContainsString('sudah terdaftar di ALIM', (string) $response->json('errors.email.0'));
    }
}

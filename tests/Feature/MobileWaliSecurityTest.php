<?php

namespace Tests\Feature;

use App\Models\LoginActivity;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\WaliSantri;
use App\Models\WorkUnit;
use App\Services\SecurityNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileWaliSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $name): School
    {
        $unit = WorkUnit::factory()->create(['name' => 'Unit '.$name, 'is_active' => true]);

        return School::factory()->create([
            'name' => $name,
            'work_unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }

    private function student(School $school, string $name): Student
    {
        $unique = str_pad((string) random_int(1, 99999999), 10, '0', STR_PAD_LEFT);

        return Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'name' => $name,
            'nik' => '710201'.$unique,
            'nisn' => $unique,
            'gender' => 'L',
            'status' => 'active',
            'birth_place' => 'Mataram',
            'birth_date' => '2012-01-01',
        ]);
    }

    private function wali(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'is_wali' => true,
            'is_active' => true,
            'password' => Hash::make('password123'),
        ], $attributes));
    }

    private function link(User $wali, Student $student): void
    {
        WaliSantri::create([
            'user_id' => $wali->id,
            'student_id' => $student->id,
            'school_id' => $student->school_id,
            'role' => 'ayah',
            'is_primary' => true,
            'status' => WaliSantri::STATUS_ACTIVE,
            'verified_at' => now(),
            'verified_by' => $wali->id,
        ]);
    }

    public function test_reports_reject_unlinked_and_unknown_students_identically(): void
    {
        $school = $this->school('Sekolah Uji');
        $wali = $this->wali();
        $this->link($wali, $this->student($school, 'Anak sendiri'));
        $foreign = $this->student($school, 'Anak wali lain');
        $this->link($this->wali(), $foreign);
        Sanctum::actingAs($wali, ['report.read'], 'sanctum');

        foreach ([$foreign->id, (string) Str::uuid()] as $id) {
            $this->withHeader('X-Active-School-Id', $school->id)
                ->getJson('/api/mobile/v1/'.$wali->id.'/wali/reports?student_id='.$id)
                ->assertNotFound()->assertJsonPath('error.code', 'STUDENT_NOT_FOUND')
                ->assertJsonMissingPath('data.reports');
        }
    }

    public function test_account_without_staff_role_or_wali_link_cannot_login_to_wali_mobile(): void
    {
        $gtk = User::factory()->create([
            'email' => 'gtk-mobile@example.test',
            'is_wali' => false,
            'is_active' => true,
            'password' => Hash::make('password123'),
        ]);
        // GTK dengan peran staf boleh masuk (lihat MobileStaffGuardianLoginTest);
        // akun tanpa peran dan tanpa tautan wali tetap ditolak.
        $gtk->syncRoles([]);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => $gtk->email,
            'password' => 'password123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('email')
            ->assertJsonPath('errors.email.0', 'Aplikasi mobile ini hanya untuk akun wali santri.');

        $this->assertSame(0, $gtk->tokens()->count());
    }

    public function test_gtk_token_cannot_access_wali_student_endpoints(): void
    {
        $gtk = User::factory()->create(['is_wali' => false, 'is_active' => true]);
        $token = $gtk->createToken('mobile-test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/mobile/v1/santri')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'WALI_ONLY');
    }

    public function test_multi_school_wali_can_list_and_select_school_context(): void
    {
        $schoolA = $this->school('Sekolah A');
        $schoolB = $this->school('Sekolah B');
        $wali = $this->wali();

        $this->link($wali, $this->student($schoolA, 'Santri A'));
        $this->link($wali, $this->student($schoolB, 'Santri B'));

        Sanctum::actingAs($wali, ['*'], 'sanctum');

        $response = $this->getJson('/api/mobile/v1/'.$wali->id.'/wali/schools');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.active_school_id', null)
            ->assertJsonPath('data.requires_selection', true)
            ->assertJsonCount(2, 'data.schools');

        $selected = $this->withHeader('X-Active-School-Id', $schoolA->id)
            ->getJson('/api/mobile/v1/'.$wali->id.'/wali/schools');

        $selected->assertOk()
            ->assertJsonPath('data.active_school_id', $schoolA->id)
            ->assertJsonPath('data.requires_selection', false);

        $this->withHeader('X-Active-School-Id', $schoolA->id)
            ->getJson('/api/mobile/v1/auth/me')
            ->assertOk()
            ->assertJsonCount(2, 'data.schools')
            ->assertJsonPath('data.active_school_id', $schoolA->id);
    }

    public function test_invalid_school_hint_does_not_escape_wali_scope(): void
    {
        $schoolA = $this->school('Sekolah Aman');
        $schoolB = $this->school('Sekolah Lain');
        $wali = $this->wali();

        $this->link($wali, $this->student($schoolA, 'Santri Aman'));

        Sanctum::actingAs($wali, ['*'], 'sanctum');

        $response = $this->withHeader('X-Active-School-Id', $schoolB->id)
            ->getJson('/api/mobile/v1/'.$wali->id.'/wali/schools');

        $response->assertOk()
            ->assertJsonPath('data.active_school_id', null)
            ->assertJsonPath('data.requires_selection', true);
    }

    public function test_wali_token_requires_domain_ability_and_cannot_overreach(): void
    {
        $school = $this->school('Sekolah Ability');
        $student = $this->student($school, 'Santri Ability');
        $wali = $this->wali();
        $this->link($wali, $student);

        Sanctum::actingAs($wali, ['dashboard.read'], 'sanctum');

        $this->withHeader('X-Active-School-Id', $school->id)
            ->getJson('/api/mobile/v1/santri/'.$student->id.'/grades')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'INSUFFICIENT_ABILITY')
            ->assertJsonPath('error.reauth_required', true);

        Sanctum::actingAs($wali, ['grades.read'], 'sanctum');

        $this->withHeader('X-Active-School-Id', $school->id)
            ->getJson('/api/mobile/v1/santri/'.$student->id.'/grades')
            ->assertOk();
    }

    public function test_legacy_guardian_with_active_link_receives_wali_abilities(): void
    {
        $school = $this->school('Sekolah Legacy');
        $student = $this->student($school, 'Santri Legacy');
        $guardian = $this->wali([
            'email' => 'legacy-guardian@example.test',
            'is_wali' => false,
        ]);
        $this->link($guardian, $student);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => $guardian->email,
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['child.read'])
            ->assertJsonFragment(['grades.read']);
    }

    public function test_archive_hides_exit_reason_and_blocks_old_report_without_affecting_sibling(): void
    {
        $school = $this->school('Unit');
        $wali = $this->wali();
        $closed = $this->student($school, 'Riwayat');
        $active = $this->student($school, 'Aktif');
        $this->link($wali, $active);
        $this->link($wali, $closed);
        Sanctum::actingAs($wali, ['profile.read', 'report.read', 'mahrom.read'], 'sanctum');
        $this->getJson('/api/mobile/v1/students/'.$active->id.'/mahrom')->assertOk();
        foreach (['graduate' => 'graduated', 'dropped' => 'inactive', 'transfer_out' => 'transferred', 'inactive' => 'inactive'] as $state => $expected) {
            $closed->forceFill(['status' => $state, 'exit_date' => '2025-04-02'])->saveQuietly();
            $this->getJson('/api/mobile/v1/auth/me')->assertOk()->assertJsonCount(1, 'data.students')
                ->assertJsonPath('data.students.0.id', $active->id)
                ->assertJsonPath('data.archived_students.0.status', $expected)
                ->assertJsonPath('data.archived_students.0.effective_on', '2025-04-02')
                ->assertJsonMissingPath('data.archived_students.0.nik')
                ->assertJsonMissingPath('data.archived_students.0.exit_reason');
            $this->getJson('/api/mobile/v1/'.$wali->id.'/wali/reports?student_id='.$closed->id)->assertNotFound();
            $this->getJson('/api/mobile/v1/students/'.$closed->id.'/mahrom')->assertNotFound();
        }
        $closed->forceFill(['status' => 'active', 'exit_date' => null])->saveQuietly();
        $this->getJson('/api/mobile/v1/auth/me')->assertOk()->assertJsonCount(2, 'data.students')->assertJsonCount(0, 'data.archived_students');
    }

    public function test_archive_only_wali_and_revocation(): void
    {
        $school = $this->school('Unit');
        $wali = $this->wali();
        $child = $this->student($school, 'Alumni');
        $this->link($wali, $child);
        $child->forceFill(['status' => 'graduate'])->saveQuietly();
        Sanctum::actingAs($wali, ['profile.read'], 'sanctum');
        $this->getJson('/api/mobile/v1/auth/me')->assertOk()->assertJsonCount(0, 'data.students')
            ->assertJsonCount(1, 'data.archived_students')->assertJsonPath('data.requires_child_link', false);
        WaliSantri::where('user_id', $wali->id)->delete();
        $this->getJson('/api/mobile/v1/auth/me')->assertOk()->assertJsonCount(0, 'data.archived_students')
            ->assertJsonPath('data.requires_child_link', true);
    }

    public function test_install_notice_is_per_owner_and_not_ip(): void
    {
        $r = Request::create('/api/mobile/v1/auth/login', 'POST');
        $user = $this->wali();
        $check = fn ($owner) => SecurityNotificationService::firstMobileLogin($owner, $r);
        $this->assertTrue($check($user));
        $r->headers->set('X-ALIM-Installation', (string) Str::uuid());
        $this->assertTrue($check($user));
        $r->server->set('REMOTE_ADDR', '192.0.2.7');
        $this->assertFalse($check($user));
        $this->assertTrue($check($this->wali()));
        $r->headers->set('X-ALIM-Installation', (string) Str::uuid());
        $this->assertTrue($check($user));
    }

    public function test_login_history_is_private_and_minimal(): void
    {
        $user = $this->wali();
        foreach ([$user, $this->wali()] as $owner) {
            LoginActivity::create(['user_id' => $owner->id, 'event' => 'login_success', 'ip_address' => '192.0.2.1', 'user_agent' => 'Android']);
        }
        Sanctum::actingAs($user, ['profile.read'], 'sanctum');
        $this->getJson('/api/mobile/v1/auth/security-events')->assertOk()->assertJsonCount(1, 'data.events')
            ->assertJsonMissingPath('data.events.0.ip_address')->assertJsonMissingPath('data.events.0.user_agent')
            ->assertJsonPath('data.events.0.event', 'login_success');
    }
}

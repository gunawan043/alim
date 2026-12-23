<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\AuditLog;
use App\Models\LoginActivity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Aksi istimewa (View As, peran, izin, status akun, token, failed job)
 * tercatat di audit_logs, dan halaman Super Admin yang dulu rusak karena
 * parameter {userId} tergeser kini berfungsi.
 */
class PrivilegedActionAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_as_and_restore_are_audited(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['is_active' => true]);

        $this->actingAs($admin)
            ->post(route('system.view-as.login-as'), ['user_id' => $target->id])
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'view_as.login_as',
            'record_id' => $target->id,
        ]);

        $this->actingAs($admin)->post(route('system.view-as.restore'))->assertRedirect();

        $restore = AuditLog::where('action', 'view_as.restore')->first();
        $this->assertNotNull($restore);
        $this->assertSame($admin->id, $restore->user_id);
        $this->assertSame($target->id, $restore->metadata['viewed_user_id']);
    }

    public function test_login_as_another_admin_is_refused_and_audited(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();

        $this->actingAs($admin)
            ->post(route('system.view-as.login-as'), ['user_id' => $otherAdmin->id])
            ->assertRedirect()
            ->assertSessionHasErrors('user_id');

        $this->assertNull(session('view_as_user_id'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'view_as.login_as_denied', 'record_id' => $otherAdmin->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'view_as.login_as']);
    }

    public function test_role_lifecycle_is_audited_with_permission_diff(): void
    {
        $admin = $this->admin();
        $perm = Permission::create(['name' => 'stage-d.view', 'guard_name' => 'web']);

        $this->actingAs($admin)->post(route('user.sa.roles.store', ['userId' => $admin->id]), [
            'name' => 'Peran Uji D',
            'level' => 10,
            'permissions' => [],
        ])->assertRedirect();

        $role = Role::where('name', 'Peran Uji D')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.created', 'record_id' => $role->id]);

        $this->actingAs($admin)->put(route('user.sa.roles.update', ['userId' => $admin->id, 'id' => $role->id]), [
            'name' => 'Peran Uji D',
            'level' => 20,
            'permissions' => [$perm->id],
        ])->assertRedirect();

        $updated = AuditLog::where('action', 'role.updated')->firstOrFail();
        $this->assertSame(['stage-d.view'], $updated->metadata['permissions_added']);
        $this->assertSame(10, (int) $updated->metadata['old_level']);

        $this->actingAs($admin)->delete(route('user.sa.roles.destroy', ['userId' => $admin->id, 'id' => $role->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', ['action' => 'role.deleted', 'user_id' => $admin->id]);
    }

    public function test_user_role_assignment_and_status_toggle_are_audited(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['is_active' => true]);
        $role = Role::create(['name' => 'Peran Akun D', 'guard_name' => 'web', 'level' => 5]);

        $this->actingAs($admin)
            ->postJson(route('user.sa.users.assign-roles', ['userId' => $admin->id, 'id' => $target->id]), ['roles' => [$role->id]])
            ->assertOk();

        $log = AuditLog::where('action', 'user.roles_changed')->firstOrFail();
        $this->assertSame($target->id, $log->record_id);
        $this->assertSame(['Peran Akun D'], $log->metadata['added']);

        $this->actingAs($admin)
            ->postJson(route('user.sa.users.toggle-status', ['userId' => $admin->id, 'id' => $target->id]))
            ->assertOk();

        $status = AuditLog::where('action', 'user.status_changed')->firstOrFail();
        $this->assertFalse($status->metadata['is_active']);
    }

    public function test_permission_update_works_and_is_audited(): void
    {
        $admin = $this->admin();
        $perm = Permission::create(['name' => 'stage-d.old', 'guard_name' => 'web']);

        $this->actingAs($admin)
            ->put(route('user.sa.permissions.update', ['userId' => $admin->id, 'id' => $perm->id]), ['name' => 'stage-d.new'])
            ->assertRedirect(route('user.sa.permissions.index', ['userId' => $admin->id]));

        $this->assertSame('stage-d.new', $perm->fresh()->name);
        $log = AuditLog::where('action', 'permission.updated')->firstOrFail();
        $this->assertSame('stage-d.old', $log->metadata['old_name']);
    }

    public function test_detail_pages_resolve_the_record_id_not_the_user_id(): void
    {
        $admin = $this->admin();
        $activity = LoginActivity::create(['event' => 'login_failed', 'email' => 'x@alim.test', 'ip_address' => '10.0.0.1']);
        $audit = AuditLog::create(['user_id' => $admin->id, 'action' => 'role.created']);

        $this->actingAs($admin)
            ->get(route('user.sa.login-activities.show', ['userId' => $admin->id, 'id' => $activity->id]))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('user.sa.audit-logs.show', ['userId' => $admin->id, 'id' => $audit->id]))
            ->assertOk();
    }

    public function test_token_revocation_works_and_is_audited(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $token = $owner->createToken('hp-uji')->accessToken;

        $this->actingAs($admin)
            ->delete(route('user.sa.tokens.sessions.revoke', ['userId' => $admin->id, 'id' => $token->id]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
        $log = AuditLog::where('action', 'token.revoked')->firstOrFail();
        $this->assertSame($owner->id, $log->metadata['owner_id']);
    }

    public function test_failed_job_delete_and_flush_work(): void
    {
        $admin = $this->admin();
        $insert = function () {
            $id = (string) Str::uuid();
            DB::table('failed_jobs')->insert([
                'id' => $id,
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'Uji',
                'failed_at' => now(),
            ]);

            return $id;
        };
        $first = $insert();
        $insert();

        $this->actingAs($admin)
            ->delete(route('user.sa.failed-jobs.destroy', ['userId' => $admin->id, 'id' => $first]))
            ->assertRedirect(route('user.sa.failed-jobs.index', ['userId' => $admin->id]));
        $this->assertSame(1, DB::table('failed_jobs')->count());

        $this->actingAs($admin)
            ->post(route('user.sa.failed-jobs.flush', ['userId' => $admin->id]))
            ->assertRedirect(route('user.sa.failed-jobs.index', ['userId' => $admin->id]));
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'failed_jobs.flushed']);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_active' => true, 'is_system_admin' => true]);
    }
}

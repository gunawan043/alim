<?php

namespace Tests\Feature\Mobile;

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\WaliSantri;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Gerbang "hubungkan anak": wali baru tidak boleh masuk Beranda sebelum
 * punya tautan santri aktif. Aplikasi membaca `requires_child_link` dan
 * `link_summary` dari GET /auth/me.
 */
class WaliLinkGateTest extends TestCase
{
    use RefreshDatabase;

    private function student(): Student
    {
        $workUnit = WorkUnit::factory()->create(['name' => 'Unit Gate', 'is_active' => true]);
        $school = School::factory()->create([
            'name' => 'SMP IT Gate',
            'work_unit_id' => $workUnit->id,
            'is_active' => true,
        ]);

        return Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'name' => 'Ahmad Santri',
            'nisn' => '1234567890',
            'nik' => '5271000000000001',
            'no_kk' => '5271000000000002',
            'gender' => 'L',
            'birth_place' => 'Mataram',
            'birth_date' => '2012-01-01',
            'mother_name' => 'Siti Aisah',
            'status' => 'active',
        ]);
    }

    private function wali(): User
    {
        return User::factory()->create(['is_active' => true, 'is_wali' => true]);
    }

    private function link(User $wali, Student $student, string $status): void
    {
        WaliSantri::create([
            'user_id' => $wali->id,
            'student_id' => $student->id,
            'school_id' => $student->school_id,
            'role' => 'ayah',
            'status' => $status,
            'is_primary' => true,
        ]);
    }

    public function test_newly_registered_wali_must_link_a_child_first(): void
    {
        $register = $this->postJson('/api/mobile/v1/auth/register', [
            'name' => 'Wali Baru',
            'email' => 'wali.baru@example.test',
            'password' => 'Rahasia#2026',
            'password_confirmation' => 'Rahasia#2026',
            'no_hp' => '081234567890',
            'hubungan' => 'ayah',
        ]);
        $register->assertCreated();

        $token = (string) $register->json('data.access_token');

        $this->withToken($token)
            ->getJson('/api/mobile/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.requires_child_link', true)
            ->assertJsonPath('data.link_summary.active', 0)
            ->assertJsonPath('data.link_summary.pending', 0)
            ->assertJsonPath('data.students', []);
    }

    public function test_pending_link_still_requires_linking_but_is_reported(): void
    {
        $wali = $this->wali();
        $this->link($wali, $this->student(), WaliSantri::STATUS_PENDING);
        Sanctum::actingAs($wali, ['*']);

        $this->getJson('/api/mobile/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.requires_child_link', true)
            ->assertJsonPath('data.link_summary.active', 0)
            ->assertJsonPath('data.link_summary.pending', 1);
    }

    public function test_active_link_opens_the_dashboard(): void
    {
        $wali = $this->wali();
        $student = $this->student();
        $this->link($wali, $student, WaliSantri::STATUS_ACTIVE);
        Sanctum::actingAs($wali, ['*']);

        $this->getJson('/api/mobile/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.requires_child_link', false)
            ->assertJsonPath('data.link_summary.active', 1)
            ->assertJsonPath('data.students.0.id', $student->id);
    }

    public function test_unlinked_wali_cannot_read_a_students_data(): void
    {
        $wali = $this->wali();
        $student = $this->student();
        Sanctum::actingAs($wali, ['*']);

        // Tanpa tautan aktif server menolak (403) atau menyembunyikan (404) data santri.
        $status = $this->getJson("/api/mobile/v1/{$wali->id}/wali/raport/{$student->id}/pdf")->status();
        $this->assertContains($status, [403, 404]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryPermit;
use App\Models\DormitoryRoom;
use App\Models\DormitoryStaffAssignment;
use App\Models\DormitoryWing;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DormitoryPermitManualScanTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $dormitory = Dormitory::factory()->create(['is_active' => true]);
        $dormitory->school?->update(['boarding_type' => 'boarding']);
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $wing = DormitoryWing::create([
            'dormitory_id' => $dormitory->id,
            'code' => 'W-01',
            'name' => 'Sayap 01',
            'gender' => 'putra',
        ]);
        $room = DormitoryRoom::create([
            'dormitory_id' => $dormitory->id,
            'wing_id' => $wing->id,
            'code' => 'K-01',
            'name' => 'Kamar 01',
            'gender' => 'putra',
            'capacity' => 10,
            'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $dormitory->school_id,
            'nisn' => '9999300001',
            'name' => 'Santri Massal Manual',
            'gender' => 'L',
            'status' => 'active',
        ]);
        $admin = User::factory()->create([
            'is_system_admin' => true,
            'is_active' => true,
        ]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'Asrama', 'guard_name' => 'web']));
        DormitoryStaffAssignment::create([
            'user_id' => $admin->id,
            'dormitory_id' => $dormitory->id,
            'start_date' => now()->subDay(),
            'status' => 'active',
        ]);

        return [$dormitory, $year, $room, $student, $admin];
    }

    private function makeMassalPending(Dormitory $dormitory, AcademicYear $year, DormitoryRoom $room, Student $student, User $admin): DormitoryPermit
    {
        return DormitoryPermit::create([
            'student_id' => $student->id,
            'dormitory_id' => $dormitory->id,
            'room_id' => $room->id,
            'academic_year_id' => $year->id,
            'permit_type' => 'pulang',
            'destination' => 'Rumah',
            'departure_datetime' => now()->addDay(),
            'expected_return_datetime' => now()->addDays(20),
            'status' => DormitoryPermit::STATUS_PENDING,
            'pickup_authorization_status' => 'approved',
            'pickup_details' => ['massal' => true],
            'companion_name' => 'Ayah Santri',
            'companion_relation' => 'Ayah',
            'created_by' => $admin->id,
        ]);
    }

    public function test_manual_pickup_massal_pending_requires_picker_then_approves_and_records_pickup(): void
    {
        [$dormitory, $year, $room, $student, $admin] = $this->fixture();
        $permit = $this->makeMassalPending($dormitory, $year, $room, $student, $admin);

        $url = route('user.asrama.permits.pickup', [
            'userId' => $admin->id,
            'asramaUuid' => $dormitory->id,
            'permitUuid' => $permit->id,
        ]);

        $this->actingAs($admin)->withSession(['sa_school_id' => $dormitory->school_id]);

        // Tanpa nama penjemput → ditolak, izin tetap pending.
        $this->postJson($url, ['note' => ''])->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame('pending', $permit->fresh()->status);

        // Dengan nama penjemput → disetujui + dicatat keluar dalam satu aksi.
        $this->postJson($url, [
            'picker_name' => 'Paman Santri',
            'picker_relation' => 'Paman',
            'note' => 'Kartu hilang',
        ])->assertOk()->assertJsonPath('success', true);

        $fresh = $permit->fresh();
        $this->assertSame('picked_up', $fresh->status);
        $this->assertNotNull($fresh->pickup_scanned_at);
        $this->assertSame('Paman Santri', $fresh->companion_name);
        $this->assertSame('manual_pickup', $fresh->pickup_details['mode'] ?? null);
    }

    public function test_scan_page_lists_massal_pending_with_manual_button_and_overdue(): void
    {
        [$dormitory, $year, $room, $student, $admin] = $this->fixture();
        $permit = $this->makeMassalPending($dormitory, $year, $room, $student, $admin);

        $this->actingAs($admin)->withSession(['sa_school_id' => $dormitory->school_id]);

        // Default periode "Semua": izin massal yang jadwal keluarnya bukan hari ini tetap tampil.
        $this->get(route('user.asrama.permits.scan', [
            'userId' => $admin->id,
            'asramaUuid' => $dormitory->id,
        ]))->assertOk()
            ->assertDontSee('Catat Manual (Tanpa Scan)')
            ->assertDontSee('manual-lookup-card')
            ->assertSee('Catat Keluar')
            ->assertSee($student->name);

        // Izin overdue (lewat jadwal berangkat, belum keluar) juga muncul di tab Belum Keluar.
        $overdue = DormitoryPermit::create([
            'student_id' => $student->id,
            'dormitory_id' => $dormitory->id,
            'room_id' => $room->id,
            'academic_year_id' => $year->id,
            'permit_type' => 'pulang',
            'departure_datetime' => now()->subDay(),
            'expected_return_datetime' => now()->subHour(),
            'status' => DormitoryPermit::STATUS_OVERDUE,
            'created_by' => $admin->id,
        ]);
        $this->get(route('user.asrama.permits.scan', [
            'userId' => $admin->id,
            'asramaUuid' => $dormitory->id,
        ]))->assertOk()->assertSee($overdue->id);
    }

    public function test_late_confirm_from_sedang_di_luar_marks_late_return_without_penalty(): void
    {
        [$dormitory, $year, $room, $student, $admin] = $this->fixture();
        $permit = $this->makeMassalPending($dormitory, $year, $room, $student, $admin);
        $permit->forceFill([
            'status' => DormitoryPermit::STATUS_PICKED_UP,
            'pickup_scanned_at' => now()->subHours(5),
            'expected_return_datetime' => now()->subHour(),
        ])->save();

        $this->actingAs($admin)->withSession(['sa_school_id' => $dormitory->school_id]);

        $this->get(route('user.asrama.permits.scan', [
            'userId' => $admin->id,
            'asramaUuid' => $dormitory->id,
        ]))->assertOk()->assertSee('Konfirmasi Terlambat');

        $this->postJson(route('user.asrama.permits.update-status', [
            'userId' => $admin->id,
            'asramaUuid' => $dormitory->id,
            'permitUuid' => $permit->id,
        ]), [
            'status' => 'late_return',
            'note' => 'Orang tua mengonfirmasi terlambat',
        ])->assertOk()->assertJsonPath('success', true);

        $fresh = $permit->fresh();
        $this->assertSame('late_return', $fresh->status);
        $this->assertTrue($fresh->pickup_details['late_return_confirmed'] ?? false);
        $this->assertSame($admin->id, $fresh->late_return_confirmed_by);
    }
}

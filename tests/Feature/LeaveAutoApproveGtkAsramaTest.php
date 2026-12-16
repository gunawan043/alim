<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryLeavePolicy;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryStaffAssignment;
use App\Models\DormitoryWing;
use App\Models\GtkProfile;
use App\Models\PermitType;
use App\Models\Student;
use App\Models\User;
use App\Services\Boarding\LeaveWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveAutoApproveGtkAsramaTest extends TestCase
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
            'capacity' => 20,
            'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $dormitory->school_id,
            'nisn' => '9988300001',
            'name' => 'Santri Uji Auto Approve',
            'gender' => 'L',
            'status' => 'active',
        ]);
        DormitoryResident::create([
            'dormitory_id' => $dormitory->id,
            'student_id' => $student->id,
            'room_id' => $room->id,
            'academic_year_id' => $year->id,
            'check_in_date' => now()->subMonth()->toDateString(),
            'is_active' => true,
        ]);

        PermitType::firstOrCreate(
            ['code' => 'berobat'],
            ['label' => 'Izin Berobat', 'category' => 'special', 'is_active' => true]
        );

        DormitoryLeavePolicy::create([
            'dormitory_id' => $dormitory->id,
            'permit_type' => 'berobat',
            'is_enabled' => true,
            'requires_approval' => true,
            'auto_approve_gtk' => true,
            'auto_approve_kepala_asrama' => false,
        ]);

        return [$dormitory, $year, $student, $room];
    }

    private function submitBerobat(Dormitory $dormitory, AcademicYear $year, Student $student, User $creator, string $roomId): DormitoryPermit
    {
        return app(LeaveWorkflowService::class)->submit([
            'student_id' => $student->id,
            'room_id' => $roomId,
            'permit_type' => 'berobat',
            'departure_datetime' => now()->addHour()->format('Y-m-d H:i:s'),
            'expected_return_datetime' => now()->addHours(5)->format('Y-m-d H:i:s'),
            'guardian_consent_confirmed' => true,
            'created_by' => $creator->id,
        ], $dormitory->id, $year->id);
    }

    public function test_gtk_asrama_auto_approve_izin_khusus(): void
    {
        [$dormitory, $year, $student, $room] = $this->fixture();
        $gtk = User::factory()->create();
        GtkProfile::create(['user_id' => $gtk->id]);
        DormitoryStaffAssignment::create([
            'user_id' => $gtk->id,
            'dormitory_id' => $dormitory->id,
            'status' => 'active',
            'position' => 'staf_asrama',
            'start_date' => now()->subWeek()->toDateString(),
        ]);

        $permit = $this->submitBerobat($dormitory, $year, $student, $gtk, $room->id);

        $permit->refresh();
        $this->assertSame('approved', $permit->status);
    }

    public function test_gtk_di_luar_asrama_tidak_auto_approve(): void
    {
        [$dormitory, $year, $student, $room] = $this->fixture();
        $otherDorm = Dormitory::factory()->create(['is_active' => true]);
        $gtk = User::factory()->create();
        GtkProfile::create(['user_id' => $gtk->id]);
        DormitoryStaffAssignment::create([
            'user_id' => $gtk->id,
            'dormitory_id' => $otherDorm->id,
            'status' => 'active',
            'position' => 'staf_asrama',
            'start_date' => now()->subWeek()->toDateString(),
        ]);

        $permit = $this->submitBerobat($dormitory, $year, $student, $gtk, $room->id);

        $this->assertSame('pending', $permit->fresh()->status);
    }
}

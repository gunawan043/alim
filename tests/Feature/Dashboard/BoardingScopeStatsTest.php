<?php

namespace Tests\Feature\Dashboard;

use App\Models\AcademicYear;
use App\Models\Student;
use App\Services\Dashboard\DashboardAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * KPI asrama mengikuti tugas pengguna: kepala/staf melihat asramanya,
 * wali kamar hanya kamar binaannya.
 */
class BoardingScopeStatsTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    private string $yearId = '';

    private function room(string $dormitoryId): string
    {
        $wingId = (string) Str::uuid();
        DB::table('dormitory_wings')->insert(['id' => $wingId, 'dormitory_id' => $dormitoryId, 'code' => 'W-'.Str::random(4), 'name' => 'Gedung', 'gender' => 'putra', 'created_at' => now(), 'updated_at' => now()]);

        $id = (string) Str::uuid();
        DB::table('dormitory_rooms')->insert(['id' => $id, 'dormitory_id' => $dormitoryId, 'wing_id' => $wingId, 'code' => 'R-'.Str::random(5), 'name' => 'Kamar', 'gender' => 'putra', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function residents(string $schoolId, string $dormitoryId, string $roomId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $student = Student::withoutGlobalScopes()->create([
                'school_id' => $schoolId, 'name' => 'Santri '.Str::random(4), 'gender' => 'L', 'status' => 'active',
                'nisn' => (string) random_int(1000000000, 9999999999),
            ]);
            DB::table('dormitory_residents')->insert([
                'id' => (string) Str::uuid(), 'student_id' => $student->id, 'room_id' => $roomId,
                'dormitory_id' => $dormitoryId, 'academic_year_id' => $this->yearId,
                'check_in_date' => now()->toDateString(), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_stats_follow_dormitory_and_room_scope(): void
    {
        $school = $this->makeSchool();
        $this->yearId = AcademicYear::create(['name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true, 'start_date' => '2026-07-01', 'end_date' => '2027-06-30'])->id;
        $dormA = (string) Str::uuid();
        $dormB = (string) Str::uuid();
        foreach ([$dormA => 'A', $dormB => 'B'] as $id => $code) {
            DB::table('dormitories')->insert(['id' => $id, 'work_unit_id' => $school->work_unit_id, 'school_id' => $school->id, 'code' => 'D-'.$code, 'name' => 'Asrama '.$code, 'gender' => 'putra', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $roomA1 = $this->room($dormA);
        $roomA2 = $this->room($dormA);
        $roomB1 = $this->room($dormB);
        $this->residents($school->id, $dormA, $roomA1, 3);
        $this->residents($school->id, $dormA, $roomA2, 2);
        $this->residents($school->id, $dormB, $roomB1, 4);

        $service = app(DashboardAnalyticsService::class);

        $all = $service->boardingStats([$school->id]);
        $dormitory = $service->boardingStats([$school->id], [$dormA]);
        $room = $service->boardingStats([$school->id], [$dormA], [$roomA1]);

        $this->assertSame(9, $all['santri']);
        $this->assertSame('school', $all['scope']);
        $this->assertSame(5, $dormitory['santri']);
        $this->assertSame(2, $dormitory['kamar']);
        $this->assertSame(3, $room['santri']);
        $this->assertSame(1, $room['kamar']);
        $this->assertSame('room', $room['scope']);
    }
}

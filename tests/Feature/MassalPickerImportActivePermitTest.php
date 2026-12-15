<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Models\Student;
use App\Models\User;
use App\Services\Dormitory\MassalPickerImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MassalPickerImportActivePermitTest extends TestCase
{
    use RefreshDatabase;

    private function makeDormitoryWithStudents(): array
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

        $makeStudent = function (string $nisn, string $name) use ($dormitory, $year, $room) {
            $student = Student::create([
                'school_id' => $dormitory->school_id,
                'nisn' => $nisn,
                'name' => $name,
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

            return $student;
        };

        return [$dormitory, $room, $year, $makeStudent];
    }

    public function test_preview_maps_student_with_active_non_massal_permit_to_that_permit_and_saves_picker(): void
    {
        [$dormitory, $room, $year, $makeStudent] = $this->makeDormitoryWithStudents();
        $student = $makeStudent('9988200001', 'Santri Izin Berobat');

        $creator = User::factory()->create();
        $berobat = DormitoryPermit::create([
            'created_by' => $creator->id,
            'student_id' => $student->id,
            'dormitory_id' => $dormitory->id,
            'room_id' => $room->id,
            'academic_year_id' => $year->id,
            'permit_type' => 'berobat',
            'destination' => 'Klinik',
            'purpose' => 'Berobat',
            'departure_datetime' => now()->subHour(),
            'expected_return_datetime' => now()->addHour(),
            'status' => DormitoryPermit::STATUS_OVERDUE,
            'pickup_authorization_status' => 'pending',
        ]);

        $service = new MassalPickerImportService;

        $plan = $service->plan([
            [
                '_row' => 2,
                'nama_santri' => 'Santri Izin Berobat',
                'kelas_kamar' => 'X',
                'nama_penjemput' => 'Bapak Penjemput',
                'no_hp' => '081200000001',
                'hubungan' => 'Ayah',
            ],
        ], $dormitory->id, $year->id);

        $row = $plan['rows'][0];
        $this->assertSame('ok', $row['status']);
        $this->assertSame($berobat->id, $row['permit_id']);
        $this->assertStringContainsString('masih punya izin Berobat belum selesai', $row['message']);
        // Santri tidak dibuatkan izin massal baru — langsung dipetakan ke izin aktif.
        $this->assertSame(0, $plan['summary']['new']);
        $this->assertSame(1, $plan['summary']['ok']);

        $result = $service->commit($plan['rows'], $dormitory->id);
        $this->assertSame(1, $result['saved']);
        $this->assertSame(0, $result['created']);
        $this->assertSame([], $result['failed']);

        $berobat->refresh();
        $this->assertSame('Bapak Penjemput', $berobat->companion_name);
        $this->assertSame('approved', $berobat->pickup_authorization_status);
        $this->assertFalse($berobat->isMassal());
        $this->assertSame(1, DormitoryPermit::where('student_id', $student->id)->count());
    }
}

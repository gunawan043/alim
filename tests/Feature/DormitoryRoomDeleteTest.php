<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryRoomMove;
use App\Models\DormitoryWing;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Hapus kamar asrama: kamar yang punya riwayat mutasi (dormitory_room_moves)
 * dan penghuni tetap bisa dihapus — riwayat mutasi tidak hilang, hanya
 * rujukan kamarnya dikosongkan.
 */
class DormitoryRoomDeleteTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Dormitory $dormitory;

    private DormitoryWing $wing;

    private DormitoryRoom $room;

    private Student $santri;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function ($table) {
                $table->uuid('id')->primary();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Asrama', 'code' => 'UU-ASR',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create(['work_unit_id' => $workUnitId, 'npsn' => '92000111', 'name' => 'Sekolah Asrama', 'boarding_type' => 'boarding']);

        $this->dormitory = Dormitory::create([
            'work_unit_id' => $workUnitId, 'school_id' => $this->school->id,
            'code' => 'ASR-PA', 'name' => 'Asrama Putra', 'gender' => 'putra',
        ]);

        $this->wing = DormitoryWing::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'code' => 'GD-PA-01', 'name' => 'Abu Bakar As Siddiq — Lantai 1', 'floor' => 1, 'gender' => 'putra',
        ]);

        $this->room = DormitoryRoom::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'wing_id' => $this->wing->id, 'code' => 'GD-PA-0102', 'name' => '0102',
            'gender' => 'putra', 'capacity' => 24,
        ]);

        AcademicYear::create([
            'id' => (string) Str::uuid(), 'name' => '2026/2027', 'semester' => 'ganjil',
            'is_active' => true, 'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->santri = Student::create([
            'id' => (string) Str::uuid(), 'school_id' => $this->school->id,
            'nisn' => '2220000001', 'name' => 'Ahmad Fauzi', 'gender' => 'L', 'status' => 'active',
            'boarding_status' => 'boarding',
        ]);

        $this->admin = User::create([
            'id' => (string) Str::uuid(), 'name' => 'Admin Asrama', 'email' => 'admin@example.test',
            'password' => bcrypt('x'), 'is_system_admin' => true,
        ]);
    }

    private function addMove(): DormitoryRoomMove
    {
        return DormitoryRoomMove::forceCreate([
            'id' => (string) Str::uuid(),
            'student_id' => $this->santri->id,
            'from_room_id' => $this->room->id,
            'to_room_id' => $this->room->id,
            'dormitory_id' => $this->dormitory->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'move_date' => '2026-12-16',
            'move_type' => 'rotasi',
            'approval_status' => 'approved',
        ]);
    }

    public function test_hapus_kamar_dengan_riwayat_mutasi_dan_penghuni_tidak_500(): void
    {
        $this->addMove();

        DormitoryResident::create([
            'id' => (string) Str::uuid(),
            'student_id' => $this->santri->id,
            'room_id' => $this->room->id,
            'dormitory_id' => $this->dormitory->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'is_active' => true,
            'check_in_date' => '2026-07-01',
        ]);

        $this->actingAs($this->admin)
            ->delete(route('user.asrama.rooms.destroy', [
                'userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id, 'roomUuid' => $this->room->id,
            ]))
            ->assertRedirect(route('user.asrama.rooms.index', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]));

        $this->assertNull(DormitoryRoom::find($this->room->id), 'Kamar terhapus.');

        // Riwayat mutasi tetap ada; rujukan kamarnya dikosongkan.
        $move = DormitoryRoomMove::where('student_id', $this->santri->id)->first();
        $this->assertNotNull($move, 'Riwayat mutasi tidak ikut terhapus.');
        $this->assertNull($move->from_room_id);
        $this->assertNull($move->to_room_id);
        $this->assertSame('approved', $move->approval_status);

        // Penghuni kamar ikut terhapus (FK cascade), bukan 500.
        $this->assertSame(0, DormitoryResident::where('room_id', $this->room->id)->count());
    }

    public function test_hapus_kamar_tanpa_riwayat_tetap_berhasil(): void
    {
        $this->actingAs($this->admin)
            ->delete(route('user.asrama.rooms.destroy', [
                'userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id, 'roomUuid' => $this->room->id,
            ]))
            ->assertRedirect();

        $this->assertNull(DormitoryRoom::find($this->room->id));
    }
}

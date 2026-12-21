<?php

namespace Tests\Feature\Mobile;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryDataConsent;
use App\Models\DormitoryLeavePolicy;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentMahrom;
use App\Models\User;
use App\Models\WaliSantri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verify the new Mahrom management integrates correctly with the
 * existing visit-permit / visit flows. Inactive mahrom must be rejected.
 */
class MobileMahromIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function createSchool(): School
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Test',
            'code' => 'WU-'.Str::random(8),
        ]);

        $schoolId = (string) Str::uuid();
        DB::table('schools')->insert([
            'id' => $schoolId,
            'work_unit_id' => $workUnitId,
            'npsn' => (string) random_int(10000000, 99999999),
            'name' => 'Sekolah Test',
            'school_status' => 'negeri',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return School::find($schoolId);
    }

    private function createWali(): User
    {
        return User::factory()->create([
            'is_wali' => true,
            'is_active' => true,
        ]);
    }

    private function createStudent(School $school): Student
    {
        $uniq = str_pad((string) random_int(1, 99999999), 10, '0', STR_PAD_LEFT);

        return Student::create([
            'school_id' => $school->id,
            'name' => 'Fulan',
            'nik' => '710201'.$uniq,
            'nisn' => $uniq,
            'gender' => 'L',
            'status' => 'active',
            'birth_place' => 'Jakarta',
            'birth_date' => now()->subYears(15),
        ]);
    }

    private function linkWali(User $wali, Student $student): void
    {
        WaliSantri::create([
            'user_id' => $wali->id,
            'student_id' => $student->id,
            'school_id' => $student->school_id,
            'role' => 'ayah',
            'is_primary' => true,
            'status' => WaliSantri::STATUS_ACTIVE,
        ]);
    }

    private function asWali(User $user): void
    {
        Sanctum::actingAs($user, ['*'], 'sanctum');
        config(['auth.defaults.guard' => 'sanctum']);
        app()->refresh('auth', app()['auth'], 'guards');
    }

    private function createResident(Student $student): DormitoryResident
    {
        $dorm = Dormitory::create([
            'work_unit_id' => $student->school?->work_unit_id,
            'school_id' => $student->school_id,
            'name' => 'Asrama A',
            'code' => 'A-'.Str::random(4),
            'gender' => 'putra',
        ]);

        $wing = DormitoryWing::create([
            'dormitory_id' => $dorm->id,
            'name' => 'Gedung A',
            'code' => 'A-'.Str::random(4),
            'gender' => 'putra',
        ]);

        $room = DormitoryRoom::create([
            'dormitory_id' => $dorm->id,
            'wing_id' => $wing->id,
            'name' => '101',
            'code' => '101',
            'gender' => 'putra',
            'capacity' => 4,
        ]);

        $ay = AcademicYear::create([
            'id' => (string) Str::uuid(),
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        DormitoryDataConsent::create([
            'student_id' => $student->id,
            'dormitory_id' => $dorm->id,
            'guardian_name' => 'Wali Uji',
            'relationship' => 'ayah',
            'consent_version' => 'v1',
            'consented_at' => now(),
        ]);

        return DormitoryResident::create([
            'student_id' => $student->id,
            'dormitory_id' => $dorm->id,
            'room_id' => $room->id,
            'academic_year_id' => $ay->id,
            'check_in_date' => now()->subMonths(2)->format('Y-m-d'),
            'is_active' => true,
        ]);
    }

    public function test_visit_permit_rejects_inactive_mahrom(): void
    {
        $wali = $this->createWali();
        $school = $this->createSchool();
        $stu = $this->createStudent($school);
        $this->linkWali($wali, $stu);
        $this->createResident($stu);
        $this->asWali($wali);

        $mahrom = StudentMahrom::create([
            'student_id' => $stu->id,
            'name' => 'Inactive Mahrom',
            'relationship' => 'ayah',
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/mobile/v1/dormitory/permit', [
            'student_id' => $stu->id,
            'permit_type' => 'pulang',
            'destination' => 'Rumah',
            'purpose' => 'Libur keluarga',
            'departure_datetime' => now()->addDay()->toDateTimeString(),
            'expected_return_datetime' => now()->addDays(3)->toDateTimeString(),
            'mahrom_id' => $mahrom->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'MAHROM_INACTIVE');
    }

    public function test_visit_permit_rejects_mahrom_from_other_student(): void
    {
        $wali = $this->createWali();
        $school = $this->createSchool();
        $stu = $this->createStudent($school);
        $this->linkWali($wali, $stu);
        $this->createResident($stu);
        $this->asWali($wali);

        $other = $this->createStudent($school);
        $mahrom = StudentMahrom::create([
            'student_id' => $other->id,
            'name' => 'Other Mahrom',
            'relationship' => 'ayah',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/mobile/v1/dormitory/permit', [
            'student_id' => $stu->id,
            'permit_type' => 'pulang',
            'destination' => 'Rumah',
            'purpose' => 'Libur keluarga',
            'departure_datetime' => now()->addDay()->toDateTimeString(),
            'expected_return_datetime' => now()->addDays(3)->toDateTimeString(),
            'mahrom_id' => $mahrom->id,
        ]);

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'MAHROM_NOT_FOUND');
    }

    public function test_visit_permit_accepts_active_mahrom(): void
    {
        $wali = $this->createWali();
        $school = $this->createSchool();
        $stu = $this->createStudent($school);
        $this->linkWali($wali, $stu);
        $this->createResident($stu);
        $this->asWali($wali);

        $mahrom = StudentMahrom::create([
            'student_id' => $stu->id,
            'name' => 'Active Mahrom',
            'relationship' => 'ayah',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/mobile/v1/dormitory/permit', [
            'student_id' => $stu->id,
            'permit_type' => 'pulang',
            'destination' => 'Rumah',
            'purpose' => 'Libur keluarga',
            'departure_datetime' => now()->addDay()->toDateTimeString(),
            'expected_return_datetime' => now()->addDays(3)->toDateTimeString(),
            'mahrom_id' => $mahrom->id,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);
    }

    private function pickupScenario(): array
    {
        $wali = $this->createWali();
        $student = $this->createStudent($this->createSchool());
        $this->linkWali($wali, $student);
        $this->createResident($student);
        $this->asWali($wali);

        return [
            'student_id' => $student->id,
            'permit_type' => 'pulang',
            'destination' => 'Rumah',
            'purpose' => 'Libur keluarga',
            'departure_datetime' => now()->addDay()->toDateTimeString(),
            'expected_return_datetime' => now()->addDays(2)->toDateTimeString(),
            'companion_name' => 'Penjemput',
            'companion_relation' => 'Kerabat',
            'companion_phone' => '081234567890',
            'companion_is_mahrom' => true,
        ];
    }

    public function test_monthly_limit_counts_completed_returns_and_resets_next_month(): void
    {
        $payload = $this->pickupScenario();
        $dormitory = DormitoryResident::where('student_id', $payload['student_id'])->value('dormitory_id');
        DormitoryLeavePolicy::updateOrCreate(
            ['dormitory_id' => $dormitory, 'permit_type' => 'pulang'],
            ['is_enabled' => true, 'quota_per_month' => 1, 'pulang_quota' => 1, 'pulang_quota_period' => 'monthly'],
        );
        $url = '/api/mobile/v1/dormitory/permit';
        $this->postJson($url, $payload)->assertCreated();
        DormitoryPermit::query()->update(['status' => 'returned']);
        $this->postJson($url, $payload)->assertUnprocessable();
        $start = now()->addDay()->startOfMonth()->addMonth()->addDays(2);
        $payload['departure_datetime'] = $start->toDateTimeString();
        $payload['expected_return_datetime'] = $start->copy()->addDay()->toDateTimeString();
        $this->postJson($url, $payload)->assertCreated();
    }

    public function test_manual_pickup_requires_review_and_duplicate_is_refused(): void
    {
        $payload = $this->pickupScenario();
        StudentMahrom::create([
            'student_id' => $payload['student_id'],
            'name' => 'Penjemput',
            'relationship' => 'ayah',
            'is_active' => true,
        ]);
        $url = '/api/mobile/v1/dormitory/permit';
        $this->postJson($url, $payload)->assertCreated();
        $permit = DormitoryPermit::firstOrFail();
        $this->assertSame('pending', $permit->pickup_authorization_status);
        $this->assertSame('pending', $permit->status);
        $this->assertFalse($permit->companion_is_mahrom);
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertSame(1, DormitoryPermit::count());
    }

    public function test_card_is_limited_to_correct_student_with_valid_pickup_and_token(): void
    {
        $payload = $this->pickupScenario();
        $this->postJson('/api/mobile/v1/dormitory/permit', $payload)->assertCreated();
        $permit = DormitoryPermit::firstOrFail();
        $url = '/api/mobile/v1/dormitory-permits?student_id=';
        $this->getJson($url.Str::uuid())->assertOk()->assertJsonCount(0, 'data.permits');
        $url .= $payload['student_id'];
        $permit->update(['status' => 'approved']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.permits.0.scan_token', null);
        $permit->update(['pickup_authorization_status' => 'approved']);
        $card = $this->getJson($url)->assertOk()->json('data.permits.0');
        $this->assertNotEmpty($card['scan_token']);
        $this->assertNotEmpty($card['scan_token_expires_at']);
        $permit->refresh()->update(['scan_token_expires_at' => now()->subMinute()]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.permits.0.scan_token', null);
        $permit->refresh()->update(['scan_token_expires_at' => now()->addHour(), 'scan_token_revoked_at' => now()]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.permits.0.scan_token', null);
    }

    public function test_revoked_data_consent_blocks_mobile_submission_when_required(): void
    {
        $payload = $this->pickupScenario();
        config(['asrama.consent_required' => true]);
        DormitoryDataConsent::query()->update(['revoked_at' => now()]);
        $this->postJson('/api/mobile/v1/dormitory/permit', $payload)->assertUnprocessable();
        $this->assertSame(0, DormitoryPermit::count());
    }

    public function test_medical_permission_needs_uks_approval(): void
    {
        $payload = $this->pickupScenario();
        $payload['permit_type'] = 'sakit';
        $this->postJson('/api/mobile/v1/dormitory/permit', $payload)->assertUnprocessable();
        $this->assertSame(0, DormitoryPermit::count());
    }

    public function test_additional_mobile_types_are_accepted_by_the_workflow(): void
    {
        $payload = $this->pickupScenario();
        foreach (['musibah', 'walimah_keluarga', 'haji_umrah', 'wisuda_keluarga', 'keperluan_penting'] as $type) {
            $payload['permit_type'] = $type;
            $this->postJson('/api/mobile/v1/dormitory/permit', $payload)->assertCreated();
            DormitoryPermit::where('permit_type', $type)->update(['status' => 'cancelled']);
        }
    }

    public function test_visit_log_rejects_inactive_mahrom(): void
    {
        $wali = $this->createWali();
        $school = $this->createSchool();
        $stu = $this->createStudent($school);
        $this->linkWali($wali, $stu);
        $this->createResident($stu);
        $this->asWali($wali);

        $mahrom = StudentMahrom::create([
            'student_id' => $stu->id,
            'name' => 'Inactive Mahrom',
            'relationship' => 'ayah',
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/mobile/v1/dormitory/visit', [
            'student_id' => $stu->id,
            'visitor_name' => 'Visitor',
            'visitor_phone' => '081234567890',
            'visitor_relationship' => 'mahrom',
            'purpose' => 'menjenguk',
            'expected_arrival_datetime' => now()->addHour()->toDateTimeString(),
            'departure_datetime' => now()->addHours(2)->toDateTimeString(),
            'mahrom_id' => $mahrom->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'MAHROM_INACTIVE');
    }

    public function test_visit_log_accepts_active_mahrom(): void
    {
        $wali = $this->createWali();
        $school = $this->createSchool();
        $stu = $this->createStudent($school);
        $this->linkWali($wali, $stu);
        $this->createResident($stu);
        $this->asWali($wali);

        $mahrom = StudentMahrom::create([
            'student_id' => $stu->id,
            'name' => 'Active Mahrom',
            'relationship' => 'ayah',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/mobile/v1/dormitory/visit', [
            'student_id' => $stu->id,
            'visitor_name' => 'Visitor',
            'visitor_phone' => '081234567890',
            'visitor_relationship' => 'mahrom',
            'purpose' => 'menjenguk',
            'expected_arrival_datetime' => now()->addHour()->toDateTimeString(),
            'departure_datetime' => now()->addHours(2)->toDateTimeString(),
            'mahrom_id' => $mahrom->id,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);
    }
}

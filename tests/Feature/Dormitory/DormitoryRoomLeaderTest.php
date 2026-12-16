<?php

declare(strict_types=1);

namespace Tests\Feature\Dormitory;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ketua kamar:
 *  - boleh berasal dari satuan pendidikan lain (wizard cari nama);
 *  - ketua otomatis menjadi penghuni kamar (memakai ranjang);
 *  - satu kamar boleh punya lebih dari satu ketua;
 *  - Tarik Data Santri tetap TIDAK menampilkan santri satuan pendidikan lain.
 */
class DormitoryRoomLeaderTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private Dormitory $dormitory;

    private DormitoryRoom $room;

    private User $admin;

    private AcademicYear $academicYear;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Leader', 'code' => 'UU-LEADER',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '77000001',
            'name' => 'Sekolah Asrama',
            'boarding_type' => 'boarding',
        ]);

        $this->otherSchool = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '77000002',
            'name' => 'Sekolah Lain',
            'boarding_type' => 'boarding',
        ]);

        $this->academicYear = AcademicYear::create([
            'id' => (string) Str::uuid(),
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $this->dormitory = Dormitory::create([
            'work_unit_id' => $workUnitId, 'school_id' => $this->school->id,
            'code' => 'ASR-LEADER', 'name' => 'Asrama Ketua', 'gender' => 'putra',
        ]);

        $wing = DormitoryWing::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'code' => 'WL', 'name' => 'Sayap Ketua', 'gender' => 'putra',
        ]);

        $this->room = DormitoryRoom::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'wing_id' => $wing->id, 'code' => 'RL1', 'name' => 'Kamar Ketua 1',
            'gender' => 'putra', 'capacity' => 4,
        ]);

        $this->admin = User::factory()->create([
            'is_system_admin' => true,
            'is_active' => true,
        ]);
    }

    private function makeStudent(string $name, School $school, string $gender = 'L', string $nisn = '0000000001'): Student
    {
        return Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'nisn' => $nisn,
            'name' => $name,
            'gender' => $gender,
            'status' => 'active',
            'boarding_status' => 'boarding',
        ]);
    }

    private function candidatesUrl(): string
    {
        return route('user.asrama.api.rooms.leader-candidates', [
            'userId' => $this->admin->id,
            'asramaUuid' => $this->dormitory->id,
            'roomUuid' => $this->room->id,
        ]);
    }

    private function assignUrl(): string
    {
        return route('user.asrama.api.rooms.assign-leader', [
            'userId' => $this->admin->id,
            'asramaUuid' => $this->dormitory->id,
            'roomUuid' => $this->room->id,
        ]);
    }

    public function test_wizard_menawarkan_santri_satuan_pendidikan_lain_saja(): void
    {
        $this->makeStudent('Ahmad Lain', $this->otherSchool, 'L', '8800000001');
        $this->makeStudent('Ahmad Sendiri', $this->school, 'L', '8800000002');

        $response = $this->actingAs($this->admin)->getJson($this->candidatesUrl().'?q=Ahmad');

        $response->assertOk()->assertJsonPath('success', true);

        $names = collect($response->json('students'))->pluck('name');

        $this->assertContains('Ahmad Lain', $names);
        $this->assertNotContains('Ahmad Sendiri', $names, 'Santri satuan pendidikan asrama ini masuk lewat Tarik Data, bukan wizard ketua.');
    }

    public function test_wizard_tetap_menemukan_ketua_saat_pengguna_punya_konteks_sekolah(): void
    {
        $this->makeStudent('Ahmad Lain', $this->otherSchool, 'L', '8800000003');

        // Simulasikan middleware konteks sekolah (mis. kepala asrama dengan sekolah konteks = sekolah asrama).
        $this->withMiddleware();
        $this->app->instance('request', tap(request(), fn ($r) => $r->attributes->set('schoolContextId', $this->school->id)));

        $names = collect(
            $this->actingAs($this->admin)->getJson($this->candidatesUrl().'?q=Ahmad')->json('students')
        )->pluck('name');

        $this->assertContains('Ahmad Lain', $names);
    }

    public function test_wizard_menjaga_gender_asrama(): void
    {
        $this->makeStudent('Bunga Lain', $this->otherSchool, 'L', '8800000011');
        $this->makeStudent('Bungan Lain', $this->otherSchool, 'P', '8800000012');

        $names = collect(
            $this->actingAs($this->admin)->getJson($this->candidatesUrl().'?q=Bung')->json('students')
        )->pluck('name');

        $this->assertContains('Bunga Lain', $names);
        $this->assertNotContains('Bungan Lain', $names, 'Asrama putra tidak boleh menawarkan santri putri.');
    }

    public function test_ketua_yang_sudah_di_kamar_lain_dipindahkan_ke_kamar_ini(): void
    {
        $lain = DormitoryRoom::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'wing_id' => $this->room->wing_id, 'code' => 'RL2', 'name' => 'Kamar Ketua 2',
            'gender' => 'putra', 'capacity' => 4,
        ]);

        $santri = $this->makeStudent('Indra Pindah', $this->otherSchool, 'L', '8800000081');

        $lama = DormitoryResident::create([
            'student_id' => $santri->id,
            'room_id' => $lain->id,
            'dormitory_id' => $this->dormitory->id,
            'academic_year_id' => $this->academicYear->id,
            'bed_number' => 1,
            'is_active' => true,
            'check_in_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->admin)
            ->postJson($this->assignUrl(), ['student_id' => $santri->id])
            ->assertOk()
            ->assertJsonPath('success', true);

        $lama->refresh();
        $this->assertSame($this->room->id, $lama->room_id, 'Ketua harus pindah ke kamar tujuan.');
        $this->assertTrue((bool) $lama->is_room_leader);
        $this->assertSame(1, DormitoryResident::where('student_id', $santri->id)->where('is_active', true)->count(), 'Tidak boleh ada dua baris penghuni aktif.');

        // Jejak mutasi tercatat dari kamar asal ke kamar tujuan.
        $this->assertDatabaseHas('dormitory_room_moves', [
            'student_id' => $santri->id,
            'from_room_id' => $lain->id,
            'to_room_id' => $this->room->id,
            'approval_status' => 'approved',
        ]);
    }

    public function test_ketua_yang_sudah_di_asrama_lain_dipindahkan_ke_asrama_ini(): void
    {
        $asramaLain = Dormitory::create([
            'work_unit_id' => $this->dormitory->work_unit_id, 'school_id' => $this->otherSchool->id,
            'code' => 'ASR-LAIN-LEADER', 'name' => 'Asrama Lain Ketua', 'gender' => 'putra',
        ]);
        $wingLain = DormitoryWing::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $asramaLain->id,
            'code' => 'AO', 'name' => 'Sayap Asal', 'gender' => 'putra',
        ]);
        $kamarLain = DormitoryRoom::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $asramaLain->id,
            'wing_id' => $wingLain->id, 'code' => 'AO1', 'name' => 'Kamar Asal',
            'gender' => 'putra', 'capacity' => 4,
        ]);

        $santri = $this->makeStudent('Joko Lintas Asrama', $this->otherSchool, 'L', '8800000091');

        DormitoryResident::create([
            'student_id' => $santri->id,
            'room_id' => $kamarLain->id,
            'dormitory_id' => $asramaLain->id,
            'academic_year_id' => $this->academicYear->id,
            'bed_number' => 1,
            'is_active' => true,
            'check_in_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->admin)
            ->postJson($this->assignUrl(), ['student_id' => $santri->id])
            ->assertOk()
            ->assertJsonPath('success', true);

        $pindahan = DormitoryResident::where('student_id', $santri->id)->where('is_active', true)->firstOrFail();

        $this->assertSame($this->dormitory->id, $pindahan->dormitory_id);
        $this->assertSame($this->room->id, $pindahan->room_id);
        $this->assertTrue((bool) $pindahan->is_room_leader);
        $this->assertSame(1, DormitoryResident::where('student_id', $santri->id)->where('is_active', true)->count());

        $this->assertDatabaseHas('dormitory_room_moves', [
            'student_id' => $santri->id,
            'from_room_id' => $kamarLain->id,
            'to_room_id' => $this->room->id,
            'dormitory_id' => $this->dormitory->id,
            'approval_status' => 'approved',
        ]);
    }

    public function test_ketua_yang_sudah_di_kamar_ini_tidak_membuat_mutasi(): void
    {
        $ketua = $this->makeStudent('Kurnia Tetap', $this->otherSchool, 'L', '8800000101');
        $this->actingAs($this->admin)->postJson($this->assignUrl(), ['student_id' => $ketua->id])->assertOk();

        // Tetapkan ulang: status ketua tetap, tanpa jejak mutasi.
        $this->actingAs($this->admin)->postJson($this->assignUrl(), ['student_id' => $ketua->id])->assertOk();

        $this->assertSame(0, \App\Models\DormitoryRoomMove::where('student_id', $ketua->id)->count());
        $this->assertSame(1, DormitoryResident::where('room_id', $this->room->id)->where('is_active', true)->count());
    }

    public function test_ketua_dari_satuan_pendidikan_lain_otomatis_menjadi_penghuni(): void
    {
        $ketua = $this->makeStudent('Cahya Lintas', $this->otherSchool, 'L', '8800000021');

        $this->actingAs($this->admin)
            ->postJson($this->assignUrl(), ['student_id' => $ketua->id])
            ->assertOk()
            ->assertJsonPath('success', true);

        $resident = DormitoryResident::where('student_id', $ketua->id)->where('is_active', true)->first();

        $this->assertNotNull($resident, 'Ketua harus tercatat sebagai penghuni kamar.');
        $this->assertSame($this->room->id, $resident->room_id);
        $this->assertSame($this->dormitory->id, $resident->dormitory_id);
        $this->assertTrue((bool) $resident->is_room_leader);
        $this->assertNotNull($resident->bed_number, 'Ketua harus mendapat ranjang.');
    }

    public function test_satu_kamar_boleh_punya_lebih_dari_satu_ketua(): void
    {
        $satu = $this->makeStudent('Daffa Satu', $this->otherSchool, 'L', '8800000031');
        $dua = $this->makeStudent('Daffa Dua', $this->otherSchool, 'L', '8800000032');

        $this->actingAs($this->admin)->postJson($this->assignUrl(), ['student_id' => $satu->id])->assertOk();
        $this->actingAs($this->admin)->postJson($this->assignUrl(), ['student_id' => $dua->id])->assertOk();

        $leaderCount = DormitoryResident::where('room_id', $this->room->id)
            ->where('is_active', true)
            ->where('is_room_leader', true)
            ->count();

        $this->assertSame(2, $leaderCount);
    }

    public function test_santri_satuan_pendidikan_asrama_ditolak_sebagai_ketua(): void
    {
        $siswaSendiri = $this->makeStudent('Eko Sendiri', $this->school, 'L', '8800000041');

        $this->actingAs($this->admin)
            ->postJson($this->assignUrl(), ['student_id' => $siswaSendiri->id])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseMissing('dormitory_residents', ['student_id' => $siswaSendiri->id]);
    }

    public function test_kamar_penuh_menolak_ketua_baru(): void
    {
        $this->room->update(['capacity' => 1]);
        $pertama = $this->makeStudent('Fajar Pertama', $this->otherSchool, 'L', '8800000051');
        $kedua = $this->makeStudent('Fajar Kedua', $this->otherSchool, 'L', '8800000052');

        $this->actingAs($this->admin)->postJson($this->assignUrl(), ['student_id' => $pertama->id])->assertOk();

        $this->actingAs($this->admin)
            ->postJson($this->assignUrl(), ['student_id' => $kedua->id])
            ->assertStatus(422);

        $this->assertDatabaseMissing('dormitory_residents', ['student_id' => $kedua->id]);
    }

    public function test_melepas_ketua_tetap_menyisakan_penghuni(): void
    {
        $ketua = $this->makeStudent('Gilang Lepas', $this->otherSchool, 'L', '8800000061');
        $this->actingAs($this->admin)->postJson($this->assignUrl(), ['student_id' => $ketua->id])->assertOk();

        $resident = DormitoryResident::where('student_id', $ketua->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson(route('user.asrama.api.rooms.release-leader', [
                'userId' => $this->admin->id,
                'asramaUuid' => $this->dormitory->id,
                'roomUuid' => $this->room->id,
                'residentId' => $resident->id,
            ]))
            ->assertOk();

        $resident->refresh();
        $this->assertFalse((bool) $resident->is_room_leader);
        $this->assertTrue((bool) $resident->is_active);
        $this->assertSame($this->room->id, $resident->room_id);
    }

    public function test_ketua_lintas_sekolah_tampil_di_halaman_kamar_saat_pengguna_punya_konteks_sekolah(): void
    {
        $ketua = $this->makeStudent('Kurnia Lintas Tampil', $this->otherSchool, 'L', '8800000105');

        DormitoryResident::create([
            'student_id' => $ketua->id,
            'room_id' => $this->room->id,
            'dormitory_id' => $this->dormitory->id,
            'academic_year_id' => $this->academicYear->id,
            'bed_number' => 1,
            'is_active' => true,
            'is_room_leader' => true,
            'check_in_date' => now()->toDateString(),
        ]);

        // Simulasikan konteks sekolah asrama seperti middleware SchoolContextMiddleware.
        $this->withMiddleware();
        $this->app->instance('request', tap(request(), fn ($r) => $r->attributes->set('schoolContextId', $this->school->id)));

        $response = $this->actingAs($this->admin)->get(route('user.asrama.rooms.show', [
            'userId' => $this->admin->id,
            'asramaUuid' => $this->dormitory->id,
            'roomUuid' => $this->room->id,
        ]));

        $response->assertOk();
        $response->assertSee('Kurnia Lintas Tampil');
        $response->assertSee('Ketua kamar');
    }

    public function test_tarik_data_tetap_tidak_menampilkan_santri_satuan_pendidikan_lain(): void
    {
        $this->makeStudent('Hilmi Lain', $this->otherSchool, 'L', '8800000071');
        $this->makeStudent('Hilmi Sendiri', $this->school, 'L', '8800000072');

        $names = collect(
            $this->actingAs($this->admin)->getJson(route('user.asrama.api.pullable-students', [
                'userId' => $this->admin->id,
                'asramaUuid' => $this->dormitory->id,
            ]).'?q=Hilmi')->json('students')
        )->pluck('name');

        $this->assertContains('Hilmi Sendiri', $names);
        $this->assertNotContains('Hilmi Lain', $names, 'Tarik Data Santri tetap terkunci pada satuan pendidikan asrama.');
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Mobile\V1\SantriDataController;
use App\Models\AcademicYear;
use App\Models\AdminPresensiHarian;
use App\Models\NotificationUniversal;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\TahfidzGroup;
use App\Models\TahfidzSetoran;
use App\Models\User;
use App\Models\WaliSantri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Notifikasi wali untuk setoran tahfidz & kehadiran harian, dan riwayat
 * kehadiran wali yang membaca presensi harian wali kelas.
 */
class WaliActivityNotificationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $group;

    private Student $student;

    private User $teacher;

    private User $wali;

    private TahfidzGroup $halaqah;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Wali', 'code' => 'UUWA',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->school = School::create(['work_unit_id' => $workUnitId, 'npsn' => '34343434', 'name' => 'Sekolah Uji Wali']);
        $this->ay = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);
        $gradeLevelId = (string) Str::uuid();
        DB::table('grade_levels')->insert([
            'id' => $gradeLevelId, 'school_id' => $this->school->id,
            'level' => 7, 'name' => 'Kelas 7', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->group = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id,
            'grade_level_id' => $gradeLevelId, 'name' => '7A', 'code' => '7A', 'is_active' => true,
        ]);
        $this->teacher = User::create([
            'name' => 'Guru Uji', 'email' => 'guru.wali-activity@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        $this->student = Student::create([
            'school_id' => $this->school->id, 'name' => 'Ahmad Santri Uji',
            'nisn' => '77778888', 'gender' => 'L', 'status' => 'active',
        ]);
        StudentClassHistory::create([
            'student_id' => $this->student->id, 'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id, 'is_active' => true,
            'join_date' => now()->toDateString(), 'attendance_number' => 1,
        ]);
        $this->wali = User::create([
            'name' => 'Wali Uji', 'email' => 'wali.wali-activity@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        WaliSantri::create([
            'user_id' => $this->wali->id, 'student_id' => $this->student->id,
            'school_id' => $this->school->id, 'role' => 'wali',
            'is_primary' => true, 'status' => 'active',
        ]);
        $this->halaqah = TahfidzGroup::create([
            'work_unit_id' => $workUnitId, 'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id, 'name' => 'Halaqah Uji',
            'gender' => 'putra', 'teacher_id' => $this->teacher->id,
        ]);
        $this->actingAs($this->teacher);
    }

    public function test_setoran_baru_mengabari_wali_dengan_juz_halaman_dan_nilai(): void
    {
        $this->setoran(now()->toDateString());

        $notification = NotificationUniversal::where('user_id', $this->wali->id)->sole();
        $this->assertSame('tahfidz', $notification->module);
        $this->assertSame('tahfidz_setoran', $notification->reference_type);
        $this->assertSame('setoran_recorded', $notification->action);
        $this->assertSame('Setoran tahfidz Ahmad', $notification->title);
        $this->assertSame('Ziyadah · Juz 30 hlm 3–4 · Nilai 90 · Lulus', $notification->message);
        $this->assertSame($this->student->id, $notification->data['student_id']);
    }

    public function test_setoran_tanggal_lama_tidak_dikirim(): void
    {
        $this->setoran(now()->subDays(3)->toDateString());

        $this->assertSame(0, NotificationUniversal::where('user_id', $this->wali->id)->count());
    }

    public function test_absen_tidak_hadir_hari_ini_dikirim_sekali_per_perubahan_status(): void
    {
        $record = $this->presensi('alpa', now()->toDateString());
        $record->update(['notes' => 'dicek ulang']); // status sama → tidak dikirim lagi
        $record->update(['status' => 'sakit']);      // koreksi → kabar baru
        $record->update(['status' => 'hadir']);      // hadir → tidak dikirim

        $sent = NotificationUniversal::where('user_id', $this->wali->id)->orderBy('created_at')->get();
        $this->assertCount(2, $sent);
        $this->assertSame('Kehadiran Ahmad: Alpa', $sent[0]->title);
        $this->assertSame('attendance', $sent[0]->module);
        $this->assertSame('student_attendance', $sent[0]->reference_type);
        $this->assertSame('high', $sent[0]->priority);
        $this->assertSame('Kehadiran Ahmad: Sakit', $sent[1]->title);
        $this->assertStringNotContainsString('dicek', $sent[1]->message);
    }

    public function test_hadir_otomatis_dan_tanggal_lampau_tidak_dikirim(): void
    {
        $this->presensi('hadir', now()->toDateString());
        $this->presensi('izin', now()->subDay()->toDateString());
        $auto = new AdminPresensiHarian([
            'study_group_id' => $this->group->id, 'academic_year_id' => $this->ay->id,
            'semester' => 'genap', 'attendance_date' => now()->toDateString(),
            'student_id' => $this->student->id, 'status' => 'izin', 'auto_filled' => true,
        ]);
        $auto->save();

        $this->assertSame(0, NotificationUniversal::where('user_id', $this->wali->id)->count());
    }

    public function test_riwayat_kehadiran_wali_memakai_presensi_harian_wali_kelas(): void
    {
        $month = now()->startOfMonth();
        $this->presensi('hadir', $month->toDateString());
        $this->presensi('terlambat', $month->copy()->addDay()->toDateString());
        // Catatan otomatis lama: tanggal yang sama ditimpa presensi harian, tanggal lain tetap ikut.
        StudentAttendance::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id, 'student_id' => $this->student->id,
            'recorded_by' => $this->teacher->id, 'attendance_date' => $month->toDateString(), 'status' => 'izin',
        ]);
        StudentAttendance::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id, 'student_id' => $this->student->id,
            'recorded_by' => $this->teacher->id, 'attendance_date' => $month->copy()->addDays(2)->toDateString(), 'status' => 'sakit',
        ]);

        $request = Request::create('/api/mobile/v1/santri/'.$this->student->id.'/attendance/history', 'GET', [
            'month' => $month->month, 'year' => $month->year,
        ]);
        $request->attributes->set('schoolContextId', $this->school->id);
        $request->setUserResolver(fn () => $this->wali);
        $this->actingAs($this->wali);
        app()->instance('request', $request);

        $records = collect(app(SantriDataController::class)->attendanceHistory($request, $this->student->id)->getData(true)['data']['records'])
            ->keyBy('date');

        $this->assertCount(3, $records);
        $this->assertSame('hadir', $records[$month->toDateString()]['status']);
        $this->assertSame('hadir', $records[$month->copy()->addDay()->toDateString()]['status']);
        $this->assertSame('Terlambat', $records[$month->copy()->addDay()->toDateString()]['status_label']);
        $this->assertSame('sakit', $records[$month->copy()->addDays(2)->toDateString()]['status']);
    }

    private function setoran(string $date): TahfidzSetoran
    {
        return TahfidzSetoran::create([
            'student_id' => $this->student->id, 'teacher_id' => $this->teacher->id,
            'tahfidz_group_id' => $this->halaqah->id, 'academic_year_id' => $this->ay->id,
            'setoran_date' => $date, 'setoran_type' => 'ziyadah',
            'juz' => 30, 'halaman_start' => 3, 'halaman_end' => 4,
            'nilai_setoran' => 90, 'status' => 'lulus',
        ]);
    }

    private function presensi(string $status, string $date): AdminPresensiHarian
    {
        return AdminPresensiHarian::create([
            'study_group_id' => $this->group->id, 'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil', 'attendance_date' => $date,
            'student_id' => $this->student->id, 'status' => $status,
        ]);
    }
}

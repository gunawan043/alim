<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Mobile\V1\RaportController;
use App\Http\Controllers\Api\Mobile\V1\SantriDataController;
use App\Http\Controllers\NilaiGuruController;
use App\Http\Controllers\NilaiKelasController;
use App\Models\AcademicYear;
use App\Models\AdminJurnalPembelajaran;
use App\Models\AdminPresensiHarian;
use App\Models\AdminPresensiMapel;
use App\Models\AdminPresensiSiswa;
use App\Models\NilaiSumatif;
use App\Models\NotificationUniversal;
use App\Models\PerangkatPembelajaran;
use App\Models\Permission;
use App\Models\RaportRegistration;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Models\WaliSantri;
use App\Services\Academic\AcademicAnalysisService;
use App\Services\Academic\AcademicOperationsService;
use App\Services\GuardianGradeColumnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Publikasi rapor & buku nilai: wali hanya melihat data yang dipublikasikan.
 */
class RaporPublishTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $group;

    private Student $student;

    private Subject $subject;

    private TeacherAdminBook $book;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'impersonate_role', 'guard_name' => 'web']);

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Publish', 'code' => 'UUPB',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '12121212', 'name' => 'Sekolah Uji Publish',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2025/2026', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30',
        ]);

        $gradeLevelId = (string) Str::uuid();
        DB::table('grade_levels')->insert([
            'id' => $gradeLevelId, 'school_id' => $this->school->id,
            'level' => 7, 'name' => 'Kelas 7', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id,
            'grade_level_id' => $gradeLevelId, 'name' => '7A', 'code' => '7A',
            'room' => '701', 'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Guru Publish', 'email' => 'guru.publish@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
            'is_system_admin' => true,
        ]);

        $this->group->update(['homeroom_teacher_id' => $this->admin->id]);

        $this->student = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Publish',
            'nisn' => '55556666', 'gender' => 'L', 'status' => 'active',
        ]);

        StudentClassHistory::create([
            'student_id' => $this->student->id, 'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id, 'is_active' => true,
            'join_date' => now()->toDateString(), 'attendance_number' => 1,
        ]);

        $this->subject = Subject::create([
            'school_id' => $this->school->id, 'code' => 'PUB', 'name' => 'Mapel Publish',
            'credit_hours' => 2, 'is_active' => true,
        ]);

        $this->book = TeacherAdminBook::create([
            'teacher_id' => $this->admin->id,
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->group->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        NilaiSumatif::create([
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'admin_book_id' => $this->book->id,
            'student_id' => $this->student->id,
            'sts' => 80,
            'sas' => 85,
            'nr_final' => 82,
        ]);

        $this->actingAs($this->admin);
    }

    public function test_wali_hanya_melihat_rapor_dan_nilai_yang_dipublikasikan(): void
    {
        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]);

        // Sebelum publish: belum ada rapor terlihat.
        $wali = User::create([
            'name' => 'Wali Publish', 'email' => 'wali.publish@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        WaliSantri::create([
            'user_id' => $wali->id, 'student_id' => $this->student->id,
            'school_id' => $this->school->id, 'role' => 'wali',
            'is_primary' => true, 'status' => 'active',
        ]);

        $raportController = app(RaportController::class);
        $waliRequest = $this->request('GET', [], $wali);
        $waliRequest->setUserResolver(function () use ($wali) {
            return $wali;
        });
        $this->actingAs($wali);
        app()->instance('request', $waliRequest);

        $before = $raportController->status($waliRequest)->getData(true);
        $this->assertCount(0, $before['data']['registrations']);

        $gradesBefore = app(SantriDataController::class)->grades($waliRequest, $this->student->id)->getData(true);
        $this->assertCount(0, $gradesBefore['data']['sumatif']);

        // Publish buku mapel + rapor.
        $controller->bookPublish($request, $this->admin->id, $this->group->id, $this->book->id);
        $controller->raporPublish($request, $this->admin->id, $this->group->id);

        $this->assertNotNull($this->book->fresh()->published_at);
        $this->assertTrue(RaportRegistration::where('student_id', $this->student->id)->firstOrFail()->is_published);

        // Notifikasi untuk wali (in-app web + API mobile nanti).
        $this->assertDatabaseHas('notifications_universal', [
            'user_id' => $wali->id,
            'action' => 'nilai_published',
        ]);
        $this->assertDatabaseHas('notifications_universal', [
            'user_id' => $wali->id,
            'action' => 'rapor_published',
        ]);

        $after = $raportController->status($waliRequest)->getData(true);
        $this->assertCount(1, $after['data']['registrations']);
        $this->assertTrue($after['data']['is_published']);

        $gradesAfter = app(SantriDataController::class)->grades($waliRequest, $this->student->id)->getData(true);
        $this->assertCount(1, $gradesAfter['data']['sumatif']);

        $show = $raportController->show($waliRequest, $this->student->id);
        $this->assertSame(200, $show->getStatusCode());
        $this->assertCount(1, $show->getData(true)['data']['nilai']);

        // Batalkan publish buku → nilai hilang dari rapor wali, rapor tetap ada.
        $controller->bookUnpublish($request, $this->admin->id, $this->group->id, $this->book->id);
        $show2 = $raportController->show($waliRequest, $this->student->id);
        $this->assertCount(0, $show2->getData(true)['data']['nilai']);

        // Batalkan publish rapor → wali tidak bisa membuka rapor.
        $controller->raporUnpublish($request, $this->admin->id, $this->group->id);
        $blocked = $raportController->show($waliRequest, $this->student->id);
        $this->assertSame(403, $blocked->getStatusCode());
    }

    public function test_publish_berhasil_dengan_peringatan_nilai_di_bawah_kktp(): void
    {
        NilaiSumatif::where('admin_book_id', $this->book->id)
            ->update(['sts' => 60, 'sas' => 60, 'nr_final' => 60]);

        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'jenis' => 'sas',
        ]);

        $controller->raporPublish($request, $this->admin->id, $this->group->id);

        $this->assertTrue(
            RaportRegistration::where('student_id', $this->student->id)->where('is_published', true)->exists()
        );
        $this->assertTrue(session()->has('warning'));
        $this->assertStringContainsString('bawah KKTP', (string) session('warning'));
    }

    public function test_publish_sts_tidak_memerlukan_nilai_sas(): void
    {
        NilaiSumatif::where('admin_book_id', $this->book->id)
            ->update(['sas' => null, 'nr_final' => null]);

        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'jenis' => 'sts',
        ]);

        $controller->raporPublish($request, $this->admin->id, $this->group->id);

        $this->assertTrue(
            RaportRegistration::where('student_id', $this->student->id)->where('is_published', true)->exists()
        );
    }

    public function test_halaman_rapor_menampilkan_modal_publish_dibatalkan(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['error' => 'Publikasi dibatalkan: leger belum terisi lengkap.'])
            ->get(route('user.schools.nilai-kelas.rapor', [
                'userId' => $this->admin->id,
                'studyGroupId' => $this->group->id,
                'academic_year_id' => $this->ay->id,
                'semester' => 'ganjil',
            ]))
            ->assertOk()
            ->assertSee('flashErrorModal', false)
            ->assertSee('road-barrier.gif', false);
    }

    public function test_publish_ditolak_jika_leger_belum_lengkap(): void
    {
        NilaiSumatif::where('admin_book_id', $this->book->id)
            ->update(['sas' => null, 'nr_final' => null]);

        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]);

        $bookResponse = $controller->bookPublish($request, $this->admin->id, $this->group->id, $this->book->id);
        $this->assertNull($this->book->fresh()->published_at);
        $this->assertTrue(session()->has('error'));

        $raporResponse = $controller->raporPublish($request, $this->admin->id, $this->group->id);
        $this->assertFalse(
            RaportRegistration::where('student_id', $this->student->id)->where('is_published', true)->exists()
        );
        $this->assertTrue(session()->has('error'));
    }

    public function test_mapel_liqo_tidak_menghalangi_publish_walau_kosong(): void
    {
        $liqo = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'LIQO',
            'name' => 'Liqo Maftuh (Upacara)',
            'credit_hours' => 1,
            'is_active' => true,
        ]);

        $liqoBook = TeacherAdminBook::create([
            'teacher_id' => $this->admin->id,
            'subject_id' => $liqo->id,
            'study_group_id' => $this->group->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]);

        $controller->bookPublish($request, $this->admin->id, $this->group->id, $liqoBook->id);
        $this->assertNotNull($liqoBook->fresh()->published_at);

        $controller->raporPublish($request, $this->admin->id, $this->group->id);
        $this->assertTrue(
            RaportRegistration::where('student_id', $this->student->id)->where('is_published', true)->exists()
        );
    }

    /**
     * Buku yang ditandai lepas-kurikulum (is_active=false) TETAP dihitung
     * sebagai buku mapel: nilainya tidak boleh dianggap hilang, sehingga
     * rapor rombel itu tetap dapat dipublikasikan.
     */
    public function test_publish_tetap_berjalan_untuk_buku_yang_dilepas_dari_kurikulum(): void
    {
        $this->book->update(['is_active' => false]);

        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]);

        $controller->raporPublish($request, $this->admin->id, $this->group->id);

        $this->assertTrue(
            RaportRegistration::where('student_id', $this->student->id)->where('is_published', true)->exists(),
            'Buku yang dilepas dari kurikulum tidak boleh membuat mapel dianggap tidak ada.'
        );
    }

    public function test_publish_mapel_ditolak_jika_tidak_ada_santri_aktif(): void
    {
        StudentClassHistory::where('student_id', $this->student->id)->update(['is_active' => false]);

        $controller = app(NilaiKelasController::class);
        $request = $this->request('POST', [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]);

        $controller->bookPublish($request, $this->admin->id, $this->group->id, $this->book->id);

        $this->assertNull($this->book->fresh()->published_at);
        $this->assertTrue(session()->has('error'));
        $this->assertStringContainsString('belum ada santri aktif', (string) session('error'));
    }

    public function test_analisis_akademik_menghitung_perubahan_sts_sas(): void
    {
        NilaiSumatif::query()
            ->where('admin_book_id', $this->book->id)
            ->update(['sts_murni' => 70, 'sas_murni' => 80]);

        $analysis = app(AcademicAnalysisService::class)->analyze($this->school->id, [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'grade_level_id' => null,
            'study_group_id' => null,
            'subject_id' => null,
            'q' => null,
            'compare_mode' => 'previous_period',
        ]);

        $this->assertSame(1, $analysis['row_count']);
        $this->assertSame(70.0, $analysis['rows']->first()['sts']);
        $this->assertSame(80.0, $analysis['rows']->first()['sas']);
        $this->assertSame(10.0, $analysis['rows']->first()['delta']);
        $this->assertSame('increased', $analysis['rows']->first()['trend']);
        $this->assertSame(1, $analysis['summary']['increased']);
    }

    public function test_halaman_analisis_akademik_dapat_dibuka_dan_diekspor(): void
    {
        NilaiSumatif::query()
            ->where('admin_book_id', $this->book->id)
            ->update(['sts_murni' => 70, 'sas_murni' => 80]);

        $this->actingAs($this->admin);

        $this->get(route('user.laporan.akademik', [
            'userId' => $this->admin->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]))->assertOk()
            ->assertSee('Analisis Nilai Murni STS/SAS')
            ->assertSee($this->student->name);

        $export = $this->get(route('user.laporan.akademik.export', [
            'userId' => $this->admin->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]));

        $export->assertOk();
        $this->assertSame('PK', substr($export->streamedContent(), 0, 2));

        $pdf = $this->get(route('user.laporan.akademik.pdf', [
            'userId' => $this->admin->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ]));

        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    public function test_laporan_akademik_operasional_dapat_dibuka(): void
    {
        $this->actingAs($this->admin);

        $params = [
            'userId' => $this->admin->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ];

        $this->get(route('user.laporan.akademik.ketuntasan', $params))->assertOk()->assertSee('Ketuntasan Akademik');
        $this->get(route('user.laporan.akademik.kehadiran', $params))->assertOk()->assertSee('Kehadiran Santri');
        $this->get(route('user.laporan.akademik.keterlaksanaan', $params))->assertOk()->assertSee('Keterlaksanaan Pembelajaran');
        $this->get(route('user.laporan.akademik.administrasi', $params))->assertOk()->assertSee('Kelengkapan Administrasi');
    }

    public function test_laporan_akademik_operasional_dapat_diekspor_dan_dicetak(): void
    {
        $this->actingAs($this->admin);

        $params = [
            'userId' => $this->admin->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ];

        $exports = [
            'user.laporan.akademik.ketuntasan.export',
            'user.laporan.akademik.kehadiran.export',
            'user.laporan.akademik.keterlaksanaan.export',
            'user.laporan.akademik.administrasi.export',
        ];

        foreach ($exports as $route) {
            $response = $this->get(route($route, $params));
            $response->assertOk();
            $this->assertSame('PK', substr($response->streamedContent(), 0, 2), $route);
        }

        $pdfs = [
            'user.laporan.akademik.ketuntasan.pdf',
            'user.laporan.akademik.kehadiran.pdf',
            'user.laporan.akademik.keterlaksanaan.pdf',
            'user.laporan.akademik.administrasi.pdf',
        ];

        foreach ($pdfs as $route) {
            $response = $this->get(route($route, $params));
            $response->assertOk();
            $this->assertStringStartsWith('%PDF', (string) $response->getContent(), $route);
        }
    }

    public function test_laporan_operasional_menghitung_kehadiran_dan_administrasi(): void
    {
        AdminPresensiHarian::create([
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'attendance_date' => '2025-10-15',
            'student_id' => $this->student->id,
            'status' => 'hadir',
        ]);

        $meeting = AdminPresensiMapel::create([
            'admin_book_id' => $this->book->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'attendance_date' => '2025-10-15',
            'status' => 'hadir',
        ]);

        AdminPresensiSiswa::create([
            'presensi_mapel_id' => $meeting->id,
            'student_id' => $this->student->id,
            'status' => 'hadir',
        ]);

        AdminJurnalPembelajaran::create([
            'admin_book_id' => $this->book->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'meeting_number' => 1,
            'meeting_date' => '2025-10-15',
            'material' => 'Materi uji laporan',
        ]);

        PerangkatPembelajaran::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->group->id,
            'teacher_id' => $this->admin->id,
            'judul' => 'Perangkat Uji',
            'tipe' => 'umum',
            'status' => 'final',
            'workflow_status' => 'approved',
        ]);

        NilaiSumatif::query()
            ->where('admin_book_id', $this->book->id)
            ->update(['sts_murni' => 70, 'sas_murni' => 80]);

        $filters = [
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'grade_level_id' => null,
            'study_group_id' => null,
            'subject_id' => null,
            'teacher_id' => null,
            'q' => null,
            'compare_mode' => 'previous_period',
        ];

        $operations = app(AcademicOperationsService::class);
        $attendance = $operations->attendance($this->school->id, array_merge($filters, [
            'source' => 'harian',
            'dari' => '2025-10-01',
            'sampai' => '2025-10-31',
        ]));

        $this->assertSame(1, $attendance['summary']['total']);
        $this->assertSame(100.0, $attendance['summary']['attendance_rate']);

        $implementation = $operations->implementation($this->school->id, $filters);
        $book = $implementation['books']->first();

        $this->assertNotNull($book);
        $this->assertTrue($book['has_plan']);
        $this->assertTrue($book['has_journal']);
        $this->assertTrue($book['has_presensi']);
        $this->assertSame('terlaksana', $book['implementation_status']);

        $administration = $operations->administration($this->school->id, $filters);
        $this->assertSame(100.0, $administration['summary']['percentage']);
        $this->assertSame(1, $administration['summary']['complete_books']);

        $params = [
            'userId' => $this->admin->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ];

        $this->get(route('user.laporan.akademik.ketuntasan', $params))->assertOk()->assertSee($this->student->name);
        $this->get(route('user.laporan.akademik.kehadiran', array_merge($params, [
            'dari' => '2025-10-01',
            'sampai' => '2025-10-31',
        ])))->assertOk()->assertSee($this->student->name);
        $this->get(route('user.laporan.akademik.keterlaksanaan', $params))->assertOk()->assertSee($this->subject->name);
        $this->get(route('user.laporan.akademik.administrasi', $params))->assertOk()->assertSee('Lengkap');
        $this->get(route('user.laporan.akademik.riwayat', array_merge($params, [
            'studentId' => $this->student->id,
            'subject_id' => $this->subject->id,
        ])))->assertOk()->assertSee($this->student->name)->assertSee($this->subject->name);
    }

    public function test_auto_publish_mengirim_notifikasi_publish_dan_update(): void
    {
        $wali = User::create([
            'name' => 'Wali Auto Publish', 'email' => 'wali.auto.publish@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        WaliSantri::create([
            'user_id' => $wali->id, 'student_id' => $this->student->id,
            'school_id' => $this->school->id, 'role' => 'wali',
            'is_primary' => true, 'status' => 'active',
        ]);

        $this->book->update(['auto_publish' => true, 'published_at' => null]);

        $request = $this->request('POST', [
            'type' => 'sumatif',
            'sumatif' => [
                $this->student->id => [
                    'sts_murni' => 80,
                    'sts' => 80,
                    'sas_murni' => 85,
                    'sas' => 85,
                ],
            ],
        ]);

        app()->instance('request', $request);
        $controller = app(NilaiGuruController::class);

        $controller->autoSave($request, $this->admin->id, $this->book->id);

        $this->assertNotNull($this->book->fresh()->published_at);
        $this->assertSame(1, NotificationUniversal::where('user_id', $wali->id)
            ->where('action', 'nilai_published')
            ->count());

        // Autosave berikutnya dalam 60 detik tidak mengirim duplikat.
        $controller->autoSave($request, $this->admin->id, $this->book->id);

        $this->assertSame(1, NotificationUniversal::where('user_id', $wali->id)
            ->where('action', 'nilai_published')
            ->count());
        $this->assertSame(0, NotificationUniversal::where('user_id', $wali->id)
            ->where('action', 'nilai_updated')
            ->count());

        // Setelah cooldown, perubahan nilai berikutnya mengirim event update.
        Cache::forget('nilai-update-notified:'.$this->book->id);
        $controller->autoSave($request, $this->admin->id, $this->book->id);

        $this->assertSame(1, NotificationUniversal::where('user_id', $wali->id)
            ->where('action', 'nilai_updated')
            ->count());
    }

    public function test_mode_publish_buku_bisa_otomatis_atau_manual(): void
    {
        $this->assertTrue((bool) $this->book->fresh()->auto_publish);

        $this->actingAs($this->admin)
            ->post(route('user.schools.guru-mapel.w3.publish-mode', [
                'userId' => $this->admin->id,
                'adminBookId' => $this->book->id,
            ]), ['auto_publish' => 0])
            ->assertOk()
            ->assertJsonPath('auto_publish', false);

        $manual = $this->book->fresh();
        $this->assertFalse((bool) $manual->auto_publish);
        $this->assertNull($manual->published_at);

        $this->actingAs($this->admin)
            ->post(route('user.schools.guru-mapel.w3.publish-mode', [
                'userId' => $this->admin->id,
                'adminBookId' => $this->book->id,
            ]), ['auto_publish' => 1])
            ->assertOk()
            ->assertJsonPath('auto_publish', true);

        $this->assertNotNull($this->book->fresh()->published_at);
    }

    public function test_kolom_api_hanya_mengembalikan_kolom_yang_diizinkan(): void
    {
        $this->book->update(['guardian_visible_columns' => ['nr_final']]);

        $filtered = GuardianGradeColumnService::filterPayload([
            'id' => 'row-1',
            'mata_pelajaran' => 'Mapel Publish',
            'subject_name' => 'Mapel Publish',
            's1' => 80,
            'sumatif_harian' => ['s1' => 80],
            'sts' => 80,
            'sas' => 85,
            'nr_final' => 82,
            'keterangan' => 'Baik',
        ], $this->book->fresh());

        $this->assertSame('row-1', $filtered['id']);
        $this->assertSame('Mapel Publish', $filtered['subject_name']);
        // Nama mapel wajib lolos filter kolom (aplikasi wali membaca keduanya).
        $this->assertSame('Mapel Publish', $filtered['mata_pelajaran']);
        $this->assertSame(82, $filtered['nr_final']);
        $this->assertArrayNotHasKey('sts', $filtered);
        $this->assertArrayNotHasKey('sas', $filtered);
        $this->assertArrayNotHasKey('sumatif_harian', $filtered);
    }

    public function test_pengaturan_kolom_wali_disimpan_per_buku(): void
    {
        $this->actingAs($this->admin)
            ->post(route('user.schools.guru-mapel.w3.visibility', [
                'userId' => $this->admin->id,
                'adminBookId' => $this->book->id,
            ]), ['columns' => ['nr_final', 'sts']])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(['nr_final', 'sts'], $this->book->fresh()->guardianVisibleColumns());
    }

    private function request(string $method, array $data = [], ?User $user = null): Request
    {
        $request = Request::create('/nilai-kelas', $method, $data);
        $request->attributes->set('schoolContextId', $this->school->id);
        $request->setUserResolver(fn () => $user ?? $this->admin);

        return $request;
    }
}

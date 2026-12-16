<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\DormitoryPermit;
use App\Models\DormitoryReward;
use App\Models\DormitoryVisitLog;
use App\Models\Kaldik;
use App\Models\NotificationUniversal;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WaliSantri;
use App\Services\DormitoryService;
use App\Services\Notifications\GuardianWhatsAppNotifier;
use App\Services\Notifications\WhatsAppGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Notifikasi WA wali santri (alternatif gateway: fonnte/wablas/generic/log):
 * dijemput, kembali ke asrama, dan sakit.
 */
class WhatsAppGuardianNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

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

        Http::preventStrayRequests();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Uji WA',
            'code' => 'UU-WA',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '90909090',
            'name' => 'Sekolah Uji WA',
        ]);

        $this->student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'nisn' => '5554443332',
            'name' => 'Santri Notif',
            'gender' => 'L',
        ]);

        // Mahrom utama dengan nomor HP format lokal.
        DB::table('student_mahroms')->insert([
            'id' => (string) Str::uuid(),
            'student_id' => $this->student->id,
            'name' => 'Ayah Santri',
            'relationship' => 'ayah',
            'phone' => '0812-3456-7890',
            'is_active' => true,
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.provider', 'fonnte');
        config()->set('whatsapp.token', 'test-token');
        config()->set('whatsapp.url', 'https://api.fonnte.com/send');
    }

    public function test_notifikasi_dijemput_dan_kembali_terkirim_ke_wali(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $permit = $this->makePermit([
            'pickup_scanned_at' => now(),
            'actual_return_datetime' => now(),
            'destination' => 'Rumah orang tua',
        ]);

        $notifier = app(GuardianWhatsAppNotifier::class);

        $this->assertTrue($notifier->notifyPickedUp($permit));
        $this->assertTrue($notifier->notifyReturned($permit));

        Http::assertSentCount(2);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request['target'] === '6281234567890'
                && str_contains($request['message'], 'DIJEMPUT');
        });

        Http::assertSent(function ($request) {
            return str_contains($request['message'], 'KEMBALI KE ASRAMA');
        });
    }

    public function test_notifikasi_sakit_terkirim_ke_wali(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $sent = app(GuardianWhatsAppNotifier::class)
            ->notifySick($this->student, 'Demam tinggi', 'uks');

        $this->assertTrue($sent);

        Http::assertSent(function ($request) {
            return $request['target'] === '6281234567890'
                && str_contains($request['message'], 'SAKIT')
                && str_contains($request['message'], 'Demam tinggi');
        });
    }

    public function test_driver_log_gratis_tidak_memanggil_http(): void
    {
        config()->set('whatsapp.provider', 'log');
        Http::fake();

        $sent = app(GuardianWhatsAppNotifier::class)->notifySick($this->student);

        $this->assertTrue($sent, 'Driver log mengembalikan sukses (dicatat untuk kirim manual).');
        Http::assertNothingSent();
    }

    public function test_normalisasi_nomor_indonesia(): void
    {
        $gateway = app(WhatsAppGatewayService::class);

        $this->assertSame('6281234567890', $gateway->normalizePhone('0812-3456-7890'));
        $this->assertSame('6281234567890', $gateway->normalizePhone('81234567890'));
        $this->assertSame('6281234567890', $gateway->normalizePhone('+62 812 3456 7890'));
        $this->assertNull($gateway->normalizePhone(''));
    }

    public function test_footer_branding_alim_dapat_ditambahkan(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '0811-2222-3333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        SystemSetting::updateOrCreate(
            ['key' => 'wa_brand_footer'],
            ['value' => 'ALIM — https://alim.sch.id', 'group' => 'notification', 'type' => 'string']
        );
        Cache::flush();

        $permit = $this->makePermit(['pickup_scanned_at' => now()]);
        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyPickedUp($permit));

        Http::assertSent(fn ($request) => str_contains($request['message'], 'ALIM — https://alim.sch.id'));
    }

    public function test_notifikasi_sistem_tersimpan_untuk_akun_wali(): void
    {
        $waliUser = User::create([
            'name' => 'Wali Sistem',
            'email' => 'wali.sistem@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_wali' => true,
        ]);

        WaliSantri::create([
            'user_id' => $waliUser->id,
            'student_id' => $this->student->id,
            'school_id' => $this->student->school_id,
            'role' => WaliSantri::ROLE_AYAH,
            'is_primary' => true,
            'status' => WaliSantri::STATUS_ACTIVE,
            'verified_at' => now(),
        ]);

        $count = app(DormitoryService::class)->notifyGuardiansForStudent($this->student, [
            'module' => 'dormitory',
            'reference_type' => 'dormitory_permit',
            'reference_id' => (string) Str::uuid(),
            'type' => 'info',
            'action' => 'permit_picked_up',
            'title' => 'Santri Keluar Asrama — Santri Notif',
            'message' => 'Santri Notif telah dijemput keluar asrama.',
            'priority' => 'medium',
        ]);

        $this->assertSame(1, $count);
        $this->assertDatabaseHas('notifications_universal', [
            'user_id' => $waliUser->id,
            'action' => 'permit_picked_up',
            'title' => 'Santri Keluar Asrama — Santri Notif',
        ]);

        $notification = NotificationUniversal::where('user_id', $waliUser->id)->firstOrFail();
        $this->assertSame($this->student->id, $notification->data['student_id']);
        $this->assertSame($this->student->name, $notification->data['student_name']);
    }

    public function test_notifikasi_penghargaan_terkirim_dan_bisa_dinonaktifkan(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '0811-2222-3333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $reward = new DormitoryReward([
            'title' => 'Juara Tahfidz',
            'category' => DormitoryReward::CAT_TAHFIDZ,
            'level' => DormitoryReward::LEVEL_UGGALAN,
            'points' => 25,
            'description' => 'Hafalan 5 juz',
        ]);
        $reward->id = (string) Str::uuid();
        $reward->setRelation('student', $this->student);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyReward($reward));

        Http::assertSent(function ($request) {
            return $request['target'] === '6281122223333'
                && str_contains($request['message'], 'Juara Tahfidz')
                && str_contains($request['message'], 'Poin: +25')
                && str_contains($request['message'], 'Alhamdulillahilladzi bini\'matihi tatimmush sholihaat')
                && ! str_contains($request['message'], 'Selamat');
        });

        // Toggle UI wa_event_achievement harus benar-benar mematikan event.
        SystemSetting::updateOrCreate(
            ['key' => 'wa_event_achievement'],
            ['value' => '0', 'group' => 'notification', 'type' => 'boolean']
        );
        Cache::flush();

        $this->assertFalse(app(GuardianWhatsAppNotifier::class)->notifyReward($reward));
    }

    public function test_notifikasi_prestasi_dikirim_langsung_ke_wali_sebelum_approval(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '0811-2222-3333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $achievement = new StudentAchievement([
            'event_name' => 'Olimpiade Matematika Provinsi',
            'level' => 'provinsi',
            'position' => 'juara_1',
            'event_date' => now()->toDateString(),
        ]);
        $achievement->id = (string) Str::uuid();
        $achievement->setRelation('student', $this->student);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyAchievement($achievement));

        Http::assertSent(function ($request) {
            return $request['target'] === '6281122223333'
                && str_contains($request['message'], 'Alhamdulillahilladzi bini\'matihi tatimmush sholihaat')
                && str_contains($request['message'], 'Olimpiade Matematika Provinsi')
                && ! str_contains($request['message'], 'Selamat');
        });
    }

    public function test_flag_notify_wali_saat_pencatatan_prestasi_mengirim_wa(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '0811-2222-3333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $operator = User::factory()->create(['is_active' => true]);

        $achievement = new StudentAchievement([
            'student_id' => $this->student->id,
            'school_id' => $this->student->school_id,
            'academic_year_id' => $year->id,
            'achievement_type' => 'akademik',
            'event_name' => 'Lomba Cerdas Cermat Provinsi',
            'level' => 'provinsi',
            'position' => 'juara_2',
            'event_date' => now()->toDateString(),
            'created_by' => $operator->id,
        ]);
        $achievement->notifyGuardianOnAchievement = true;
        $achievement->save();

        Http::assertSent(function ($request) {
            return $request['target'] === '6281122223333'
                && str_contains($request['message'], 'Lomba Cerdas Cermat Provinsi')
                && str_contains($request['message'], 'Alhamdulillahilladzi bini\'matihi tatimmush sholihaat');
        });
    }

    public function test_toggle_wa_event_picked_up_mematikan_notifikasi(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '0811-2222-3333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        SystemSetting::updateOrCreate(
            ['key' => 'wa_event_picked_up'],
            ['value' => '0', 'group' => 'notification', 'type' => 'boolean']
        );
        Cache::flush();

        $permit = $this->makePermit(['pickup_scanned_at' => now()]);

        $this->assertFalse(app(GuardianWhatsAppNotifier::class)->notifyPickedUp($permit));
        Http::assertNothingSent();
    }

    public function test_mode_terpusat_mengirim_ke_nomor_admin_dan_tercatat(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '0811-2222-3333');

        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $permit = $this->makePermit([
            'pickup_scanned_at' => now(),
            'destination' => 'Rumah',
        ]);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyPickedUp($permit));

        // Terpusat ke nomor admin ALIM (ternormalisasi), menyertakan identitas wali.
        Http::assertSent(function ($request) {
            return $request['target'] === '6281122223333'
                && str_contains($request['message'], 'Untuk wali')
                && str_contains($request['message'], 'Santri Notif');
        });

        // Riwayat pengiriman tersimpan.
        $this->assertTrue(
            DB::table('wa_message_logs')
                ->where('phone', '6281122223333')
                ->where('event', 'permit_picked_up')
                ->exists(),
            'Log pengiriman WA tersimpan.'
        );
    }

    public function test_template_pesan_dapat_ditimpa_via_settings(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '081122223333');

        SystemSetting::updateOrCreate(
            ['key' => 'wa.template.picked_up'],
            ['value' => 'Kustom: {santri} dijemput pukul {waktu}.', 'group' => 'whatsapp', 'type' => 'string']
        );
        Cache::flush();

        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $permit = $this->makePermit(['pickup_scanned_at' => now()]);
        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyPickedUp($permit));

        Http::assertSent(function ($request) {
            return str_contains($request['message'], 'Kustom:')
                && str_contains($request['message'], 'Santri Notif dijemput');
        });
    }

    public function test_notifikasi_libur_terpusat_dan_legenda_default_kaldik(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '081122223333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        // Legenda default: libur = merah; dapat ditimpa settings.
        $this->assertSame('#EF4444', kaldik_default_color('libur'));
        $this->assertSame('#EF4444', kaldik_legend()['libur']['color']);

        SystemSetting::updateOrCreate(
            ['key' => 'kaldik_legend_libur'],
            ['value' => '#DC2626', 'group' => 'kaldik', 'type' => 'string']
        );
        Cache::flush();
        $this->assertSame('#DC2626', kaldik_default_color('libur'));

        // Pemberitahuan libur terkirim ke nomor admin ALIM.
        $kaldik = new Kaldik;
        $kaldik->id = (string) Str::uuid();
        $kaldik->name = 'Libur Semester';
        $kaldik->type = Kaldik::TYPE_LIBUR;
        $kaldik->start_date = now();

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyHoliday($kaldik));
        Http::assertSent(function ($request) {
            return $request['target'] === '6281122223333'
                && str_contains($request['message'], 'Libur Semester');
        });
    }

    public function test_libur_tidak_dikirim_ke_nomor_admin_saat_mode_guardian(): void
    {
        config()->set('whatsapp.delivery_mode', 'guardian');
        config()->set('whatsapp.central_number', '081122223333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $kaldik = new Kaldik;
        $kaldik->id = (string) Str::uuid();
        $kaldik->name = 'Libur Semester';
        $kaldik->type = Kaldik::TYPE_LIBUR;
        $kaldik->start_date = now();

        $this->assertFalse(app(GuardianWhatsAppNotifier::class)->notifyHoliday($kaldik));

        Http::assertNothingSent();
    }

    public function test_notifikasi_kunjungan_dan_pengingat_kembali(): void
    {
        config()->set('whatsapp.delivery_mode', 'central');
        config()->set('whatsapp.central_number', '081122223333');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        // Kunjungan disetujui → wali diberi tahu.
        $visit = new DormitoryVisitLog([
            'visitor_name' => 'Ayah Santri',
            'expected_arrival_datetime' => now()->addDay(),
        ]);
        $visit->id = (string) Str::uuid();
        $visit->setRelation('student', $this->student);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyVisit($visit));

        Http::assertSent(function ($request) {
            return $request['target'] === '6281122223333'
                && str_contains($request['message'], 'Kunjungan');
        });

        // Pengingat H-1 kembali ke asrama.
        $permit = $this->makePermit(['expected_return_datetime' => now()->addDay()]);
        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyReturnReminder($permit));

        Http::assertSent(function ($request) {
            return str_contains($request['message'], 'kembali ke asrama');
        });
    }


    public function test_notifikasi_kunjungan_terkirim_ke_kepala_asrama(): void
    {
        config()->set('whatsapp.delivery_mode', 'guardian');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $school = School::firstOrFail();
        $head = User::create([
            'name' => 'Kepala Asrama Kunjungan',
            'email' => 'kepala.kunjungan@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'no_hp' => '0813-4444-5555',
        ]);

        $dormitory = \App\Models\Dormitory::create([
            'work_unit_id' => $school->work_unit_id,
            'school_id' => $school->id,
            'code' => 'PUTRA-WA-02',
            'name' => 'Asrama Kunjungan',
            'gender' => 'putra',
            'head_id' => $head->id,
            'is_active' => true,
        ]);

        $visit = new DormitoryVisitLog([
            'dormitory_id' => $dormitory->id,
            'visitor_name' => 'Ayah Santri',
            'expected_arrival_datetime' => now()->addDay(),
        ]);
        $visit->id = (string) Str::uuid();
        $visit->setRelation('student', $this->student);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyVisit($visit));

        Http::assertSent(fn ($request) => $request['target'] === '6281344445555'
            && str_contains($request['message'], 'Kepala Asrama'));
    }

    public function test_notifikasi_sakit_terkirim_ke_kepala_asrama(): void
    {
        config()->set('whatsapp.delivery_mode', 'guardian');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $school = School::firstOrFail();
        $head = User::create([
            'name' => 'Kepala Asrama UKS',
            'email' => 'kepala.uks@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'no_hp' => '0813-6666-7777',
        ]);

        $dormitory = \App\Models\Dormitory::create([
            'work_unit_id' => $school->work_unit_id,
            'school_id' => $school->id,
            'code' => 'PUTRA-WA-03',
            'name' => 'Asrama UKS',
            'gender' => 'putra',
            'head_id' => $head->id,
            'is_active' => true,
        ]);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifySick(
            $this->student,
            'Demam tinggi',
            'uks',
            null,
            $dormitory->id,
        ));

        Http::assertSent(fn ($request) => $request['target'] === '6281366667777'
            && str_contains($request['message'], 'Kepala Asrama'));
    }

    public function test_pesan_izin_mencantumkan_nama_petugas_pencatat(): void
    {
        config()->set('whatsapp.delivery_mode', 'guardian');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $petugas = User::create([
            'name' => 'Ust. Petugas Perizinan',
            'email' => 'petugas.izin@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $permit = $this->makePermit([
            'created_by' => $petugas->id,
            'status' => 'pending',
        ]);

        $this->assertTrue(app(GuardianWhatsAppNotifier::class)->notifyPermitSubmitted($permit));

        Http::assertSent(fn ($request) => str_contains(
            $request['message'],
            'Dicatat oleh: Ust. Petugas Perizinan'
        ));
    }

    public function test_notifikasi_izin_terkirim_ke_wali_dan_kepala_asrama(): void
    {
        config()->set('whatsapp.delivery_mode', 'guardian');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $school = School::firstOrFail();
        $head = User::create([
            'name' => 'Kepala Asrama Uji',
            'email' => 'kepala.asrama.wa@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
            'no_hp' => '0813-1111-2222',
        ]);

        $dormitory = \App\Models\Dormitory::create([
            'work_unit_id' => $school->work_unit_id,
            'school_id' => $school->id,
            'code' => 'PUTRA-WA-01',
            'name' => 'Asrama Notif',
            'gender' => 'putra',
            'head_id' => $head->id,
            'is_active' => true,
        ]);

        $permit = $this->makePermit([
            'dormitory_id' => $dormitory->id,
            'status' => 'approved',
        ]);

        $notifier = app(GuardianWhatsAppNotifier::class);
        $this->assertTrue($notifier->notifyPermitSubmitted($permit));
        $this->assertTrue($notifier->notifyPermitApproved($permit));

        Http::assertSent(fn ($request) => $request['target'] === '6281234567890');
        Http::assertSent(fn ($request) => $request['target'] === '6281311112222'
            && str_contains($request['message'], 'Kepala Asrama'));
        Http::assertSent(fn ($request) => str_contains($request['message'], 'DIAJUKAN'));
    }

    public function test_izin_massal_tidak_kirim_wa_pengajuan_tetapi_tetap_kirim_saat_dijemput_dan_kembali(): void
    {
        config()->set('whatsapp.delivery_mode', 'guardian');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $permit = $this->makePermit([
            'status' => 'pending',
            'pickup_details' => ['massal' => true],
            'pickup_scanned_at' => now(),
            'actual_return_datetime' => now(),
        ]);

        $notifier = app(GuardianWhatsAppNotifier::class);

        // Notifier sendiri tidak memblokir izin massal; blokir pengajuan ada di LeaveWorkflowService.
        $this->assertTrue($notifier->notifyPickedUp($permit));
        $this->assertTrue($notifier->notifyReturned($permit));
        $this->assertTrue($notifier->notifyPermitApproved($permit));
        Http::assertSentCount(3);
    }

    private function makePermit(array $overrides = []): DormitoryPermit
    {
        $permit = new DormitoryPermit;
        $permit->id = (string) Str::uuid();
        $permit->forceFill(array_merge([
            'permit_type' => 'pulang',
            'departure_datetime' => now(),
            'expected_return_datetime' => now()->addDay(),
            'companion_name' => 'Ayah',
            'companion_relation' => 'Ayah',
        ], $overrides));
        $permit->setRelation('student', $this->student);

        return $permit;
    }
}

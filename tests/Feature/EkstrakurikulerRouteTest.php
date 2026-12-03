<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Ekstrakurikuler;
use App\Models\EkstrakurikulerAnggota;
use App\Models\GtkEmployment;
use App\Models\GtkProfile;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Menu Ekstrakurikuler memakai prefix {userId}/waka, sehingga setiap
 * pemanggilan route WAJIB menyertakan userId. Tanpa itu Laravel gagal
 * membentuk URL dan aksi simpan berujung 404.
 */
class EkstrakurikulerRouteTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $waka;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Ekskul', 'code' => 'UEK',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '99887766',
            'name' => 'Sekolah Ekskul',
        ]);

        AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $this->waka = User::factory()->create();

        // Kepegawaian menentukan schoolContextId (SchoolContextMiddleware).
        GtkEmployment::create([
            'user_id' => $this->waka->id,
            'school_id' => $this->school->id,
            'academic_year_id' => AcademicYear::value('id'),
            'status_kepegawaian' => 'PTY',
            'nupy' => 'NUPY-EKSKUL-1',
            'jenis_gtk' => 'Pendidik / Guru',
            'jabatan' => 'Wakil Kepala',
            'position_type' => 'waka',
        ]);

        GtkProfile::create([
            'user_id' => $this->waka->id,
            'tempat_lahir' => 'Mataram',
            'tanggal_lahir' => '1990-01-01',
            'jenis_kelamin' => 'L',
            'status_perkawinan' => 'kawin',
        ]);

        // Role dipasang SESUDAH kepegawaian: GtkEmploymentObserver memanggil
        // syncRoles() saat kepegawaian dibuat dan akan menimpa role ini.
        $role = Role::where('name', 'Satuan Pendidikan')->where('guard_name', 'web')->first()
            ?? Role::create([
                'id' => (string) Str::uuid(),
                'name' => 'Satuan Pendidikan',
                'guard_name' => 'web',
                'level' => 8,
            ]);
        $this->waka->assignRole($role);
        $this->waka = $this->waka->fresh();

        // Middleware satuan.feature:ekstrakurikuler mengizinkan Waka. Jabatan
        // dibaca lewat UserJabatan dari kepegawaian (kolom `jabatan`) dan
        // tugas tambahan; GtkProfile wajib ada agar ID profil terbentuk.
        OtherTeacherTask::create([
            'school_id' => $this->school->id,
            'academic_year_id' => AcademicYear::value('id'),
            'teacher_id' => $this->waka->id,
            'task_name' => 'WAKIL KEPALA SATUAN PENDIDIKAN',
            'is_active' => 1,
        ]);
    }

    public function test_menyimpan_ekstrakurikuler_tidak_404_dan_membuka_halaman_detail(): void
    {
        $response = $this->actingAs($this->waka)->post(
            route('waka.ekstrakurikuler.store', ['userId' => $this->waka->id]),
            [
                'nama' => 'Pramuka',
                'hari' => 'Sabtu',
                'status' => 'aktif',
            ]
        );

        $ekskul = Ekstrakurikuler::firstOrFail();
        $this->assertSame('Pramuka', $ekskul->nama);
        $this->assertSame($this->school->id, $ekskul->school_id);

        // Sebelumnya redirect ke route('waka.ekstrakurikuler.show') tanpa
        // userId → URL salah → 404.
        $response->assertRedirect(
            route('waka.ekstrakurikuler.show', [$this->waka->id, $ekskul->id])
        );


        $this->actingAs($this->waka)
            ->get(route('waka.ekstrakurikuler.show', [$this->waka->id, $ekskul->id]))
            ->assertOk()
            ->assertSee('Pramuka');
    }

    public function test_halaman_detail_langsung_tanpa_lewat_simpan(): void
    {
        $ekskul = Ekstrakurikuler::create([
            'school_id' => $this->school->id,
            'nama' => 'Pramuka',
            'status' => Ekstrakurikuler::STATUS_AKTIF,
        ]);

        // Regresi: {userId} pada URL pernah terpakai sebagai ID ekskul karena
        // argumen controller diisi berdasarkan posisi.
        $this->actingAs($this->waka)
            ->get(route('waka.ekstrakurikuler.show', [$this->waka->id, $ekskul->id]))
            ->assertOk()
            ->assertSee('Pramuka');
    }

    public function test_halaman_daftar_dan_form_tampil_dengan_tautan_yang_benar(): void
    {
        $ekskul = Ekstrakurikuler::create([
            'school_id' => $this->school->id,
            'nama' => 'TIK',
            'status' => Ekstrakurikuler::STATUS_AKTIF,
        ]);

        $this->actingAs($this->waka)
            ->get(route('waka.ekstrakurikuler.index', ['userId' => $this->waka->id]))
            ->assertOk()
            ->assertSee(route('waka.ekstrakurikuler.create', ['userId' => $this->waka->id]), false)
            ->assertSee(route('waka.ekstrakurikuler.show', [$this->waka->id, $ekskul->id]), false);

        $this->actingAs($this->waka)
            ->get(route('waka.ekstrakurikuler.create', ['userId' => $this->waka->id]))
            ->assertOk()
            ->assertSee(route('waka.ekstrakurikuler.store', ['userId' => $this->waka->id]), false);
    }

    public function test_form_edit_mengarah_ke_route_update_yang_benar(): void
    {
        $ekskul = Ekstrakurikuler::create([
            'school_id' => $this->school->id,
            'nama' => 'Tahfizh',
            'status' => Ekstrakurikuler::STATUS_AKTIF,
        ]);

        $this->actingAs($this->waka)
            ->get(route('waka.ekstrakurikuler.edit', [$this->waka->id, $ekskul->id]))
            ->assertOk()
            ->assertSee(route('waka.ekstrakurikuler.update', [$this->waka->id, $ekskul->id]), false);

        $this->actingAs($this->waka)
            ->put(route('waka.ekstrakurikuler.update', [$this->waka->id, $ekskul->id]), [
                'nama' => 'Tahfizh Al-Qur\'an',
                'status' => 'aktif',
            ])
            ->assertRedirect(route('waka.ekstrakurikuler.show', [$this->waka->id, $ekskul->id]));

        $this->assertSame('Tahfizh Al-Qur\'an', $ekskul->fresh()->nama);
    }

    public function test_daftar_tersedia_hanya_santri_sekolah_ini_yang_belum_jadi_anggota(): void
    {
        $ekskul = Ekstrakurikuler::create([
            'school_id' => $this->school->id,
            'nama' => 'Pramuka',
            'status' => Ekstrakurikuler::STATUS_AKTIF,
        ]);

        $anggota = $this->student('Santri Anggota');
        $tersedia = $this->student('Santri Tersedia');
        $this->student('Santri Nonaktif', 'inactive');
        $this->student('Santri Sekolah Lain', 'active', $this->otherSchool());

        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $ekskul->id,
            'student_id' => $anggota->id,
            'tanggal_bergabung' => now()->toDateString(),
            'status' => EkstrakurikulerAnggota::STATUS_AKTIF,
        ]);

        $response = $this->actingAs($this->waka)->getJson(
            route('waka.ekstrakurikuler.anggota.tersedia', [$this->waka->id, $ekskul->id])
        );

        $response->assertOk()->assertJsonPath('success', true);
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($tersedia->id));
        $this->assertFalse($ids->contains($anggota->id), 'Anggota aktif tidak boleh muncul lagi.');
        $this->assertCount(1, $ids, 'Santri nonaktif / sekolah lain / anggota aktif harus tersaring.');
    }

    public function test_tambah_anggota_massal_menyimpan_beberapa_santri_dan_melewati_duplikat(): void
    {
        $ekskul = Ekstrakurikuler::create([
            'school_id' => $this->school->id,
            'nama' => 'Pramuka',
            'status' => Ekstrakurikuler::STATUS_AKTIF,
        ]);

        $a = $this->student('Ahmad');
        $b = $this->student('Bilal');
        $sudah = $this->student('Sudah Ada');

        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $ekskul->id,
            'student_id' => $sudah->id,
            'tanggal_bergabung' => now()->toDateString(),
            'status' => EkstrakurikulerAnggota::STATUS_AKTIF,
        ]);

        $response = $this->actingAs($this->waka)->postJson(
            route('waka.ekstrakurikuler.anggota.massal', [$this->waka->id, $ekskul->id]),
            [
                'student_ids' => [$a->id, $b->id, $sudah->id],
                'tanggal_bergabung' => '2026-08-01',
                'keterangan' => 'Seleksi awal',
            ]
        );

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ditambahkan', 2)
            ->assertJsonPath('dilewati', 1);

        $this->assertDatabaseHas('ekstrakurikuler_anggota', [
            'ekstrakurikuler_id' => $ekskul->id,
            'student_id' => $a->id,
            'status' => EkstrakurikulerAnggota::STATUS_AKTIF,
            'keterangan' => 'Seleksi awal',
        ]);
        $this->assertDatabaseHas('ekstrakurikuler_anggota', [
            'ekstrakurikuler_id' => $ekskul->id,
            'student_id' => $b->id,
        ]);
        $this->assertSame(3, EkstrakurikulerAnggota::where('ekstrakurikuler_id', $ekskul->id)->count());
    }

    public function test_halaman_detail_memuat_modal_tarik_santri(): void
    {
        $ekskul = Ekstrakurikuler::create([
            'school_id' => $this->school->id,
            'nama' => 'Pramuka',
            'status' => Ekstrakurikuler::STATUS_AKTIF,
        ]);

        $this->actingAs($this->waka)
            ->get(route('waka.ekstrakurikuler.show', [$this->waka->id, $ekskul->id]))
            ->assertOk()
            ->assertSee('id="tarikAnggotaModal"', false)
            ->assertSee('openTarikModal()', false)
            ->assertSee(
                route('waka.ekstrakurikuler.anggota.tersedia', [$this->waka->id, $ekskul->id]),
                false
            );
    }

    private function student(string $name, string $status = 'active', ?School $school = null): Student
    {
        return Student::create([
            'school_id' => ($school ?? $this->school)->id,
            'name' => $name,
            'gender' => 'L',
            'status' => $status,
        ]);
    }

    private function otherSchool(): School
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Lain', 'code' => 'ULN',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '11223344',
            'name' => 'Sekolah Lain',
        ]);
    }
}

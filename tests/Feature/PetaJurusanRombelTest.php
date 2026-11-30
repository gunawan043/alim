<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academic\RombelSubjectProvisioner;
use App\Services\RaporSubjectOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Mapel yang ditandai jurusan di Peta Kurikulum hanya boleh sampai ke rombel
 * dengan jurusan itu; mapel umum tetap ke semua rombel.
 */
class PetaJurusanRombelTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private GradeLevel $grade;

    private Subject $umum;

    private Subject $bahasa;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Jurusan', 'code' => 'UJR',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '98765432',
            'name' => 'Sekolah Jurusan', 'school_level' => 'sma', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 11, 'name' => 'Kelas 11', 'code' => '11',
        ]);

        // Master jurusan sekolah (dikelola di halaman Rombongan Belajar).
        foreach ([['IPA', 'ipa'], ['Bahasa', 'bahasa']] as $i => [$name, $code]) {
            \App\Models\Track::create([
                'school_id' => $this->school->id, 'name' => $name, 'code' => $code,
                'sort_order' => $i, 'is_active' => true,
            ]);
        }

        $this->umum = Subject::create([
            'school_id' => $this->school->id, 'code' => 'PAI', 'name' => 'Pendidikan Agama',
            'category' => 'pondok', 'credit_hours' => 3,
        ]);

        $this->bahasa = Subject::create([
            'school_id' => $this->school->id, 'code' => 'BHS', 'name' => 'Bahasa Arab Lanjut',
            'category' => 'pondok', 'credit_hours' => 4,
        ]);

        GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $this->umum->id,
            'allocation_hours' => 3,
            'track' => null,
            'is_active' => true,
        ]);

        GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $this->bahasa->id,
            'allocation_hours' => 4,
            'track' => 'bahasa',
            'is_active' => true,
        ]);
    }

    private function group(string $name, ?string $peminatan): StudyGroup
    {
        return StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->grade->id,
            'name' => $name,
            'code' => $name,
            'peminatan' => $peminatan,
            'capacity' => 30,
            'is_active' => true,
        ]);
    }

    private function activeSubjects(StudyGroup $group): array
    {
        return StudyGroupSubject::query()
            ->where('study_group_id', $group->id)
            ->where('is_active', true)
            ->pluck('subject_id')
            ->all();
    }

    public function test_mapel_jurusan_hanya_masuk_rombel_jurusan_itu(): void
    {
        $rombelIpa = $this->group('11A', 'ipa');
        $rombelBahasa = $this->group('11B', 'bahasa');

        $ipaSubjects = $this->activeSubjects($rombelIpa);
        $bahasaSubjects = $this->activeSubjects($rombelBahasa);

        $this->assertContains($this->umum->id, $ipaSubjects, 'Mapel umum harus masuk semua rombel.');
        $this->assertContains($this->umum->id, $bahasaSubjects);
        $this->assertNotContains($this->bahasa->id, $ipaSubjects, 'Mapel jurusan Bahasa tidak boleh masuk rombel IPA.');
        $this->assertContains($this->bahasa->id, $bahasaSubjects);
    }

    public function test_ganti_jurusan_melepas_dan_mengaktifkan_mapel(): void
    {
        $group = $this->group('11C', 'ipa');
        $this->assertNotContains($this->bahasa->id, $this->activeSubjects($group));

        $group->update(['peminatan' => 'bahasa']);

        $this->assertContains($this->bahasa->id, $this->activeSubjects($group));
        $this->assertContains($this->umum->id, $this->activeSubjects($group));

        // Rombel diajukan jurusannya lewat formulir rombel, lalu dikosongkan.
        $user = User::create([
            'name' => 'Admin Jurusan', 'email' => 'admin.ganti@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
        $url = route('user.study-groups.update', ['userId' => $user->id, 'id' => $group->id]);

        $this->actingAs($user)->put($url, [
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->grade->id,
            'name' => '11C',
            'code' => '11C',
            'peminatan' => '',
            'capacity' => 30,
            'is_active' => 1,
        ])->assertRedirect();

        $group->refresh();
        $this->assertNull($group->peminatan);

        // Tanpa jurusan = rombel menerima semua mapel tingkat.
        $this->assertContains($this->bahasa->id, $this->activeSubjects($group));
    }

    public function test_provisioner_tidak_memberi_mapel_jurusan_lain(): void
    {
        // Rombel tanpa jurusan menerima semua mapel tingkat (termasuk mapel jurusan).
        $group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->grade->id,
            'name' => '11E',
            'code' => '11E',
            'capacity' => 30,
            'is_active' => true,
        ]);

        $this->assertContains($this->bahasa->id, $this->activeSubjects($group), 'Rombel tanpa jurusan menerima semua mapel tingkat.');

        $group->forceFill(['peminatan' => 'ipa'])->save();
        $this->assertNotContains($this->bahasa->id, $this->activeSubjects($group));
    }

    public function test_urutan_rapor_memakai_baris_jurusan_rombel(): void
    {
        $ipaMeta = GradeLevelSubject::query()
            ->where('grade_level_id', $this->grade->id)
            ->where('subject_id', $this->umum->id)
            ->firstOrFail();

        // Dua baris mapel yang sama: satu jurusan IPA (urutan 5), satu umum (urutan 1).
        GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $this->umum->id,
            'allocation_hours' => 3,
            'track' => 'ipa',
            'sort_order' => 5,
            'subject_source' => 'pondok',
            'is_active' => true,
        ]);
        $ipaMeta->update(['sort_order' => 1, 'subject_source' => 'dinas']);

        $ordered = app(RaporSubjectOrderService::class)->sortSubjects(
            Subject::whereIn('id', [$this->umum->id])->get(),
            $this->grade->id,
            $this->year->id,
            'ipa',
        );

        $this->assertSame($this->umum->id, $ordered->first()->id);

        $meta = app(RaporSubjectOrderService::class)->structureMeta(
            $this->grade->id,
            $this->year->id,
            [$this->umum->id],
            'ipa',
        );

        $this->assertSame('ipa', $meta->get($this->umum->id)->track);
        $this->assertSame(5, $meta->get($this->umum->id)->sort_order);
    }

    public function test_peminatan_divalidasi_dari_form_rombel(): void
    {
        $user = User::create([
            'name' => 'Admin Jurusan', 'email' => 'admin.jurusan@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);

        $this->actingAs($user)->post(route('user.study-groups.store', ['userId' => $user->id]), [
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->grade->id,
            'name' => '11E',
            'code' => '11E',
            'peminatan' => 'ipa',
            'capacity' => 30,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertSame('ipa', StudyGroup::where('name', '11E')->value('peminatan'));
    }

    /**
     * Halaman Pengaturan Rombel memuat kotak Jurusan & Mapel Rombel untuk
     * Kelas 11/12, lengkap dengan ringkasan mapel tiap rombel.
     */
    public function test_halaman_rombel_menampilkan_pengaturan_jurusan(): void
    {
        $tanpaJurusan = $this->group('11A', null);
        $this->group('11B', 'bahasa');

        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('user.study-groups.index', ['userId' => $user->id, 'academic_year_id' => $this->year->id]))
            ->assertOk()
            ->assertSee('Jurusan &amp; Mapel Rombel', false)
            ->assertSee('Daftar Jurusan')
            ->assertSee('Tanpa jurusan — semua mapel')
            ->assertSee('Semua mapel tingkat (2)')
            // Rombel Bahasa: 1 mapel umum + 1 mapel jurusan Bahasa.
            ->assertSee('2 mapel: 1 umum + 1 Bahasa');

        $this->assertTrue($tanpaJurusan->exists);
    }

    /**
     * Mapel bertanda jurusan tanpa rombel pemakai tidak merusak halaman,
     * tetapi diberi peringatan yang menunjuk ke perbaikan.
     */
    public function test_peringatan_mapel_jurusan_tanpa_rombel_pemakai(): void
    {
        $this->group('11A', 'ipa');

        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('user.study-groups.index', ['userId' => $user->id, 'academic_year_id' => $this->year->id]))
            ->assertOk()
            ->assertSee('belum ada rombel berjurusan Bahasa');
    }

    /**
     * Menambah jurusan baru dari halaman rombel membuatnya dapat dipakai
     * rombel pada periode berikutnya.
     */
    public function test_tambah_jurusan_baru_dan_terapkan_ke_rombel(): void
    {
        $group = $this->group('11A', null);
        $user = $this->admin();

        $this->actingAs($user)->post(
            route('user.study-groups.jurusan.store', ['userId' => $user->id]),
            ['school_id' => $this->school->id, 'name' => 'Tahfidz', 'code' => 'TAHFIDZ'],
        )->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tracks', [
            'school_id' => $this->school->id, 'code' => 'tahfidz', 'name' => 'Tahfidz',
        ]);

        $this->actingAs($user)->put(
            route('user.study-groups.jurusan.rombel', ['userId' => $user->id, 'id' => $group->id]),
            ['peminatan' => 'tahfidz'],
        )->assertRedirect()->assertSessionHas('success');

        $group->refresh();
        $this->assertSame('tahfidz', $group->peminatan);
        $this->assertSame('Tahfidz', $group->peminatanLabel());

        // Mapel umum tetap, mapel jurusan lain (Bahasa) dilepas.
        $aktif = $this->activeSubjects($group);
        $this->assertContains($this->umum->id, $aktif);
        $this->assertNotContains($this->bahasa->id, $aktif);

        // Kembali tanpa jurusan → menerima semua mapel tingkat lagi.
        $this->actingAs($user)->put(
            route('user.study-groups.jurusan.rombel', ['userId' => $user->id, 'id' => $group->id]),
            ['peminatan' => ''],
        )->assertRedirect();

        $this->assertNull($group->fresh()->peminatan);
        $this->assertContains($this->bahasa->id, $this->activeSubjects($group));
    }

    public function test_jurusan_tidak_terdaftar_ditolak_dengan_jalan_keluar(): void
    {
        $group = $this->group('11A', null);
        $user = $this->admin();

        $this->actingAs($user)->put(
            route('user.study-groups.jurusan.rombel', ['userId' => $user->id, 'id' => $group->id]),
            ['peminatan' => 'kedokteran'],
        )->assertRedirect()->assertSessionHas('error');

        $this->assertNull($group->fresh()->peminatan);
        $this->assertSame(
            'Jurusan tidak terdaftar. Tambahkan dulu pada Daftar Jurusan.',
            session('error')
        );
    }

    public function test_jurusan_masih_dipakai_tidak_bisa_dihapus(): void
    {
        $this->group('11B', 'bahasa');
        $user = $this->admin();
        $track = \App\Models\Track::where('school_id', $this->school->id)->where('code', 'bahasa')->firstOrFail();

        $this->actingAs($user)->delete(
            route('user.study-groups.jurusan.destroy', ['userId' => $user->id, 'id' => $track->id])
        )->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseHas('tracks', ['id' => $track->id]);
    }

    public function test_terapkan_jurusan_massal_ke_beberapa_rombel(): void
    {
        $a = $this->group('11A', null);
        $b = $this->group('11B', null);
        $user = $this->admin();

        $this->actingAs($user)->put(
            route('user.study-groups.jurusan.bulk', ['userId' => $user->id]),
            ['group_ids' => [$a->id, $b->id], 'peminatan' => 'ipa'],
        )->assertRedirect()->assertSessionHas('success');

        $this->assertSame('ipa', $a->fresh()->peminatan);
        $this->assertSame('ipa', $b->fresh()->peminatan);
        $this->assertNotContains($this->bahasa->id, $this->activeSubjects($a->fresh()));
    }

    /**
     * Kotak pengaturan jurusan tidak muncul pada tingkat yang bukan 11/12.
     */
    public function test_kotak_jurusan_tidak_muncul_untuk_kelas_bawah(): void
    {
        $grade10 = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 10, 'name' => 'Kelas 10', 'code' => '10',
        ]);

        StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade10->id,
            'name' => '10A', 'code' => '10A', 'capacity' => 30, 'is_active' => true,
        ]);

        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('user.study-groups.index', ['userId' => $user->id, 'academic_year_id' => $this->year->id]))
            ->assertOk()
            ->assertDontSee('Jurusan &amp; Mapel Rombel', false);
    }

    /**
     * Halaman detail rombel menampilkan jurusan beserta mapel yang diterima.
     */
    public function test_detail_rombel_menampilkan_jurusan_dan_ringkasan_mapel(): void
    {
        // Mapel bertanda jurusan IPA, untuk memastikan rombel Bahasa tidak menerimanya.
        $fisika = Subject::create([
            'school_id' => $this->school->id, 'code' => 'FIS', 'name' => 'Fisika',
            'category' => 'dinas', 'credit_hours' => 3,
        ]);
        GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $fisika->id,
            'allocation_hours' => 3,
            'track' => 'ipa',
            'is_active' => true,
        ]);

        $rombelBahasa = $this->group('11B', 'bahasa');
        $rombelIpa = $this->group('11A', 'ipa');
        $rombelTanpa = $this->group('11C', null);

        $user = $this->admin();

        $html = $this->actingAs($user)
            ->get(route('user.study-groups.show', ['userId' => $user->id, 'id' => $rombelBahasa->id]))
            ->assertOk()
            ->getContent();

        $blokJurusan = Str::between($html, '<th class="text-muted">Jurusan</th>', '</tr>');

        $this->assertStringContainsString('Bahasa', $blokJurusan);
        $this->assertStringContainsString('2 mapel: 1 umum + 1 Bahasa', $blokJurusan);
        // Mapel jurusan IPA belum diterima rombel ini.
        $this->assertStringContainsString('Tidak diterima rombel ini', $blokJurusan);
        $this->assertStringContainsString('IPA (1 mapel)', $blokJurusan);

        $this->actingAs($user)
            ->get(route('user.study-groups.show', ['userId' => $user->id, 'id' => $rombelIpa->id]))
            ->assertOk()
            ->assertSee('2 mapel: 1 umum + 1 IPA');

        $this->actingAs($user)
            ->get(route('user.study-groups.show', ['userId' => $user->id, 'id' => $rombelTanpa->id]))
            ->assertOk()
            ->assertSee('Tanpa jurusan')
            ->assertSee('Semua mapel tingkat (3)');
    }

    public function test_detail_rombel_kelas_10_tanpa_baris_jurusan(): void
    {
        $grade10 = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 10, 'name' => 'Kelas 10', 'code' => '10',
        ]);

        $group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade10->id,
            'name' => '10A', 'code' => '10A', 'capacity' => 30, 'is_active' => true,
        ]);

        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('user.study-groups.show', ['userId' => $user->id, 'id' => $group->id]))
            ->assertOk()
            ->assertDontSee('Tanpa jurusan');
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Jurusan', 'email' => 'admin.jurusan2@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
    }
}

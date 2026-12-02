<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\GuruPendampingHours;
use App\Services\KurikulumAccess;
use App\Services\SubjectHoursSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Satu mapel boleh punya JP berbeda per jurusan di Peta Kurikulum
 * (mis. Bahasa Inggris 3 JP untuk IPA, 2 JP untuk Bahasa). JP tiap baris
 * harus tersimpan, tersebar, dan terbaca sendiri-sendiri — tidak saling
 * menimpa dan tidak tertukar antar jurusan.
 */
class JpPerJurusanTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private GradeLevel $grade;

    private Subject $mapel;

    private GradeLevelSubject $barisIpa;

    private GradeLevelSubject $barisBahasa;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit JP', 'code' => 'UJP',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '12345000',
            'name' => 'Sekolah JP Jurusan', 'school_level' => 'sma', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 11, 'name' => 'Kelas 11', 'code' => '11',
        ]);

        foreach ([['IPA', 'ipa'], ['Bahasa', 'bahasa']] as $i => [$name, $code]) {
            \App\Models\Track::create([
                'school_id' => $this->school->id, 'name' => $name, 'code' => $code,
                'sort_order' => $i, 'is_active' => true,
            ]);
        }

        $this->mapel = Subject::create([
            'school_id' => $this->school->id, 'code' => 'BIG', 'name' => 'Bahasa Inggris',
            'category' => 'dinas', 'credit_hours' => 2,
        ]);

        $this->barisIpa = $this->baris('ipa', 3, 1);
        $this->barisBahasa = $this->baris('bahasa', 2, 1);
    }

    private function baris(?string $track, int $hours, ?int $sort): GradeLevelSubject
    {
        return GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $this->mapel->id,
            'allocation_hours' => $hours,
            'track' => $track,
            'sort_order' => $sort,
            'is_active' => true,
        ]);
    }

    private function group(string $name, string $peminatan): StudyGroup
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

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin JP', 'email' => 'admin.jp.'.Str::random(6).'@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
    }

    private function izinkanKurikulum(): void
    {
        $this->app->instance(KurikulumAccess::class, new class extends KurikulumAccess
        {
            public function canManageSubjectHours($user): bool
            {
                return true;
            }

            public function isKurikulumTeam($user): bool
            {
                return true;
            }

            public function canAccessKurikulumModule($user): bool
            {
                return true;
            }
        });
        $this->withoutMiddleware();
    }

    public function test_simpan_jp_per_baris_tidak_saling_menimpa(): void
    {
        $ipa = $this->group('11A', 'ipa');
        $bahasa = $this->group('11B', 'bahasa');

        $sync = app(SubjectHoursSynchronizer::class);

        // Mengubah JP baris IPA tidak boleh mengubah JP baris Bahasa.
        $sync->applyStructureHours($this->barisIpa->id, 4);

        $this->assertSame(4, $this->barisIpa->fresh()->allocation_hours);
        $this->assertSame(2, $this->barisBahasa->fresh()->allocation_hours, 'JP jurusan Bahasa tidak boleh tertimpa.');

        $this->assertSame(
            4.0,
            (float) \App\Models\StudyGroupSubject::where('study_group_id', $ipa->id)->where('subject_id', $this->mapel->id)->value('weekly_hours')
        );
        $this->assertSame(
            2.0,
            (float) \App\Models\StudyGroupSubject::where('study_group_id', $bahasa->id)->where('subject_id', $this->mapel->id)->value('weekly_hours')
        );
    }

    public function test_penugasan_guru_ikut_menyesuaikan_jurusan(): void
    {
        $ipa = $this->group('11C', 'ipa');
        $bahasa = $this->group('11D', 'bahasa');
        $guru = $this->admin();

        $sk = \App\Models\InstitutionDecree::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'SK JP Jurusan',
            'decree_number' => 'SK-1/JPJ/2026',
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
        ]);

        foreach ([$ipa, $bahasa] as $group) {
            TeachingAssignment::create([
                'decree_id' => $sk->id,
                'teacher_id' => $guru->id,
                'subject_id' => $this->mapel->id,
                'study_group_id' => $group->id,
                'school_id' => $this->school->id,
                'academic_year_id' => $this->year->id,
                'weekly_hours' => 1,
                'status' => 'active',
            ]);
        }

        app(SubjectHoursSynchronizer::class)->applyStructureHours($this->barisIpa->id, 3);

        $this->assertSame(3, (int) TeachingAssignment::where('study_group_id', $ipa->id)->value('weekly_hours'));
        $this->assertSame(1, (int) TeachingAssignment::where('study_group_id', $bahasa->id)->value('weekly_hours'));
    }

    public function test_simpan_peta_dari_formulir_tersimpan_per_baris(): void
    {
        $ipa = $this->group('11E', 'ipa');
        $bahasa = $this->group('11F', 'bahasa');

        $user = $this->admin();

        $this->izinkanKurikulum();

        $this->actingAs($user)->post(
            route('user.kurikulum.peta.save', ['userId' => $user->id]),
            [
                'academic_year_id' => $this->year->id,
                'semester' => 'ganjil',
                'jp_struktur' => [
                    $this->barisIpa->id => 5,
                    $this->barisBahasa->id => 1,
                ],
            ],
        )->assertRedirect();

        $this->assertSame(5, $this->barisIpa->fresh()->allocation_hours);
        $this->assertSame(1, $this->barisBahasa->fresh()->allocation_hours);

        $this->assertSame(
            5.0,
            (float) \App\Models\StudyGroupSubject::where('study_group_id', $ipa->id)->where('subject_id', $this->mapel->id)->value('weekly_hours')
        );
        $this->assertSame(
            1.0,
            (float) \App\Models\StudyGroupSubject::where('study_group_id', $bahasa->id)->where('subject_id', $this->mapel->id)->value('weekly_hours')
        );
    }

    public function test_guru_pendamping_membaca_jp_sesuai_jurusan_rombel(): void
    {
        $ipa = $this->group('11G', 'ipa');
        $bahasa = $this->group('11H', 'bahasa');

        $jenis = \App\Models\JenisGtk::create(['nama' => 'Guru']);
        $tipe = \App\Models\AdditionalTaskType::create([
            'nama' => 'Guru Pendamping', 'kode' => 'guru-pendamping',
            'jenis_gtk_id' => $jenis->id, 'is_active' => true,
        ]);
        \App\Models\AdditionalTaskSubject::create([
            'additional_task_type_id' => $tipe->id,
            'subject_id' => $this->mapel->id,
            'urutan' => 1,
        ]);

        $hours = app(GuruPendampingHours::class)->forGroups($tipe, [$ipa->id, $bahasa->id], $this->school->id);

        $this->assertSame(3, $hours[$ipa->id]['subject_hours'][$this->mapel->id], 'Rombel IPA harus memakai JP baris IPA.');
        $this->assertSame(2, $hours[$bahasa->id]['subject_hours'][$this->mapel->id], 'Rombel Bahasa harus memakai JP baris Bahasa.');
    }

    public function test_memberi_jurusan_pada_baris_umum_memecah_mapel_per_jurusan(): void
    {
        $user = $this->admin();
        $this->izinkanKurikulum();

        // Semula mapel umum; satu baris untuk semua rombel.
        $this->barisIpa->delete();
        $umum = GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $this->mapel->id,
            'allocation_hours' => 2,
            'track' => null,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($user)->postJson(
            route('user.kurikulum.peta.track', ['userId' => $user->id]),
            ['structure_id' => $umum->id, 'track' => 'ipa'],
        )->assertOk();

        $rows = GradeLevelSubject::query()
            ->where('grade_level_id', $this->grade->id)
            ->where('subject_id', $this->mapel->id)
            ->get();

        $this->assertSame(
            ['bahasa', 'ipa'],
            $rows->pluck('track')->sort()->values()->all(),
            'Memberi jurusan pada baris umum harus memecah mapel: jurusan lain mendapat baris sendiri, bukan hilang.'
        );
        $this->assertTrue(
            $rows->every(fn ($r) => (int) $r->allocation_hours === 2),
            'Baris baru memakai JP baris asal sampai diubah sesuai matriks.'
        );
        $this->assertTrue(
            $rows->every(fn ($r) => (int) $r->sort_order === 1),
            'Urutan rapor milik mapel: semua baris jurusan duduk pada urutan yang sama.'
        );

    }

    public function test_menyimpan_jp_peta_ikut_mengubah_jadwal_rombel(): void
    {
        // Kasus produksi: Peta jurusan IPA 3 JP, jadwal rombel masih 2 JP
        // (angka bawaan), sehingga editor SK menampilkan 2 JP.
        $ipa = $this->group('11J', 'ipa');
        $bahasa = $this->group('11K', 'bahasa');

        $jadwal = fn (StudyGroup $g) => (float) \App\Models\StudyGroupSubject::query()
            ->where('study_group_id', $g->id)
            ->where('subject_id', $this->mapel->id)
            ->value('weekly_hours');

        $this->assertSame(3.0, $jadwal($ipa));
        $this->assertSame(2.0, $jadwal($bahasa));

        // JP baris IPA dinaikkan: jadwal rombel IPA wajib ikut, rombel Bahasa tidak.
        app(SubjectHoursSynchronizer::class)->applyStructureHours($this->barisIpa->id, 4);

        $this->assertSame(4.0, $jadwal($ipa));
        $this->assertSame(2.0, $jadwal($bahasa));
    }

    public function test_penyesuaian_jadwal_manual_tetap_dipertahankan(): void
    {
        $ipa = $this->group('11L', 'ipa');

        // Jadwal disesuaikan manual (bukan angka bawaan 2) — jangan ditimpa.
        \App\Models\StudyGroupSubject::query()
            ->where('study_group_id', $ipa->id)
            ->where('subject_id', $this->mapel->id)
            ->update(['weekly_hours' => 5]);

        app(\App\Services\Academic\RombelSubjectProvisioner::class)->provisionGradeLevelRow($this->barisIpa);

        $this->assertSame(
            5.0,
            (float) \App\Models\StudyGroupSubject::query()
                ->where('study_group_id', $ipa->id)
                ->where('subject_id', $this->mapel->id)
                ->value('weekly_hours')
        );
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Default JP pada matriks editor SK harus mengikuti Peta Kurikulum untuk
 * jurusan rombel, bukan angka jadwal rombel yang bisa tertinggal.
 *
 * Kasus produksi: Peta jurusan IPA 3 JP, jadwal rombel masih 2 JP sehingga
 * matriks menampilkan 2 JP untuk rombel IPA.
 */
class SkDefaultJpPetaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private GradeLevel $grade;

    private Subject $mapel;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit SK JP', 'code' => 'USKJP',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '12345001',
            'name' => 'Sekolah SK JP', 'school_level' => 'sma', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 12, 'name' => 'Kelas 12', 'code' => '12',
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

        foreach ([['ipa', 3], ['bahasa', 2]] as [$track, $hours]) {
            GradeLevelSubject::create([
                'grade_level_id' => $this->grade->id,
                'academic_year_id' => $this->year->id,
                'subject_id' => $this->mapel->id,
                'allocation_hours' => $hours,
                'track' => $track,
                'is_active' => true,
            ]);
        }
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

    private function jadwal(StudyGroup $group, float $hours): void
    {
        // Rombel baru sudah dibekali mapel tingkat (2 JP); jadwal di sini
        // menggambarkan angka yang tertinggal di data.
        StudyGroupSubject::updateOrCreate(
            [
                'study_group_id' => $group->id,
                'subject_id' => $this->mapel->id,
                'academic_year_id' => $this->year->id,
            ],
            [
                'school_id' => $this->school->id,
                'weekly_hours' => $hours,
                'is_active' => true,
            ],
        );
    }

    private function defaults(): array
    {
        $method = new \ReflectionMethod(\App\Http\Controllers\InstitutionDecreeController::class, 'petaDefaults');
        $method->setAccessible(true);

        $groups = StudyGroup::where('school_id', $this->school->id)->where('academic_year_id', $this->year->id)->get();

        return $method->invoke(
            app(\App\Http\Controllers\InstitutionDecreeController::class),
            $groups,
            $this->year->id,
        );
    }

    public function test_default_jp_mengikuti_peta_jurusan_bukan_jadwal(): void
    {
        $ipa = $this->group('12C', 'ipa');
        $bahasa = $this->group('12A', 'bahasa');

        // Jadwal rombel tertinggal: keduanya 2 JP.
        $this->jadwal($ipa, 2);
        $this->jadwal($bahasa, 2);

        $defaults = $this->defaults();

        $this->assertSame(
            3.0,
            $defaults[$this->mapel->id.'|'.$ipa->id] ?? null,
            'Rombel IPA harus memakai JP baris IPA (3 JP) walau jadwalnya 2 JP.'
        );
        $this->assertSame(
            2.0,
            $defaults[$this->mapel->id.'|'.$bahasa->id] ?? null,
            'Rombel Bahasa memakai JP baris Bahasa (2 JP).'
        );
    }

    public function test_rombel_tanpa_jurusan_memakai_jp_terbesar(): void
    {
        $tanpa = $this->group('12X', '');

        $defaults = $this->defaults();

        $this->assertSame(3.0, $defaults[$this->mapel->id.'|'.$tanpa->id] ?? null);
    }
}

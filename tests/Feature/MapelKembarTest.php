<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Services\SubjectDeduplicator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Mapel kembar (nama sama) digabung ke satu mapel induk: satu pilihan mapel
 * di editor SK, sementara JP tetap mengikuti jurusan rombel lewat baris Peta.
 */
class MapelKembarTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private GradeLevel $grade;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Kembar', 'code' => 'UKMB',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '12345002',
            'name' => 'Sekolah Kembar', 'school_level' => 'sma', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 12, 'name' => 'Kelas 12', 'code' => '12',
        ]);
    }

    private function mapel(string $code, bool $active = true): Subject
    {
        return Subject::create([
            'school_id' => $this->school->id, 'code' => $code, 'name' => 'Bahasa Inggris',
            'category' => 'dinas', 'credit_hours' => 2, 'is_active' => $active,
        ]);
    }

    private function group(string $name, string $peminatan): StudyGroup
    {
        return StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->grade->id,
            'name' => $name, 'code' => $name, 'peminatan' => $peminatan,
            'capacity' => 30, 'is_active' => true,
        ]);
    }

    private function baris(Subject $mapel, ?string $track, int $hours): GradeLevelSubject
    {
        return GradeLevelSubject::create([
            'grade_level_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $mapel->id,
            'allocation_hours' => $hours,
            'track' => $track,
            'is_active' => true,
        ]);
    }

    public function test_laporan_menunjuk_induk_yang_paling_dipakai_peta(): void
    {
        $kecil = $this->mapel('BIG');
        $induk = $this->mapel('BIGB');

        $this->baris($kecil, null, 2);
        $this->baris($induk, 'ipa', 3);
        $this->baris($induk, 'bahasa', 2);

        $laporan = app(SubjectDeduplicator::class)->laporan([$this->school->id]);

        $this->assertCount(1, $laporan);
        $this->assertSame($induk->code, $laporan[0]['induk']);
    }

    public function test_gabung_memindahkan_baris_peta_dan_menonaktifkan_duplikat(): void
    {
        $kecil = $this->mapel('BIG');
        $induk = $this->mapel('BIGB');
        // Induk = yang punya baris jurusan (paling banyak dipakai Peta).
        $this->baris($induk, 'ipa', 2);
        $this->baris($kecil, null, 3);

        // Kondisi nyata sebelum dirapikan: jadwal rombel memakai duplikat.
        $rombel = $this->group('12C', 'ipa');
        $jadwal = StudyGroupSubject::where('study_group_id', $rombel->id)->get();
        $this->assertTrue($jadwal->count() > 0, 'Rombel baru harus dibekali mapel tingkat.');

        $indukIds = Subject::where('school_id', $this->school->id)
            ->where('name', 'Bahasa Inggris')
            ->whereKeyNot($kecil->id)
            ->pluck('id')
            ->all();

        StudyGroupSubject::query()
            ->where('study_group_id', $rombel->id)
            ->whereIn('subject_id', $indukIds)
            ->delete();

        StudyGroupSubject::query()
            ->whereKey($jadwal->first()->id)
            ->update(['subject_id' => $kecil->id, 'weekly_hours' => 2]);

        $ringkasan = app(SubjectDeduplicator::class)->gabungkan([$this->school->id]);

        $this->assertNotEmpty($ringkasan);
        $this->assertFalse((bool) $kecil->fresh()->is_active, 'Duplikat harus dinonaktifkan.');

        // Baris umum pindah ke induk, tidak ada lagi baris milik duplikat.
        $this->assertSame(0, GradeLevelSubject::where('subject_id', $kecil->id)->where('is_active', true)->count());
        $this->assertEqualsCanonicalizing(
            [null, 'ipa'],
            GradeLevelSubject::where('subject_id', $induk->id)->where('is_active', true)->pluck('track')->all()
        );

        // Jadwal rombel sekarang memakai mapel induk.
        $this->assertSame(
            $induk->id,
            StudyGroupSubject::where('study_group_id', $rombel->id)->value('subject_id')
        );
    }

    public function test_hanya_satu_pilihan_mapel_setelah_digabung(): void
    {
        $kecil = $this->mapel('BIG');
        $induk = $this->mapel('BIGB');

        $this->baris($kecil, null, 2);
        $this->baris($induk, 'ipa', 3);

        app(SubjectDeduplicator::class)->gabungkan([$this->school->id]);

        $this->assertSame(
            1,
            Subject::where('school_id', $this->school->id)->where('name', 'Bahasa Inggris')->where('is_active', true)->count(),
            'Setelah digabung hanya satu "Bahasa Inggris" aktif.'
        );
    }

    /**
     * Kondisi nyata di produksi: satu mapel "Bahasa Inggris" dipecah menjadi
     * beberapa data, masing-masing memegang satu jurusan. Setelah digabung
     * semua baris Peta harus berkumpul di induk dengan JP yang tetap:
     * IPA 3 JP, Bahasa 2 JP — bukan saling menimpa.
     */
    public function test_gabung_menyatukan_baris_jurusan_tanpa_mengubah_jp(): void
    {
        $umum = $this->mapel('BIG');
        $ipa = $this->mapel('BIGA');
        $bahasa = $this->mapel('BIGB');

        $this->baris($umum, null, 2);
        $this->baris($ipa, 'ipa', 3);
        $this->baris($bahasa, 'bahasa', 2);

        app(SubjectDeduplicator::class)->gabungkan([$this->school->id]);

        $aktif = Subject::where('school_id', $this->school->id)
            ->where('name', 'Bahasa Inggris')->where('is_active', true)->get();

        $this->assertCount(1, $aktif);
        $induk = $aktif->first();

        $jp = GradeLevelSubject::where('subject_id', $induk->id)->where('is_active', true)
            ->get()->mapWithKeys(fn ($r) => [strtolower(trim((string) $r->track)) => (float) $r->allocation_hours]);

        $this->assertSame(3.0, $jp['ipa'], 'JP jurusan IPA harus tetap 3.');
        $this->assertSame(2.0, $jp['bahasa'], 'JP jurusan Bahasa harus tetap 2.');
        $this->assertSame(2.0, $jp[''], 'Baris umum tetap 2 JP.');
    }

    /**
     * Mapel kembar bisa berada di sekolah lain dalam satu unit; laporan tanpa
     * batas sekolah menampilkan kelompok per sekolah dan penggabungan
     * mengerjakan semuanya.
     */
    public function test_laporan_dan_gabung_menjangkau_semua_sekolah(): void
    {
        $this->mapel('BIG');
        $this->mapel('BIG2');

        $laporan = app(SubjectDeduplicator::class)->laporan(null);

        $this->assertCount(1, $laporan);
        $this->assertSame($this->school->id, $laporan[0]['school_id']);

        $ringkasan = app(SubjectDeduplicator::class)->gabungkan(null);

        $this->assertCount(1, $ringkasan);
        $this->assertSame(
            1,
            Subject::where('school_id', $this->school->id)->where('name', 'Bahasa Inggris')->where('is_active', true)->count()
        );
    }
}

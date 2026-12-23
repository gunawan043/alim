<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\HumasAnnouncement;
use App\Models\Kaldik;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\WaliSantri;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Agenda wali (Beranda "Agenda terdekat", Kalender, agenda sekolah) hanya berisi
 * Kaldik & Agenda Kegiatan yang dibuat langsung — bukan salinan otomatis dari
 * Info/Broadcast/slider Humas, dan bukan agenda pribadi staf.
 */
class MobileGuardianAgendaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::factory()->create(['name' => 'Unit Agenda', 'is_active' => true]);
        $this->school = School::factory()->create([
            'name' => 'Sekolah Agenda',
            'work_unit_id' => $unit->id,
            'is_active' => true,
        ]);
        $unique = str_pad((string) random_int(1, 99999999), 10, '0', STR_PAD_LEFT);
        $student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'name' => 'Santri Agenda',
            'nik' => '710202'.$unique,
            'nisn' => $unique,
            'gender' => 'P',
            'status' => 'active',
            'birth_place' => 'Mataram',
            'birth_date' => '2012-01-01',
        ]);
        $wali = User::factory()->create(['is_wali' => true, 'is_active' => true]);
        WaliSantri::create([
            'user_id' => $wali->id,
            'student_id' => $student->id,
            'school_id' => $this->school->id,
            'role' => 'ibu',
            'is_primary' => true,
            'status' => WaliSantri::STATUS_ACTIVE,
            'verified_at' => now(),
            'verified_by' => $wali->id,
        ]);

        $year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addYear()->toDateString(),
        ]);
        $date = now()->addDays(3)->toDateString();
        $make = fn (array $attrs) => Kaldik::create(array_merge([
            'academic_year_id' => $year->id,
            'semester' => 'ganjil',
            'type' => Kaldik::TYPE_KEGIATAN,
            'category' => Kaldik::CATEGORY_AGENDA,
            'visibility' => Kaldik::VISIBILITY_SATUAN,
            'work_unit_id' => $unit->id,
            'start_date' => $date,
            'end_date' => $date,
            'is_active' => true,
        ], $attrs));

        $make(['name' => 'Kaldik Pondok', 'category' => Kaldik::CATEGORY_KALDIK, 'work_unit_id' => null]);
        $make(['name' => 'Agenda Kegiatan Sekolah']);
        $make([
            'name' => 'Salinan Pengumuman',
            'source_type' => HumasAnnouncement::class,
            'source_id' => (string) Str::uuid(),
        ]);
        $make(['name' => 'Agenda Pribadi Staf', 'visibility' => Kaldik::VISIBILITY_PRIBADI, 'owner_user_id' => $wali->id]);

        Sanctum::actingAs($wali, ['*'], 'sanctum');
    }

    public function test_kalender_hanya_berisi_kaldik_dan_agenda_kegiatan_langsung(): void
    {
        $names = collect(
            $this->withHeaders(['X-Active-School-Id' => $this->school->id])
                ->getJson('/api/mobile/v1/kalender')
                ->assertOk()
                ->json('data.kalender')
        )->pluck('name')->sort()->values()->all();

        $this->assertSame(['Agenda Kegiatan Sekolah', 'Kaldik Pondok'], $names);
    }

    public function test_agenda_sekolah_tanpa_salinan_pengumuman_dan_agenda_pribadi(): void
    {
        $names = collect(
            $this->withHeaders(['X-Active-School-Id' => $this->school->id])
                ->getJson('/api/mobile/v1/agendas')
                ->assertOk()
                ->json('data.records')
        )->pluck('name')->all();

        $this->assertSame(['Agenda Kegiatan Sekolah'], $names);
    }
}

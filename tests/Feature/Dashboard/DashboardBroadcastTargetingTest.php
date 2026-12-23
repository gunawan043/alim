<?php

namespace Tests\Feature\Dashboard;

use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\GradeLevel;
use App\Models\HumasAnnouncement;
use App\Models\StudyGroup;
use App\Services\Dashboard\DashboardContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Modal broadcast dashboard hanya memuat broadcast terbit yang memang
 * ditujukan kepada pegawai ini (bukan draft, bukan khusus wali, bukan
 * asrama lain).
 */
class DashboardBroadcastTargetingTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    private function broadcast(string $title, array $attrs = []): HumasAnnouncement
    {
        return HumasAnnouncement::create(array_merge([
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::random(5),
            'category' => 'broadcast',
            'target_type' => 'global',
            'recipient_group' => 'both',
            'audience' => 'all',
            'content' => 'Isi '.$title,
            'status' => 'published',
            'published_at' => now()->subHour(),
        ], $attrs));
    }

    public function test_broadcast_modal_only_shows_broadcasts_meant_for_this_employee(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');

        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true, 'start_date' => '2026-07-01', 'end_date' => '2027-06-30']);
        $grade = GradeLevel::create(['school_id' => $school->id, 'level' => 7, 'name' => 'Kelas 7', 'fase' => 'D', 'is_active' => true]);
        $kelasSaya = StudyGroup::create(['school_id' => $school->id, 'academic_year_id' => $year->id, 'grade_level_id' => $grade->id, 'name' => '7A', 'code' => '7A', 'capacity' => 30, 'is_active' => true, 'homeroom_teacher_id' => $guru->id]);

        $asramaSaya = Dormitory::create(['work_unit_id' => $school->work_unit_id, 'school_id' => $school->id, 'code' => 'AS-1', 'name' => 'Asrama Saya', 'gender' => 'putra', 'head_id' => $guru->id]);
        $asramaLain = Dormitory::create(['work_unit_id' => $school->work_unit_id, 'school_id' => $school->id, 'code' => 'AS-2', 'name' => 'Asrama Lain', 'gender' => 'putra']);

        $this->broadcast('Global untuk semua');
        $this->broadcast('Sekolah saya', ['target_type' => 'school', 'school_id' => $school->id]);
        $this->broadcast('Kelas saya', ['target_type' => 'class', 'school_id' => $school->id, 'study_group_id' => $kelasSaya->id]);
        $this->broadcast('Asrama saya', ['target_type' => 'dormitory', 'school_id' => $school->id, 'dormitory_id' => $asramaSaya->id]);

        $this->broadcast('Draft kelas saya', ['target_type' => 'class', 'study_group_id' => $kelasSaya->id, 'status' => 'draft']);
        $this->broadcast('Pengumuman biasa kelas saya', ['category' => 'umum', 'target_type' => 'class', 'study_group_id' => $kelasSaya->id]);
        $this->broadcast('Khusus wali', ['recipient_group' => 'wali', 'audience' => 'wali']);
        $this->broadcast('Asrama lain', ['target_type' => 'dormitory', 'school_id' => $school->id, 'dormitory_id' => $asramaLain->id]);

        $titles = app(DashboardContextService::class)
            ->pendingBroadcasts($guru, ['school_ids' => [$school->id]])
            ->pluck('title')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Asrama saya', 'Global untuk semua', 'Kelas saya', 'Sekolah saya'], $titles);
    }
}

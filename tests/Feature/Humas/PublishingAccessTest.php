<?php

namespace Tests\Feature\Humas;

use App\Models\GradeLevel;
use App\Models\HumasAnnouncement;
use App\Models\HumasSlider;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\Broadcast\AnnouncementNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Broadcast, pengumuman, dan slider menjangkau seluruh wali (termasuk lewat
 * WhatsApp). Hanya pimpinan satuan / Tata Usaha / Humas / admin yang boleh
 * menerbitkan; publish & kirim tidak boleh terulang.
 */
class PublishingAccessTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    public function test_ordinary_teacher_cannot_open_publishing_pages(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru Umum');

        foreach (['user.broadcasts.index', 'user.humas.announcements.index', 'user.humas.sliders.index'] as $route) {
            $this->actingAs($guru)->get(route($route, ['userId' => $guru->id]))->assertForbidden();
        }

        $this->actingAs($guru)->post(route('user.broadcasts.store', ['userId' => $guru->id]), [
            'title' => 'Libur',
            'content' => 'Isi',
            'target_type' => 'school',
            'target_id' => $school->id,
            'recipient_group' => 'wali',
            'channels' => ['wa'],
            'severity' => 'info',
        ])->assertForbidden();

        $this->assertSame(0, HumasAnnouncement::count());
    }

    public function test_principal_and_tata_usaha_can_open_publishing_pages(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $tu = $this->makeEmployee($school, 'Staf Tata Usaha');

        foreach ([$kepala, $tu] as $user) {
            $this->actingAs($user)->get(route('user.broadcasts.index', ['userId' => $user->id]))->assertOk();
            $this->actingAs($user)->get(route('user.humas.announcements.index', ['userId' => $user->id]))->assertOk();
        }
    }

    public function test_publishing_twice_notifies_once_and_unpublish_returns_to_draft(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $announcement = $this->announcement($school->id, $kepala);

        $this->mock(AnnouncementNotifier::class)->shouldReceive('notify')->once()->andReturn(3);

        $publish = route('user.humas.announcements.publish', ['userId' => $kepala->id, 'id' => $announcement->id]);
        $this->actingAs($kepala)->post($publish)->assertRedirect();
        $this->actingAs($kepala)->post($publish)->assertRedirect();

        $this->assertSame('published', $announcement->fresh()->status);

        $this->actingAs($kepala)
            ->post(route('user.humas.announcements.unpublish', ['userId' => $kepala->id, 'id' => $announcement->id]))
            ->assertRedirect();

        $this->assertSame('draft', $announcement->fresh()->status);
    }

    public function test_announcement_form_cannot_use_broadcast_category(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');

        $this->actingAs($kepala)->post(route('user.humas.announcements.store', ['userId' => $kepala->id]), [
            'title' => 'Popup diam-diam',
            'category' => 'broadcast',
            'audience' => 'wali',
            'content' => 'Isi',
        ])->assertSessionHasErrors('category');

        $this->assertSame(0, HumasAnnouncement::count());
    }

    public function test_announcement_search_filters_by_title(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $this->announcement($school->id, $kepala, 'Libur semester');
        $this->announcement($school->id, $kepala, 'Rapat wali');

        $response = $this->actingAs($kepala)
            ->get(route('user.humas.announcements.index', ['userId' => $kepala->id, 'search' => 'libur']));

        $titles = $response->viewData('announcements')->pluck('title')->all();
        $this->assertSame(['Libur semester'], $titles);
    }

    public function test_broadcasts_stay_out_of_announcement_list(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $this->announcement($school->id, $kepala, 'Pengumuman biasa');
        $broadcast = $this->announcement($school->id, $kepala, 'Broadcast darurat');
        $broadcast->forceFill(['category' => 'broadcast'])->save();

        $response = $this->actingAs($kepala)
            ->get(route('user.humas.announcements.index', ['userId' => $kepala->id]));

        $this->assertSame(['Pengumuman biasa'], $response->viewData('announcements')->pluck('title')->all());
        $this->assertSame(1, $response->viewData('stats')['total']);

        $this->actingAs($kepala)
            ->post(route('user.humas.announcements.unpublish', ['userId' => $kepala->id, 'id' => $broadcast->id]))
            ->assertNotFound();
    }

    public function test_repeated_broadcast_submit_sends_once(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');

        $this->mock(AnnouncementNotifier::class)->shouldReceive('notify')->once()->andReturn(0);

        $payload = [
            'title' => 'Penjemputan santri',
            'content' => 'Mulai pukul 08.00',
            'target_type' => 'school',
            'target_id' => $school->id,
            'recipient_group' => 'wali',
            'channels' => ['inapp', 'wa'],
            'severity' => 'info',
        ];

        $store = route('user.broadcasts.store', ['userId' => $kepala->id]);
        $this->actingAs($kepala)->post($store, $payload)->assertRedirect();
        $this->actingAs($kepala)->post($store, $payload)->assertRedirect();

        $this->assertSame(1, HumasAnnouncement::where('category', 'broadcast')->count());
    }

    public function test_class_broadcast_to_gtk_reaches_only_homeroom_teacher(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $waliKelas = $this->makeEmployee($school, 'Guru Umum');
        $this->makeEmployee($school, 'Guru Umum');
        $group = $this->studyGroup($school->id, $waliKelas->id);

        $response = $this->actingAs($kepala)->postJson(route('user.broadcasts.estimate', ['userId' => $kepala->id]), [
            'target_type' => 'class',
            'target_id' => $group->id,
            'recipient_group' => 'gtk',
        ]);

        $response->assertOk()->assertJson(['gtk' => 1, 'wali' => 0, 'total' => 1]);

        $schoolWide = $this->actingAs($kepala)->postJson(route('user.broadcasts.estimate', ['userId' => $kepala->id]), [
            'target_type' => 'school',
            'target_id' => $school->id,
            'recipient_group' => 'gtk',
        ]);

        // Dua guru; pengirim sendiri tidak dihitung.
        $schoolWide->assertOk()->assertJson(['gtk' => 2]);
    }

    public function test_slider_list_orders_across_pages_and_flags_slides_beyond_app_limit(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');

        foreach (range(1, 26) as $order) {
            HumasSlider::create([
                'school_id' => $school->id,
                'title' => 'Slide '.$order,
                'image_path' => 'sliders/'.$order.'.jpg',
                'status' => 'published',
                'published_at' => now()->subDay(),
                'sort_order' => $order * 10,
                'created_by' => $kepala->id,
            ]);
        }

        $page2 = $this->actingAs($kepala)
            ->get(route('user.humas.sliders.index', ['userId' => $kepala->id, 'page' => 2]))
            ->assertOk();

        $firstOnPage2 = $page2->viewData('sliders')->first();
        $positions = $page2->viewData('positions');

        // Item pertama di halaman 2 adalah urutan ke-25, bukan "pertama".
        $this->assertSame(25, $positions[(string) $firstOnPage2->id]);
        $this->assertNotSame((string) $firstOnPage2->id, (string) $page2->viewData('firstId'));
        $this->assertCount(10, $page2->viewData('visibleIds'));
        $page2->assertSee('Di luar 10 teratas');
    }

    private function announcement(string $schoolId, User $creator, string $title = 'Info'): HumasAnnouncement
    {
        return HumasAnnouncement::create([
            'school_id' => $schoolId,
            'target_type' => 'school',
            'recipient_group' => 'wali',
            'audience' => 'wali',
            'channels' => ['inapp'],
            'severity' => 'info',
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'category' => 'umum',
            'content' => 'Isi',
            'status' => 'draft',
            'created_by' => $creator->id,
        ]);
    }

    private function studyGroup(string $schoolId, string $homeroomId): StudyGroup
    {
        $yearId = (string) Str::uuid();
        DB::table('academic_years')->insert([
            'id' => $yearId,
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $grade = GradeLevel::create(['school_id' => $schoolId, 'level' => 7, 'name' => 'Kelas 7', 'fase' => 'D', 'is_active' => true]);

        return StudyGroup::create([
            'school_id' => $schoolId,
            'grade_level_id' => $grade->id,
            'academic_year_id' => $yearId,
            'name' => '7A',
            'capacity' => 28,
            'homeroom_teacher_id' => $homeroomId,
            'is_active' => true,
        ]);
    }
}

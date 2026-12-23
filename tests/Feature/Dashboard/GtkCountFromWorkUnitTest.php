<?php

namespace Tests\Feature\Dashboard;

use App\Models\GtkWorkUnit;
use App\Services\Dashboard\DashboardAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Data produksi tidak mengisi gtk_employments.school_id; penempatan GTK
 * tercatat di gtk_work_unit. KPI GTK dashboard harus membaca keduanya
 * (sama dengan Laporan GTK), bukan menampilkan 0.
 */
class GtkCountFromWorkUnitTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    public function test_gtk_placed_only_through_work_unit_is_counted_once(): void
    {
        $school = $this->makeSchool();
        $other = $this->makeSchool('Sekolah Lain');

        $placed = $this->makeEmployee($school, 'Guru Umum');
        DB::table('gtk_employments')->where('user_id', $placed->id)->update(['school_id' => null]);
        GtkWorkUnit::create(['user_id' => $placed->id, 'work_unit_id' => $school->work_unit_id, 'is_primary' => true]);

        // Tercatat di kedua sumber: tetap dihitung satu kali.
        $both = $this->makeEmployee($school, 'Staf Tata Usaha');
        GtkWorkUnit::create(['user_id' => $both->id, 'work_unit_id' => $school->work_unit_id, 'is_primary' => true]);

        $this->makeEmployee($other, 'Guru Umum');

        $stats = app(DashboardAnalyticsService::class)->gtkStats([$school->id]);

        $this->assertSame(2, $stats['total']);
        $this->assertSame(1, $stats['guru']);
    }
}

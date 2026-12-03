<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkAnalysisRun;
use App\Models\GtkGapSummary;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Halaman Analisis Beban Kerja membaca hasil analisis tersimpan dan hanya
 * menjalankan analisis ketika pengguna memintanya.
 */
class AnalisisBebanKerjaPageTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Analisis', 'code' => 'UAN',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '90909092', 'name' => 'Sekolah Uji Analisis',
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->admin = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Admin Analisis', 'email' => 'admin.analisis@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
            'is_system_admin' => true,
        ]);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->admin->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Pendidik',
            'jabatan' => 'Guru',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_halaman_menampilkan_ajakan_menjalankan_bila_belum_ada_hasil(): void
    {
        $response = $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]));

        $response->assertOk();
        $response->assertSee('Belum ada hasil analisis');
        $response->assertSee('Jalankan analisis');
    }

    public function test_membuka_halaman_tidak_menjalankan_analisis(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]))
            ->assertOk();

        $this->assertSame(0, GtkAnalysisRun::count(), 'Membuka halaman tidak boleh memicu analisis.');
    }

    public function test_halaman_menampilkan_hasil_run_terakhir_yang_selesai(): void
    {
        $lama = $this->buatRun('completed', [
            ['dimension' => GtkGapSummary::DIMENSION_SUBJECT, 'dimension_label' => 'Mapel Lama', 'status' => GtkGapSummary::STATUS_DEFICIT, 'hours_gap' => -4],
        ], now()->subDays(2));

        $baru = $this->buatRun('completed', [
            ['dimension' => GtkGapSummary::DIMENSION_SUBJECT, 'dimension_label' => 'Matematika', 'status' => GtkGapSummary::STATUS_DEFICIT, 'hours_gap' => -6],
            ['dimension' => GtkGapSummary::DIMENSION_TEACHER, 'dimension_label' => 'Guru Uji', 'status' => GtkGapSummary::STATUS_SURPLUS, 'hours_gap' => 20],
            ['dimension' => GtkGapSummary::DIMENSION_STUDY_GROUP, 'dimension_label' => '7A', 'status' => GtkGapSummary::STATUS_BALANCED, 'hours_gap' => 0],
        ], now());

        $response = $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]));

        $response->assertOk();
        $response->assertSee('Matematika');
        $response->assertSee('Guru Uji');
        $response->assertSee('7A');
        $response->assertDontSee('Mapel Lama');
        $response->assertDontSee('Belum ada hasil analisis');
    }

    public function test_run_gagal_diabaikan(): void
    {
        $this->buatRun('failed', [], now());

        $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]))
            ->assertOk()
            ->assertSee('Belum ada hasil analisis');
    }

    public function test_menekan_tombol_menjalankan_analisis_dan_menyimpan_hasil(): void
    {
        $response = $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->post(route('user.laporan.gtk.beban-kerja.jalankan', ['userId' => $this->admin->id]), [
                'academic_year_id' => $this->year->id,
            ]);

        $response->assertRedirect(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id, 'academic_year_id' => $this->year->id]));

        $run = GtkAnalysisRun::where('school_id', $this->school->id)->latest('created_at')->first();
        $this->assertNotNull($run, 'Analisis harus berjalan saat tombol ditekan.');
        $this->assertTrue($run->isCompleted());
        $this->assertSame($this->year->id, $run->academic_year_id);
    }

    public function test_tab_beban_kerja_tampil_di_laporan_gtk(): void
    {
        $this->buatRun('completed', [], now());

        $response = $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]));

        $response->assertOk();
        // Halaman ini bagian dari Laporan GTK, bukan Analisis Akademik.
        $response->assertSee('Data GTK');
        $response->assertSee('Beban kerja');
        $response->assertDontSee('Analisis STS/SAS');
        $response->assertSee(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]), false);
    }

    public function test_halaman_data_gtk_punya_tab_beban_kerja(): void
    {
        $response = $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk', ['userId' => $this->admin->id]));

        $response->assertOk();
        $response->assertSee('Data GTK');
        $response->assertSee(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]), false);
    }

    public function test_alamat_lama_mengalihkan_ke_halaman_laporan(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.analisis-gtk.beban-kerja', ['userId' => $this->admin->id]))
            ->assertRedirect(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]));
    }

    public function test_run_kosong_terbaru_tidak_menutupi_run_yang_punya_hasil(): void
    {
        // Production: banyak run berbagi finished_at detik yang sama, dan
        // sebagian run tidak menghasilkan ringkasan. Run kosong yang
        // kebetulan terpilih membuat halaman tampak "belum ada hasil".
        $waktu = now();

        $this->buatRun('completed', [
            ['dimension' => GtkGapSummary::DIMENSION_SUBJECT, 'dimension_label' => 'Matematika', 'status' => GtkGapSummary::STATUS_DEFICIT, 'hours_gap' => -6],
        ], $waktu);

        // Run kosong dibuat terakhir dan ber-id lebih besar, sehingga tanpa
        // penyaring "punya ringkasan" dialah yang akan terpilih.
        $kosong = $this->buatRun('completed', [], $waktu);
        $kosong->forceFill(['id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'])->save();

        $response = $this->actingAs($this->admin)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get(route('user.laporan.gtk.beban-kerja', ['userId' => $this->admin->id]));

        $response->assertOk();
        $response->assertSee('Matematika');
        $response->assertDontSee('Belum ada hasil analisis');
    }

    private function buatRun(string $status, array $rows, $waktu): GtkAnalysisRun
    {
        $run = GtkAnalysisRun::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'scope' => GtkAnalysisRun::SCOPE_SCHOOL,
            'trigger_source' => 'uji',
            'status' => $status === 'completed' ? GtkAnalysisRun::STATUS_COMPLETED : GtkAnalysisRun::STATUS_FAILED,
            'summary' => ['total_guru' => 1],
            'started_at' => $waktu,
            'finished_at' => $waktu,
        ]);

        $run->forceFill(['created_at' => $waktu, 'updated_at' => $waktu])->save();

        foreach ($rows as $row) {
            GtkGapSummary::create($row + [
                'analysis_run_id' => $run->id,
                'school_id' => $this->school->id,
                'academic_year_id' => $this->year->id,
                'hours_needed' => 10,
                'hours_available' => 10,
            ]);
        }

        return $run;
    }
}

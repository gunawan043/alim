<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\InstitutionDecree;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Simpan SK berjalan dalam satu transaksi besar. Bila SQLite terkunci di
 * tengah jalan, transaksi di-rollback dan — sebelum ada perbaikan ini —
 * isian user ikut hilang tanpa pesan. Simpan harus dicoba ulang, dan bila
 * tetap gagal isian dikembalikan bersama pesan yang menjelaskan sebabnya.
 */
class SimpanSkSaatKunciSqliteTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit SK Kunci', 'code' => 'USKK',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '12345099',
            'name' => 'Sekolah Kunci', 'school_level' => 'sma', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 10, 'name' => 'Kelas 10', 'code' => '10',
        ]);

        $this->user = User::create([
            'name' => 'Admin Kunci', 'email' => 'admin.kunci@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
    }

    private function store(array $override = [])
    {
        return $this->actingAs($this->user)->post(route('user.institution-decrees.store', ['userId' => $this->user->id]), array_merge([
            'decree_number' => 'SK-'.Str::random(6),
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'Pembagian Tugas Mengajar',
            'academic_year_id' => $this->year->id,
            'school_id' => $this->school->id,
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'status' => 'draft',
            'assignments_json' => '{}',
            'other_tasks_json' => '[]',
            'positions_json' => '{}',
        ], $override));
    }

    public function test_simpan_dicoba_ulang_saat_database_terkunci(): void
    {
        $percobaan = 0;

        DB::listen(function ($query) use (&$percobaan) {
            if (str_contains($query->sql, 'insert into "institution_decrees"') && $percobaan === 0) {
                $percobaan++;

                throw new \Illuminate\Database\QueryException(
                    'sqlite', 'SQLSTATE[HY000]: General error: 5 database is locked', [], new \Exception('locked')
                );
            }
        });

        $this->store()->assertRedirect();

        $this->assertSame(1, $percobaan, 'Percobaan pertama harus gagal karena kunci.');
        $this->assertSame(1, InstitutionDecree::count(), 'Percobaan ulang harus menyimpan SK.');
    }

    public function test_gagal_karena_kunci_tetap_menampilkan_pesan_dan_mengembalikan_isian(): void
    {
        $controller = new \App\Http\Controllers\InstitutionDecreeController;
        $kunci = new \ReflectionMethod($controller, 'kunciDatabase');
        $pesan = new \ReflectionMethod($controller, 'pesanGagalSimpan');

        $terkunci = new \Illuminate\Database\QueryException(
            'sqlite', 'SQLSTATE[HY000]: General error: 5 database is locked', [], new \PDOException('database is locked')
        );
        $salah = new \Illuminate\Database\QueryException(
            'sqlite', 'SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL', [], new \PDOException('NOT NULL')
        );

        $this->assertTrue($kunci->invoke($controller, $terkunci));
        $this->assertStringContainsString('Isian Anda masih ada', $pesan->invoke($controller, $terkunci, 'menyimpan'));

        $this->assertFalse($kunci->invoke($controller, $salah));
        $this->assertStringContainsString(
            'Isian Anda tidak dikosongkan',
            $pesan->invoke($controller, $salah, 'menyimpan')
        );
    }
}

<?php

namespace Tests\Feature;

use App\Imports\StudentImport;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudentHealthMetric;
use App\Models\StudentHealthRecord;
use App\Models\StudyGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Fase 3 — Import santri: transaksional, validasi kolom wajib,
 * duplikat NISN/NIK/NIS, dan kapasitas rombel.
 */
class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private GradeLevel $grade;

    private StudyGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedFixture();
    }

    public function test_import_membuat_santri_dan_riwayat_rombel(): void
    {
        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'Santri Import Satu', 'nis' => '1001', 'gender' => 'L', 'nisn' => '990001', 'nik' => '3200000000000001'],
            ['name' => 'Santri Import Dua', 'nis' => '1002', 'gender' => 'P', 'nisn' => '990002', 'nik' => '3200000000000002'],
        ]));

        $this->assertSame(2, $import->getSuccessCount());
        $this->assertSame([], $import->getErrors());

        $santri = Student::where('nisn', '990001')->firstOrFail();
        $this->assertSame('Santri Import Satu', $santri->name);
        $this->assertSame('active', $santri->status);

        // Riwayat rombel dengan nomor absen berurutan.
        $histories = StudentClassHistory::where('study_group_id', $this->group->id)
            ->where('academic_year_id', $this->ay->id)
            ->orderBy('attendance_number')
            ->get();

        $this->assertCount(2, $histories);
        $this->assertSame([1, 2], $histories->pluck('attendance_number')->map(fn ($n) => (int) $n)->all());
        $this->assertTrue($histories->every(fn ($h) => (bool) $h->is_active));
    }

    public function test_import_menolak_baris_tanpa_nisn_dan_gender_tidak_valid(): void
    {
        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'Tanpa NISN', 'nis' => '2001', 'gender' => 'L', 'nisn' => ''],
            ['name' => 'Gender Salah', 'nis' => '2002', 'gender' => 'X', 'nisn' => '990003'],
        ]));

        $this->assertSame(0, $import->getSuccessCount());
        $this->assertSame(0, Student::count());

        $errors = implode(' | ', $import->getErrors());
        $this->assertStringContainsString('NISN wajib diisi', $errors);
        $this->assertStringContainsString('jenis kelamin tidak valid', $errors);
    }

    public function test_import_menyinkronkan_tinggi_berat_dan_lingkar_kepala_ke_uks(): void
    {
        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            [
                'name' => 'Santri Antropometri',
                'nis' => '1101',
                'gender' => 'L',
                'nisn' => '991001',
                'nik' => '3200000000001001',
                'weight' => '55',
                'height' => '165',
                'head_circumference' => '53',
            ],
        ]));

        $this->assertSame(1, $import->getSuccessCount());

        $student = Student::where('nisn', '991001')->firstOrFail();
        $this->assertSame(165, (int) $student->height);
        $this->assertSame(55, (int) $student->weight);
        $this->assertSame(53, (int) $student->head_circumference);

        $record = StudentHealthRecord::where('student_id', $student->id)->firstOrFail();
        $this->assertSame(165, $record->height_cm);
        $this->assertSame(55, $record->weight_kg);
        $this->assertSame(53, $record->head_circumference_cm);
        $this->assertNotNull($record->bmi);

        $metric = StudentHealthMetric::where('student_id', $student->id)->firstOrFail();
        $this->assertSame($this->ay->id, $metric->academic_year_id);
        $this->assertSame(165, $metric->height_cm);
        $this->assertSame(55, $metric->weight_kg);
        $this->assertSame(53, $metric->head_circumference_cm);
        $this->assertSame('medical_checkup', $metric->measurement_session);
        $this->assertNotNull($metric->bmi);
    }

    public function test_import_ulang_melengkapi_data_uks_santri_lama(): void
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'nisn' => '991002',
            'nis' => '1102',
            'name' => 'Santri Lama UKS',
            'gender' => 'P',
            'status' => 'active',
        ]);

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            [
                'name' => 'Santri Lama UKS',
                'nis' => '1102',
                'gender' => 'P',
                'nisn' => '991002',
                'weight' => '60',
                'height' => '170',
                'head_circumference' => '55',
            ],
        ]));

        $this->assertSame(0, $import->getSuccessCount());
        $this->assertCount(1, $import->getDuplicates());

        $student->refresh();
        $this->assertSame(170, (int) $student->height);
        $this->assertSame(60, (int) $student->weight);

        $record = StudentHealthRecord::where('student_id', $student->id)->firstOrFail();
        $this->assertSame(170, $record->height_cm);
        $this->assertSame(60, $record->weight_kg);
        $this->assertSame(55, $record->head_circumference_cm);

        $this->assertDatabaseHas('student_health_metrics', [
            'student_id' => $student->id,
            'academic_year_id' => $this->ay->id,
            'height_cm' => 170,
            'weight_kg' => 60,
            'head_circumference_cm' => 55,
        ]);
    }

    public function test_import_melewati_duplikat_nisn_dan_nis_dalam_sekolah(): void
    {
        Student::create([
            'school_id' => $this->school->id,
            'nisn' => '990010',
            'nis' => '3001',
            'name' => 'Santri Lama',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'Duplikat NISN', 'nis' => '3002', 'gender' => 'L', 'nisn' => '990010'],
            ['name' => 'Duplikat NIS', 'nis' => '3001', 'gender' => 'P', 'nisn' => '990011'],
            ['name' => 'Valid Baru', 'nis' => '3003', 'gender' => 'L', 'nisn' => '990012'],
        ]));

        $this->assertSame(1, $import->getSuccessCount());
        $this->assertCount(2, $import->getDuplicates());
        $this->assertSame(2, Student::count());
    }

    public function test_import_tidak_membuat_santri_saat_rombel_penuh(): void
    {
        $this->group->update(['capacity' => 1]);

        // Isi rombel sampai penuh.
        $penghuni = Student::create([
            'school_id' => $this->school->id,
            'nisn' => '990020',
            'name' => 'Penghuni Rombel',
            'gender' => 'L',
            'status' => 'active',
        ]);
        StudentClassHistory::create([
            'student_id' => $penghuni->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'is_active' => true,
            'join_date' => now()->toDateString(),
            'attendance_number' => 1,
        ]);

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'Tidak Muat', 'nis' => '4001', 'gender' => 'L', 'nisn' => '990021'],
        ]));

        $this->assertSame(0, $import->getSuccessCount());
        $this->assertSame(1, Student::count(), 'Santri baru tidak boleh dibuat saat rombel penuh.');
        $this->assertStringContainsString('penuh', implode(' | ', $import->getErrors()));
    }

    public function test_import_mencocokkan_nisn_berapostrof_dan_mengganti_satuan_pendidikan(): void
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Import 2', 'code' => 'UUIM2',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $schoolLain = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '55556667', 'name' => 'Sekolah Induk Uji',
        ]);

        $lama = Student::create([
            'school_id' => $schoolLain->id,
            'nisn' => "'990030",
            'nik' => "'3200000000000030",
            'name' => 'ALFIAN EL FARROS',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'ALFIAN EL FARROS', 'nis' => '2809', 'gender' => 'L', 'nisn' => '990030', 'nik' => '3200000000000030'],
        ]));

        $this->assertSame(0, $import->getSuccessCount(), 'NISN berapostrof harus dianggap santri yang sama, bukan santri baru.');
        $this->assertSame(1, Student::count());

        $lama->refresh();
        $this->assertSame($this->school->id, $lama->school_id, 'NISN cocok lintas satuan pendidikan harus memindahkan satuan pendidikan.');
        $this->assertSame('990030', $lama->nisn, 'NISN berapostrof harus dinormalisasi saat diperbarui.');
        $this->assertSame('3200000000000030', $lama->nik);
    }

    public function test_import_nisn_lintas_satuan_pendidikan_memindahkan_school_id(): void
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Import 3', 'code' => 'UUIM3',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $schoolLain = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '55556668', 'name' => 'Sekolah Asal Uji',
        ]);

        $lama = Student::create([
            'school_id' => $schoolLain->id,
            'nisn' => '990050',
            'name' => 'Santri Pindahan',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'Santri Pindahan', 'nis' => '6001', 'gender' => 'L', 'nisn' => '990050'],
        ]));

        $this->assertSame(0, $import->getSuccessCount());
        $this->assertSame(1, Student::count(), 'Tidak boleh membuat santri baru untuk NISN yang sudah ada.');
        $this->assertSame($this->school->id, $lama->fresh()->school_id);
    }

    public function test_import_pindah_satuan_pendidikan_memindahkan_rombel_ke_sekolah_baru(): void
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Import 4', 'code' => 'UUIM4',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $schoolLain = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '55556669', 'name' => 'Sekolah Asal Rombel',
        ]);
        $gradeLain = GradeLevel::create([
            'school_id' => $schoolLain->id, 'level' => 7, 'name' => 'Kelas 7', 'is_active' => true,
        ]);
        $groupLama = StudyGroup::create([
            'school_id' => $schoolLain->id, 'academic_year_id' => $this->ay->id,
            'grade_level_id' => $gradeLain->id, 'name' => '7A', 'code' => '7A',
            'capacity' => 30, 'is_active' => true,
        ]);

        $lama = Student::create([
            'school_id' => $schoolLain->id, 'nisn' => '990060', 'nis' => '6002',
            'name' => 'Santri Pindah Rombel', 'gender' => 'L', 'status' => 'active',
        ]);
        StudentClassHistory::create([
            'student_id' => $lama->id, 'study_group_id' => $groupLama->id,
            'academic_year_id' => $this->ay->id, 'is_active' => true,
            'join_date' => now()->subMonth()->toDateString(), 'attendance_number' => 1,
        ]);

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'Santri Pindah Rombel', 'nis' => '6002', 'gender' => 'L', 'nisn' => '990060'],
        ]));

        $this->assertSame(0, $import->getSuccessCount());
        $this->assertSame($this->school->id, $lama->fresh()->school_id);

        // Penempatan aktif dipindahkan ke rombel sekolah tujuan
        // (riwayat kelas untuk tahun ajaran ini diarahkan ke rombel baru).
        $this->assertDatabaseHas('student_class_histories', [
            'student_id' => $lama->id, 'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id, 'is_active' => true,
        ]);
        $this->assertSame(1, StudentClassHistory::where('student_id', $lama->id)
            ->where('is_active', true)->count());
        $this->assertSame($this->group->id, StudentClassHistory::where('student_id', $lama->id)
            ->where('academic_year_id', $this->ay->id)->value('study_group_id'));
    }

    public function test_import_dalam_konteks_sekolah_tetap_menemukan_santri_dari_sekolah_lain(): void
    {
        // Registrasi reproduksi Insiden Import 19 Des 2026: permintaan HTTP
        // berjalan dalam konteks sekolah tujuan (global scope 'school_context'
        // menyaring Student ke sekolah aktif). Santri yang terdaftar di
        // sekolah lain dengan NISN/NIK sama harus tetap ditemukan dan
        // dipindahkan, bukan gagal INSERT karena UNIQUE constraint.
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Import 5', 'code' => 'UUIM5',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $schoolLain = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '55556670', 'name' => 'Sekolah Asal Konteks',
        ]);

        $santriLama = Student::create([
            'school_id' => $schoolLain->id,
            'nisn' => '3143614726',
            'nik' => '5271040102140002',
            'nis' => '2809',
            'name' => 'ALFIAN EL FARROS',
            'gender' => 'L',
            'status' => 'active',
        ]);

        // Simulasikan request HTTP dengan schoolContextId = sekolah tujuan.
        $this->app->instance('request', tap(request(), function ($req) {
            $req->attributes->set('schoolContextId', $this->school->id);
        }));
        $this->assertSame(0, Student::query()->where('id', $santriLama->id)->count(),
            'Scope sekolah harus menyaring santri sekolah lain sebelum import.');

        $import = new StudentImport($this->school->id, $this->group->id);
        $import->collection($this->makeRows([
            ['name' => 'ALFIAN EL FARROS', 'nis' => '2809', 'gender' => 'L', 'nisn' => '3143614726', 'nik' => '5271040102140002'],
        ]));

        $this->assertSame(0, $import->getSuccessCount());
        $this->assertSame([], array_values(array_filter($import->getErrors(), fn ($e) => str_contains($e, 'NIK') || str_contains($e, 'NISN'))));
        $this->assertSame(1, Student::withoutGlobalScope('school_context')->where('nisn', '3143614726')->count());
        $this->assertSame($this->school->id, $santriLama->fresh()->school_id);
    }

    // ─────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────

    /**
     * Bangun Collection baris seperti hasil pembacaan Excel
     * (5 baris header di-skip oleh importer, data mulai index 5).
     *
     * @param  array<int, array<string, string>>  $dataRows
     */
    private function makeRows(array $dataRows): Collection
    {
        $rows = collect();
        for ($i = 0; $i < 5; $i++) {
            $rows->push(collect(array_fill(0, 66, null)));
        }

        foreach ($dataRows as $data) {
            $row = array_fill(0, 66, null);
            $row[1] = $data['name'] ?? null;
            $row[2] = $data['nis'] ?? null;
            $row[3] = $data['gender'] ?? null;
            $row[4] = $data['nisn'] ?? null;
            $row[7] = $data['nik'] ?? null;
            $row[60] = $data['weight'] ?? null;
            $row[61] = $data['height'] ?? null;
            $row[62] = $data['head_circumference'] ?? null;
            $rows->push(collect($row));
        }

        return $rows;
    }

    private function seedFixture(): void
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Uji Import',
            'code' => 'UUIM',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->school = School::create(['work_unit_id' => $workUnitId, 'npsn' => '55556666', 'name' => 'Sekolah Import Uji']);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'fase' => 'D',
            'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $this->grade->id,
            'name' => '7A',
            'code' => '7A',
            'capacity' => 30,
            'is_active' => true,
        ]);
    }
}

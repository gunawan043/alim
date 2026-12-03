<?php

namespace Tests\Feature;

use App\Imports\InstitutionDecreeImport;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\InstitutionDecree;
use App\Models\InstitutionDecreeBackup;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\InstitutionDecreeBackupService;
use App\Services\InstitutionDecreeMatrixService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Isi SK Pembagian Tugas harus benar-benar tersimpan, dan setiap simpan
 * meninggalkan cadangan (draft) yang dapat dipakai untuk pemulihan.
 *
 * Kasus yang dijaga: payload kosong tidak boleh menghapus seluruh SK, dan
 * isi SK dapat dikembalikan dari cadangan tanpa menebak dari data lain.
 */
class InstitutionDecreePenyimpananTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private StudyGroup $group;

    private Subject $math;

    private InstitutionDecree $decree;

    private User $guru;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Simpan SK', 'code' => 'USSK',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '90909091', 'name' => 'Sekolah Uji Simpan SK',
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7, 'name' => 'Kelas 7',
            'code' => 'VII', 'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade->id, 'name' => '7A', 'code' => '7A', 'is_active' => true,
        ]);

        $this->math = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MAT', 'name' => 'Matematika',
            'is_active' => true,
        ]);

        $this->guru = $this->makeUser('Guru Simpan', 'guru.simpan@test.local');
        $this->admin = $this->makeUser('Admin Simpan', 'admin.simpan@test.local');

        $this->decree = InstitutionDecree::create([
            'decree_number' => '050/SK/2026',
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'Pembagian Tugas Uji Simpan',
            'academic_year_id' => $this->year->id,
            'school_id' => $this->school->id,
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'status' => 'active',
        ]);

        TeachingAssignment::create([
            'decree_id' => $this->decree->id,
            'teacher_id' => $this->guru->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $this->math->id,
            'weekly_hours' => 4,
            'status' => 'active',
            'role' => 'guru_mapel',
        ]);
    }

    public function test_payload_kosong_ditolak_dan_isi_sk_tetap_utuh(): void
    {
        $this->expectException(\DomainException::class);

        try {
            app(InstitutionDecreeMatrixService::class)->sync($this->decree, [], [], $this->school->id, true);
        } finally {
            $this->assertSame(1, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());
        }
    }

    public function test_penanda_allow_empty_memungkinkan_pengosongan_disengaja(): void
    {
        app(InstitutionDecreeMatrixService::class)
            ->sync($this->decree, [], [], $this->school->id, true, allowEmpty: true);

        $this->assertSame(0, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());
    }

    public function test_simpan_matriks_besar_tidak_menjalankan_pekerjaan_berat_per_baris(): void
    {
        // 12 rombel x 1 mapel x 1 guru = 12 penugasan dalam satu simpanan.
        // Sebelumnya setiap baris memicu analisis beban kerja sekolah dan
        // rebuild snapshot izin, sehingga biaya simpanan tumbuh berlipat
        // mengikuti jumlah baris (server jenuh pada SK ratusan baris).
        $groups = [];
        foreach (range(1, 12) as $i) {
            $groups[] = StudyGroup::create([
                'school_id' => $this->school->id,
                'academic_year_id' => $this->year->id,
                'grade_level_id' => $this->group->grade_level_id,
                'name' => "8{$i}",
                'code' => "8{$i}",
                'is_active' => true,
            ]);
        }

        $payload = [
            $this->guru->id => [
                $this->math->id => collect($groups)
                    ->mapWithKeys(fn (StudyGroup $g) => [$g->id => 4])
                    ->all(),
            ],
        ];

        $jumlahQuery = 0;
        DB::listen(function () use (&$jumlahQuery) {
            $jumlahQuery++;
        });

        app(InstitutionDecreeMatrixService::class)->sync(
            $this->decree, $payload, [], $this->school->id, true, allowEmpty: true,
        );

        // Satu baris pertama adalah baseline biaya konteks (baca master,
        // cek KKTP, upsert buku, placeholder nilai). Baris berikutnya pada
        // rombel berbeda harus jauh lebih murah karena pekerjaan berat
        // (analisis beban kerja & snapshot izin) hanya dijalankan sekali.
        $this->assertSame(
            12,
            TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count(),
            'Semua baris matriks harus tersimpan.',
        );
        // Dengan mode massal: ±700 query. Tanpa mode massal: ±1.250 query
        // untuk 12 baris (pekerjaan berat per baris), dan meledak pada SK
        // ratusan baris.
        $this->assertLessThan(
            1000,
            $jumlahQuery,
            "Simpanan 12 baris memicu {$jumlahQuery} query — pekerjaan berat masih berjalan per baris.",
        );
    }

    public function test_simpan_sk_tidak_menjalankan_analisis_beban_kerja(): void
    {
        // Analisis beban kerja adalah laporan berat (±300 query) dan dulu
        // dipicu per baris oleh setiap simpanan SK. Kini hanya berjalan bila
        // diminta dari halaman Analisis Beban Kerja.
        app(InstitutionDecreeMatrixService::class)->sync(
            $this->decree,
            [$this->guru->id => [$this->math->id => [$this->group->id => 6]]],
            [],
            $this->school->id,
            true,
            allowEmpty: true,
        );

        $this->assertSame(
            0,
            \App\Models\GtkAnalysisRun::where('school_id', $this->school->id)->count(),
            'Simpan SK tidak boleh memicu analisis beban kerja.',
        );
    }

    public function test_simpan_lewat_http_menulis_data_utama_dan_cadangan(): void
    {
        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id]);

        $response = $this->put(route('user.institution-decrees.update', [
            'userId' => $this->admin->id,
            'id' => $this->decree->id,
        ]), [
            'decree_number' => $this->decree->decree_number,
            'decree_type' => $this->decree->decree_type,
            'title' => 'Pembagian Tugas Setelah Simpan',
            'academic_year_id' => $this->year->id,
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'assignments_json' => json_encode([
                $this->guru->id => [$this->math->id => [$this->group->id => 6]],
            ]),
            'other_tasks_json' => json_encode([]),
            'positions_json' => json_encode([]),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Data utama tersimpan.
        $this->assertSame('Pembagian Tugas Setelah Simpan', $this->decree->fresh()->title);
        $this->assertDatabaseHas('teaching_assignments', [
            'decree_id' => $this->decree->id,
            'teacher_id' => $this->guru->id,
            'subject_id' => $this->math->id,
            'study_group_id' => $this->group->id,
            'weekly_hours' => 6,
            'status' => 'active',
        ]);

        // Cadangan (draft) terbentuk: sebelum dan sesudah perubahan.
        $sumber = InstitutionDecreeBackup::where('decree_id', $this->decree->id)->pluck('source')->all();
        $this->assertContains('sebelum-perubahan', $sumber);
        $this->assertContains('setelah-perubahan', $sumber);

        $terakhir = app(InstitutionDecreeBackupService::class)->latest($this->decree);
        $this->assertSame(6, $terakhir->payloadArray()['assignments'][$this->guru->id][$this->math->id][$this->group->id]);
    }

    public function test_simpan_tanpa_matriks_tidak_mengosongkan_sk(): void
    {
        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id]);

        $this->put(route('user.institution-decrees.update', [
            'userId' => $this->admin->id,
            'id' => $this->decree->id,
        ]), [
            'decree_number' => $this->decree->decree_number,
            'decree_type' => $this->decree->decree_type,
            'title' => 'Hanya Metadata',
            'academic_year_id' => $this->year->id,
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
        ])->assertRedirect();

        $this->assertSame('Hanya Metadata', $this->decree->fresh()->title);
        $this->assertSame(1, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());
    }

    public function test_isian_yang_tidak_tersimpan_dilaporkan_dan_tidak_diam_diam(): void
    {
        $this->actingAs($this->admin)->withSession(['sa_school_id' => $this->school->id]);

        // Rombel milik sekolah lain tidak valid untuk SK ini.
        $lain = (string) Str::uuid();

        $response = $this->from(route('user.institution-decrees.edit', [
            'userId' => $this->admin->id, 'id' => $this->decree->id,
        ]))->put(route('user.institution-decrees.update', [
            'userId' => $this->admin->id,
            'id' => $this->decree->id,
        ]), [
            'decree_number' => $this->decree->decree_number,
            'decree_type' => $this->decree->decree_type,
            'title' => $this->decree->title,
            'academic_year_id' => $this->year->id,
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'assignments_json' => json_encode([
                $this->guru->id => [$this->math->id => [$this->group->id => 4, $lain => 3]],
            ]),
            'other_tasks_json' => json_encode([]),
            'positions_json' => json_encode([]),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    public function test_cadangan_dapat_dipulihkan_setelah_isi_sk_kosong(): void
    {
        $backupService = app(InstitutionDecreeBackupService::class);
        $backup = $backupService->store($this->decree, null, 'uji');

        // Isi SK dikosongkan (mis. oleh simpan keliru).
        app(InstitutionDecreeMatrixService::class)
            ->sync($this->decree, [], [], $this->school->id, true, allowEmpty: true);
        $this->assertSame(0, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());

        $backupService->restore($this->decree, $backup);

        $this->assertSame(1, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());
        $this->assertDatabaseHas('teaching_assignments', [
            'decree_id' => $this->decree->id,
            'teacher_id' => $this->guru->id,
            'subject_id' => $this->math->id,
            'study_group_id' => $this->group->id,
            'weekly_hours' => 4,
        ]);

        // Isi sebelum pemulihan ikut dicadangkan agar bisa dibatalkan.
        $this->assertContains('sebelum-pulihkan', InstitutionDecreeBackup::where('decree_id', $this->decree->id)->pluck('source')->all());
    }

    public function test_cadangan_menyertakan_tugas_tambahan(): void
    {
        OtherTeacherTask::create([
            'teacher_id' => $this->guru->id,
            'school_id' => $this->school->id,
            'work_unit_id' => $this->school->work_unit_id,
            'academic_year_id' => $this->year->id,
            'decree_id' => $this->decree->id,
            'study_group_id' => $this->group->id,
            'task_name' => 'Wali Kelas',
            'task_code' => 'wali-kelas',
            'weekly_hours' => 3,
            'is_active' => true,
        ]);

        $payload = app(InstitutionDecreeBackupService::class)->exportPayload($this->decree);

        $this->assertCount(1, $payload['tasks']);
        $this->assertSame('wali-kelas', $payload['tasks'][0]['task_code']);
    }

    public function test_impor_sheet_kosong_tetap_boleh_mengosongkan(): void
    {
        // Perilaku impor: lembar matriks/tugas yang ada tetapi kosong memang
        // berarti menghapus isinya, jadi penjaga anti-kosong editor tidak
        // boleh ikut memblokir jalur ini.
        $importer = new InstitutionDecreeImport($this->school, $this->year, true, $this->admin->id);

        $this->assertInstanceOf(InstitutionDecreeImport::class, $importer);
        $this->assertStringContainsString('allowEmpty: true', file_get_contents(app_path('Imports/InstitutionDecreeImport.php')));
    }

    /**
     * Regresi 2026-12-03: satu simpanan dengan payload yang hanya memuat
     * sebagian kecil baris mencabut 439 dari 441 penugasan pada SK nyata.
     * Editor mengirim daftar yang tidak lengkap, dan setiap baris yang tidak
     * ikut dikirim dianggap dicabut lalu dihapus.
     */
    public function test_payload_parsial_yang_menghapus_mayoritas_ditolak(): void
    {
        // Tambah penugasan kedua supaya SK punya lebih dari satu baris.
        $guru2 = $this->makeUser('Guru Kedua', 'guru2.simpan@test.local');
        TeachingAssignment::create([
            'decree_id' => $this->decree->id,
            'teacher_id' => $guru2->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $this->math->id,
            'weekly_hours' => 2,
            'status' => 'active',
            'role' => 'guru_mapel',
        ]);

        $this->assertSame(2, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());

        // Payload hanya memuat satu guru; guru2 akan dianggap dicabut.
        try {
            app(InstitutionDecreeMatrixService::class)->sync(
                $this->decree,
                [$this->guru->id => [$this->math->id => [$this->group->id => 4]]],
                [],
                $this->school->id,
                true
            );
            $this->fail('Payload parsial seharusnya ditolak.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Penyimpanan dibatalkan', $e->getMessage());
        }

        // Kedua penugasan tetap utuh.
        $this->assertSame(2, TeachingAssignment::where('decree_id', $this->decree->id)->where('status', 'active')->count());
        $this->assertSame(0, TeachingAssignment::where('decree_id', $this->decree->id)->whereNotNull('deleted_at')->count());
    }

    /**
     * Regresi 2026-12-03: snapshot SK tertimpa arsip kosong sehingga halaman
     * detail tampak kosong walau tabel penugasan berisi. Snapshot adalah
     * sumber tampilan (preferSnapshot), jadi ia tidak boleh dibekukan kosong
     * selama SK masih punya penugasan aktif.
     */
    public function test_snapshot_tidak_ditimpa_arsip_kosong_selama_ada_penugasan(): void
    {
        $service = app(InstitutionDecreeMatrixService::class);

        // Bekukan snapshot yang benar dari data nyata.
        $awal = $service->refreshSnapshot(InstitutionDecree::find($this->decree->id));
        $this->assertNotEmpty($awal['rows'] ?? [], 'Snapshot awal harus berisi baris.');

        $panjangAwal = strlen((string) $this->decree->fresh()->matrix_snapshot);

        // Arsip kosong terjadi bila buildSnapshot tidak menemukan baris.
        // Tiru dengan tahun ajaran lain yang valid tetapi tidak punya
        // penugasan: buildSnapshot mengembalikan rows kosong sementara
        // penugasan aktif SK ini tetap ada di tabel.
        $tahunLain = AcademicYear::create([
            'name' => '2027/2028', 'semester' => 'ganjil', 'is_active' => false,
            'start_date' => '2027-07-01', 'end_date' => '2028-06-30',
        ]);

        $kosong = InstitutionDecree::find($this->decree->id);
        $kosong->academic_year_id = $tahunLain->id;
        $kosong->save();

        $segarkan = $service->refreshSnapshot(InstitutionDecree::find($this->decree->id));

        // Snapshot lama dipertahankan, tidak diganti arsip kosong.
        $this->assertNotEmpty($segarkan['rows'] ?? []);
        $this->assertSame(
            $panjangAwal,
            strlen((string) $this->decree->fresh()->matrix_snapshot),
            'Snapshot lama tidak boleh tertimpa arsip kosong.'
        );
    }

    private function makeUser(string $name, string $email): User
    {
        // Administrator sistem melewati validasi akses pegawai dan izin SK.
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $name, 'email' => $email,
            'password' => bcrypt('password'), 'is_active' => true,
            'is_system_admin' => true,
        ]);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Pendidik',
            'jabatan' => 'Guru',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}

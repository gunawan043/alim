<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AdminCatatanGuru;
use App\Models\AdminPresensiMapel;
use App\Models\AdminPresensiSiswa;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\NilaiFormatif;
use App\Models\NilaiSumatif;
use App\Models\PenghargaanAkademik;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Models\TahfidzGradebook;
use App\Models\TahfidzGradebookScore;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzPackage;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\SumatifHarianService;
use App\Services\TahfidzSubjectResolver;
use Database\Seeders\TahfidzFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/**
 * Export Excel Buku Nilai: setiap tab UI menjadi satu sheet.
 *
 * Yang dijaga di sini adalah KESAMAAN dengan UI — angka yang tampil di sheet
 * harus angka tersimpan (hasil hitungan server), bukan hitungan ulang yang
 * bisa melenceng. Leger STS/SAS dan sheet per mapel hanya ikut bila guru
 * punya hak baca leger rombel tersebut.
 */
class BukuNilaiExportTest extends TestCase
{
    use RefreshDatabase;

    private WorkUnit $unit;

    private School $school;

    private AcademicYear $year;

    private GradeLevel $grade;

    private StudyGroup $class;

    private User $guru;

    private Student $santri;

    /** @var array<string, Subject> */
    private array $subjects = [];

    /** @var array<string, TeacherAdminBook> */
    private array $books = [];

    protected function setUp(): void
    {
        parent::setUp();

        \App\Models\Permission::firstOrCreate(['name' => 'impersonate_role', 'guard_name' => 'web']);

        $this->unit = WorkUnit::create([
            'name' => 'SD IT Uji Export', 'code' => 'SD-EXP',
            'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $this->unit->id, 'npsn' => '40404040',
            'name' => 'SD IT Uji Export', 'school_level' => 'SD', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 4, 'name' => 'Kelas 4',
            'fase' => 'B', 'is_active' => true,
        ]);

        $this->guru = User::create([
            'name' => 'Guru Export', 'email' => 'guru.export@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        // Guru dipasang sebagai wali kelas: hanya wali/TU/kepsek yang boleh
        // membaca leger rombel, sehingga sheet Leger dan Mapel ikut terunduh.
        $this->class = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $this->grade->id, 'name' => '4A', 'code' => '4A',
            'homeroom_teacher_id' => $this->guru->id, 'is_active' => true,
        ]);

        $this->seed(TahfidzFoundationSeeder::class);

        \App\Models\GtkEmployment::create([
            'user_id' => $this->guru->id, 'school_id' => $this->school->id,
            'jenis_gtk' => 'guru', 'jabatan' => 'Guru Kelas',
            'status_kepegawaian' => 'tetap',
        ]);
        $this->guru->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        $this->santri = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Export',
            'nis' => '0042', 'nisn' => '9999000042', 'gender' => 'L', 'status' => 'active',
        ]);
        StudentClassHistory::create([
            'student_id' => $this->santri->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'attendance_number' => 1, 'is_active' => true,
        ]);

        foreach (['Matematika' => 'MTK', 'Hadits' => 'HDS'] as $name => $code) {
            $subject = Subject::create([
                'school_id' => $this->school->id, 'code' => $code, 'name' => $name,
                'is_active' => true, 'penilaian_format' => TahfidzSubjectResolver::FORMAT_UMUM,
            ]);
            $this->subjects[$code] = $subject;

            GradeLevelSubject::create([
                'academic_year_id' => $this->year->id, 'grade_level_id' => $this->grade->id,
                'subject_id' => $subject->id, 'allocation_hours' => 4,
                'sort_order' => $code === 'MTK' ? 1 : 2, 'track' => 'umum', 'is_active' => true,
            ]);

            StudyGroupSubject::firstOrCreate(
                [
                    'academic_year_id' => $this->year->id,
                    'study_group_id' => $this->class->id,
                    'subject_id' => $subject->id,
                ],
                [
                    'school_id' => $this->school->id,
                    'weekly_hours' => 4, 'is_active' => true,
                ],
            );

            $this->books[$code] = TeacherAdminBook::create([
                'school_id' => $this->school->id, 'teacher_id' => $this->guru->id,
                'subject_id' => $subject->id, 'study_group_id' => $this->class->id,
                'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
            ]);
        }

        $this->isiNilaiMatematika();
    }

    // ── Buku umum ───────────────────────────────────────────────────

    public function test_sheet_buku_nilai_mengikuti_urutan_tab(): void
    {
        $sheet = $this->export($this->books['MTK']);

        $this->assertSame([
            'Presensi Siswa',
            'Nilai Sumatif',
            'Asesmen Formatif',
            'Penghargaan Akademik',
            'Catatan Guru',
            'Leger STS',
            'Leger SAS',
            'Mapel 1 Hadits',
            'Mapel 2 Matematika',
        ], $sheet['names']);
    }

    public function test_sheet_sumatif_memakai_header_dua_baris_seperti_ui(): void
    {
        $sheet = $this->export($this->books['MTK'])['sheets']['Nilai Sumatif'];

        $group = $sheet['rows'][6];
        $this->assertSame(['#', 'NIS', 'Nama Siswa'], array_slice($group, 0, 3));
        $this->assertContains('Sumatif Harian', $group);
        $this->assertContains('NR Final', $group);
        $this->assertContains('N. Murni STS', $group);
        $this->assertContains('Sumatif 6', $sheet['rows'][7], 'Label kolom dinamis ada di baris sub-header.');
    }

    public function test_nilai_sumatif_di_excel_sama_dengan_nilai_tersimpan(): void
    {
        $data = $this->export($this->books['MTK'])['sheets']['Nilai Sumatif'];
        $baris = $this->barisSantri($data, 'Nilai Sumatif');
        $tersimpan = NilaiSumatif::where('admin_book_id', $this->books['MTK']->id)->firstOrFail();

        // S6 hanya muncul di baris sub-header; STS/SAS di baris grup.
        $col = fn (string $label) => $this->kolom($data, $label);

        // S6 di UI menampilkan NR Final Formatif bila kolomnya kosong.
        $this->assertEquals(70, $baris[$col('Sumatif 6')]);
        $this->assertEquals(78, $baris[$col('STS (25%)')], 'STS mengikuti pembulatan sekolah.');
        $this->assertEquals(83, $baris[$col('SAS (25%)')], 'SAS mengikuti pembulatan sekolah.');

        // Angka sheet = angka tersimpan, termasuk hasil pembulatan sekolah.
        $this->assertEquals(
            (float) $tersimpan->nr_final,
            (float) $baris[$col('NR Final')],
            'NR Final di Excel harus sama dengan nilai tersimpan, bukan hitungan ulang.',
        );

        // NIS tetap teks agar angka nol di depan tidak hilang.
        $this->assertSame('0042', (string) $baris[1]);
    }

    public function test_sheet_formatif_memuat_empat_aspek_dan_nr_final(): void
    {
        $data = $this->export($this->books['MTK'])['sheets']['Asesmen Formatif'];
        $baris = $this->barisSantri($data, 'Asesmen Formatif');

        $group = $data['rows'][6];
        foreach (['Mengerjakan LKPD', 'Diskusi Kelompok', 'Kuis/Tes Singkat', 'Penilaian Antarteman'] as $label) {
            $this->assertContains($label, $group);
        }

        $this->assertEquals(70, $baris[array_search('Mengerjakan LKPD', $group, true)]);
        $this->assertEquals(70, $baris[array_search('NR Final', $group, true)]);
    }

    public function test_sheet_penghargaan_dan_catatan_memuat_isian_guru(): void
    {
        $workbook = $this->export($this->books['MTK']);

        $data = $workbook['sheets']['Penghargaan Akademik'];
        $penghargaan = $this->barisSantri($data, 'Penghargaan Akademik');
        $kolomJujur = array_search('Jujur', $data['rows'][6], true);

        $this->assertEquals(4, $penghargaan[$kolomJujur]);

        $catatan = $workbook['sheets']['Catatan Guru']['flat'];
        $this->assertContains('Pertahankan bacaan tartil.', $catatan);
    }

    public function test_sheet_presensi_memuat_rekap_pertemuan_dan_status_santri(): void
    {
        $data = $this->export($this->books['MTK'])['sheets']['Presensi Siswa'];
        $flat = $data['flat'];

        $this->assertContains('P-07', $flat, 'Label pertemuan memakai tanggal, sama dengan UI.');
        $this->assertContains('H', $flat, 'Status hadir tampil sebagai huruf di rekap santri.');
        $this->assertContains('0042', $flat);
    }

    public function test_sheet_mapel_matematika_memakai_s6_dari_formatif(): void
    {
        $data = $this->export($this->books['MTK'])['sheets']['Mapel 2 Matematika'];
        $baris = $this->barisSantri($data, 'Mapel 2 Matematika');

        $col = fn (string $label) => $this->kolom($data, $label);

        $this->assertEquals(70, $baris[$col('Sumatif 6')]);
        $this->assertEquals(
            (float) NilaiSumatif::where('admin_book_id', $this->books['MTK']->id)->value('nr_final'),
            (float) $baris[$col('NR Final')],
        );
    }

    public function test_wali_kelas_tetap_bisa_export_saat_mapel_lain_diampu_guru_lain(): void
    {
        // Wali kelas boleh membaca seluruh mapel rombel lewat leger. Buku
        // milik guru mapel lain tidak boleh membuat export 404.
        $guruLain = $this->buatGuru('guru.mapel.lain@test.local', 'Guru Mapel Lain');
        TeacherAdminBook::whereKey($this->books['HDS']->id)->update(['teacher_id' => $guruLain->id]);

        $workbook = $this->export($this->books['MTK']);

        $this->assertContains('Mapel 1 Hadits', $workbook['names']);
        $this->assertContains('Mapel 2 Matematika', $workbook['names']);
    }

    public function test_mapel_hadits_mendapat_kolom_jumlah_hafalan(): void
    {
        NilaiSumatif::where('admin_book_id', $this->books['HDS']->id)->update(['jumlah_hafalan' => 120]);

        $data = $this->export($this->books['HDS'])['sheets']['Mapel 1 Hadits'];

        $col = array_search('Jumlah Hafalan', $data['rows'][6], true);
        $this->assertNotFalse($col, 'Mapel Hadits wajib punya kolom Jumlah Hafalan.');

        $baris = $this->barisSantri($data, 'Mapel 1 Hadits');
        $this->assertSame('120', (string) $baris[$col]);
    }

    // ── Hak akses ───────────────────────────────────────────────────

    public function test_guru_tanpa_akses_leger_tidak_mendapat_sheet_leger_dan_mapel(): void
    {
        // Guru yang memegang SK buku ini, tetapi bukan wali kelas.
        $lain = $this->buatGuru('guru.lain.export@test.local', 'Guru Lain');
        TeacherAdminBook::whereKey($this->books['MTK']->id)->update(['teacher_id' => $lain->id]);

        $sheet = $this->export($this->books['MTK'], $lain);

        $this->assertSame(
            ['Presensi Siswa', 'Nilai Sumatif', 'Asesmen Formatif', 'Penghargaan Akademik', 'Catatan Guru'],
            $sheet['names'],
        );

        // Buku guru lain tetap tertutup: cakupan buku tidak berubah.
        $this->actingAs($lain)
            ->get(route('user.schools.guru-mapel.export', [
                'userId' => $lain->id,
                'adminBookId' => $this->books['HDS']->id,
            ]))
            ->assertNotFound();
    }

    public function test_buku_milik_guru_lain_tidak_bisa_diunduh(): void
    {
        $lain = $this->buatGuru('guru.lain.unduh@test.local', 'Guru Lain');

        $this->actingAs($lain)
            ->get(route('user.schools.guru-mapel.export', [
                'userId' => $lain->id,
                'adminBookId' => $this->books['MTK']->id,
            ]))
            ->assertNotFound();
    }

    // ── Buku tahfidz ────────────────────────────────────────────────

    public function test_buku_tahfidz_menampilkan_sheet_nilai_tahfidz_bukan_sumatif(): void
    {
        $book = $this->buatBukuTahfidz();

        $sheet = $this->export($book);

        $this->assertContains('Nilai Tahfidz', $sheet['names']);
        $this->assertNotContains('Nilai Sumatif', $sheet['names']);
        $this->assertNotContains('Asesmen Formatif', $sheet['names']);

        $data = $sheet['sheets']['Nilai Tahfidz'];
        $header = $data['rows'][6];
        foreach (['NPT', 'Ziyadah', 'Rabt', 'Tikrar', 'STS', 'SAS', 'Total Hafalan (halaman)'] as $label) {
            $this->assertContains($label, $header, "Kolom {$label} harus ada di sheet tahfidz.");
        }

        $baris = $this->barisSantri($data, 'Nilai Tahfidz');
        $this->assertEquals(88, $baris[array_search('Ziyadah', $header, true)]);
        $this->assertEquals(90, $baris[array_search('SAS', $header, true)]);
    }

    // ── Regresi leger ───────────────────────────────────────────────

    public function test_unduhan_leger_tetap_berjalan_setelah_data_dipindah_ke_service(): void
    {
        $response = $this->actingAs($this->guru)->get(
            '/'.$this->guru->id.'/schools/nilai-kelas/'.$this->class->id.'/leger/download'
            .'?academic_year_id='.$this->year->id.'&semester=ganjil&jenis=sts&sumber=semua'
        )->assertOk();

        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertStringContainsString('LEGER NILAI STS', (string) $sheet->getCell('A1')->getValue());
        $this->assertSame('NIS', $sheet->getCell('B7')->getValue());
        $this->assertSame('Nama Santri', $sheet->getCell('C7')->getValue());
    }

    // ── Bantuan ─────────────────────────────────────────────────────

    /**
     * Unduh export lalu baca seluruh sheet-nya.
     *
     * @return array{names: list<string>, sheets: array<string, array{rows: array<int, array<int, mixed>>, flat: list<string>}>}
     */
    private function export(TeacherAdminBook $book, ?User $sebagai = null): array
    {
        $user = $sebagai ?? $this->guru;

        $response = $this->actingAs($user)
            ->get(route('user.schools.guru-mapel.export', [
                'userId' => $user->id,
                'adminBookId' => $book->id,
            ]))
            ->assertOk();

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $names = $spreadsheet->getSheetNames();
        $sheets = [];

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $rows = $sheet->toArray(null, true, true, false);
            $flat = collect($rows)
                ->flatten()
                ->filter(fn ($v) => $v !== null && $v !== '')
                ->map(fn ($v) => (string) $v)
                ->values()
                ->all();

            $sheets[$sheet->getTitle()] = ['rows' => $rows, 'flat' => $flat];
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return ['names' => $names, 'sheets' => $sheets];
    }

    /**
     * Indeks kolom label di baris header — baris grup (7) atau sub-header (8).
     */
    private function kolom(array $sheet, string $label): int
    {
        foreach ([$sheet['rows'][6], $sheet['rows'][7]] as $header) {
            $index = array_search($label, $header, true);

            if ($index !== false) {
                return $index;
            }
        }

        $this->fail("Kolom {$label} tidak ditemukan pada sheet.");
    }

    /**
     * Baris data santri uji pada sheet bernama $nama.
     */
    private function barisSantri(array $sheet, string $nama): array
    {
        foreach ($sheet['rows'] as $row) {
            if (in_array('Santri Export', $row, true)) {
                return $row;
            }
        }

        $this->fail("Baris santri tidak ditemukan pada sheet {$nama}.");
    }

    private function isiNilaiMatematika(): void
    {
        $service = app(SumatifHarianService::class);

        foreach (['MTK', 'HDS'] as $code) {
            $book = $this->books[$code];
            $nilai = NilaiSumatif::create([
                'admin_book_id' => $book->id,
                'student_id' => $this->santri->id,
                'academic_year_id' => $this->year->id,
                'semester' => 'ganjil',
                's1' => 80, 's2' => 80, 's3' => 80, 's4' => 80, 's5' => 80,
                'sts' => 77.5, 'sas' => 82.5, 'nr_final' => 80,
            ]);

            $service->recalcDerived($nilai, $book);

            NilaiFormatif::create([
                'admin_book_id' => $book->id,
                'student_id' => $this->santri->id,
                'academic_year_id' => $this->year->id,
                'semester' => 'ganjil',
                'skor_lkpd' => 70, 'skor_diskusi' => 70, 'skor_kuis' => 70, 'skor_antarteman' => 70,
                'nr_final' => 70,
            ]);

            PenghargaanAkademik::create([
                'admin_book_id' => $book->id,
                'student_id' => $this->santri->id,
                'academic_year_id' => $this->year->id,
                'semester' => 'ganjil',
                'jujur' => 4,
            ]);
        }

        // Satu pertemuan presensi mapel: hadir semua.
        $meeting = AdminPresensiMapel::create([
            'admin_book_id' => $this->books['MTK']->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'attendance_date' => '2026-09-07',
            'status' => 'hadir',
        ]);
        AdminPresensiSiswa::create([
            'presensi_mapel_id' => $meeting->id,
            'student_id' => $this->santri->id,
            'status' => 'hadir',
        ]);

        AdminCatatanGuru::create([
            'admin_book_id' => $this->books['MTK']->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'note_date' => '2026-09-10',
            'student_note' => 'Pertahankan bacaan tartil.',
        ]);
    }

    /**
     * Akun guru lengkap: kepegawaian + role, supaya middleware employee.access
     * dan role.access meloloskan permintaan.
     */
    private function buatGuru(string $email, string $nama): User
    {
        $user = User::create([
            'name' => $nama, 'email' => $email,
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        \App\Models\GtkEmployment::create([
            'user_id' => $user->id, 'school_id' => $this->school->id,
            'jenis_gtk' => 'guru', 'jabatan' => 'Guru Kelas',
            'status_kepegawaian' => 'tetap',
        ]);
        $user->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        return $user;
    }

    private function buatBukuTahfidz(): TeacherAdminBook
    {
        $tahfidz = Subject::create([
            'school_id' => $this->school->id, 'code' => 'THF', 'name' => "Tahfidzul Qur'an",
            'category' => 'nasional', 'is_active' => true,
            'penilaian_format' => TahfidzSubjectResolver::FORMAT_TAHFIDZ,
        ]);

        $book = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->guru->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        $group = TahfidzGroup::create([
            'work_unit_id' => $this->unit->id, 'school_id' => $this->school->id,
            'study_group_id' => $this->class->id, 'academic_year_id' => $this->year->id,
            'tahfidz_package_id' => TahfidzPackage::firstOrFail()->id,
            'name' => 'Halaqah Export', 'code' => 'EXP-THF', 'gender' => 'putra',
            'teacher_id' => $this->guru->id, 'is_active' => true,
        ]);

        TahfidzGroupMember::create([
            'tahfidz_group_id' => $group->id, 'student_id' => $this->santri->id,
            'academic_year_id' => $this->year->id, 'join_date' => '2026-07-01', 'status' => 'aktif',
        ]);

        $gradebook = TahfidzGradebook::create([
            'school_id' => $this->school->id, 'tahfidz_group_id' => $group->id,
            'subject_id' => $tahfidz->id, 'academic_year_id' => $this->year->id,
            'semester' => 'ganjil', 'is_active' => true,
        ]);

        TahfidzGradebookScore::create([
            'tahfidz_gradebook_id' => $gradebook->id,
            'student_id' => $this->santri->id, 'study_group_id' => $this->class->id,
            'ziyadah' => 88, 'rabt' => 76, 'sts' => 82, 'sas' => 90, 'nr_final' => 86,
        ]);

        return $book;
    }
}

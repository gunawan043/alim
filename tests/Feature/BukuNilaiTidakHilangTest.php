<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\NilaiSumatif;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Buku nilai tidak boleh hilang saat SK / Peta Kurikulum / rombel berubah.
 *
 * Aturan yang dijaga:
 *  - Satu konteks (mapel+rombel+TA+semester) = satu buku. Ganti guru di SK
 *    memindahkan kepemilikan, bukan membuat buku baru.
 *  - Buku tidak pernah dinonaktifkan oleh perubahan SK / Peta / rombel.
 *  - Guru pemilik konteks boleh mengubah; pimpinan hanya membaca.
 */
class BukuNilaiTidakHilangTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private GradeLevel $grade;

    private StudyGroup $group;

    private Subject $subject;

    private User $guruLama;

    private User $guruBaru;

    private User $kepsek;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function ($table) {
                $table->uuid('id')->primary();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        $this->seedFixture();
    }

    public function test_ganti_guru_di_sk_memindahkan_buku_tanpa_buku_baru_dan_nilai_utuh(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 75);

        $assignment = TeachingAssignment::query()
            ->where('teacher_id', $this->guruLama->id)
            ->where('subject_id', $this->subject->id)
            ->firstOrFail();

        $assignment->update(['teacher_id' => $this->guruBaru->id]);

        $this->assertSame(
            1,
            TeacherAdminBook::where('subject_id', $this->subject->id)
                ->where('study_group_id', $this->group->id)
                ->where('academic_year_id', $this->ay->id)
                ->where('semester', 'ganjil')
                ->count(),
            'Ganti guru tidak boleh membuat buku kedua pada konteks yang sama.'
        );

        $book->refresh();
        $this->assertSame((string) $this->guruBaru->id, (string) $book->teacher_id, 'Kepemilikan buku harus berpindah.');
        $this->assertTrue((bool) $book->is_active, 'Buku tidak boleh dinonaktifkan.');

        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'nr_final' => 75,
        ]);
    }

    public function test_menghapus_baris_sk_tidak_menyembunyikan_buku_guru_lama(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 80);

        TeachingAssignment::query()
            ->where('teacher_id', $this->guruLama->id)
            ->where('subject_id', $this->subject->id)
            ->delete();

        $book->refresh();
        $this->assertTrue((bool) $book->is_active, 'Buku harus tetap aktif walau SK dihapus.');

        $this->actingAs($this->guruLama)
            ->get("/{$this->guruLama->id}/schools/guru-mapel")
            ->assertOk()
            ->assertSee($this->subject->name);
    }

    public function test_mapel_dilepas_dari_rombel_buku_tetap_tampil(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 70);

        DB::table('study_group_subjects')
            ->where('study_group_id', $this->group->id)
            ->where('subject_id', $this->subject->id)
            ->update(['is_active' => false]);

        $this->actingAs($this->guruLama)
            ->get("/{$this->guruLama->id}/schools/guru-mapel")
            ->assertOk()
            ->assertSee($this->subject->name);
    }

    public function test_pimpinan_tidak_melihat_buku_guru_lain_di_menu_guru(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 65);

        // Menu Guru selalu lingkup pribadi: jabatan tidak membuka buku guru
        // lain. Kepsek melihat nilai lintas guru lewat Data Nilai/Leger.
        $this->actingAs($this->kepsek)
            ->get("/{$this->kepsek->id}/schools/guru-mapel")
            ->assertOk()
            ->assertDontSee($this->subject->name);

        $this->actingAs($this->kepsek)
            ->get("/{$this->kepsek->id}/schools/guru-mapel/{$book->id}/w3")
            ->assertNotFound();
    }

    public function test_guru_lain_tidak_dapat_membuka_buku_ini(): void
    {
        $book = $this->makeBook($this->guruLama);

        $asing = $this->makeUser('Guru Asing', 'guru.asing@nilai.test');

        $this->actingAs($asing)
            ->get("/{$asing->id}/schools/guru-mapel/{$book->id}/w1")
            ->assertNotFound();
    }

    public function test_buku_milik_guru_tetap_tampil_dan_bisa_diisi_walau_sk_dicabut(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 72);

        // SK guru dicabut total: guru tetap pemilik buku.
        TeachingAssignment::query()
            ->where('teacher_id', $this->guruLama->id)
            ->where('subject_id', $this->subject->id)
            ->update(['status' => 'inactive']);

        // Buku tetap tampil di Menu Guru.
        $this->actingAs($this->guruLama)
            ->get("/{$this->guruLama->id}/schools/guru-mapel")
            ->assertOk()
            ->assertSee($this->subject->name);

        // Guru pemilik tetap boleh menyimpan nilai pada bukunya.
        $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['nr_final' => 85],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'nr_final' => 85,
        ]);
    }

    public function test_autosave_tetap_menyimpan_saat_buku_dipublikasikan_manual(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 60);

        // Mode manual + sudah dipublikasikan ke wali.
        $book->forceFill([
            'auto_publish' => false,
            'published_at' => now(),
            'published_by' => $this->guruLama->id,
        ])->save();

        // Sebelumnya ditolak 403; sekarang nilai guru tetap tersimpan.
        $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['nr_final' => 91],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'nr_final' => 91,
        ]);
    }

    public function test_menghapus_nilai_murni_tidak_menggagalkan_seluruh_simpanan(): void
    {
        $book = $this->makeBook($this->guruLama);
        $siswa2 = $this->makeStudent('Siswa Kedua');

        // Baris awal: murni + STS sudah terisi.
        NilaiSumatif::create([
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'sts_murni' => 80,
            'sts' => 80,
        ]);

        // Baris 1: Murni dikosongkan padahal STS terisi — murni lama masih
        // menjadi rujukan, jadi baris ini TETAP boleh disimpan.
        // Baris 2: siswa baru, STS diisi tanpa Murni — baris ini ditolak,
        // tetapi tidak boleh membatalkan baris 1.
        $res = $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['sts_murni' => '', 'sts' => 88],
                    $siswa2->id => ['sts' => 75],
                ],
            ]);

        $res->assertOk();
        $this->assertSame(1, count($res->json('rejected')), 'Hanya baris tanpa Murni yang dilaporkan ditolak.');

        // Baris 1 tetap tersimpan walau baris 2 ditolak.
        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'sts' => 88,
        ]);

        // Baris 2 tidak tersimpan karena Murni kosong.
        $this->assertDatabaseMissing('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'student_id' => $siswa2->id,
        ]);
    }

    public function test_kiriman_saat_halaman_ditutup_tanpa_header_ajax_tetap_tersimpan(): void
    {
        $book = $this->makeBook($this->guruLama);

        // sendBeacon tidak mengirim X-Requested-With maupun header khusus;
        // token hanya ada di body. Request seperti ini harus tetap diterima.
        $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                '_token' => csrf_token(),
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['sts_murni' => 77, 'sts' => 77],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'sts_murni' => 77,
        ]);
    }

    public function test_kolom_murni_memiliki_penanda_peringatan(): void
    {
        $book = $this->makeBook($this->guruLama);
        $this->isiNilai($book, 70);

        // Halaman wizard menampilkan penanda peringatan pada kolom murni.
        $this->actingAs($this->guruLama)
            ->get("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/w3")
            ->assertOk()
            ->assertSee('murni-warning', false)
            ->assertSee('data-murni-for="sts"', false)
            ->assertSee('data-murni-for="sas"', false);
    }

    public function test_semua_baris_ditolak_dilaporkan_gagal_bukan_berhasil_diam(): void
    {
        $book = $this->makeBook($this->guruLama);

        // Satu-satunya baris melanggar aturan murni: harus 422, bukan "saved".
        $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['sts' => 70],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_murni_tersimpan_dihitung_saat_menyimpan_sts(): void
    {
        $book = $this->makeBook($this->guruLama);

        // Murni sudah ada di database, form hanya mengirim STS.
        NilaiSumatif::create([
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'sts_murni' => 82,
        ]);

        $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['sts' => 85],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'sts' => 85,
        ]);
    }

    public function test_buku_terkunci_final_tetap_menolak_simpan(): void
    {
        $book = $this->makeBook($this->guruLama);
        $book->forceFill(['locked_at' => now()])->save();

        $this->actingAs($this->guruLama)
            ->post("/{$this->guruLama->id}/schools/guru-mapel/{$book->id}/autosave", [
                'type' => 'sumatif',
                'sumatif' => [
                    $this->student->id => ['nr_final' => 99],
                ],
            ])
            ->assertStatus(403);
    }

    public function test_perintah_penggabungan_dry_run_tidak_mengubah_data(): void
    {
        $induk = $this->makeBook($this->guruLama);
        $this->isiNilai($induk, 60);

        // Buku ganda warisan data lama: context_key sengaja kosong, karena
        // unique index konteks (yang mencegah buku kedua) sudah terpasang.
        // Buku ganda warisan data lama: disisipkan langsung tanpa kunci
        // konteks, persis seperti isi tabel produksi sebelum perbaikan.
        $anakId = (string) Str::uuid();
        DB::table('teacher_admin_books')->insert([
            'id' => $anakId,
            'teacher_id' => $this->guruBaru->id,
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->group->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => false,
            'context_key' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $anak = TeacherAdminBook::findOrFail($anakId);
        NilaiSumatif::create([
            'admin_book_id' => $anak->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'nr_final' => 88,
        ]);

        $this->artisan('books:merge-contexts')->assertSuccessful();

        $this->assertSame(2, TeacherAdminBook::where('subject_id', $this->subject->id)
            ->where('study_group_id', $this->group->id)->count(), 'Dry-run tidak boleh mengubah jumlah buku.');
        $this->assertDatabaseHas('admin_nilai_sumatif', ['admin_book_id' => $anak->id, 'nr_final' => 88]);
    }

    public function test_penggabungan_menyatukan_nilai_tanpa_menghapus_buku(): void
    {
        $induk = $this->makeBook($this->guruLama);
        $this->isiNilai($induk, 60);

        // Buku ganda warisan data lama: disisipkan langsung tanpa kunci
        // konteks, persis seperti isi tabel produksi sebelum perbaikan.
        $anakId = (string) Str::uuid();
        DB::table('teacher_admin_books')->insert([
            'id' => $anakId,
            'teacher_id' => $this->guruBaru->id,
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->group->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => false,
            'context_key' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $anak = TeacherAdminBook::findOrFail($anakId);
        $siswaLain = $this->makeStudent('Siswa Nilai Anak');
        NilaiSumatif::create([
            'admin_book_id' => $anak->id,
            'student_id' => $siswaLain->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'nr_final' => 88,
        ]);

        $this->artisan('books:merge-contexts --apply')->assertSuccessful();

        // Buku anak tidak pernah dihapus.
        $this->assertDatabaseHas('teacher_admin_books', ['id' => $anak->id]);

        // Nilai anak pindah ke induk, nilai induk tetap.
        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $induk->id,
            'student_id' => $siswaLain->id,
            'nr_final' => 88,
        ]);
        $this->assertDatabaseHas('admin_nilai_sumatif', [
            'admin_book_id' => $induk->id,
            'student_id' => $this->student->id,
            'nr_final' => 60,
        ]);

        // Induk aktif dan memegang konteks.
        $induk->refresh();
        $this->assertTrue((bool) $induk->is_active);
    }

    // ── Fixture ────────────────────────────────────────────────────

    private Student $student;

    private function seedFixture(): void
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Uji Buku Hilang',
            'code' => 'UU-HILANG',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '77778888',
            'name' => 'Sekolah Uji Buku Hilang',
        ]);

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

        $this->subject = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'MAT',
            'name' => 'Matematika',
            'credit_hours' => 4,
            'is_active' => true,
        ]);

        $this->guruLama = $this->makeUser('Guru Lama', 'guru.lama@hilang.test');
        $this->guruBaru = $this->makeUser('Guru Baru', 'guru.baru@hilang.test');
        $this->kepsek = $this->makeUser('Kepala Sekolah', 'kepsek@hilang.test', 'Kepala Satuan Pendidikan');

        DB::table('institution_decrees')->insert([
            'id' => (string) Str::uuid(),
            'decree_number' => 'TEST/HILANG/001',
            'decree_type' => 'teaching_assignment',
            'title' => 'SK Uji',
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'issued_date' => now()->format('Y-m-d'),
            'effective_date' => now()->format('Y-m-d'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $decreeId = DB::table('institution_decrees')->where('school_id', $this->school->id)->value('id');

        TeachingAssignment::create([
            'decree_id' => $decreeId,
            'teacher_id' => $this->guruLama->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $this->subject->id,
            'weekly_hours' => 4,
            'status' => 'active',
        ]);

        DB::table('study_group_subjects')->insert([
            'id' => (string) Str::uuid(),
            'study_group_id' => $this->group->id,
            'subject_id' => $this->subject->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'teacher_id' => $this->guruLama->id,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->student = $this->makeStudent('Siswa Uji');
    }

    private function makeStudent(string $nama): Student
    {
        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => $nama,
            'nisn' => (string) random_int(1000000000, 9999999999),
            'gender' => 'L',
            'is_active' => true,
        ]);

        StudentClassHistory::create([
            'student_id' => $student->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'is_active' => true,
        ]);

        return $student;
    }

    /**
     * Buku dibuat oleh observer penugasan (bukan oleh tes), sehingga tes ini
     * juga memastikan SK tidak menghasilkan buku ganda.
     */
    private function makeBook(User $guru): TeacherAdminBook
    {
        $book = TeacherAdminBook::query()
            ->where('subject_id', $this->subject->id)
            ->where('study_group_id', $this->group->id)
            ->where('academic_year_id', $this->ay->id)
            ->where('semester', 'ganjil')
            ->first();

        if ($book) {
            $book->forceFill(['teacher_id' => $guru->id, 'is_active' => true])->save();

            return $book;
        }

        return TeacherAdminBook::create([
            'teacher_id' => $guru->id,
            'subject_id' => $this->subject->id,
            'study_group_id' => $this->group->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);
    }

    private function isiNilai(TeacherAdminBook $book, float $nilai): void
    {
        NilaiSumatif::create([
            'admin_book_id' => $book->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'nr_final' => $nilai,
        ]);
    }

    private function makeUser(string $name, string $email, string $jabatan = 'Guru Mapel'): User
    {
        $role = Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]);

        foreach (['impersonate_role'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        Schema::disableForeignKeyConstraints();
        try {
            DB::table('gtk_employments')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'school_id' => $this->school->id,
                'status_kepegawaian' => 'GTY',
                'jenis_gtk' => 'Pendidik / Guru',
                'jabatan' => $jabatan,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $user;
    }
}

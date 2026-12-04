<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\GradeLevel;
use App\Models\InstitutionDecree;
use App\Models\NilaiBookBackup;
use App\Models\NilaiSumatif;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\SubjectGroup;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\SumatifHarianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cadangan isi buku nilai: dicatat sebelum & sesudah simpan yang mengubah
 * nilai, dan dapat dipulihkan persis seperti saat cadangan dibuat.
 */
class CadanganNilaiTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected AcademicYear $ay;

    protected StudyGroup $group;

    protected Subject $matematika;

    protected User $guru;

    protected User $guruLain;

    protected TeacherAdminBook $book;

    protected TeacherAdminBook $bookLain;

    protected Student $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create([
            'name' => 'Unit Uji Cadangan', 'code' => 'UUC', 'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '90908888', 'name' => 'Sekolah Uji Cadangan',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 8, 'name' => 'Kelas 8', 'fase' => 'D', 'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id, 'grade_level_id' => $grade->id,
            'name' => '8A', 'code' => '8A', 'is_active' => true,
        ]);

        $groupB = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id, 'grade_level_id' => $grade->id,
            'name' => '8B', 'code' => '8B', 'is_active' => true,
        ]);

        $umum = SubjectGroup::firstOrCreate(['code' => 'umum'], [
            'name' => 'Umum', 'coordinator_task_name' => 'Koordinator Guru Umum', 'is_active' => true,
        ]);

        $this->matematika = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MAT', 'name' => 'Matematika',
            'credit_hours' => 4, 'is_active' => true, 'subject_group_id' => $umum->id,
        ]);
        $fisika = Subject::create([
            'school_id' => $this->school->id, 'code' => 'FIS', 'name' => 'Fisika',
            'credit_hours' => 3, 'is_active' => true, 'subject_group_id' => $umum->id,
        ]);

        $this->guru = $this->buatUser('Guru Matematika', 'mat@test.local', 'Guru Mapel');
        $this->guruLain = $this->buatUser('Guru Fisika', 'fis@test.local', 'Guru Mapel');

        $decree = InstitutionDecree::create([
            'decree_number' => 'TEST/CAD/001',
            'decree_type' => 'teaching_assignment',
            'title' => 'SK Uji Cadangan',
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'issued_date' => now()->toDateString(),
            'effective_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->tugas($decree, $this->guru, $this->matematika, $this->group);
        $this->tugas($decree, $this->guruLain, $fisika, $groupB);

        $this->book = $this->buku($this->guru, $this->matematika, $this->group);
        $this->bookLain = $this->buku($this->guruLain, $fisika, $groupB);

        $this->siswa = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Uji', 'nisn' => '0099001',
            'gender' => 'L', 'is_active' => true,
        ]);

        StudentClassHistory::create([
            'student_id' => $this->siswa->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'is_active' => true,
        ]);
    }

    private function buatUser(string $name, string $email, string $jabatan): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email, 'password' => bcrypt('password'), 'is_active' => true,
        ]);

        GtkEmployment::create([
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'status_kepegawaian' => 'Tetap',
            'jabatan' => $jabatan,
        ]);

        $user->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        return $user;
    }

    private function tugas(InstitutionDecree $decree, User $guru, Subject $subject, StudyGroup $group): void
    {
        TeachingAssignment::create([
            'decree_id' => $decree->id,
            'teacher_id' => $guru->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'weekly_hours' => 3,
            'status' => 'active',
        ]);
    }

    private function buku(User $guru, Subject $subject, StudyGroup $group): TeacherAdminBook
    {
        return TeacherAdminBook::firstOrCreate([
            'teacher_id' => $guru->id,
            'subject_id' => $subject->id,
            'study_group_id' => $group->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ], [
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);
    }

    private function url(string $path, ?User $as = null): string
    {
        return '/'.($as ?? $this->guru)->id.'/schools'.$path;
    }

    private function simpanNilai(float $sts): void
    {
        $this->actingAs($this->guru)
            ->withSession(['sa_school_id' => $this->school->id])
            ->post($this->url('/guru-mapel/'.$this->book->id.'/w3'), [
                'sumatif' => [
                    $this->siswa->id => [
                        'sts_murni' => $sts,
                        'sts' => $sts,
                    ],
                ],
            ])
            ->assertRedirect();
    }

    private function nilaiTersimpan(?string $studentId = null): ?NilaiSumatif
    {
        return NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $studentId ?? $this->siswa->id)
            ->where('semester', 'ganjil')
            ->first();
    }

    public function test_simpan_nilai_membuat_cadangan_sebelum_dan_sesudah_perubahan(): void
    {
        $this->simpanNilai(80);

        $sumber = NilaiBookBackup::where('admin_book_id', $this->book->id)->pluck('source')->all();

        $this->assertContains('sebelum-perubahan', $sumber);
        $this->assertContains('setelah-perubahan', $sumber);
        $this->assertSame('80.00', (string) $this->nilaiTersimpan()->sts);
    }

    public function test_simpan_tanpa_perubahan_angka_tidak_menambah_cadangan(): void
    {
        $this->simpanNilai(80);

        $sebelum = NilaiBookBackup::where('admin_book_id', $this->book->id)->count();

        // Isi sama persis → sidik isi sama, tidak ada cadangan baru.
        $this->simpanNilai(80);

        $this->assertSame($sebelum, NilaiBookBackup::where('admin_book_id', $this->book->id)->count());
    }

    public function test_pulihkan_mengembalikan_nilai_lama_dan_mencadangkan_isi_sekarang(): void
    {
        $this->simpanNilai(80);

        $cadanganLama = NilaiBookBackup::where('admin_book_id', $this->book->id)
            ->where('source', 'sebelum-perubahan')
            ->firstOrFail();

        $this->simpanNilai(40);
        $this->assertSame('40.00', (string) $this->nilaiTersimpan()->sts);

        $this->actingAs($this->guru)
            ->withSession(['sa_school_id' => $this->school->id])
            ->post($this->url('/guru-mapel/'.$this->book->id.'/cadangan/'.$cadanganLama->id.'/pulihkan'))
            ->assertRedirect($this->url('/guru-mapel/'.$this->book->id.'/cadangan'));

        // Cadangan "sebelum-perubahan" pertama berisi buku kosong.
        $this->assertNull($this->nilaiTersimpan());

        $sumber = NilaiBookBackup::where('admin_book_id', $this->book->id)->pluck('source')->all();
        $this->assertContains('sebelum-pulihkan', $sumber);
        $this->assertContains('setelah-pulihkan', $sumber);
    }

    public function test_pulihkan_mengembalikan_kolom_dinamis_yang_terhapus(): void
    {
        $this->book->forceFill([
            'sumatif_columns' => [
                ['id' => 'tugas1', 'label' => 'Tugas 1'],
                ['id' => 'tugas2', 'label' => 'Tugas 2'],
            ],
        ])->save();

        $service = app(SumatifHarianService::class);
        $service->upsertSumatif($this->book->fresh(), (string) $this->siswa->id, [
            'sh' => ['s1' => 70, 's2' => 75, 'tugas1' => 88, 'tugas2' => 92],
        ]);

        // Simpan susunan kolom baru (tanpa tugas2) → nilai tugas2 dipangkas.
        $this->actingAs($this->guru)
            ->withSession(['sa_school_id' => $this->school->id])
            ->postJson($this->url('/guru-mapel/'.$this->book->id.'/w3/kolom'), [
                'columns' => [['id' => 'tugas1', 'label' => 'Tugas 1']],
            ])
            ->assertOk();

        $this->assertNull($this->nilaiTersimpan()->sumatif_harian['tugas2'] ?? null);

        $cadangan = NilaiBookBackup::where('admin_book_id', $this->book->id)
            ->where('source', 'sebelum-perubahan')
            ->firstOrFail();

        $this->actingAs($this->guru)
            ->withSession(['sa_school_id' => $this->school->id])
            ->post($this->url('/guru-mapel/'.$this->book->id.'/cadangan/'.$cadangan->id.'/pulihkan'))
            ->assertRedirect();

        $book = $this->book->fresh();
        $this->assertSame(['tugas1', 'tugas2'], array_column($book->sumatif_columns, 'id'));

        $nilai = $this->nilaiTersimpan();
        $this->assertSame(88, (int) round((float) $nilai->sumatif_harian['tugas1']));
        $this->assertSame(92, (int) round((float) $nilai->sumatif_harian['tugas2']));
    }

    public function test_halaman_cadangan_hanya_untuk_pengampu_buku(): void
    {
        $this->actingAs($this->guruLain)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get($this->url('/guru-mapel/'.$this->book->id.'/cadangan', $this->guruLain))
            ->assertNotFound();

        $this->actingAs($this->guru)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get($this->url('/guru-mapel/'.$this->book->id.'/cadangan'))
            ->assertOk()
            ->assertSee('Cadangan Nilai');
    }

    public function test_guru_lain_tidak_bisa_memulihkan_cadangan_buku_orang(): void
    {
        $this->simpanNilai(70);

        $cadangan = NilaiBookBackup::where('admin_book_id', $this->book->id)->firstOrFail();

        $this->actingAs($this->guruLain)
            ->withSession(['sa_school_id' => $this->school->id])
            ->post($this->url('/guru-mapel/'.$this->book->id.'/cadangan/'.$cadangan->id.'/pulihkan', $this->guruLain))
            ->assertNotFound();
    }
}

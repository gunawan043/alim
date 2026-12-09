<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Support\StudentOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Daftar santri di menu Nilai harus urut NIS, bukan urut nomor absen.
 *
 * attendance_number diisi mengikuti urutan input, sehingga santri yang masuk
 * belakangan mendapat nomor acak di tengah daftar dan tampilan nilai terlihat
 * berantakan (seperti urut inisial).
 */
class NilaiUrutSantriTest extends TestCase
{
    use RefreshDatabase;

    public function test_daftar_nilai_urut_nis_bukan_nomor_absen(): void
    {
        $school = School::factory()->create();
        $ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $grade = GradeLevel::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'is_active' => true,
        ]);

        $group = StudyGroup::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A',
            'is_active' => true,
        ]);

        // Nomor absen dan nama sengaja tidak sesuai NIS: santri baru
        // mendapat nomor di akhir, padahal NIS-nya paling kecil.
        $rows = [['Zaki', '3', 1], ['Budi', '2', 2], ['Ahmad', '1', 3]];

        foreach ($rows as [$name, $nis, $absen]) {
            $student = Student::create([
                'id' => (string) Str::uuid(),
                'school_id' => $school->id,
                'name' => $name,
                'nis' => $nis,
                'nisn' => (string) random_int(1000000000, 9999999999),
                'gender' => 'L',
                'status' => 'active',
            ]);

            StudentClassHistory::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'study_group_id' => $group->id,
                'academic_year_id' => $ay->id,
                'attendance_number' => $absen,
                'is_active' => true,
            ]);
        }

        $names = StudentClassHistory::with('student')
            ->where('study_group_id', $group->id)
            ->orderedByStudent()
            ->get()
            ->map(fn ($h) => $h->student->name)
            ->all();

        $this->assertSame(['Ahmad', 'Budi', 'Zaki'], $names);
    }

    public function test_urutan_nis_pada_daftar_nilai(): void
    {
        $school = School::factory()->create();
        $ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $grade = GradeLevel::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'is_active' => true,
        ]);

        $group = StudyGroup::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A',
            'is_active' => true,
        ]);

        foreach ([['Sepuluh', '10'], ['Sembilan', '9'], ['Dua', '2']] as [$name, $nis]) {
            $student = Student::create([
                'id' => (string) Str::uuid(),
                'school_id' => $school->id,
                'name' => $name,
                'nis' => $nis,
                'nisn' => (string) random_int(1000000000, 9999999999),
                'gender' => 'L',
                'status' => 'active',
            ]);

            StudentClassHistory::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'study_group_id' => $group->id,
                'academic_year_id' => $ay->id,
                'attendance_number' => 1,
                'is_active' => true,
            ]);
        }

        $names = StudentClassHistory::with('student')
            ->where('study_group_id', $group->id)
            ->orderedByStudent(StudentOrder::NIS)
            ->get()
            ->map(fn ($h) => $h->student->name)
            ->all();

        // "10" < "2" bila dibandingkan sebagai teks; harus urut angka.
        $this->assertSame(['Dua', 'Sembilan', 'Sepuluh'], $names);
    }

    /**
     * Kasus nyata kelas 9B: santri yang masuk belakangan lewat promosi massal
     * mendapat nomor absen 27–38. Daftar nilai harus tetap urut NIS,
     * bukan mengikuti nomor absen.
     */
    public function test_daftar_nilai_tetap_urut_nis_walau_nomor_absen_berantakan(): void
    {
        $school = School::factory()->create();
        $ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $grade = GradeLevel::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'level' => 9,
            'name' => 'Kelas 9',
            'is_active' => true,
        ]);

        $group = StudyGroup::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'grade_level_id' => $grade->id,
            'name' => '9B',
            'is_active' => true,
        ]);

        // Setelan sekolah dibuat nama; daftar nilai tetap urut NIS.
        StudentOrder::saveDefault($school->id, StudentOrder::NAME);
        request()->attributes->set('schoolContextId', $school->id);

        // [nama, nis, nomor absen] — absen sengaja berantakan seperti produksi.
        $rows = [
            ['ASSYFA ARYANI', '2349', 5],
            ['Aisyah Gamar Bamualim', '2344', 28],
            ['Aulia Azahro', '2350', 6],
            ['Alqowi Izzatunnafs', '2346', 3],
            ['ARINA IZYAN FAIRUZ', '2348', 29],
            ['AZRA NUR INAYAH', '2351', 7],
            ['AQEELA IZZATUN NISA', '2347', 4],
        ];

        foreach ($rows as [$name, $nis, $absen]) {
            $student = Student::create([
                'id' => (string) Str::uuid(),
                'school_id' => $school->id,
                'name' => $name,
                'nis' => $nis,
                'nisn' => (string) random_int(1000000000, 9999999999),
                'gender' => 'P',
                'status' => 'active',
            ]);

            StudentClassHistory::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'study_group_id' => $group->id,
                'academic_year_id' => $ay->id,
                'attendance_number' => $absen,
                'is_active' => true,
            ]);
        }

        $names = StudentClassHistory::with('student')
            ->where('study_group_id', $group->id)
            ->orderedByStudent()
            ->get()
            ->map(fn ($h) => $h->student->name)
            ->all();

        $this->assertSame([
            'Aisyah Gamar Bamualim',
            'Alqowi Izzatunnafs',
            'AQEELA IZZATUN NISA',
            'ARINA IZYAN FAIRUZ',
            'ASSYFA ARYANI',
            'Aulia Azahro',
            'AZRA NUR INAYAH',
        ], $names);
    }

    /**
     * Nama berawalan petik ('Abdullah) harus tampil paling depan, bukan
     * paling akhir. Tanda petik di tengah kata tidak boleh menggeser urutan
     * abjad nama itu.
     */
    public function test_nama_berpetik_urut_paling_depan(): void
    {
        $names = ['Zaki', 'Ahmad', "'Abdullah", 'Ma\'ruf', "'Abdurrahman", 'Budi'];

        usort($names, fn ($a, $b) => StudentOrder::nameSortKey($a) <=> StudentOrder::nameSortKey($b));

        $this->assertSame(
            ["'Abdullah", "'Abdurrahman", 'Ahmad', 'Budi', 'Ma\'ruf', 'Zaki'],
            $names
        );
    }

    /**
     * Urutan yang sama harus dihasilkan SQL (dipakai query nilai/leger),
     * bukan hanya pengurutan PHP. Kunci SQL dan PHP wajib identik.
     */
    public function test_urutan_nama_berpetik_di_database(): void
    {
        $school = School::factory()->create();
        $ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $grade = GradeLevel::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'is_active' => true,
        ]);
        $group = StudyGroup::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A',
            'is_active' => true,
        ]);

        foreach (['Zaki', 'Ahmad', "'Abdullah", 'Ma\'ruf', "'Abdurrahman", 'Budi'] as $index => $name) {
            $student = Student::create([
                'id' => (string) Str::uuid(),
                'school_id' => $school->id,
                'name' => $name,
                'nis' => (string) ($index + 1),
                'nisn' => (string) random_int(1000000000, 9999999999),
                'gender' => 'L',
                'status' => 'active',
            ]);

            StudentClassHistory::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'study_group_id' => $group->id,
                'academic_year_id' => $ay->id,
                'attendance_number' => $index + 1,
                'is_active' => true,
            ]);
        }

        $names = StudentClassHistory::with('student')
            ->where('study_group_id', $group->id)
            ->orderedByStudent(StudentOrder::NAME)
            ->get()
            ->map(fn ($h) => $h->student->name)
            ->all();

        $this->assertSame(
            ["'Abdullah", "'Abdurrahman", 'Ahmad', 'Budi', 'Ma\'ruf', 'Zaki'],
            $names
        );
    }

    /**
     * Halaman nilai per rombel mengikuti bawaan sekolah rombel tersebut,
     * bukan sekolah konteks login. Rombel sekolah B harus urut nama walau
     * pengguna masuk dengan konteks sekolah A yang bawaannya NIS.
     */
    public function test_bawaan_urutan_diambil_dari_sekolah_rombel(): void
    {
        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();
        StudentOrder::saveDefault($schoolA->id, StudentOrder::NIS);
        StudentOrder::saveDefault($schoolB->id, StudentOrder::NAME);

        // Pimpinan sekolah A memantau rombel sekolah B: scope santri tetap
        // menyaring sekolah A, jadi konteks dikosongkan agar relasi santri
        // sekolah B ikut terbaca. Yang diuji di sini hanya URUTAN.
        request()->attributes->set('schoolContextId', $schoolA->id);

        $ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);
        $grade = GradeLevel::create([
            'id' => (string) Str::uuid(),
            'school_id' => $schoolB->id,
            'level' => 7,
            'name' => 'Kelas 7',
            'is_active' => true,
        ]);
        $group = StudyGroup::create([
            'id' => (string) Str::uuid(),
            'school_id' => $schoolB->id,
            'academic_year_id' => $ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A',
            'is_active' => true,
        ]);

        // NIS sengaja berlawanan dengan abjad nama.
        foreach ([['Zaki', '1'], ['Ahmad', '2'], ['Budi', '3']] as $index => [$name, $nis]) {
            $student = Student::create([
                'id' => (string) Str::uuid(),
                'school_id' => $schoolB->id,
                'name' => $name,
                'nis' => $nis,
                'nisn' => (string) random_int(1000000000, 9999999999),
                'gender' => 'L',
                'status' => 'active',
            ]);

            StudentClassHistory::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'study_group_id' => $group->id,
                'academic_year_id' => $ay->id,
                'attendance_number' => $index + 1,
                'is_active' => true,
            ]);
        }

        // Buktikan bawaan yang dipakai adalah milik sekolah B.
        $this->assertSame(StudentOrder::NAME, StudentOrder::resolveFor(request(), $group->school_id));

        $names = StudentClassHistory::with(['student' => fn ($q) => $q->withoutGlobalScope('school_context')])
            ->where('study_group_id', $group->id)
            ->orderedByStudent(StudentOrder::resolveFor(request(), $group->school_id))
            ->get()
            ->map(fn ($h) => $h->student->name)
            ->all();

        $this->assertSame(['Ahmad', 'Budi', 'Zaki'], $names);
    }
}

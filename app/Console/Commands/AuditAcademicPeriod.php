<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\TeacherAdminBook;
use App\Services\DecreePeriodService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit periode akademik — fokus pada buku nilai yang semesternya tidak
 * sesuai dengan tahun ajarannya.
 *
 * Masalah yang pernah berulang:
 *  - buku semester genap dibuat pada TA yang sedang ganjil,
 *  - buku itu tetap tampil di menu guru karena daftar hanya menyaring TA,
 *  - setelah dinonaktifkan manual, leger membuatnya lagi.
 *
 * Perintah ini hanya MEMBACA secara default. Dengan --fix, buku aktif pada
 * TA aktif yang semesternya tidak sesuai hanya dinonaktifkan — tidak ada
 * baris yang dihapus dan nilai siswa tetap tersimpan.
 */
class AuditAcademicPeriod extends Command
{
    protected $signature = 'akademik:audit-periode
                            {--fix : Nonaktifkan buku aktif di TA aktif yang semesternya tidak sesuai}
                            {--alert : Keluar dengan kode gagal bila ada temuan}
                            {--school= : Batasi audit ke satu school_id}';

    protected $description = 'Audit buku nilai yang semesternya tidak sesuai dengan tahun ajarannya';

    private bool $hasFindings = false;

    public function handle(): int
    {
        $activeYear = AcademicYear::query()->where('is_active', true)->first();

        if (! $activeYear) {
            $this->error('Tahun ajaran aktif belum ditentukan.');

            return self::FAILURE;
        }

        $semesterAktif = in_array($activeYear->semester, ['ganjil', 'genap'], true)
            ? $activeYear->semester
            : 'ganjil';

        $this->info("Periode aktif: {$activeYear->name} — {$semesterAktif}");
        $this->newLine();

        $mismatch = $this->mismatchedBooks($activeYear, $this->option('school'));
        if ($mismatch->isNotEmpty()) {
            $this->hasFindings = true;
        }
        $aktifMismatch = $mismatch
            ->filter(fn ($row) => (string) $row->academic_year_id === (string) $activeYear->id && $row->is_active)
            ->values();
        $lainnya = $mismatch->where('is_active', false)->values();

        $this->line('Buku dengan semester tidak sesuai: <comment>'.$mismatch->count().'</comment>');
        $this->line('  - masih aktif di TA aktif: <comment>'.$aktifMismatch->count().'</comment>');
        $this->line('  - sudah nonaktif: '.$lainnya->count());

        if ($mismatch->isNotEmpty()) {
            $this->newLine();
            $this->table(
                ['ID', 'Sekolah', 'Mapel', 'Rombel', 'TA', 'Semester buku', 'Semester TA', 'Aktif'],
                $mismatch->take(40)->map(fn ($row) => [
                    substr((string) $row->id, 0, 8).'…',
                    $row->school_name ?? '—',
                    $row->subject_name ?? '—',
                    $row->study_group_name ?? '—',
                    $row->academic_year_name ?? '—',
                    $row->semester,
                    $row->ay_semester,
                    $row->is_active ? 'ya' : 'tidak',
                ])->all(),
            );

            if ($mismatch->count() > 40) {
                $this->line('… dan '.($mismatch->count() - 40).' baris lainnya.');
            }
        }

        $this->auditDuplicateContexts($this->option('school'));
        $this->auditSubjectUsage($this->option('school'));
        $this->auditDecreePeriods($activeYear, $this->option('school'));

        if (! $this->option('fix')) {
            if ($aktifMismatch->isNotEmpty()) {
                $this->newLine();
                $this->warn(
                    'Dry-run. Jalankan ulang dengan --fix untuk menonaktifkan '
                    .$aktifMismatch->count().' buku aktif yang semesternya tidak sesuai.'
                );
            }

            if ($this->option('alert') && $this->hasFindings) {
                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        if ($aktifMismatch->isEmpty()) {
            $this->info('Tidak ada buku aktif pada TA aktif yang perlu dinonaktifkan.');

            return self::SUCCESS;
        }

        $ids = $aktifMismatch->pluck('id')->all();
        $affected = TeacherAdminBook::query()->whereIn('id', $ids)->update(['is_active' => false]);

        $this->newLine();
        $this->info("Dinonaktifkan: {$affected} buku. Data dan nilai tidak dihapus.");
        $this->line('Buku tersebut tetap dapat dibuka lewat tautan langsung bila diperlukan.');

        return self::SUCCESS;
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function mismatchedBooks(AcademicYear $activeYear, ?string $schoolId)
    {
        return DB::table('teacher_admin_books as b')
            ->join('academic_years as ay', 'ay.id', '=', 'b.academic_year_id')
            ->leftJoin('subjects as s', 's.id', '=', 'b.subject_id')
            ->leftJoin('study_groups as sg', 'sg.id', '=', 'b.study_group_id')
            ->leftJoin('schools as sc', 'sc.id', '=', 'b.school_id')
            ->when($schoolId, fn ($q) => $q->where('b.school_id', $schoolId))
            ->where(function ($q) {
                $q->whereColumn('b.semester', '!=', 'ay.semester')
                    ->orWhereNull('b.semester');
            })
            ->orderByRaw('case when b.academic_year_id = ? then 0 else 1 end', [$activeYear->id])
            ->orderByDesc('b.is_active')
            ->orderBy('sc.name')
            ->orderBy('s.name')
            ->get([
                'b.id',
                'b.semester',
                'b.is_active',
                'b.academic_year_id',
                'ay.name as academic_year_name',
                'ay.semester as ay_semester',
                'sc.name as school_name',
                's.name as subject_name',
                'sg.name as study_group_name',
            ]);
    }

    private function auditDuplicateContexts(?string $schoolId): void
    {
        $duplicates = DB::table('teacher_admin_books')
            ->select('subject_id', 'study_group_id', 'academic_year_id', 'semester')
            ->selectRaw('count(*) as total')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->groupBy('subject_id', 'study_group_id', 'academic_year_id', 'semester')
            ->havingRaw('count(*) > 1')
            ->get();

        $this->newLine();
        $this->line('Konteks buku ganda: <comment>'.$duplicates->count().'</comment>');

        if ($duplicates->isNotEmpty()) {
            $this->hasFindings = true;
            $this->line(
                'Total buku berlebih: <comment>'
                .$duplicates->sum(fn ($row) => max(0, (int) $row->total - 1))
                .'</comment>. Rapikan dengan `php artisan books:merge-contexts` (dry-run) '
                .'lalu `--apply` pada jendela pemeliharaan.'
            );
        }
    }

    private function auditSubjectUsage(?string $schoolId): void
    {
        $inactiveUsed = DB::table('subjects as s')
            ->when($schoolId, fn ($q) => $q->where('s.school_id', $schoolId))
            ->where('s.is_active', false)
            ->where(function ($q) {
                $q->whereExists(fn ($x) => $x->select(DB::raw(1))->from('teacher_admin_books as b')
                    ->whereColumn('b.subject_id', 's.id')->where('b.is_active', true))
                    ->orWhereExists(fn ($x) => $x->select(DB::raw(1))->from('study_group_subjects as sgs')
                        ->whereColumn('sgs.subject_id', 's.id')->where('sgs.is_active', true))
                    ->orWhereExists(fn ($x) => $x->select(DB::raw(1))->from('jadwal_kbms as j')
                        ->whereColumn('j.subject_id', 's.id')->where('j.is_active', true));
            })
            ->count();

        $duplicateNames = DB::table('subjects')
            ->select('school_id', 'name')
            ->selectRaw('count(*) as total')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->groupBy('school_id', 'name')
            ->havingRaw('count(*) > 1')
            ->get();

        if ($inactiveUsed > 0 || $duplicateNames->isNotEmpty()) {
            $this->hasFindings = true;
        }

        $this->line('Mapel nonaktif yang masih dipakai (buku/rombel/jadwal aktif): <comment>'.$inactiveUsed.'</comment>');
        $this->line('Nama mapel ganda dalam satu sekolah: <comment>'.$duplicateNames->count().'</comment>');

        if ($duplicateNames->isNotEmpty()) {
            $this->line('Gunakan menu Mapel Kembar / `SubjectDeduplicator` untuk menggabungkan mapel ganda.');
        }
    }

    /**
     * SK pembagian tugas menentukan semester operasional di banyak halaman.
     * Bila semester SK berbeda dari semester TA aktif, buku bisa dibuat di
     * periode yang salah. Laporkan per sekolah agar bisa segera diselaraskan.
     */
    private function auditDecreePeriods(AcademicYear $activeYear, ?string $schoolId): void
    {
        $schools = School::query()
            ->when($schoolId, fn ($q) => $q->whereKey($schoolId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($schools->isEmpty()) {
            return;
        }

        $service = app(DecreePeriodService::class);
        $activeSemester = in_array($activeYear->semester, ['ganjil', 'genap'], true)
            ? $activeYear->semester
            : 'ganjil';

        $conflicts = [];

        foreach ($schools as $school) {
            $period = $service->resolve($school->id, $activeYear->id);

            if (($period['semester'] ?? null) !== $activeSemester) {
                $conflicts[] = [
                    $school->name,
                    $period['semester'] ?? '—',
                    $activeSemester,
                    $period['source'] ?? '—',
                    $period['state'] ?? '—',
                ];
            }
        }

        $this->newLine();
        $this->line('Sekolah dengan semester SK berbeda dari semester TA aktif: <comment>'.count($conflicts).'</comment>');

        if ($conflicts === []) {
            return;
        }

        $this->hasFindings = true;

        $this->table(
            ['Sekolah', 'Semester SK', 'Semester TA', 'Sumber', 'Status SK'],
            $conflicts
        );

        $this->warn('Selaraskan SK atau semester TA sebelum mengisi nilai agar buku tidak masuk periode yang salah.');
    }
}

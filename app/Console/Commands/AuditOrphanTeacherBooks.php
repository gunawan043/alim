<?php

namespace App\Console\Commands;

use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Temukan buku nilai yang berdiri tanpa penugasan mengajar aktif (SK).
 *
 * Buku seperti ini membuat guru melihat mapel yang tidak pernah ia ajar.
 * Sumbernya dulu: RombelSubjectProvisioner menjatuhkan mapel tanpa guru ke
 * wali kelas / kepala sekolah. Sekarang hanya buku yang kosong (tanpa nilai
 * dan tanpa presensi) yang boleh dinonaktifkan — buku berisi data selalu
 * dilaporkan saja, tidak pernah diubah.
 */
class AuditOrphanTeacherBooks extends Command
{
    protected $signature = 'nilai:audit-buku-tanpa-sk
                            {--fix : Nonaktifkan buku tanpa SK yang belum punya nilai/presensi}
                            {--subject= : Batasi ke satu subject_id}';

    protected $description = 'Audit buku nilai yang tidak punya penugasan mengajar aktif';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');

        $query = TeacherAdminBook::query()
            ->where('is_active', true)
            ->with(['subject:id,name', 'studyGroup:id,name,homeroom_teacher_id', 'teacher:id,name'])
            ->when($this->option('subject'), fn ($q, $id) => $q->where('subject_id', $id));

        $empty = [];
        $withData = [];

        foreach ($query->cursor() as $book) {
            $hasAssignment = TeachingAssignment::query()
                ->where('teacher_id', $book->teacher_id)
                ->where('subject_id', $book->subject_id)
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $book->academic_year_id)
                ->where('status', 'active')
                ->exists();

            if ($hasAssignment) {
                continue;
            }

            $nilai = DB::table('admin_nilai_sumatif')->where('admin_book_id', $book->id)->count()
                + DB::table('admin_nilai_formatif')->where('admin_book_id', $book->id)->count();
            $presensi = DB::table('admin_presensi_mapel')->where('admin_book_id', $book->id)->count();

            $row = [
                'id' => $book->id,
                'guru' => $book->teacher?->name ?? '(tanpa guru)',
                'mapel' => $book->subject?->name ?? '-',
                'rombel' => $book->studyGroup?->name ?? '-',
                'semester' => $book->semester,
                'nilai' => $nilai,
                'presensi' => $presensi,
            ];

            if ($nilai + $presensi > 0) {
                $withData[] = $row;
            } else {
                $empty[] = $row;
            }
        }

        $this->info('Buku aktif tanpa penugasan SK: '.count($empty) + count($withData));
        $this->newLine();

        if ($empty !== []) {
            $this->line('<comment>Kosong — aman dinonaktifkan ('.count($empty).'):</comment>');
            $this->table(['Guru', 'Mapel', 'Rombel', 'Sem', 'Nilai', 'Presensi'],
                array_map(fn ($r) => [$r['guru'], $r['mapel'], $r['rombel'], $r['semester'], $r['nilai'], $r['presensi']], $empty));
        }

        if ($withData !== []) {
            $this->line('<comment>Berisi data — TIDAK disentuh ('.count($withData).'):</comment>');
            $this->table(['Guru', 'Mapel', 'Rombel', 'Sem', 'Nilai', 'Presensi'],
                array_map(fn ($r) => [$r['guru'], $r['mapel'], $r['rombel'], $r['semester'], $r['nilai'], $r['presensi']], $withData));
        }

        if (! $fix) {
            if ($empty !== []) {
                $this->newLine();
                $this->warn('Dry-run. Jalankan ulang dengan --fix untuk menonaktifkan '.count($empty).' buku kosong.');
            }

            return self::SUCCESS;
        }

        if ($empty === []) {
            return self::SUCCESS;
        }

        $ids = array_column($empty, 'id');
        $affected = TeacherAdminBook::whereIn('id', $ids)->update(['is_active' => false]);

        $this->newLine();
        $this->info("Dinonaktifkan: {$affected} buku (data tidak dihapus).");

        return self::SUCCESS;
    }
}

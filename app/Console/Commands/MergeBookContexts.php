<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Support\TransaksiKunci;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan buku nilai ganda pada satu konteks (mapel + rombel + TA + semester).
 *
 * Sebelum aturan "satu konteks satu buku", pergantian guru di SK membuat buku
 * kedua lalu menonaktifkan buku lama, sehingga nilai guru lama seakan hilang.
 *
 * Perintah ini MENGGABUNGKAN, tidak menghapus:
 *  - semua baris nilai/presensi/jurnal berpindah ke buku induk;
 *  - baris yang sudah ada di induk (siswa + semester sama) TIDAK diganti dan
 *    TIDAK dihapus — dicatat sebagai bentrok;
 *  - buku lain tetap ada, ditandai lepas-kurikulum, context_key dikosongkan
 *    agar unique index konteks bisa dipasang.
 *
 * Default adalah dry-run. Tanpa --apply tidak ada data yang ditulis.
 */
class MergeBookContexts extends Command
{
    protected $signature = 'books:merge-contexts
                            {--apply : Benar-benar menulis perubahan (default hanya laporan)}
                            {--school= : Batasi ke satu school_id}';

    protected $description = 'Gabungkan buku nilai ganda pada konteks yang sama tanpa menghapus nilai';

    /**
     * Tabel anak yang menempel ke admin_book_id.
     * key = tabel, value = pasangan kolom identitas baris dalam konteks.
     *
     * @var array<string, array<int, string>>
     */
    private const CHILD_TABLES = [
        'admin_nilai_sumatif' => ['student_id', 'semester'],
        'admin_nilai_formatif' => ['student_id', 'semester'],
        'pembiasaan_pagi' => ['student_id', 'semester'],
        'admin_presensi_mapel' => ['attendance_date', 'semester'],
        'admin_jurnal_pembelajaran' => ['meeting_number', 'semester'],
        'admin_catatan_guru' => ['note_date', 'semester'],
        'penghargaan_akademik' => ['student_id', 'semester'],
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $schoolId = $this->option('school');

        $groups = TeacherAdminBook::query()
            ->select('subject_id', 'study_group_id', 'academic_year_id', 'semester')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->groupBy('subject_id', 'study_group_id', 'academic_year_id', 'semester')
            ->havingRaw('count(*) > 1')
            ->get();

        // Konteks tunggal yang bukunya sudah ditandai lepas-kurikulum tetapi
        // masih berisi nilai: dipulihkan agar nilainya kembali tampil. Tidak
        // ada yang digabung atau dihapus di sini.
        $yatim = TeacherAdminBook::query()
            ->select('teacher_admin_books.*')
            ->join('academic_years', 'academic_years.id', '=', 'teacher_admin_books.academic_year_id')
            ->when($schoolId, fn ($q) => $q->where('teacher_admin_books.school_id', $schoolId))
            ->where('teacher_admin_books.is_active', false)
            // Jangan memulihkan buku yang semesternya tidak sesuai dengan
            // TA-nya. Itu justru data periode lama yang dulu muncul kembali
            // di Buku Nilai Saya.
            ->whereColumn('teacher_admin_books.semester', 'academic_years.semester')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('admin_nilai_sumatif as n')
                    ->whereColumn('n.admin_book_id', 'teacher_admin_books.id')
                    ->where(function ($w) {
                        foreach (['nr_final', 'rs', 'sts', 'sas'] as $kolom) {
                            $w->orWhereNotNull('n.'.$kolom);
                        }
                    });
            })
            ->get()
            ->reject(fn (TeacherAdminBook $b) => $groups->contains(
                fn ($g) => (string) $g->subject_id === (string) $b->subject_id
                    && (string) $g->study_group_id === (string) $b->study_group_id
                    && (string) $g->academic_year_id === (string) $b->academic_year_id
                    && (string) $g->semester === (string) $b->semester
            ));

        if ($yatim->isNotEmpty()) {
            $this->line($apply
                ? "Memulihkan {$yatim->count()} buku nonaktif yang masih berisi nilai."
                : "Dry-run: {$yatim->count()} buku nonaktif berisi nilai akan dipulihkan.");

            if ($apply) {
                TeacherAdminBook::whereIn('id', $yatim->pluck('id'))->update(['is_active' => true]);
            }
        }

        if ($groups->isEmpty()) {
            $this->info('Tidak ada konteks dengan buku ganda.');

            return self::SUCCESS;
        }

        $this->info(($apply ? 'MENERAPKAN' : 'DRY-RUN')." — {$groups->count()} konteks buku ganda.");
        $this->newLine();

        $subjectNames = Subject::query()
            ->whereIn('id', $groups->pluck('subject_id')->unique()->values())
            ->pluck('name', 'id');

        $groupRows = StudyGroup::query()
            ->with('school:id,name')
            ->whereIn('id', $groups->pluck('study_group_id')->unique()->values())
            ->get()
            ->keyBy('id');

        $rows = [];
        $bentrokTotal = 0;
        $dipindahTotal = 0;
        $rencana = [];

        foreach ($groups as $g) {
            $books = TeacherAdminBook::query()
                ->where('subject_id', $g->subject_id)
                ->where('study_group_id', $g->study_group_id)
                ->where('academic_year_id', $g->academic_year_id)
                ->where('semester', $g->semester)
                ->orderBy('created_at')
                ->get();

            // Induk = buku dengan nilai terisi terbanyak, lalu yang aktif,
            // lalu yang paling lama dipertahankan (id sebagai penentu akhir
            // agar hasilnya selalu sama setiap kali dijalankan).
            $induk = $books
                ->sortByDesc(fn (TeacherAdminBook $b) => [
                    $this->filledScore($b),
                    $b->is_active ? 1 : 0,
                    -$b->created_at?->timestamp,
                ])
                ->first();

            $lain = $books->reject(fn ($b) => (string) $b->id === (string) $induk->id);

            $dipindah = 0;
            $bentrok = 0;
            $rincian = [];

            foreach ($lain as $anak) {
                foreach (self::CHILD_TABLES as $table => $keys) {
                    if (! DB::getSchemaBuilder()->hasTable($table)) {
                        continue;
                    }

                    $baris = DB::table($table)->where('admin_book_id', $anak->id)->get();

                    foreach ($baris as $row) {
                        $q = DB::table($table)->where('admin_book_id', $induk->id);
                        foreach ($keys as $k) {
                            $nilai = $row->{$k} ?? null;
                            $nilai === null ? $q->whereNull($k) : $q->where($k, $nilai);
                        }

                        if ($q->exists()) {
                            $bentrok++;

                            continue;
                        }

                        $rincian[] = [$table, $row->id, $induk->id];
                        $dipindah++;
                    }
                }
            }

            $group = $groupRows->get((string) $g->study_group_id);
            $multiGuru = $books->pluck('teacher_id')->filter()->unique()->count() > 1;

            $rows[] = [
                $group?->school?->name ?? '—',
                $subjectNames[$g->subject_id] ?? $this->singkat((string) $g->subject_id),
                $group?->name ?? $this->singkat((string) $g->study_group_id),
                (string) $g->semester,
                $books->count(),
                $multiGuru ? 'ya' : 'tidak',
                $dipindah,
                $bentrok,
            ];

            $dipindahTotal += $dipindah;
            $bentrokTotal += $bentrok;
            $rencana[] = ['induk' => $induk, 'anak' => $lain, 'pindah' => $rincian];
        }

        $this->table(
            ['sekolah', 'mapel', 'rombel', 'semester', 'buku', 'multi-guru', 'baris dipindah', 'bentrok (dibiarkan)'],
            $rows
        );

        if (collect($rows)->contains(fn ($row) => $row[5] === 'ya')) {
            $this->warn('Ada konteks multi-guru (mis. tahfidz). Pastikan buku per guru memang duplikat sebelum --apply.');
        }

        $this->newLine();
        $this->line("Total baris dipindah: {$dipindahTotal} · bentrok dibiarkan: {$bentrokTotal}");

        if (! $apply) {
            $this->newLine();
            $this->warn('Dry-run: tidak ada data yang diubah. Jalankan ulang dengan --apply untuk menerapkan.');

            return self::SUCCESS;
        }

        // Cadangan dulu: seluruh isi teacher_admin_books dan semua tabel nilai
        // disalin ke berkas JSON di storage/app/backup sebelum satu baris pun
        // diubah. Bila ada yang salah, data dapat dipulihkan persis.
        $backupPath = $this->buatCadangan();
        $this->line("Cadangan dibuat: {$backupPath}");

        TransaksiKunci::jalankan(function () use ($rencana) {
            // context_key hanya ada setelah migrasi konteks berjalan. Bila
            // belum ada, buku anak tetap dirapikan tanpa menyentuh kolom itu.
            $punyaContextKey = DB::getSchemaBuilder()->hasColumn('teacher_admin_books', 'context_key');

            foreach ($rencana as $item) {
                foreach ($item['pindah'] as [$table, $rowId, $indukId]) {
                    DB::table($table)->where('id', $rowId)->update(['admin_book_id' => $indukId]);
                }

                $this->pindahkanPengaturan($item['induk'], $item['anak']);

                foreach ($item['anak'] as $anak) {
                    // Tidak dihapus: hanya dilepas dari konteks supaya tidak
                    // dihitung ganda dan unique index konteks bisa dipasang.
                    $update = ['is_active' => false];
                    if ($punyaContextKey) {
                        $update['context_key'] = null;
                    }

                    DB::table('teacher_admin_books')->where('id', $anak->id)->update($update);
                }

                // Buku induk memegang konteks ini satu-satunya. Buku hanya
                // diaktifkan bila semesternya memang semester TA-nya; konteks
                // semester lain dibiarkan nonaktif agar tidak muncul lagi.
                $periodeCocok = (string) AcademicYear::whereKey($item['induk']->academic_year_id)->value('semester')
                    === (string) $item['induk']->semester;

                if ($punyaContextKey) {
                    DB::table('teacher_admin_books')->where('id', $item['induk']->id)->update([
                        'is_active' => $periodeCocok,
                        'context_key' => TeacherAdminBook::contextKeyFor(
                            $item['induk']->subject_id,
                            $item['induk']->study_group_id,
                            $item['induk']->academic_year_id,
                            $item['induk']->semester,
                        ),
                    ]);
                } else {
                    DB::table('teacher_admin_books')->where('id', $item['induk']->id)->update([
                        'is_active' => $periodeCocok,
                    ]);
                }
            }
        });

        $this->info('Selesai. Buku lama tidak dihapus dan nilai yang bentrok tetap seperti semula.');

        // Pasang unique index konteks bila belum terpasang dan datanya sudah
        // bersih. Tanpa index ini pun aplikasi tetap mencari lewat context_key;
        // index hanya mencegah buku kedua muncul lagi.
        if (DB::getSchemaBuilder()->hasColumn('teacher_admin_books', 'context_key')) {
            $masihGanda = DB::table('teacher_admin_books')
                ->whereNotNull('context_key')
                ->select('context_key')
                ->groupBy('context_key')
                ->havingRaw('count(*) > 1')
                ->exists();

            if (! $masihGanda) {
                try {
                    DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS teacher_admin_books_context_key_unique ON teacher_admin_books (context_key)');
                    $this->line('Unique index context_key sudah terpasang.');
                } catch (\Throwable $e) {
                    $this->warn('Unique index context_key belum bisa dipasang: '.$e->getMessage());
                }
            }
        }

        return self::SUCCESS;
    }

    /**
     * Salin tabel buku dan semua tabel nilai ke berkas JSON, ditulis
     * bertahap per tabel agar memori tidak habis pada data besar.
     */
    private function buatCadangan(): string
    {
        $dir = storage_path('app/backup');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $tabel = array_merge(['teacher_admin_books'], array_keys(self::CHILD_TABLES));

        $path = $dir.'/buku-nilai-'.now()->format('Ymd-His').'.json';
        $fh = fopen($path, 'w');
        fwrite($fh, '{"dibuat_pada":"'.now()->toDateTimeString().'","tabel":{');

        $pertama = true;
        foreach ($tabel as $t) {
            if (! DB::getSchemaBuilder()->hasTable($t)) {
                continue;
            }

            if (! $pertama) {
                fwrite($fh, ',');
            }
            $pertama = false;

            fwrite($fh, json_encode($t).':[');

            $awal = true;
            foreach (DB::table($t)->orderBy('id')->cursor() as $row) {
                if (! $awal) {
                    fwrite($fh, ',');
                }
                $awal = false;
                fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE));
            }

            fwrite($fh, ']');
        }

        fwrite($fh, '}}');
        fclose($fh);

        return $path;
    }

    /**
     * Salin pengaturan buku ke induk hanya bila induk belum punya.
     */
    private function pindahkanPengaturan(TeacherAdminBook $induk, $anak): void
    {
        $perlu = [];

        if (! $induk->kktp_id) {
            $kktp = $anak->firstWhere(fn ($b) => (bool) $b->kktp_id)?->kktp_id;
            if ($kktp) {
                $perlu['kktp_id'] = $kktp;
            }
        }

        if (! $induk->decree_id) {
            $decree = $anak->firstWhere(fn ($b) => (bool) $b->decree_id)?->decree_id;
            if ($decree) {
                $perlu['decree_id'] = $decree;
            }
        }

        if (! $induk->locked_at) {
            $terkunci = $anak->firstWhere(fn ($b) => $b->locked_at !== null);
            if ($terkunci) {
                $perlu['locked_at'] = $terkunci->locked_at;
                $perlu['locked_by'] = $terkunci->locked_by;
            }
        }

        if (! $induk->published_at) {
            $terbit = $anak->firstWhere(fn ($b) => $b->published_at !== null);
            if ($terbit) {
                $perlu['published_at'] = $terbit->published_at;
                $perlu['published_by'] = $terbit->published_by;
            }
        }

        if ($perlu !== []) {
            DB::table('teacher_admin_books')->where('id', $induk->id)->update($perlu);
        }
    }

    /**
     * Skor isi buku: jumlah baris nilai yang benar-benar terisi.
     */
    private function filledScore(TeacherAdminBook $book): int
    {
        $sumatif = DB::table('admin_nilai_sumatif')
            ->where('admin_book_id', $book->id)
            ->where(function ($q) {
                foreach (['nr_final', 'rs', 'sts', 'sas'] as $kolom) {
                    $q->orWhereNotNull($kolom);
                }
            })
            ->count();

        $formatif = 0;

        if (DB::getSchemaBuilder()->hasTable('admin_nilai_formatif')) {
            $formatif = DB::table('admin_nilai_formatif')
                ->where('admin_book_id', $book->id)
                ->where(function ($q) {
                    foreach (['nr_final', 'skor_lkpd', 'skor_kuis'] as $kolom) {
                        $q->orWhereNotNull($kolom);
                    }
                })
                ->count();
        }

        return $sumatif + $formatif;
    }

    private function singkat(string $id): string
    {
        return substr($id, 0, 8);
    }
}

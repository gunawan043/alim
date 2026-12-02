<?php

namespace App\Services;

use App\Models\GradeLevelSubject;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;

/**
 * Merapikan mapel kembar (nama sama di satu sekolah).
 *
 * Satu jenis mapel cukup punya SATU data master. Baris Peta per jurusan
 * (mis. Bahasa Inggris IPA 3 JP, Bahasa 2 JP) adalah milik mapel yang sama,
 * bukan alasan membuat mapel baru. Mapel kembar yang tidak dipakai Peta
 * disatukan ke mapel induknya:
 *
 *   - baris Peta yang belum ada di induk dipindahkan (id baris tetap,
 *     sehingga referensi lain seperti jalur hanya-tingkat tidak berubah);
 *   - jadwal rombel & penugasan guru dipindahkan, atau digabung bila induk
 *     sudah memegang mapel itu di rombel yang sama;
 *   - buku nilai dipindahkan;
 *   - mapel kembar dinonaktifkan (data lama tetap tersimpan).
 *
 * Pemakaian lewat service ini selalu dalam satu transaksi per sekolah.
 */
class SubjectDeduplicator
{
    /**
     * Laporan tanpa mengubah data: mapel mana yang bisa digabung ke mana.
     *
     * @return array<int, array{nama:string, induk:array{id:string,code:?string}|null, kelompok:array<int, array{id:string,code:?string,peta:int,jadwal:int,sk:int}>, alasan:?string}>
     */
    public function laporan(?string $schoolId): array
    {
        $hasil = [];

        foreach ($this->kelompokKembar($schoolId) as $nama => $items) {
            $induk = $this->pilihInduk($items->values());

            $hasil[] = [
                'nama' => $items->first()->name,
                'induk' => $induk ? ['id' => $induk->id, 'code' => $induk->code] : null,
                'kelompok' => $items->map(fn (Subject $s) => [
                    'id' => $s->id,
                    'code' => $s->code,
                    'peta' => GradeLevelSubject::where('subject_id', $s->id)->count(),
                    'jadwal' => \App\Models\StudyGroupSubject::withTrashed()->where('subject_id', $s->id)->count(),
                    'sk' => \App\Models\TeachingAssignment::withTrashed()->where('subject_id', $s->id)->count(),
                ])->values()->all(),
                'alasan' => $induk === null ? 'Tidak ada mapel yang dipakai Peta — perlu dipilih manual.' : null,
            ];
        }

        return $hasil;
    }

    /**
     * Gabungkan mapel kembar ke mapel induknya.
     *
     * @param  array<int, string>|null  $ids  batasi ke mapel tertentu (kosong = semua kembar)
     * @return array<int, array{nama:string, induk:string, digabung:array<int,string>}>
     */
    public function gabungkan(?string $schoolId, ?array $ids = null): array
    {
        $ringkasan = [];

        foreach ($this->kelompokKembar($schoolId) as $items) {
            if ($ids !== null) {
                $items = $items->filter(fn (Subject $s) => in_array($s->id, $ids, true));
            }

            if ($items->count() < 2) {
                continue;
            }

            $induk = $this->pilihInduk($items->values());

            if (! $induk) {
                continue;
            }

            // Urutan dibuat pasti: yang dipakai Peta lebih dulu.
            $items = $items->values();

            $digabung = [];

            DB::transaction(function () use ($items, $induk, &$digabung) {
                foreach ($items as $subject) {
                    if ($subject->id === $induk->id) {
                        continue;
                    }

                    $this->pindahkan($subject, $induk);
                    $digabung[] = (string) $subject->code;
                }
            });

            $ringkasan[] = [
                'nama' => $induk->name,
                'induk' => (string) $induk->code,
                'digabung' => $digabung,
            ];
        }

        return $ringkasan;
    }

    /**
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, Subject>>
     */
    private function kelompokKembar(?string $schoolId)
    {
        return Subject::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->whereNotNull('name')
            ->where('is_active', true)
            ->orderBy('created_at')
            ->get()
            ->groupBy(fn (Subject $s) => mb_strtolower(trim((string) $s->name)))
            ->filter(fn ($items) => $items->count() > 1)
            ->values();
    }

    /**
     * Mapel induk = yang paling banyak dipakai Peta; bila seri, yang punya
     * baris jurusan; lalu yang paling aktif dan paling lama dibuat.
     *
     * @param  \Illuminate\Support\Collection<int, Subject>  $items
     */
    private function pilihInduk($items): ?Subject
    {
        return $items
            ->map(fn (Subject $s) => [
                'subject' => $s,
                'skor' => [
                    GradeLevelSubject::where('subject_id', $s->id)->where('is_active', true)->count(),
                    GradeLevelSubject::where('subject_id', $s->id)->whereNotNull('track')->count(),
                    $s->is_active ? 1 : 0,
                ],
            ])
            ->sortByDesc('skor')
            ->first()['subject'];
    }

    /**
     * Pindahkan seluruh pemakaian mapel kembar ke mapel induk.
     */
    private function pindahkan(Subject $dari, Subject $induk): void
    {
        // 1. Baris Peta per (tingkat × jurusan). Yang sudah ada di induk
        //    dinonaktifkan supaya tidak ada dua JP untuk mapel yang sama.
        foreach (GradeLevelSubject::where('subject_id', $dari->id)->get() as $row) {
            $sudahAda = GradeLevelSubject::query()
                ->where('subject_id', $induk->id)
                ->where('grade_level_id', $row->grade_level_id)
                ->where(fn ($q) => $q->where('track', $row->track)->orWhere(fn ($r) => $r->whereNull('track')->whereNull($row->track)))
                ->exists();

            if ($sudahAda) {
                $row->forceFill(['is_active' => false])->save();

                continue;
            }

            $row->forceFill(['subject_id' => $induk->id])->save();
        }

        // 2. Jadwal rombel: gabungkan bila induk sudah memegang mapel itu di
        //    rombel yang sama (JP induk dipertahankan), selain itu pindahkan.
        foreach (\App\Models\StudyGroupSubject::withTrashed()->where('subject_id', $dari->id)->get() as $sgs) {
            $sudahAda = \App\Models\StudyGroupSubject::withTrashed()
                ->where('subject_id', $induk->id)
                ->where('study_group_id', $sgs->study_group_id)
                ->where('academic_year_id', $sgs->academic_year_id)
                ->first();

            if ($sudahAda) {
                if ($sudahAda->trashed()) {
                    $sudahAda->restore();
                }
                $sudahAda->forceFill(['is_active' => true])->save();
                $sgs->forceDelete();

                continue;
            }

            $sgs->forceFill(['subject_id' => $induk->id])->save();
        }

        // 3. Penugasan guru: pindahkan yang belum ada; yang sudah ada di
        //    rombel yang sama dibiarkan (induk menang, tidak dobel).
        foreach (\App\Models\TeachingAssignment::withTrashed()->where('subject_id', $dari->id)->get() as $ta) {
            $sudahAda = \App\Models\TeachingAssignment::withTrashed()
                ->where('subject_id', $induk->id)
                ->where('study_group_id', $ta->study_group_id)
                ->where('teacher_id', $ta->teacher_id)
                ->where('academic_year_id', $ta->academic_year_id)
                ->exists();

            if ($sudahAda) {
                $ta->forceDelete();

                continue;
            }

            $ta->forceFill(['subject_id' => $induk->id])->save();
        }

        // 4. Buku nilai guru. Satu guru bisa punya buku di mapel induk dan
        //    duplikat untuk rombel/TA/semester yang sama; buku duplikat yang
        //    bentrok cukup dinonaktifkan agar tidak ada buku ganda.
        foreach (DB::table('teacher_admin_books')->where('subject_id', $dari->id)->get(['id', 'teacher_id', 'study_group_id', 'academic_year_id', 'semester']) as $book) {
            $bentrok = DB::table('teacher_admin_books')
                ->where('subject_id', $induk->id)
                ->where('teacher_id', $book->teacher_id)
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $book->academic_year_id)
                ->where('semester', $book->semester)
                ->exists();

            if ($bentrok) {
                DB::table('teacher_admin_books')->where('id', $book->id)->update(['is_active' => false]);

                continue;
            }

            DB::table('teacher_admin_books')->where('id', $book->id)->update(['subject_id' => $induk->id]);
        }

        // 5. Mapel kembar dinonaktifkan; kode diberi penanda agar tidak
        //    muncul lagi di pilihan dan jejaknya tetap terlihat.
        $dari->forceFill([
            'is_active' => false,
            'code' => \Illuminate\Support\Str::limit((string) $dari->code.'-gabung-'.$induk->code, 20, ''),
        ])->save();
    }
}

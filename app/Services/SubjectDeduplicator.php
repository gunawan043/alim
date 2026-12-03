<?php

namespace App\Services;

use App\Support\TransaksiKunci;

use App\Models\GradeLevelSubject;
use App\Models\School;
use Illuminate\Support\Facades\DB;

/**
 * Merapikan mapel kembar: master mapel dengan nama sama yang sebenarnya
 * satu jenis mapel.
 *
 * Mapel kembar terbentuk saat satu jenis mapel dibuat ulang (biasanya karena
 * baris Peta per jurusan dibedakan mapelnya, mis. Bahasa Inggris IPA dan
 * Bahasa Inggris Bahasa). Akibatnya muncul beberapa pilihan untuk mapel yang
 * sama, dan rombel bisa membaca JP dari baris Peta mapel lain.
 *
 * Penggabungan hanya memindahkan baris Peta yang BELUM ada di mapel induk
 * (tingkat × jurusan), sehingga JP tiap jurusan tidak berubah. Jadwal rombel
 * dan penugasan guru ikut dipindah bila induk belum memegang mapel itu pada
 * rombel yang sama. Mapel kembar dinonaktifkan (kode diberi penanda) dan
 * seluruh perubahan berjalan dalam satu transaksi.
 */
class SubjectDeduplicator
{
    /**
     * Laporan tanpa mengubah data: kelompok mapel kembar per sekolah dan
     * mapel mana yang akan menjadi induk.
     *
     * @param  array<int, string>|null  $schoolIds  batasi ke sekolah tertentu
     * @return array<int, array{school_id:string, sekolah:string, nama:string, induk:string|null, baris_peta:int, kelompok:array<int, array{id:string, code:?string, nama:string, peta:int, jadwal:int, sk:int}>}>
     */
    public function laporan(?array $schoolIds = null): array
    {
        $hasil = [];

        foreach ($this->sekolahan($schoolIds) as $school) {
            foreach ($this->kelompokKembar($school->id) as $items) {
                $induk = $this->pilihInduk($items->values());

                $hasil[] = [
                    'school_id' => (string) $school->id,
                    'sekolah' => (string) $school->name,
                    'nama' => $items->first()->name,
                    'induk' => $induk ? (string) $induk->code : null,
                    'baris_peta' => $induk ? GradeLevelSubject::where('subject_id', $induk->id)->count() : 0,
                    'kelompok' => $items->map(fn ($s) => [
                        'id' => (string) $s->id,
                        'code' => $s->code,
                        'nama' => (string) $s->name,
                        'peta' => GradeLevelSubject::where('subject_id', $s->id)->count(),
                        'jadwal' => \App\Models\StudyGroupSubject::withTrashed()->where('subject_id', $s->id)->count(),
                        'sk' => \App\Models\TeachingAssignment::withTrashed()->where('subject_id', $s->id)->count(),
                    ])->values()->all(),
                ];
            }
        }

        return $hasil;
    }

    /**
     * Gabungkan mapel kembar ke mapel induknya.
     *
     * @param  array<int, string>|null  $schoolIds
     * @return array<int, array{sekolah:string, nama:string, induk:string, digabung:array<int,string>, baris_peta:int}>
     */
    public function gabungkan(?array $schoolIds = null): array
    {
        $ringkasan = [];

        foreach ($this->sekolahan($schoolIds) as $school) {
            foreach ($this->kelompokKembar($school->id) as $items) {
                $induk = $this->pilihInduk($items->values());

                if (! $induk) {
                    continue;
                }

                $digabung = [];

                TransaksiKunci::jalankan(function () use ($items, $induk, &$digabung) {
                    foreach ($items as $subject) {
                        if ((string) $subject->id === (string) $induk->id) {
                            continue;
                        }

                        $this->pindahkan($subject, $induk);
                        $digabung[] = (string) $subject->code;
                    }
                });

                $ringkasan[] = [
                    'sekolah' => (string) $school->name,
                    'nama' => (string) $induk->name,
                    'induk' => (string) $induk->code,
                    'digabung' => $digabung,
                    'baris_peta' => GradeLevelSubject::where('subject_id', $induk->id)->where('is_active', true)->count(),
                ];
            }
        }

        return $ringkasan;
    }

    /**
     * @param  array<int, string>|null  $schoolIds
     * @return \Illuminate\Support\Collection<int, School>
     */
    private function sekolahan(?array $schoolIds)
    {
        return School::query()
            ->when($schoolIds !== null, fn ($q) => $q->whereIn('id', $schoolIds))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, \App\Models\Subject>>
     */
    private function kelompokKembar(string $schoolId)
    {
        return \App\Models\Subject::query()
            ->where('school_id', $schoolId)
            ->whereNotNull('name')
            ->where('is_active', true)
            ->orderBy('created_at')
            ->get()
            ->groupBy(fn ($s) => mb_strtolower(trim((string) $s->name)))
            ->filter(fn ($items) => $items->count() > 1)
            ->values();
    }

    /**
     * Mapel induk = yang paling banyak dipakai baris Peta aktif; bila seri,
     * yang punya baris jurusan (paling banyak variannya), lalu yang paling
     * lama dibuat.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Subject>  $items
     */
    private function pilihInduk($items): ?\App\Models\Subject
    {
        return $items
            ->map(fn ($s) => [
                'subject' => $s,
                'skor' => [
                    GradeLevelSubject::where('subject_id', $s->id)->where('is_active', true)->count(),
                    GradeLevelSubject::where('subject_id', $s->id)->where('is_active', true)->whereNotNull('track')->count(),
                    -$items->search(fn ($x) => (string) $x->id === (string) $s->id),
                ],
            ])
            ->sortByDesc('skor')
            ->first()['subject'] ?? null;
    }

    /**
     * Pindahkan seluruh pemakaian mapel kembar ke mapel induk.
     */
    private function pindahkan($dari, $induk): void
    {
        // 1. Baris Peta per (tingkat × jurusan). Yang sudah ada di induk
        //    dinonaktifkan supaya tidak ada dua JP untuk mapel yang sama;
        //    yang belum ada dipindahkan (id baris tetap).
        foreach (GradeLevelSubject::where('subject_id', $dari->id)->get() as $row) {
            $sudahAda = GradeLevelSubject::query()
                ->where('subject_id', $induk->id)
                ->where('grade_level_id', $row->grade_level_id)
                ->where('academic_year_id', $row->academic_year_id)
                ->where(fn ($q) => $q->where('track', $row->track)
                    ->orWhere(fn ($r) => $r->whereNull('track')->whereNull($row->track)))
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

        // 4. Buku nilai guru. Buku duplikat yang bentrok dengan buku induk
        //    TIDAK disembunyikan: nilai yang sudah diisi harus tetap dapat
        //    dibuka pemiliknya. Buku tetap ada dan tetap terhubung ke mapel
        //    asalnya; hanya mapel asal yang dinonaktifkan (lihat langkah 5).
        //    Buku yang belum terikat ke mapel induk dipindahkan, tanpa
        //    mengubah isi nilai.
        foreach (DB::table('teacher_admin_books')->where('subject_id', $dari->id)
            ->get(['id', 'teacher_id', 'study_group_id', 'academic_year_id', 'semester']) as $book) {
            $bentrok = DB::table('teacher_admin_books')
                ->where('subject_id', $induk->id)
                ->where('teacher_id', $book->teacher_id)
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $book->academic_year_id)
                ->where('semester', $book->semester)
                ->exists();

            if ($bentrok) {
                continue;
            }

            DB::table('teacher_admin_books')->where('id', $book->id)->update(['subject_id' => $induk->id]);
        }

        // 5. Mapel kembar dinonaktifkan; kode diberi penanda agar tidak
        //    bentrok dengan kode yang mungkin dipakai mapel lain.
        $dari->forceFill([
            'is_active' => false,
            'code' => \Illuminate\Support\Str::limit((string) $dari->code.'-gabung-'.$induk->code, 20, ''),
        ])->save();
    }
}

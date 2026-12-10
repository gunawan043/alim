<?php

namespace App\Console\Commands;

use App\Models\NilaiSumatif;
use App\Models\TeacherAdminBook;
use App\Services\SumatifHarianService;
use Illuminate\Console\Command;

/**
 * Lepas kunci manual NR Murni & NR Final yang sebenarnya hanya angka
 * otomatis lama, lalu hitung ulang memakai rumus yang berlaku sekarang.
 *
 * Sebelum perbaikan, halaman ikut mengirim angka otomatis setiap autosave
 * sehingga server menyimpannya sebagai koreksi guru. Akibatnya nilai tidak
 * pernah dihitung ulang ketika RS/STS/SAS berubah, dan rumus yang sudah
 * diperbaiki tidak berpengaruh pada data lama.
 *
 * Aturan pelepasan (per kolom, terpisah):
 *  - NR Final  : nilai sekarang sama dengan rumus berbobot ATAU sama dengan
 *                rata-rata sederhana RS/STS/SAS (rumus lama) → dilepas.
 *  - NR Murni  : nilai sekarang sama dengan rata-rata RS & RSA → dilepas.
 *  - Tanpa RS/STS/SAS lengkap → dibiarkan (tidak bisa dinilai ulang).
 * STS/SAS yang tersimpan tidak diubah; hanya status kunci dan turunannya.
 *
 * Opsi --paksa (dipakai setelah data dianggap perlu diselaraskan):
 *  - Semua NR Murni yang bisa dihitung dikembalikan ke rata-rata RS & RSA.
 *  - NR Final yang lebih kecil dari NR Murni dihitung ulang dari rumus.
 * Keduanya tetap menyimpan cadangan buku sebelum menulis.
 */
class PulihkanNilaiManual extends Command
{
    protected $signature = 'nilai:pulihkan-manual
                            {--apply : Tulis perubahan. Tanpa opsi ini hanya laporan (dry-run)}
                            {--book= : Batasi ke satu admin_book_id}
                            {--tol=0.02 : Selisih maksimum agar dianggap angka otomatis lama}
                            {--paksa : Samakan semua NR Murni ke rumus; hitung ulang NR Final yang < NR Murni}
                            {--limit=20 : Jumlah buku teratas yang ditampilkan di laporan}';

    protected $description = 'Lepas kunci manual NR Murni/NR Final yang hanya sisa angka otomatis, lalu hitung ulang.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $tol = (float) $this->option('tol');
        $paksa = (bool) $this->option('paksa');

        $query = TeacherAdminBook::query()->orderBy('created_at');
        if ($this->option('book')) {
            $query->whereKey($this->option('book'));
        }

        $books = $query->get();

        $rekap = [];
        $rincian = [];
        $total = ['nrf' => 0, 'nrm' => 0, 'buku' => 0];

        foreach ($books as $book) {
            $hasil = $this->periksaBuku($book, $tol, $apply, $paksa);

            if ($hasil['nrf'] === 0 && $hasil['nrm'] === 0) {
                continue;
            }

            $total['buku']++;
            $total['nrf'] += $hasil['nrf'];
            $total['nrm'] += $hasil['nrm'];

            $rekap[] = [
                $book->id,
                (string) ($book->subject?->name ?? '-'),
                (string) ($book->studyGroup?->name ?? '-'),
                $hasil['nrf'],
                $hasil['nrm'],
                $hasil['contoh'],
            ];

            if ($this->option('book')) {
                $rincian = $hasil['rincian'];
            }
        }

        $this->info($apply ? '=== MEMULIHKAN DATA ===' : '=== LAPORAN (dry-run, tidak ada yang ditulis) ===');

        if ($rekap !== []) {
            $this->table(
                ['Book ID', 'Mapel', 'Kelas', 'NR Final dilepas', 'NR Murni dilepas', 'Contoh perubahan'],
                array_slice($rekap, 0, (int) $this->option('limit')),
            );
        }

        if ($rincian !== []) {
            $this->table(
                ['Santri', 'Kolom', 'Nilai lama', 'Nilai baru'],
                $rincian,
            );
        }

        $this->newLine();
        $this->info(sprintf(
            '%s: %d buku, %d NR Final, %d NR Murni.',
            $apply ? 'Selesai' : 'Akan dipulihkan',
            $total['buku'],
            $total['nrf'],
            $total['nrm'],
        ));

        if (! $apply && $total['buku'] > 0) {
            $this->warn('Jalankan ulang dengan --apply untuk menulis perubahan.');
        }

        return self::SUCCESS;
    }

    private function namaSantri(NilaiSumatif $row): string
    {
        return $row->relationLoaded('student')
            ? (string) ($row->student?->name ?? $row->student_id)
            : (string) (\App\Models\Student::whereKey($row->student_id)->value('name') ?? $row->student_id);
    }

    /**
     * @return array{nrf:int, nrm:int, contoh:string, rincian:array<int, array<int, string>>}
     */
    private function periksaBuku(TeacherAdminBook $book, float $tol, bool $apply, bool $paksa = false): array
    {
        $wRs = (float) ($book->nr_final_weight_rs ?? 50.0);
        $wSts = (float) ($book->nr_final_weight_sts ?? 25.0);
        $wSas = (float) ($book->nr_final_weight_sas ?? 25.0);

        $modeBulat = \App\Support\NilaiRounding::forSchool($book->school_id);

        $nrf = 0;
        $nrm = 0;
        $rsaUbah = 0;
        $contoh = '';
        $rincian = [];
        $rows = [];

        NilaiSumatif::where('admin_book_id', $book->id)->chunkById(200, function ($chunk) use (
            $tol, $wRs, $wSts, $wSas, $apply, $paksa, $modeBulat, &$nrf, &$nrm, &$rsaUbah, &$contoh, &$rincian, &$rows
        ) {
            foreach ($chunk as $row) {
            $rs = $row->rs !== null ? (float) $row->rs : null;
            $sts = $row->sts !== null ? (float) $row->sts : null;
            $sas = $row->sas !== null ? (float) $row->sas : null;
            $rsa = ($sts !== null && $sas !== null) ? round(($sts + $sas) / 2, 2) : null;
            $lepas = false;

            if ($row->nr_final_manual && $row->nr_final !== null && $rs !== null && $sts !== null && $sas !== null) {
                $nrMurni = ($rs !== null && $rsa !== null)
                    ? NilaiSumatif::calcNrMurni($rs, $rsa, $modeBulat)
                    : null;
                $berbobot = $nrMurni !== null
                    ? round(($nrMurni * $wRs + $sts * $wSts + $sas * $wSas) / 100, 2)
                    : null;
                $rataRata = round(($rs + $sts + $sas) / 3, 2);

                // --paksa: NR Final yang lebih rendah dari NR Murni selalu
                // dihitung ulang (bobot STS+SAS tidak sebanding, padahal
                // NR Murni = rata-rata RS & RSA).
                $diBawahMurni = $paksa
                    && $row->nr_murni !== null
                    && (float) $row->nr_final < (float) $row->nr_murni - 0.005;

                if ($berbobot !== null && ($diBawahMurni || abs((float) $row->nr_final - $berbobot) < $tol || abs((float) $row->nr_final - $rataRata) < $tol)) {
                    $rincian[] = [$this->namaSantri($row), 'NR Final', (string) $row->nr_final, (string) $berbobot];
                    $nrf++;
                    $lepas = true;
                    $contoh = 'NR Final '.$row->nr_final.' → '.$berbobot;
                }
            }

            // RSA yang dulu memakai Raport STS / manual kini memakai STS & SAS.
            if ($rsa !== null && $row->rsa !== null && abs((float) $row->rsa - $rsa) > $tol) {
                $rsaUbah++;
                $rincian[] = [$this->namaSantri($row), 'RSA', (string) $row->rsa, (string) $rsa];
                $lepas = true;
            }

            if ($rs !== null && $rsa !== null && $row->nr_murni !== null) {
                $hitung = NilaiSumatif::calcNrMurni(
                    $rs,
                    $rsa,
                    $modeBulat,
                );

                if (abs((float) $row->nr_murni - $hitung) > $tol) {
                    $nrm++;
                    $lepas = true;
                    if ($contoh === '') {
                        $contoh = 'NR Murni '.$row->nr_murni.' → '.$hitung;
                    }
                }
            }

            if ($row->nr_murni_manual && $row->nr_murni !== null && $rs !== null && $rsa !== null) {
                // Pakai RS yang sudah dibulatkan, sama dengan hitungan tampilan.
                $hitung = NilaiSumatif::calcNrMurni(
                    $rs,
                    $rsa,
                    $modeBulat,
                );

                if ($paksa || abs((float) $row->nr_murni - $hitung) < $tol) {
                    $rincian[] = [$this->namaSantri($row), 'NR Murni', (string) $row->nr_murni, (string) $hitung];
                    $nrm++;
                    $lepas = true;
                    if ($contoh === '') {
                        $contoh = 'NR Murni '.$row->nr_murni.' → '.$hitung;
                    }
                }
            }

            if ($lepas && $apply) {
                // Hanya status kunci yang ditulis; nilai turunan dihitung
                // ulang sekali per buku setelah semua baris diperiksa.
                $row->nr_final_manual = false;
                $row->nr_murni_manual = false;
                $row->saveQuietly();
                $rows[] = $row->getKey();
            }
            }
        });

        if ($rows !== [] && $apply) {
            // Nilai turunan (RSA, NR Murni, NR Final) dihitung ulang dengan
            // rumus yang berlaku sekarang, memakai STS/SAS yang tersimpan.
            // RS tersimpan dipakai apa adanya: yang diselaraskan hanya
            // turunannya (RSA, NR Murni, Raport STS, NR Final).
            app(SumatifHarianService::class)->recalcByBook($book, true);
        }

        return ['nrf' => $nrf, 'nrm' => $nrm, 'rsa' => $rsaUbah, 'contoh' => $contoh, 'rincian' => $rincian];
    }
}

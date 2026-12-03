<?php

namespace App\Services\Tahfidz;

use App\Models\AcademicYear;
use App\Models\TahfidzSetoran;
use App\Models\TahfidzStudentTarget;
use App\Models\TeacherAdminBook;
use App\Services\QuranPositionService;
use App\Services\TahfidzGradebookCalculator;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Rekap nilai tahfidz per pekan dan per bulan — sumber wizard leger w3.
 *
 * Semua angka berasal dari setoran guru tahfidz:
 *  - Ziyadah / Rabt / Tikrar per pekan (dan rata-rata bulanan NRr);
 *  - capaian halaman dihitung PER BARIS mengikuti Mushaf Madinah
 *    (15 baris = 1 halaman), lalu juz diturunkan dari baris tersebut;
 *  - NPT STS memakai periode Juli–September, NPT SAS sampai November;
 *  - Rapor STS/SAS memakai bobot Departemen Tahfidz.
 *
 * Kelas ini tidak menyimpan apa pun: hanya membaca setoran, target, dan nilai
 * yang sudah tersimpan di buku nilai w3.
 */
class TahfidzLegerRecap
{
    /** Baris per halaman Mushaf Madinah. */
    public const LINES_PER_PAGE = 15;

    /** Halaman per juz: Juz 1–29 = 20 halaman, Juz 30 = 24 halaman. */
    public const PAGES_PER_JUZ = 20;

    public const PAGES_JUZ_30 = 24;

    /** Bulan akhir periode STS (Juli = 0, September = 2). */
    private const STS_LAST_MONTH_INDEX = 2;

    /** Bulan akhir periode SAS (November = 4). */
    private const SAS_LAST_MONTH_INDEX = 4;

    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September',
        10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const BULAN_SINGKAT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /** @var array<string, Collection<int, TahfidzSetoran>> */
    private array $setoranCache = [];

    /** @var array<string, array<string, mixed>> */
    private array $targetCache = [];

    /** @var array<string, float> */
    private array $carryCache = [];

    public function __construct(
        private readonly QuranPositionService $positions,
        private readonly TahfidzGradebookCalculator $calculator,
    ) {}

    /**
     * Bulan yang masuk leger, urut sesuai tahun ajaran.
     *
     * @return array<int, array{key:string, index:int, name:string, short:string, start:Carbon, end:Carbon}>
     */
    public function months(AcademicYear $year, string $semester): array
    {
        [$start, $end] = $this->periodRange($year, $semester);
        $months = [];
        $cursor = $start->copy()->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $this->monthMeta($cursor->year, $cursor->month, $cursor);
            $cursor->addMonth();
        }

        return $months;
    }

    /**
     * Periode leger: ganjil = bulan pertama s/d November (Juli–November),
     * genap = Januari s/d Juni.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodRange(AcademicYear $year, string $semester): array
    {
        $start = Carbon::parse($year->start_date)->startOfMonth();
        $end = $year->end_date
            ? Carbon::parse($year->end_date)->endOfMonth()
            : $start->copy()->addMonths(11)->endOfMonth();

        // Tahun ajaran yang tercatat hanya setengah tahun (Juli–Desember atau
        // Januari–Juni) adalah satu semester; genap tidak boleh jatuh ke
        // tanggal 31 karena tidak ada bulan ke-7 di dalamnya.
        $spansHalfYear = $start->copy()->addMonths(5)->startOfMonth()->format('Y-m') === $end->copy()->startOfMonth()->format('Y-m');

        if ($semester === 'genap') {
            if ($spansHalfYear) {
                return [$start, $end];
            }

            return [$start->copy()->addMonths(6)->startOfMonth()->min($end), $end];
        }

        if ($spansHalfYear) {
            return [$start, $end];
        }

        return [$start, $start->copy()->addMonths(self::SAS_LAST_MONTH_INDEX)->endOfMonth()->min($end)];
    }

    /**
     * Pekan yang muncul pada data: union pekan yang dipakai setoran tiap santri.
     *
     * @param  array<int, string>  $studentIds
     * @return array<int, array{key:string, index:int, name:string, start:Carbon, end:Carbon}>
     */
    public function weeks(AcademicYear $year, string $semester, array $studentIds, ?Collection $setorans = null): array
    {
        $setorans ??= $this->setoransFor($studentIds, $year, $semester);

        $used = $setorans->map(fn (TahfidzSetoran $setoran) => $this->weekKey($setoran))->unique()->flip();

        $weeks = [];
        foreach ($this->months($year, $semester) as $month) {
            for ($week = 1; $week <= 5; $week++) {
                $key = $month['key'].'-'.$week;
                if (! $used->has($key)) {
                    continue;
                }

                $weeks[] = [
                    'key' => $key,
                    'index' => $week,
                    'month' => $month['key'],
                    'month_index' => $month['index'],
                    'month_short' => $month['short'],
                    'name' => 'Pekan '.$week,
                    'start' => $month['start']->copy()->addDays(($week - 1) * 7),
                    'end' => $month['start']->copy()->addDays($week * 7 - 1)->endOfDay()->min($month['end']),
                ];
            }
        }

        return $weeks;
    }

    /**
     * Rekap lengkap untuk sekumpulan santri.
     *
     * @param  array<int, string>  $studentIds  urutan tampil
     * @param  array<string, array<string, mixed>>  $students  [$studentId => ['name','nis','class']]
     * @param  array<string, array<string, mixed>>  $scores  [$studentId => ['npt','ziyadah','rabt','tikrar','sts','sas','total_hafalan']]
     * @param  array<string, float>  $weights  bobot buku (npt, ziyadah, rabt, tikrar, sts, sas)
     * @param  array<string, string>  $pengampu  [$studentId => nama guru pengampu]
     * @return array<string, mixed>
     */
    public function recap(
        TeacherAdminBook $book,
        AcademicYear $year,
        string $semester,
        array $studentIds,
        array $students,
        array $scores,
        array $weights,
        ?float $kkm,
        array $pengampu = [],
    ): array {
        return $this->recapFor(
            $year,
            $semester,
            $studentIds,
            $students,
            $scores,
            $weights,
            $kkm,
            $pengampu,
            $book->studyGroup?->name,
        );
    }

    /**
     * Rekap untuk satu set santri tanpa terikat buku halaqah.
     *
     * Dipakai leger rombel (w3 mapel tahfidz) yang nilai STS/SAS-nya ada di
     * tabel rombel, bukan di buku halaqah. Hasilnya sama persis dengan
     * recap() — hanya sumber baris nilainya yang berbeda.
     *
     * @param  array<int, string>  $studentIds
     * @param  array<string, array{name?: string, nis?: ?string, class?: ?string}>  $students
     * @param  array<string, array<string, mixed>>  $scores
     * @param  array<string, float>  $weights
     * @param  array<string, ?string>  $pengampu
     */
    public function recapFor(
        AcademicYear $year,
        string $semester,
        array $studentIds,
        array $students,
        array $scores,
        array $weights,
        ?float $kkm,
        array $pengampu = [],
        ?string $defaultClass = null,
    ): array {
        $setorans = $this->setoransFor($studentIds, $year, $semester);
        $weeks = $this->weeks($year, $semester, $studentIds, $setorans);
        $months = $this->months($year, $semester);

        $byStudent = $setorans->groupBy('student_id');
        $rows = [];

        foreach ($studentIds as $studentId) {
            $milik = $byStudent->get($studentId, collect());
            $rowScore = $scores[$studentId] ?? [];

            $perWeek = $this->weeklyScores($milik, $weeks);
            $nrr = $this->monthlyAverage($perWeek, $months, $weeks);

            [$stsFrom, $stsTo] = $this->subPeriod($year, $semester, self::STS_LAST_MONTH_INDEX);
            [$sasFrom, $sasTo] = $this->subPeriod($year, $semester, self::SAS_LAST_MONTH_INDEX);

            $stsSetorans = $milik->filter(fn ($s) => $this->within($s, $stsFrom, $stsTo));
            $sasSetorans = $milik->filter(fn ($s) => $this->within($s, $sasFrom, $sasTo));

            $target = $this->target($studentId, $year, $semester);

            $stsAchieved = $this->achievedPages($stsSetorans);
            $sasAchieved = $this->achievedPages($sasSetorans);

            // Hafalan tahfidz berlanjut sampai santri lulus: capaian semester
            // ini ditambahkan ke halaman yang sudah lulus di semester-semester
            // sebelumnya pada tahun ajaran yang sama.
            $carried = $this->carriedPages($studentId, $year, $semester);
            $stsTotal = $carried + $stsAchieved;
            $sasTotal = $carried + $sasAchieved;

            // Target semester berlanjut: bila semester sebelumnya punya target,
            // NPT membandingkan capaian kumulatif dengan target kumulatif juga.
            $targetTotal = $target['pages'] + $this->carriedTarget($studentId, $year, $semester);

            $nptSts = $this->npt($stsTotal, $targetTotal);
            $nptSas = $this->npt($sasTotal, $targetTotal);

            $monthlySts = $this->monthlyScore($nrr, $months, self::STS_LAST_MONTH_INDEX);
            $monthlySas = $this->monthlyScore($nrr, $months, self::SAS_LAST_MONTH_INDEX);

            $nilaiSts = $this->nilai($rowScore['sts'] ?? null);
            $nilaiSas = $this->nilai($rowScore['sas'] ?? null);

            $valuesSts = [
                'npt' => $nptSts,
                'ziyadah' => $monthlySts['ziyadah'],
                'rabt' => $monthlySts['rabt'],
                'tikrar' => $monthlySts['tikrar'],
                'sts' => $nilaiSts,
                'sas' => null,
            ];
            $valuesSas = [
                'npt' => $nptSas,
                'ziyadah' => $monthlySas['ziyadah'],
                'rabt' => $monthlySas['rabt'],
                'tikrar' => $monthlySas['tikrar'],
                'sts' => $nilaiSts,
                'sas' => $nilaiSas,
            ];

            $raporSts = $this->calculator->raporSts($valuesSts, $weights);
            $raporSas = $this->calculator->raporSas($valuesSas, $weights);

            $rataRata = $this->average(array_filter([
                $monthlySts['ziyadah'], $monthlySts['rabt'], $monthlySts['tikrar'],
            ], fn ($value) => $value !== null));

            $rows[$studentId] = [
                'student_id' => $studentId,
                'name' => $students[$studentId]['name'] ?? '—',
                'nis' => $students[$studentId]['nis'] ?? null,
                'class' => $students[$studentId]['class'] ?? ($defaultClass ?? '—'),
                'pengampu' => $pengampu[$studentId] ?? null,
                'weeks' => $perWeek,
                'nrr' => $nrr,
                'target' => $target,
                'carried' => [
                    'pages' => round($carried, 2),
                    'juz' => $this->pagesToJuz($carried),
                    'target_pages' => round($this->carriedTarget($studentId, $year, $semester), 2),
                ],
                'sts' => [
                    'pages' => round($stsTotal, 2),
                    'juz' => $this->pagesToJuz($stsTotal),
                    'npt' => $nptSts,
                    'ziyadah' => $monthlySts['ziyadah'],
                    'rabt' => $monthlySts['rabt'],
                    'tikrar' => $monthlySts['tikrar'],
                    'nilai' => $nilaiSts,
                    'rapor' => $raporSts,
                ],
                'sas' => [
                    'pages' => round($sasTotal, 2),
                    'juz' => $this->pagesToJuz($sasTotal),
                    'npt' => $nptSas,
                    'ziyadah' => $monthlySas['ziyadah'],
                    'rabt' => $monthlySas['rabt'],
                    'tikrar' => $monthlySas['tikrar'],
                    'nilai' => $nilaiSas,
                    'rapor' => $raporSas,
                ],
                'total_halaman' => $rowScore['total_hafalan'] ?? null,
                'rata_rata' => $rataRata,
                'kkm' => $kkm,
                'status' => $this->calculator->statusFor($raporSts, $kkm),
                'status_sas' => $this->calculator->statusFor($raporSas, $kkm),
            ];
        }

        return [
            'months' => $months,
            'weeks' => $weeks,
            'rows' => $rows,
            'weights' => $weights,
            'kkm' => $kkm,
            'period' => ['start' => $this->periodRange($year, $semester)[0], 'end' => $this->periodRange($year, $semester)[1]],
        ];
    }

    /**
     * Halaman yang dicapai dari baris setoran. Baris dihitung per setoran lalu
     * dijumlahkan; halaman = baris ÷ 15.
     *
     * @param  Collection<int, TahfidzSetoran>  $setorans
     */
    public function achievedPages(Collection $setorans): float
    {
        $lines = $setorans
            ->filter(fn (TahfidzSetoran $setoran) => $setoran->status === 'lulus')
            ->sum(fn (TahfidzSetoran $setoran) => $this->lines($setoran));

        return $lines / self::LINES_PER_PAGE;
    }

    /**
     * Baris satu setoran.
     *
     * Urutan: jumlah_baris → hitung dari posisi awal/akhir (Mushaf Madinah)
     * → jumlah_halaman × 15 → 0.
     */
    public function lines(TahfidzSetoran $setoran): int
    {
        if ($setoran->jumlah_baris !== null && (int) $setoran->jumlah_baris > 0) {
            return (int) $setoran->jumlah_baris;
        }

        if ($setoran->halaman_start !== null && $setoran->halaman_end !== null) {
            $lineStart = $setoran->baris_start !== null ? (int) $setoran->baris_start : 1;
            $lineEnd = $setoran->baris_end !== null ? (int) $setoran->baris_end : self::LINES_PER_PAGE;

            return $this->positions->countLines(
                (int) $setoran->halaman_start,
                $lineStart,
                (int) $setoran->halaman_end,
                $lineEnd,
            );
        }

        if ($setoran->jumlah_halaman !== null && (float) $setoran->jumlah_halaman > 0) {
            return (int) round((float) $setoran->jumlah_halaman * self::LINES_PER_PAGE);
        }

        return 0;
    }

    /**
     * Juz capaian dari jumlah halaman: Juz 1–29 = 20 halaman, Juz 30 = 24.
     */
    public function pagesToJuz(float $pages): float
    {
        $rest = max(0, $pages);
        $juz = 0;

        while ($juz < 30) {
            $size = ($juz + 1) === 30 ? self::PAGES_JUZ_30 : self::PAGES_PER_JUZ;

            if ($rest < $size) {
                break;
            }

            $rest -= $size;
            $juz++;
        }

        return round($juz + min(1, $rest / (($juz + 1) === 30 ? self::PAGES_JUZ_30 : self::PAGES_PER_JUZ)), 2);
    }

    /**
     * Pekan ke berapa sebuah setoran (1–5 dalam bulan). Memakai week_number
     * guru; bila kosong, dihitung dari tanggal dengan aturan yang sama seperti
     * lembar monitoring tahfidz.
     */
    public function weekKey(TahfidzSetoran $setoran): string
    {
        $date = Carbon::parse($setoran->setoran_date);
        $week = (int) ($setoran->week_number ?: $this->weekOfMonth($date));

        return $date->format('Y-m').'-'.max(1, min(5, $week));
    }

    public function weekOfMonth(Carbon $date): int
    {
        $first = $date->copy()->startOfMonth();
        $offset = $first->dayOfWeekIso - 1;

        return (int) (intdiv($offset + $date->day - 1, 7) + 1);
    }

    /**
     * Target halaman & juz santri pada semester itu.
     *
     * @return array{pages: float, juz_start: ?int, juz_end: ?int}
     */
    public function target(string $studentId, AcademicYear $year, string $semester): array
    {
        $key = $studentId.'|'.$year->id.'|'.$semester;

        if (isset($this->targetCache[$key])) {
            return $this->targetCache[$key];
        }

        $targets = TahfidzStudentTarget::query()
            ->where('student_id', $studentId)
            ->where('academic_year_id', $year->id)
            ->where('semester', $semester)
            ->get(['target_halaman', 'juz_start', 'juz_end']);

        $pages = (float) $targets->sum(fn ($row) => (float) ($row->target_halaman ?? 0));
        $first = $targets->sortBy('juz_start')->first();
        $juzStart = $first?->juz_start;
        $juzEnd = $targets->pluck('juz_end')->filter()->max();

        if ($pages <= 0 && $juzStart && $juzEnd) {
            $pages = $this->juzRangePages((int) $juzStart, (int) $juzEnd);
        }

        return $this->targetCache[$key] = [
            'pages' => round($pages, 2),
            'juz_start' => $juzStart,
            'juz_end' => $juzEnd,
        ];
    }

    private function juzRangePages(int $from, int $to): float
    {
        $pages = 0.0;
        for ($juz = max(1, $from); $juz <= min(30, $to); $juz++) {
            $pages += $juz === 30 ? self::PAGES_JUZ_30 : self::PAGES_PER_JUZ;
        }

        return $pages;
    }

    private function npt(float $achievedPages, float $targetPages): ?float
    {
        if ($targetPages <= 0) {
            return null;
        }

        return round(min(100, ($achievedPages / $targetPages) * 100), 2);
    }

    /**
     * Halaman ziyadah yang lulus pada semester-semester SEBELUM semester ini
     * di tahun ajaran yang sama — hafalan tahfidz tidak reset per semester.
     */
    public function carriedPages(string $studentId, AcademicYear $year, string $semester): float
    {
        $key = 'pages|'.$studentId.'|'.$year->id.'|'.$semester;

        if (array_key_exists($key, $this->carryCache)) {
            return $this->carryCache[$key];
        }

        [$start] = $this->periodRange($year, $semester);

        // Setoran sebelum awal periode semester ini (tetap dalam tahun ajaran).
        $before = TahfidzSetoran::query()
            ->where('student_id', $studentId)
            ->where('academic_year_id', $year->id)
            ->where('setoran_type', 'ziyadah')
            ->where('status', 'lulus')
            ->where('setoran_date', '<', $start->toDateString())
            ->get();

        return $this->carryCache[$key] = $this->achievedPages($before);
    }

    /**
     * Target halaman semester-semester sebelumnya pada tahun ajaran yang sama.
     */
    public function carriedTarget(string $studentId, AcademicYear $year, string $semester): float
    {
        $key = 'target|'.$studentId.'|'.$year->id.'|'.$semester;

        if (array_key_exists($key, $this->carryCache)) {
            return $this->carryCache[$key];
        }

        // Semester sebelumnya: ganjil → genap, genap → ganjil. Tahun ajaran
        // yang tercatat setengah tahun memakai baris yang sama untuk keduanya.
        $previous = $semester === 'genap' ? ['ganjil'] : ['genap'];

        $pages = (float) TahfidzStudentTarget::query()
            ->where('student_id', $studentId)
            ->whereIn('academic_year_id', $this->siblingYearIds($year))
            ->whereIn('semester', $previous)
            ->sum('target_halaman');

        return $this->carryCache[$key] = round($pages, 2);
    }

    /**
     * Baris tahun ajaran lain dengan nama yang sama — sistem mencatat satu
     * baris per semester, sehingga "semester sebelumnya" bisa berada di baris
     * tahun ajaran berbeda (2026/2027 ganjil vs 2026/2027 genap).
     *
     * @return array<int, string>
     */
    private function siblingYearIds(AcademicYear $year): array
    {
        return AcademicYear::query()
            ->where('name', $year->name)
            ->pluck('id')
            ->push($year->id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, TahfidzSetoran>
     */
    private function setoransFor(array $studentIds, AcademicYear $year, string $semester): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        $key = implode(',', $studentIds).'|'.$year->id.'|'.$semester;

        if (isset($this->setoranCache[$key])) {
            return $this->setoranCache[$key];
        }

        [$start, $end] = $this->periodRange($year, $semester);

        return $this->setoranCache[$key] = TahfidzSetoran::query()
            ->whereIn('student_id', $studentIds)
            ->where('academic_year_id', $year->id)
            ->whereBetween('setoran_date', [$start->toDateString(), $end->toDateString()])
            ->get();
    }

    /**
     * Nilai Ziyadah / Rabt / Tikrar per pekan untuk satu santri.
     *
     * @param  Collection<int, TahfidzSetoran>  $setorans
     * @param  array<int, array<string, mixed>>  $weeks
     * @return array<string, array{ziyadah: ?float, rabt: ?float, tikrar: ?float}>
     */
    private function weeklyScores(Collection $setorans, array $weeks): array
    {
        $byWeek = $setorans->groupBy(fn (TahfidzSetoran $setoran) => $this->weekKey($setoran));
        $result = [];

        foreach ($weeks as $week) {
            $rows = $byWeek->get($week['key'], collect());

            $ziyadah = $rows->where('setoran_type', 'ziyadah')->where('status', 'lulus')
                ->map(fn ($row) => $this->nilai($row->hasil_hafalan ?? $row->nilai_setoran))
                ->filter(fn ($value) => $value !== null);

            $rabt = $rows->where('setoran_type', 'robet')
                ->map(fn ($row) => $this->nilai($row->nilai_setoran))
                ->filter(fn ($value) => $value !== null);

            // Tikrar: nilai_tikrar pada setoran Ziyadah/Rabt (kolom nilai yang
            // dipakai bersama kedua jenis setoran itu).
            $tikrar = $rows->whereIn('setoran_type', ['ziyadah', 'robet'])
                ->map(fn ($row) => $this->nilai($row->nilai_tikrar))
                ->filter(fn ($value) => $value !== null);

            $result[$week['key']] = [
                'ziyadah' => $this->average($ziyadah->all()),
                'rabt' => $this->average($rabt->all()),
                'tikrar' => $this->average($tikrar->all()),
            ];
        }

        return $result;
    }

    /**
     * NRr: rata-rata pekan yang terisi per bulan.
     *
     * @return array<string, array{ziyadah: ?float, rabt: ?float, tikrar: ?float}>
     */
    private function monthlyAverage(array $perWeek, array $months, array $weeks): array
    {
        $result = [];

        foreach ($months as $month) {
            $result[$month['key']] = [
                'ziyadah' => $this->averageOfKeys($perWeek, $weeks, $month['key'], 'ziyadah'),
                'rabt' => $this->averageOfKeys($perWeek, $weeks, $month['key'], 'rabt'),
                'tikrar' => $this->averageOfKeys($perWeek, $weeks, $month['key'], 'tikrar'),
            ];
        }

        return $result;
    }

    private function averageOfKeys(array $perWeek, array $weeks, string $monthKey, string $kolom): ?float
    {
        $values = [];
        foreach ($weeks as $week) {
            if ($week['month'] !== $monthKey) {
                continue;
            }

            $value = $perWeek[$week['key']][$kolom] ?? null;
            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $this->average($values);
    }

    /**
     * Rata-rata NRr bulanan sampai bulan akhir periode (STS: September,
     * SAS: November). Bulan tanpa nilai tidak dihitung.
     *
     * @return array{ziyadah: ?float, rabt: ?float, tikrar: ?float}
     */
    private function monthlyScore(array $nrr, array $months, int $lastIndex): array
    {
        $hasil = ['ziyadah' => [], 'rabt' => [], 'tikrar' => []];

        foreach ($months as $position => $month) {
            if ($position > $lastIndex) {
                break;
            }

            foreach (array_keys($hasil) as $kolom) {
                $value = $nrr[$month['key']][$kolom] ?? null;
                if ($value !== null) {
                    $hasil[$kolom][] = $value;
                }
            }
        }

        return [
            'ziyadah' => $this->average($hasil['ziyadah']),
            'rabt' => $this->average($hasil['rabt']),
            'tikrar' => $this->average($hasil['tikrar']),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function subPeriod(AcademicYear $year, string $semester, int $lastIndex): array
    {
        $months = $this->months($year, $semester);
        $start = $months[0]['start'];
        $end = $months[min($lastIndex, count($months) - 1)]['end'];

        return [$start, $end];
    }

    private function within(TahfidzSetoran $setoran, Carbon $start, Carbon $end): bool
    {
        $date = Carbon::parse($setoran->setoran_date);

        return $date->betweenIncluded($start->copy()->startOfDay(), $end->copy()->endOfDay());
    }

    /**
     * @return array{key:string, index:int, name:string, short:string, start:Carbon, end:Carbon}
     */
    private function monthMeta(int $year, int $month, Carbon $firstOfMonth): array
    {
        return [
            'key' => sprintf('%04d-%02d', $year, $month),
            'index' => $month,
            'name' => self::BULAN[$month] ?? (string) $month,
            'short' => self::BULAN_SINGKAT[$month] ?? (string) $month,
            'start' => $firstOfMonth->copy()->startOfMonth(),
            'end' => $firstOfMonth->copy()->endOfMonth(),
        ];
    }

    private function nilai(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 2);
    }

    private function average(array $values): ?float
    {
        $values = array_values(array_filter($values, fn ($value) => $value !== null && is_numeric($value)));

        if ($values === []) {
            return null;
        }

        return round(array_sum($values) / count($values), 2);
    }
}

<?php

namespace App\Support;

use Carbon\Carbon;
use Pharaonic\Hijri\Hijri;

/**
 * Teks Arab untuk PDF (Dompdf).
 *
 * Dompdf tidak memiliki mesin shaping/bidi Arab, sehingga pengolahan dilakukan
 * deterministik di PHP:
 *
 *  1. Shaping: huruf Arab dipetakan ke bentuk presentasi kontekstual
 *     (isolated/final/initial/medial, blok Unicode FB50–FDFF & FE70–FEFF),
 *     termasuk ligatur lam-alef.
 *  2. Susunan visual: karena perender PDF menggambar kiri-ke-kanan, urutan
 *     gugus (huruf + harakat) dibalik agar terbaca kanan-ke-kiri; teks Latin
 *     dan angka tetap dalam urutan aslinya.
 *
 * Dirender dengan font yang memuat bentuk presentasi Arab (DejaVu Sans bawaan
 * Dompdf) — lihat `font-family` pada view rapor bahasa Arab.
 */
final class ArabicText
{
    /** Huruf yang dapat disambung ke huruf berikutnya (dual-joining). */
    private const DUAL_JOINING = [
        0x0626, 0x0628, 0x062A, 0x062B, 0x062C, 0x062D, 0x062E,
        0x0633, 0x0634, 0x0635, 0x0636, 0x0637, 0x0638, 0x0639, 0x063A,
        0x0641, 0x0642, 0x0643, 0x0644, 0x0645, 0x0646, 0x0647, 0x064A,
        0x067E, 0x0686, 0x0698, 0x06A9, 0x06AF, 0x06CC,
    ];

    /** Harakat/tanda yang tidak memengaruhi penyambungan. */
    private const TRANSPARENT = [
        0x0610, 0x0611, 0x0612, 0x0613, 0x0614, 0x0615, 0x0616, 0x0617, 0x0618,
        0x0619, 0x061A, 0x064B, 0x064C, 0x064D, 0x064E, 0x064F, 0x0650, 0x0651,
        0x0652, 0x0653,
        0x0654, 0x0655, 0x0656, 0x0657, 0x0658, 0x0659, 0x065A, 0x065B, 0x065C,
        0x065D, 0x065E, 0x065F, 0x0670, 0x06D6, 0x06D7, 0x06D8, 0x06D9, 0x06DA,
        0x06DB, 0x06DC, 0x06DD, 0x06DE, 0x06DF, 0x06E0, 0x06E1, 0x06E2, 0x06E3,
        0x06E4, 0x06E5, 0x06E6, 0x06E7,
        0x06E8, 0x06E9, 0x06EA, 0x06EB, 0x06EC, 0x06ED,
    ];

    /**
     * Peta bentuk per huruf: [isolated, final, initial, medial|null].
     */
    private const FORMS = [
        0x0621 => [0xFE80, null, null, null],
        0x0622 => [0xFE81, 0xFE82, null, null],
        0x0623 => [0xFE83, 0xFE84, null, null],
        0x0624 => [0xFE85, 0xFE86, null, null],
        0x0625 => [0xFE87, 0xFE88, null, null],
        0x0626 => [0xFE89, 0xFE8A, 0xFE8B, 0xFE8C],
        0x0627 => [0xFE8D, 0xFE8E, null, null],
        0x0628 => [0xFE8F, 0xFE90, 0xFE91, 0xFE92],
        0x0629 => [0xFE93, 0xFE94, null, null],
        0x062A => [0xFE95, 0xFE96, 0xFE97, 0xFE98],
        0x062B => [0xFE99, 0xFE9A, 0xFE9B, 0xFE9C],
        0x062C => [0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0],
        0x062D => [0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4],
        0x062E => [0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8],
        0x062F => [0xFEA9, 0xFEAA, null, null],
        0x0630 => [0xFEAB, 0xFEAC, null, null],
        0x0631 => [0xFEAD, 0xFEAE, null, null],
        0x0632 => [0xFEAF, 0xFEB0, null, null],
        0x0633 => [0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4],
        0x0634 => [0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8],
        0x0635 => [0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC],
        0x0636 => [0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0],
        0x0637 => [0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4],
        0x0638 => [0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8],
        0x0639 => [0xFEC9, 0xFECA, 0xFECB, 0xFECC],
        0x063A => [0xFECD, 0xFECE, 0xFECF, 0xFED0],
        0x0641 => [0xFED1, 0xFED2, 0xFED3, 0xFED4],
        0x0642 => [0xFED5, 0xFED6, 0xFED7, 0xFED8],
        0x0643 => [0xFED9, 0xFEDA, 0xFEDB, 0xFEDC],
        0x0644 => [0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0],
        0x0645 => [0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4],
        0x0646 => [0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8],
        0x0647 => [0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC],
        0x0648 => [0xFEED, 0xFEEE, null, null],
        0x0649 => [0xFEEF, 0xFEF0, null, null],
        0x064A => [0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4],
        0x067E => [0xFB56, 0xFB57, 0xFB58, 0xFB59],
        0x0686 => [0xFB7A, 0xFB7B, 0xFB7C, 0xFB7D],
        0x0698 => [0xFB8A, 0xFB8B, null, null],
        0x06A9 => [0xFB8E, 0xFB8F, 0xFB90, 0xFB91],
        0x06AF => [0xFB92, 0xFB93, 0xFB94, 0xFB95],
        0x06CC => [0xFBFC, 0xFBFD, 0xFBFE, 0xFBFF],
    ];

    /** Ligatur lam-alef: [lam][alef] => [isolated, final]. */
    private const LAM_ALEF = [
        0x0622 => [0xFEF5, 0xFEF6],
        0x0623 => [0xFEF7, 0xFEF8],
        0x0625 => [0xFEF9, 0xFEFA],
        0x0627 => [0xFEFB, 0xFEFC],
    ];

    /**
     * Buang harakat/tanda baca Arab (tanwin, fathah, kasrah, dhammah, shadda,
     * sukun, tanda kecil Qurani). Dipakai untuk nama mapel rapor agar teks
     * tetap bersih dan tidak memecah penyambungan huruf.
     */
    public static function stripHarakat(?string $text): string
    {
        return preg_replace(
            '/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u',
            '',
            (string) $text
        ) ?? (string) $text;
    }

    public static function hasArabic(?string $text): bool
    {
        if ($text === null || $text === '') {
            return false;
        }

        return (bool) preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text);
    }

    /**
     * Konversi angka Latin (0-9) ke angka Arab-Indik (٠-٩) + pemisah desimal.
     * Dipakai untuk nilai, KKTP, rata-rata, tanggal, dsb. secara otomatis.
     */
    public static function digits(?string $value): string
    {
        return strtr((string) $value, [
            '0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
            '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩',
            '.' => '٫',
        ]);
    }

    /**
     * Nama kelas dalam bahasa Arab, mis. "10A" → "الصف العاشر أ".
     * Nama non-standar dikembalikan apa adanya.
     */
    public static function className(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return '';
        }

        $ordinals = [
            1 => 'الأول', 2 => 'الثاني', 3 => 'الثالث', 4 => 'الرابع',
            5 => 'الخامس', 6 => 'السادس', 7 => 'السابع', 8 => 'الثامن',
            9 => 'التاسع', 10 => 'العاشر', 11 => 'الحادي عشر', 12 => 'الثاني عشر',
        ];

        $letters = [
            'A' => 'أ', 'B' => 'ب', 'C' => 'ج', 'D' => 'د', 'E' => 'هـ',
            'F' => 'و', 'G' => 'ز', 'H' => 'ح', 'I' => 'ط', 'J' => 'ي',
            'K' => 'ك', 'L' => 'ل', 'M' => 'م', 'N' => 'ن', 'O' => 'س',
            'P' => 'ع', 'Q' => 'ف', 'R' => 'ص', 'S' => 'ق', 'T' => 'ر',
            'U' => 'ش', 'V' => 'ت', 'W' => 'ث', 'X' => 'خ', 'Y' => 'ذ',
            'Z' => 'ض',
        ];

        if (preg_match('/^(?:kelas\s*)?(\d{1,2})\s*([a-z])?$/iu', $name, $match)) {
            $level = (int) $match[1];
            $grade = $ordinals[$level] ?? self::digits((string) $level);
            $suffix = '';

            if (! empty($match[2])) {
                $letter = strtoupper($match[2]);
                $suffix = ' '.($letters[$letter] ?? $letter);
            }

            return 'الصف '.$grade.$suffix;
        }

        // Nama rombel lama memakai angka Romawi: "X A", "XI B", "XII C".
        $roman = [
            'I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6,
            'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12,
        ];

        if (preg_match('/^(?:kelas\s*)?(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\s*([a-z])?$/iu', $name, $match)) {
            $level = $roman[strtoupper($match[1])] ?? null;
            $suffix = '';

            if ($level !== null) {
                $grade = $ordinals[$level] ?? self::digits((string) $level);

                if (! empty($match[2])) {
                    $letter = strtoupper($match[2]);
                    $suffix = ' '.($letters[$letter] ?? $letter);
                }

                return 'الصف '.$grade.$suffix;
            }
        }

        return $name;
    }

    /**
     * Nama kota umum dalam bahasa Arab; fallback ke nama asli.
     */
    public static function cityName(?string $city): string
    {
        $city = trim((string) $city);

        if ($city === '') {
            return '';
        }

        $map = [
            'mataram' => 'ماتارام',
            'lombok' => 'لومبوك',
            'lombok barat' => 'لومبوك الغربية',
            'lombok timur' => 'لومبوك الشرقية',
            'lombok tengah' => 'لومبوك الوسطى',
            'lombok utara' => 'لومبوك الشمالية',
            'sumbawa' => 'سومباوا',
            'bima' => 'بيما',
            'dompu' => 'دومبو',
            'jakarta' => 'جاكرتا',
            'bandung' => 'باندونغ',
            'surabaya' => 'سورابايا',
            'yogyakarta' => 'يوغياكارتا',
            'semarang' => 'سيمارانغ',
            'bali' => 'بالي',
            'denpasar' => 'دنباسار',
        ];

        return $map[mb_strtolower($city)] ?? $city;
    }

    /**
     * Tanggal Masehi berbahasa Indonesia (contoh: "30 November 2026").
     *
     * Sengaja TIDAK memakai Carbon::translatedFormat(): nama bulan di sana
     * diambil dari data ICU pada mesin, dan pada sebagian server kalender
     * bawaannya Hijriah sehingga tanggal Masehi tercetak "30 Dzulqaidah 2026".
     */
    public static function formatMasehiDate(\DateTimeInterface|string|null $date): string
    {
        if (! $date) {
            return '';
        }

        $date = $date instanceof \DateTimeInterface ? $date : new \DateTimeImmutable((string) $date);

        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return sprintf(
            '%d %s %d',
            (int) $date->format('j'),
            $months[(int) $date->format('n')] ?? '',
            (int) $date->format('Y'),
        );
    }

    /**
     * Tanggal Hijriah berbahasa Arab (contoh: "٥ ربيع الآخر ١٤٤٨ هـ").
     * Memakai paket pharaonic/laravel-hijri; kosong bila konversi gagal.
     */
    public static function formatHijriDate(\DateTimeInterface|string|null $date): string
    {
        if (! $date) {
            return '';
        }

        try {
            Hijri::getInstance();
            $hijri = Hijri::parse($date);

            $months = [
                1 => 'مُحرَّم', 2 => 'صفَر', 3 => 'ربيع الأول', 4 => 'ربيع الآخر',
                5 => 'جمادى الأولى', 6 => 'جمادى الآخرة', 7 => 'رجب', 8 => 'شعبان',
                9 => 'رمضان', 10 => 'شوّال', 11 => 'ذو القِعدة', 12 => 'ذو الحِجّة',
            ];

            // Tahun Hijriah ditulis tanpa "هـ": strip di atas huruf م dan ه
            // pada bentuk sambung "هـ" mudah terbaca sebagai garis coret.
            return self::digits((string) $hijri->day).' '.$months[(int) $hijri->month].' '.self::digits((string) $hijri->year);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Tanggal Hijriah berbahasa Indonesia (contoh: "5 Rabiul Akhir 1448 H").
     * Dipakai berdampingan dengan tanggal Masehi pada blok tanda tangan.
     */
    public static function formatHijriDateLatin(\DateTimeInterface|string|null $date): string
    {
        if (! $date) {
            return '';
        }

        try {
            Hijri::getInstance();
            $hijri = Hijri::parse($date);

            $months = [
                1 => 'Muharram', 2 => 'Safar', 3 => 'Rabiul Awwal', 4 => 'Rabiul Akhir',
                5 => 'Jumadil Awwal', 6 => 'Jumadil Akhir', 7 => 'Rajab', 8 => 'Syaban',
                9 => 'Ramadan', 10 => 'Syawal', 11 => 'Dzulqaidah', 12 => 'Dzulhijjah',
            ];

            return $hijri->day.' '.($months[(int) $hijri->month] ?? '').' '.$hijri->year.' H';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Tanggal format Arab: "17 أكتوبر 2026" dengan angka Arab-Indik.
     */
    public static function formatDate(\DateTimeInterface|string|null $date): string
    {
        if (! $date) {
            return '';
        }

        $carbon = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)
            : Carbon::parse($date);

        $months = [
            1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
            5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
            9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر',
        ];

        return self::digits($carbon->format('j')).' '.$months[(int) $carbon->format('n')].' '.self::digits($carbon->format('Y'));
    }

    /**
     * Potongan tanggal Masehi untuk dicetak satu per satu.
     *
     * Baris tanggal seperti "١٩ ديسمبر ٢٠٢٦" tidak boleh di-shape utuh:
     * toHtml membalik seluruh segmen baris, sehingga angka hari dan tahun
     * berpindah tempat ketika barisnya juga memuat nama kota. Memecahnya
     * menjadi hari / bulan / tahun memungkinkan tiap potongan dirender
     * dengan urutan yang benar.
     *
     * @return array{day: string, month: string, year: string}
     */
    public static function dateParts(\DateTimeInterface|string|null $date): array
    {
        if (! $date) {
            return ['day' => '', 'month' => '', 'year' => ''];
        }

        $carbon = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)
            : Carbon::parse($date);

        $months = [
            1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
            5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
            9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر',
        ];

        return [
            'day' => self::digits($carbon->format('j')),
            'month' => $months[(int) $carbon->format('n')],
            'year' => self::digits($carbon->format('Y')),
        ];
    }

    /**
     * Potongan tanggal Hijriah, sejalan dengan dateParts().
     *
     * @return array{day: string, month: string, year: string}
     */
    public static function hijriDateParts(\DateTimeInterface|string|null $date): array
    {
        if (! $date) {
            return ['day' => '', 'month' => '', 'year' => ''];
        }

        try {
            Hijri::getInstance();
            $hijri = Hijri::parse($date);

            $months = [
                1 => 'مُحرَّم', 2 => 'صفَر', 3 => 'ربيع الأول', 4 => 'ربيع الآخر',
                5 => 'جمادى الأولى', 6 => 'جمادى الآخرة', 7 => 'رجب', 8 => 'شعبان',
                9 => 'رمضان', 10 => 'شوّال', 11 => 'ذو القِعدة', 12 => 'ذو الحِجّة',
            ];

            return [
                'day' => self::digits((string) $hijri->day),
                'month' => $months[(int) $hijri->month] ?? '',
                'year' => self::digits((string) $hijri->year),
            ];
        } catch (\Throwable) {
            return ['day' => '', 'month' => '', 'year' => ''];
        }
    }

    /**
     * Ganti tanda baca Latin dengan padanan Arab pada teks Arab.
     *
     * Catatan wali sering diketik dengan tanda Latin: `"` (kutip), `,`
     * (koma), `;`, `?`. Di baris Arab tanda itu tercetak terbalik atau
     * memaksa baris berpindah tempat ("تقدير ":ممتاز مرتفع"،"), karena
     * bentuk dan arahnya tidak mengikuti tulisan Arab. Di sini:
     *
     *  - kutip ganda `"`  → `«` dan `»` bergantian (buka/tutup);
     *  - koma `,`         → `،` (koma Arab);
     *  - titik koma `;`   → `؛` (titik koma Arab);
     *  - tanda tanya `?`  → `؟`.
     *
     * Hanya menyentuh tanda baca di luar segmen Latin/angka, agar angka
     * desimal dan teks Latin tidak berubah.
     */
    public static function arabicPunctuation(?string $text): string
    {
        $text = (string) $text;

        if ($text === '') {
            return '';
        }

        $out = '';
        $quoteOpen = null;

        // Tanda baca netral (kutip, koma) menempel langsung pada huruf Arab
        // tanpa spasi, sehingga splitSegments menganggapnya bagian teks
        // Latin. Karena itu penggantian dilakukan per karakter pada teks
        // utuh. Tanda hanya diganti bila kalimatnya Arab, dan tidak diganti
        // bila menempel pada angka/Latin ("8,5") atau berada di dalam
        // segmen Latin.
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (! self::hasArabic($text)) {
            return $text;
        }

        $inLatin = false;
        $count = count($chars);

        foreach ($chars as $position => $char) {
            $isArabic = self::isArabicChar($char);

            if ($isArabic) {
                $inLatin = false;
            } elseif (self::hasArabic($char)) {
                // Tanda baca Arab (، ؛ ؟ …): tetap bagian teks Arab.
            } elseif (preg_match('/[A-Za-z0-9]/', $char) === 1) {
                $inLatin = true;
            }

            if (! $isArabic && $inLatin) {
                $out .= $char;

                continue;
            }

            $prev = $chars[$position - 1] ?? '';
            $next = $chars[$position + 1] ?? '';

            if (preg_match('/[A-Za-z0-9]/', $prev) === 1 || preg_match('/[A-Za-z0-9]/', $next) === 1) {
                $out .= $char;

                continue;
            }

            if ($char === '"') {
                // Kutip ganda dibaca dari AWAL kalimat (sisi kanan): kutip
                // pertama membuka «، pasangannya menutup ».
                $quoteOpen ??= true;
                $out .= $quoteOpen ? '«' : '»';
                $quoteOpen = ! $quoteOpen;

                continue;
            }

            $out .= match ($char) {
                ',' => '،',
                ';' => '؛',
                '?' => '؟',
                default => $char,
            };
        }

        return $out;
    }

    /**
     * Pastikan tanda baca menempel ke kata ARABNYA, bukan ke tanda lain.
     *
     * Bila teks ditulis "تقدير  \":ممتاز مرتفع\"،" maka token pertama
     * kalimat adalah `":ممتاز` — huruf pertama yang terlihat adalah kutip,
     * bukan huruf Arab. Saat urutan kata dibalik, kutip itu ikut terlempar
     * ke ujung lain ("ممتاز:«" alih-alih "«ممتاز"). Di sini token dirapatkan:
     * tiap kata Arab dibuat selalu diawali dan diakhiri huruf Arab, lalu
     * tanda baca dikembalikan ke sisi yang benar.
     *
     * Tanda baca Latin diganti padanan Arab (kutip ganda → «…», koma →
     * koma Arab) sebelum penempatan, karena bentuk tanda itulah yang akan
     * dicetak.
     *
     * @param  array<int, string>  $words
     * @return array<int, string>
     */
    public static function attachPunctuation(array $words): array
    {
        $words = array_values(array_map(
            static fn (string $word) => self::arabicPunctuation($word),
            $words
        ));

        if (count($words) < 2) {
            return $words;
        }

        // Tanda baca yang menempel ke huruf Arab (di teks Arab tanda baca
        // berada di SISI KIRI kata, yaitu AWAL kata secara visual).
        $edge = ['،', '؛', '؟', '!', ':', '.'];

        // Kata Arab selalu diawali dan diakhiri huruf Arab. Tanda baca di
        // depan sebuah kata berasal dari kata sebelumnya ("تقدير" + ":ممتاز").
        $after = [];

        foreach ($words as $index => $word) {
            $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            // Tanda baca di depan kata menempel ke kata sebelumnya. Kutip
            // buka « tidak ikut pindah: ia mengawali kutipan, sedangkan tanda
            // di belakangnya (":«") tetap milik kata sesudahnya.
            $lead = '';
            while ($chars !== [] && in_array($chars[0], $edge, true)) {
                $lead .= array_shift($chars);
            }

            if (($chars[0] ?? null) === '«') {
                array_shift($chars);

                while ($chars !== [] && in_array($chars[0], $edge, true)) {
                    $lead .= array_shift($chars);
                }

                array_unshift($chars, '«');
            }

            $trail = '';
            while ($chars !== [] && in_array($chars[count($chars) - 1], $edge, true)) {
                $trail = array_pop($chars).$trail;
            }

            $words[$index] = implode('', $chars);

            if ($index === 0) {
                $words[$index] = $lead.$words[$index];
            } else {
                $after[$index - 1] = ($after[$index - 1] ?? '').$lead;
            }

            if ($trail !== '') {
                $after[$index] = ($after[$index] ?? '').$trail;
            }
        }

        foreach ($after as $index => $trail) {
            $words[$index] .= $trail;
        }

        // Kutip di sisi VISUAL (setelah urutan kata dibalik): pada teks Arab
        // awal kalimat berada di kanan, sehingga « dicetak di kanan dan »
        // di kiri. Karena tiap token dibalik menjadi kiri→kanan, sisi itu
        // bertukar — kutip dicerminkan agar tetap mengapit teks dengan benar.
        // Tanda baca lain (titik dua, koma) tidak dicerminkan.
        return array_map(
            static fn (string $word) => strtr($word, ['«' => '»', '»' => '«']),
            $words
        );
    }

    /**
     * Ubah teks Arab menjadi bentuk visual siap-render (shaping + susunan RTL).
     */
    public static function shape(string $text): string
    {
        if (! self::hasArabic($text)) {
            return $text;
        }

        return self::reverseClusters(self::applyContextualForms($text));
    }

    /**
     * HTML aman untuk Dompdf: segmen Arab dibungkus <span class="ar"> dengan
     * bentuk visual; teks Latin/angka tetap seperti aslinya.
     */
    public static function toHtml(?string $text, bool $nl2br = true): string
    {
        $text = (string) $text;

        if ($text === '') {
            return '';
        }

        $lines = preg_split("/\r\n|\r|\n/", $text) ?: [$text];
        $htmlLines = [];

        foreach ($lines as $line) {
            $htmlLines[] = self::lineToHtml($line);
        }

        return $nl2br ? implode('<br>', $htmlLines) : implode(' ', $htmlLines);
    }

    private static function lineToHtml(string $line): string
    {
        if ($line === '' || ! self::hasArabic($line)) {
            return e($line);
        }

        // Teks panjang (catatan wali) dibungkus Dompdf ke baris berikutnya di
        // POSISI KARAKTER, bukan di spasi. Bila seluruh baris dibalik utuh,
        // kata di ujung baris terpotong di tengah dan baris kedua melanjutkan
        // kata yang salah. Karena itu urutan dibalik per KATA: tiap kata utuh
        // dan tidak bisa terpecah saat dibungkus, sedangkan spasi antar-kata
        // tetap menjadi titik pembungkusan.
        $tokens = preg_split('/\s+/u', trim($line), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Tanda baca Latin diganti padanan Arab dan ditempelkan ke kata
        // Arabnya SEBELUM urutan kata dibalik, agar kutip/koma tidak
        // terlempar ke ujung lain kalimat.
        $tokens = array_reverse(self::attachPunctuation($tokens));

        $htmlTokens = [];
        foreach ($tokens as $token) {
            $htmlTokens[] = self::tokenToHtml($token);
        }

        return implode(' ', $htmlTokens);
    }

    /**
     * HTML untuk satu kata (tanpa spasi): segmen Arab di-shape, segmen
     * Latin/angka dibiarkan, tanda kurung dicerminkan.
     */
    private static function tokenToHtml(string $token): string
    {
        if ($token === '') {
            return '';
        }

        if (! self::hasArabic($token)) {
            return e(self::mirrorBrackets($token));
        }

        $out = '';
        foreach (self::splitSegments($token) as ['text' => $segment, 'arabic' => $isArabic]) {
            if ($segment === '') {
                continue;
            }

            $out .= $isArabic
                ? '<span class="ar">'.e(self::shape($segment)).'</span>'
                : e(self::mirrorBrackets($segment));
        }

        return $out;
    }

    /**
     * Cerminkan tanda kurung pada baris Arab.
     *
     * Saat urutan dibalik untuk RTL, "(" ikut pindah ke sisi kanan sehingga
     * tampil sebagai kurung tutup. Tanda kurung harus dicerminkan agar tetap
     * mengapit teks dengan benar: "(مجموع الحصص × الدرجات)".
     */
    private static function mirrorBrackets(string $text): string
    {
        return strtr($text, [
            '(' => ')',
            ')' => '(',
            '[' => ']',
            ']' => '[',
            '{' => '}',
            '}' => '{',
            '«' => '»',
            '»' => '«',
        ]);
    }

    /**
     * @return array<int, array{text: string, arabic: bool}>
     */
    private static function splitSegments(string $text): array
    {
        // Bentuk presentasi Arab (U+FB50–U+FEFF) juga harus di-shape: ia
        // sudah berupa huruf tersambung, tetapi urutan visualnya tetap
        // perlu dibalik dan penggantiannya (mis. lam-alef) tetap berlaku.
        if (preg_match('/[\x{FB50}-\x{FEFF}]/u', $text) === 1) {
            return [['text' => $text, 'arabic' => true]];
        }

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $segments = [];
        $current = '';
        $currentArabic = null;

        foreach ($chars as $char) {
            $isArabic = self::isArabicChar($char);

            if ($currentArabic === null || $isArabic === $currentArabic) {
                $current .= $char;
                $currentArabic = $isArabic;

                continue;
            }

            $segments[] = ['text' => $current, 'arabic' => (bool) $currentArabic];
            $current = $char;
            $currentArabic = $isArabic;
        }

        if ($current !== '') {
            $segments[] = ['text' => $current, 'arabic' => (bool) $currentArabic];
        }

        return $segments;
    }

    private static function isArabicChar(string $char): bool
    {
        $code = mb_ord($char, 'UTF-8');

        // Angka Arab-Indik (٠–٩ / ۰–۹) BUKAN huruf Arab: jangan di-shape
        // dan jangan dibalik urutannya. Angka tetap dibaca kiri→kanan.
        if (($code >= 0x0660 && $code <= 0x0669) || ($code >= 0x06F0 && $code <= 0x06F9)) {
            return false;
        }

        // Tanda baca Arab juga netral; biarkan di posisinya.
        if (in_array($code, [0x060C, 0x061B, 0x061F, 0x066A, 0x066B, 0x066C, 0x066D, 0x06D4], true)) {
            return false;
        }

        return ($code >= 0x0620 && $code <= 0x064A)
            || ($code >= 0x066E && $code <= 0x06D3)
            || $code === 0x06D5
            || ($code >= 0x06EE && $code <= 0x06EF)
            || ($code >= 0x06FA && $code <= 0x06FF)
            || ($code >= 0x0750 && $code <= 0x077F)
            || ($code >= 0xFB50 && $code <= 0xFDFF)
            || ($code >= 0xFE70 && $code <= 0xFEFF);
    }

    private static function applyContextualForms(string $text): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $codes = array_map(static fn (string $c) => mb_ord($c, 'UTF-8'), $chars);

        // Kata "الله" (lafal Allah): alif lam kedua menyatu menjadi lam
        // bertasydid. Alif pada "الله" TIDAK dicetak dan TIDAK dilebur
        // dengan lam pertama — bila dilebur, terbentuk ligatur lam-alef dan
        // huruf lam sesudahnya hilang ("الصلوات" → "لاة"). Karena itu alif
        // ini dicatat agar dilewati, bukan dijadikan lam-alef.
        $skip = [];
        $lamLamHeh = [];
        $out = [];
        $count = count($codes);

        for ($i = 0; $i < $count; $i++) {
            if (isset($skip[$i])) {
                continue;
            }

            if ($codes[$i] === 0x0627 && ($harakat = self::matchLamLamHeh($codes, $i)) !== null) {
                // Alif "الله" tidak dicetak. Bentuk lam-lam-heh dipilih saat
                // mencetak lam kedua (lihat blok di akhir).
                $skip[$i] = true;
                $lamLamHeh[$i + 2] = [
                    'harakat' => array_map(static fn (int $position) => $chars[$position], $harakat),
                ];

                continue;
            }

            // Lam-alef juga dibentuk saat harakat menempel di antaranya
            // ("الصَّلَاة"). Tanpa ini, alif memakai bentuk tunggal yang
            // bersambung ke belakang sehingga lam-alef tampil terbalik
            // ("لاة") dan harakatnya melayang di tempat lain.
            $lamAlef = self::matchLamAlef($codes, $i);

            if ($lamAlef !== null) {
                $out[] = mb_chr(self::lamAlefForm($lamAlef['alef'], self::previousJoins($codes, $i)), 'UTF-8');

                // Harakat di antara lam dan alif ikut ditempel pada gugus
                // ligatur: harakat alif (fathah "لَا") dan shadda lam
                // ("الصَّلَاة"). Bentuk ligatur lam-alef belum memuat harakat,
                // jadi tanpa ini tanda itu pindah ke huruf berikutnya.
                // Urutannya dibalik agar harakat menempel pada hurufnya
                // setelah gugus dibalik di akhir: shadda (milik lam, di
                // kanan) menjadi harakat pertama di memori.
                foreach (array_reverse($lamAlef['marks']) as $position) {
                    $out[count($out) - 1] .= $chars[$position];
                }

                // Alif madah/hamzah berdiri sendiri setelah lam: harakat
                // lam ("قُرْآن") tetap bisa ditempel di atas alif.
                if ($lamAlef['alef'] === 0x0622 || $lamAlef['alef'] === 0x0623) {
                    $out[] = mb_chr(self::FORMS[$lamAlef['alef']][0], 'UTF-8');
                }

                $i = $lamAlef['end'];

                continue;
            }

            $code = $codes[$i];

            if (in_array($code, self::TRANSPARENT, true)) {
                $out[] = $chars[$i];

                continue;
            }

            if (! isset(self::FORMS[$code])) {
                $out[] = $chars[$i];

                continue;
            }

            // Lam kedua pada "الله": alif tidak dicetak, lam memakai bentuk
            // presentasi lam final agar menyambung ke heh (lihat allahuLam).
            if (isset($lamLamHeh[$i])) {
                // Harakat menempel pada lam (huruf di kanan gugus): saat gugus
                // dibalik, urutannya ikut terbalik.
                $out[] = mb_chr(self::allahuLam(), 'UTF-8')
                    .implode('', $lamLamHeh[$i]['harakat']);

                continue;
            }

            $prevJoins = self::previousJoins($codes, $i);
            $nextJoins = self::nextJoins($codes, $i);

            // Lam yang diikuti alif (boleh diselingi harakat: "لَا",
            // "الصَّلَاة") selalu membentuk ligatur lam-alef. Pencarian ini
            // harus memakai matchLamAlef: tanpa itu alif tercetak sebagai
            // huruf sambung dan kata seperti "الصلاة" menjadi "لاة".
            $lamAlef = $code === 0x0644 ? self::matchLamAlef($codes, $i) : null;

            if ($lamAlef !== null) {
                $out[] = mb_chr(self::lamAlefForm($lamAlef['alef'], $prevJoins), 'UTF-8');

                foreach (array_reverse($lamAlef['marks']) as $position) {
                    $out[count($out) - 1] .= $chars[$position];
                }

                if ($lamAlef['alef'] === 0x0622 || $lamAlef['alef'] === 0x0623) {
                    $out[] = mb_chr(self::FORMS[$lamAlef['alef']][0], 'UTF-8');
                }

                $i = $lamAlef['end'];

                continue;
            }

            [$isolated, $final, $initial, $medial] = self::FORMS[$code];

            if ($prevJoins && $nextJoins && $medial !== null) {
                $out[] = mb_chr($medial, 'UTF-8');
            } elseif ($prevJoins && $final !== null) {
                $out[] = mb_chr($final, 'UTF-8');
            } elseif ($nextJoins && $initial !== null) {
                $out[] = mb_chr($initial, 'UTF-8');
            } else {
                $out[] = mb_chr($isolated, 'UTF-8');
            }
        }

        return implode('', $out);
    }

    /**
     * Bentuk lam kedua pada lafal "الله".
     *
     * Selalu bentuk presentasi lam final (U+FEDF). Bentuk itu terbukti
     * menyambung ke heh (U+FEEA) pada semua font rapor yang dipakai:
     * Times New Roman, Arial, Amiri, dan Noto Naskh — lihat uji render
     * tests/Feature/RaporPengaturanArabTest.php.
     *
     * Jangan memakai ligatur lam-alef (U+FEFB/U+FEFC) di sini: glyph itu
     * adalah lam-alef biasa, bukan lam yang menyambung ke heh. Memakainya
     * membuat "الله" terpecah menjadi "لا" + "ه" sehingga terbaca "لاه".
     */
    private static function allahuLam(): int
    {
        return 0xFEDF;
    }

    /**
     * Bentuk visual ligatur lam-alef untuk huruf alif tertentu.
     *
     * Alif madah (U+0622) dan alif hamzah (U+0623) bertumpuk dengan lam
     * sehingga harakat tidak bisa ditempel di atasnya: huruf itu dicetak
     * terpisah setelah lam-alef, mis. "القرآن" → "قر" + lam-alef + "آ".
     * Selain itu dipakai ligatur lam-alef bawaan (U+FEF5–U+FEFC).
     */
    private static function lamAlefForm(int $alef, bool $joinsBefore): int
    {
        if ($alef === 0x0622 || $alef === 0x0623) {
            return self::LAM_ALEF[$alef][$joinsBefore ? 1 : 0];
        }

        return self::LAM_ALEF[0x0627][$joinsBefore ? 1 : 0];
    }

    /**
     * Cari bentuk "الله": alif + lam + lam (+ harakat) + heh.
     *
     * Alif pada bentuk ini tidak dicetak: alif lam kedua melebur menjadi
     * lam bertasydid. Lam pertama tetap lam biasa yang menyambung ke belakang
     * bila ada huruf sebelum alif (mis. "لله" pada "الحمدلله").
     *
     * @param  array<int, int>  $codes
     * @return array<int, int>|null indeks harakat pada lam kedua
     */
    private static function matchLamLamHeh(array $codes, int $index): ?array
    {
        if (($codes[$index] ?? null) !== 0x0627 || ($codes[$index + 1] ?? null) !== 0x0644) {
            return null;
        }

        // Urutan: alif + lam pertama + lam kedua + harakat + heh. Harakat
        // menempel pada lam kedua ("اللَّه", "اللهُ"), bukan pada heh.
        if (($codes[$index + 2] ?? null) !== 0x0644) {
            return null;
        }

        $j = $index + 3;
        $harakat = [];

        while (isset($codes[$j]) && in_array($codes[$j], self::TRANSPARENT, true)) {
            $harakat[] = $j;
            $j++;
        }

        if (($codes[$j] ?? null) !== 0x0647) {
            return null;
        }

        return $harakat;
    }

    /**
     * Cari ligatur lam-alef yang dimulai pada $index (harus huruf lam).
     *
     * Alif boleh diikuti harakat sebelum lam kedua, mis. "الصَّلَاة" dan
     * "الْقُرْآن". Tanpa ligatur, alif memakai bentuk sambung dan harakatnya
     * berpindah ke huruf berikutnya. Harakat di antara lam dan alif
     * dikembalikan agar tetap ditempel pada gugus ligatur.
     *
     * Alif madah (U+0622, "آ") dan alif hamzah (U+0623, "أ") tidak
     * dilebur: huruf itu bertumpuk dengan lam sehingga harakat lam
     * ("قُرْآن") tidak bisa ditempel di atasnya. Keduanya dilaporkan
     * apa adanya agar dicetak terpisah setelah lam-alef.
     *
     * @param  array<int, int>  $codes
     * @return array{alef: int, marks: array<int, int>, end: int}|null
     *         alef: kode huruf alif; marks: indeks harakat di antara
     *         lam dan alif; end: indeks huruf alif
     */
    private static function matchLamAlef(array $codes, int $index): ?array
    {
        if (($codes[$index] ?? null) !== 0x0644) {
            return null;
        }

        $j = $index + 1;
        $marks = [];

        while (isset($codes[$j]) && in_array($codes[$j], self::TRANSPARENT, true)) {
            $marks[] = $j;
            $j++;
        }

        $alef = $codes[$j] ?? null;

        if (! in_array($alef, [0x0627, 0x0622, 0x0623], true)) {
            return null;
        }

        return ['alef' => $alef, 'marks' => $marks, 'end' => $j];
    }

    /**
     * @param  array<int, int>  $codes
     */
    private static function previousJoins(array $codes, int $index): bool
    {
        for ($j = $index - 1; $j >= 0; $j--) {
            if (in_array($codes[$j], self::TRANSPARENT, true)) {
                continue;
            }

            return in_array($codes[$j], self::DUAL_JOINING, true);
        }

        return false;
    }

    /**
     * @param  array<int, int>  $codes
     */
    private static function nextJoins(array $codes, int $index): bool
    {
        for ($j = $index + 1; $j < count($codes); $j++) {
            if (in_array($codes[$j], self::TRANSPARENT, true)) {
                continue;
            }

            return isset(self::FORMS[$codes[$j]]) || isset(self::LAM_ALEF[$codes[$j]]);
        }

        return false;
    }

    private static function reverseClusters(string $shaped): string
    {
        $chars = preg_split('//u', $shaped, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $clusters = [];
        $current = '';

        foreach ($chars as $char) {
            $code = mb_ord($char, 'UTF-8');

            if (in_array($code, self::TRANSPARENT, true) && $current !== '') {
                $current .= $char;

                continue;
            }

            if ($current !== '') {
                $clusters[] = $current;
            }
            $current = $char;
        }

        if ($current !== '') {
            $clusters[] = $current;
        }

        return implode('', array_reverse($clusters));
    }
}

<?php

namespace App\Support;

use App\Services\Ljk\LjkPdfFonts;

/**
 * Paragraf Arab untuk PDF (Dompdf) dengan baris yang dipenggal sendiri.
 *
 * Dompdf membungkus teks Arab di POSISI KARAKTER, bukan di spasi, dan
 * mengabaikan arah RTL. Untuk teks panjang (catatan wali) itu membuat kata
 * terpotong dan urutan baris tertukar. Karena itu paragraf disusun di sini:
 *
 *  1. Dipecah per kalimat (urutan kalimat tidak boleh ikut dibalik).
 *  2. Tiap kalimat dipecah menjadi baris berdasarkan lebar UKUR glyph Arab
 *     yang benar-benar dicetak (presentation form hasil ArabicText::shape),
 *     bukan jumlah karakter.
 *  3. Baris pertama mulai dari KANAN: diisi kata-kata awal kalimat sampai
 *     kolom penuh, baris berikutnya melanjutkan. Hasil tiap baris sudah
 *     dalam urutan visual (kiri→kanan) sehingga Dompdf tinggal menggambar.
 *  4. Hasil akhir dibungkus <div> berlebar tetap agar Dompdf tidak pernah
 *     membungkus ulang.
 */
final class ArabicParagraph
{
    /**
     * HTML paragraf Arab yang sudah dipenggal per baris.
     *
     * @param  string  $text  teks asli (boleh multi-baris, akan dirapikan)
     * @param  float  $widthMm  lebar isi kolom yang tersedia (mm)
     * @param  float  $fontPt  ukuran font cetak (pt)
     * @param  bool  $center  teks pendek yang dipenggal per baris tanpa
     *                        pemecahan kalimat, rata tengah (judul kolom)
     */
    public static function html(?string $text, float $widthMm, float $fontPt, bool $center = false): string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return '';
        }

        if (! ArabicText::hasArabic($text) || $widthMm <= 0) {
            // Tanpa Arab (atau tanpa lebar): biarkan pembungkus teks biasa.
            return nl2br(e($text));
        }

        $lines = [];

        foreach (preg_split("/\r\n|\r|\n/", $text) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            // Satu baris utuh: dipakai untuk label pendek (judul kolom) yang
            // memang harus penggal per baris, bukan mengalir sebagai kalimat.
            if ($center) {
                foreach (self::wrapSentence($paragraph, $widthMm, $fontPt) as $line) {
                    $lines[] = $line;
                }

                continue;
            }

            foreach (self::splitSentences($paragraph) as $sentence) {
                // Urutan baris TIDAK dibalik: satu kalimat = satu blok, dan
                // baris-barisnya tetap dari atas (awal kalimat) ke bawah.
                $lines[] = implode('', self::wrapSentence($sentence, $widthMm, $fontPt));
            }
        }

        if ($lines === []) {
            return '';
        }

        $style = 'width: '.round($widthMm, 2).'mm; text-align: '.($center ? 'center' : 'right').';';

        return '<div class="ar-paragraph" style="'.$style.'">'.implode('', $lines).'</div>';
    }

    /**
     * Pecah paragraf menjadi kalimat utuh; tanda penutup tetap menempel.
     *
     * @return array<int, string>
     */
    private static function splitSentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?؟۔])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn ($p) => $p !== ''));
    }

    /**
     * Susun satu kalimat menjadi baris-baris visual (kiri→kanan).
     *
     * @return array<int, string>
     */
    private static function wrapSentence(string $sentence, float $widthMm, float $fontPt): array
    {
        // Tanda baca penutup di ujung kalimat dipisah dulu: saat urutan kata
        // dibalik, tanda itu harus tetap di ujung KIRI baris terakhir — bukan
        // ikut menempel di belakang kata yang kini berada di paling kiri.
        $closing = '';

        while ($sentence !== '' && preg_match('/[,.:،؛؟!؛]$/u', $sentence, $m)) {
            $closing = $m[0].$closing;
            $sentence = rtrim(mb_substr($sentence, 0, mb_strlen($sentence) - 1));
        }

        // Satuan = kata + tanda baca yang menempel padanya. Tanda baca tidak
        // boleh berdiri sendiri, karena saat urutan dibalik ia harus tetap di
        // sisi kiri kata aslinya.
        $words = preg_split('/\s+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return [];
        }

        // Tanda baca Latin → Arab, lalu ditempelkan ke kata Arabnya, agar
        // kutip/koma tidak terlempar ke ujung lain baris saat urutan kata
        // dibalik. $closing ikut diganti padanannya.
        $words = ArabicText::attachPunctuation($words);
        $closing = ArabicText::arabicPunctuation($closing);

        $spaceMm = self::widthMm(' ', $fontPt);
        $widths = array_map(fn (string $word) => self::widthMm($word, $fontPt), $words);
        // Baris dikumpulkan dari kata AWAL kalimat (paling kanan) ke kiri.
        $rows = [];
        $current = [];
        $currentMm = 0.0;

        foreach ($words as $index => $word) {
            $wordMm = $widths[$index];
            $extra = $current === [] ? $wordMm : $spaceMm + $wordMm;

            if ($current !== [] && $currentMm + $extra > $widthMm) {
                $rows[] = $current;
                $current = [];
                $currentMm = 0.0;
                $extra = $wordMm;
            }

            $current[] = $index;
            $currentMm += $extra;
        }

        if ($current !== []) {
            $rows[] = $current;
        }

        // Tiap baris: balik urutan kata menjadi visual kiri→kanan, lalu
        // shape + span per kata seperti jalur teks Arab lain di aplikasi.
        // Tanda baca Latin diganti padanan Arab sebelum shaping, sehingga
        // kutip/koma tidak tercetak terbalik di dalam baris Arab.
        $htmlLines = [];

        foreach ($rows as $row) {
            $tokens = [];

            foreach (array_reverse($row) as $index) {
                $tokens[] = '<span class="ar">'.e(ArabicText::shape($words[$index])).'</span>';
            }

            // Baris diakhiri <br> tanpa spasi di sekitarnya. Spasi sebelum
            // <br> membuat Dompdf masih menganggap baris pendek bisa memuat
            // kata berikutnya sehingga baris tergabung dan urutannya tertukar.
            $htmlLines[] = implode(' ', $tokens).'<br>';
        }

        // Tanda penutup menempel di akhir baris terakhir (sisi kirinya) —
        // tanpa spasi, agar tidak menjadi kata tersendiri.
        $last = array_key_last($htmlLines);
        $htmlLines[$last] = rtrim(substr($htmlLines[$last], 0, -4))
            .e($closing).'<br>';

        return $htmlLines;
    }

    /**
     * Lebar cetak teks (mm) memakai font Arab yang dipakai Dompdf.
     *
     * Diukur setelah shaping karena bentuk sambung jauh lebih sempit dari
     * huruf dasarnya. Bila GD/TTF tidak tersedia, dipakai perkiraan kasar.
     */
    private static function widthMm(string $text, float $fontPt): float
    {
        $path = LjkPdfFonts::arabicFontPath() ?? (LjkPdfFonts::faces()['normal'] ?? null);
        $shaped = ArabicText::shape($text);

        if ($path && is_file($path) && function_exists('imagettfbbox')) {
            $size = max(1.0, $fontPt * 96 / 72);
            $box = @imagettfbbox($size, 0, $path, $shaped);

            if ($box) {
                return abs($box[2] - $box[0]) * 25.4 / 96;
            }
        }

        // Perkiraan: rata-rata glyph sambung ≈ 0,45 em.
        return mb_strlen($shaped) * $fontPt * 0.45 * 25.4 / 72;
    }
}

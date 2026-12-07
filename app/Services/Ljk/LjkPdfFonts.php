<?php

declare(strict_types=1);

namespace App\Services\Ljk;

use App\Authorization\ValueObjects\OrganizationContext;
use App\Models\RaporDistributionSetting;
use Dompdf\Options;
use FontLib\Font;
use Illuminate\Support\Facades\Cache;

/**
 * Resolusi font PDF LJK.
 *
 * Prioritas: **Cambria** (bila berkas TTF disediakan sekolah/server) →
 * **Caladea** (metrik kompatibel dengan Cambria, lisensi terbuka) →
 * **DejaVu Serif** (bawaan Dompdf, selalu tersedia) — sehingga seluruh PDF
 * LJK konsisten serif meski Cambria berlisensi belum dipasang.
 *
 * Menaruh berkas font (salah satu):
 *   storage/app/fonts/Cambria.ttf (+ -Bold, -Italic, -BoldItalic)
 *   storage/app/fonts/Caladea-Regular.ttf (+ -Bold, -Italic, -BoldItalic)
 *   atau paket sistem: fonts-crosextra-caladea (Linux) / /Library/Fonts (macOS)
 */
final class LjkPdfFonts
{
    /** @var array<string, string>|null cache hasil pemindaian */
    private static ?array $cache = null;

    /**
     * Ambang minimal cakupan bentuk presentasi Arab agar font layak dipakai
     * Dompdf. Rentang U+FB50–U+FEFC berisi 941 codepoint; naskah Arab umum
     * memakai sekitar 700 di antaranya. Font di bawah 60% akan mencetak kotak
     * kosong untuk banyak huruf (mis. "Traditional Arabic" Glyph Systems 1996
     * hanya 243 codepoint = 26%, sehingga hampir seluruh naskah jadi kotak).
     */
    private const MIN_PRESENTATION_COVERAGE = 600;

    /**
     * Batas ukuran berkas font Arab. Dompdf membangun tabel glyph penuh saat
     * menyematkan font; berkas di atas batas ini gagal disematkan dan seluruh
     * teks Arab tercetak sebagai "?" (kasus "Arial Unicode.ttf", 23 MB).
     * Font Arab naskah normal berada di bawah 1 MB.
     */
    private const MAX_FONT_BYTES = 8 * 1024 * 1024;

    /**
     * Pola nama berkas font Arab yang dikenali. Ditambah dari waktu ke waktu
     * agar naskah tidak terpaku pada satu keluarga font saja.
     */
    private const ARABIC_NAME_PATTERN = '/amiri|scheherazade|kfgqpc|naskh|arabic|lateef|geeza|nile|thabit|sakkal|majalla|shafigh|niloofar|riyaz|zar|noto|tajawal|almarai|cairo|changa|el-messiri|elmessiri|harmattan|jomhuria|kufi|nadeem|baghdad|diwan|deco|al\b|ae_|traditional|simpo|lotus|mcs\s*|sultan|andalus|simplified|mudir|mitral|yermia|sindibad|farah|dubai|asan|markazi|rabar|vazir|sahel|times\s*new\s*roman|timesnr/i';

    /**
     * Konfigurasi Dompdf: cache metrik font wajib writable agar font baru
     * (Cambria/Caladea/DejaVu Serif) dapat didaftarkan saat render.
     */
    public static function configure(Options $options): void
    {
        $cacheDir = (string) config('ljk.pdf.fonts.cache', storage_path('app/dompdf/fonts'));

        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }

        $options->setFontCache($cacheDir);
        $options->setChroot(base_path());
        $options->setIsFontSubsettingEnabled(true);
    }

    /**
     * Berkas font per slot (normal/bold/italic/bolditalic) — hasil pemindaian.
     *
     * @return array<string, string>
     */
    public static function faces(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $found = ['normal' => null, 'bold' => null, 'italic' => null, 'bolditalic' => null];

        foreach (self::candidateFiles() as $path) {
            $slot = self::slotFor(basename($path));
            if ($slot === null) {
                continue;
            }

            $isCambria = str_contains(mb_strtolower(basename($path)), 'cambria');

            // Cambria diprioritaskan atas Caladea.
            if ($found[$slot] === null || ($isCambria && ! str_contains(mb_strtolower(basename($found[$slot])), 'cambria'))) {
                $found[$slot] = $path;
            }
        }

        return self::$cache = array_filter($found, static fn ($p) => $p !== null);
    }

    /**
     * @return array<int, string> path absolut berkas kandidat
     */
    private static function candidateFiles(): array
    {
        $files = [];

        foreach ((array) config('ljk.pdf.fonts.paths', []) as $dir) {
            if (! is_string($dir) || ! is_dir($dir)) {
                continue;
            }

            foreach (self::filesIn($dir) as $file) {
                if (preg_match('/cambria|caladea/i', basename($file))) {
                    $files[] = $file;
                }
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * Tentukan slot font dari nama berkas.
     */
    private static function slotFor(string $filename): ?string
    {
        $name = mb_strtolower($filename);

        if (! preg_match('/cambria|caladea/i', $name)) {
            return null;
        }

        $bold = str_contains($name, 'bold');
        $italic = str_contains($name, 'italic') || str_contains($name, 'oblique');

        return match (true) {
            $bold && $italic => 'bolditalic',
            $bold => 'bold',
            $italic => 'italic',
            default => 'normal',
        };
    }

    /**
     * CSS @font-face untuk berkas yang ditemukan ('' bila tidak ada).
     */
    public static function faceCss(): string
    {
        $faces = self::faces();

        if ($faces === []) {
            return '';
        }

        $family = (string) config('ljk.pdf.fonts.family', 'LJK-Cambria');
        $styles = [
            'normal' => 'font-weight: normal; font-style: normal;',
            'bold' => 'font-weight: bold; font-style: normal;',
            'italic' => 'font-weight: normal; font-style: italic;',
            'bolditalic' => 'font-weight: bold; font-style: italic;',
        ];

        $css = '';
        foreach ($faces as $slot => $path) {
            $css .= "@font-face { font-family: '{$family}'; src: url('file://".$path."') format('truetype'); ".$styles[$slot]." }\n";
        }

        // Bila hanya ada satu berkas (umumnya normal), tetap sediakan varian tebal
        // agar judul tidak jatuh ke font lain.
        if (! isset($faces['bold']) && isset($faces['normal'])) {
            $css .= "@font-face { font-family: '{$family}'; src: url('file://".$faces['normal']."') format('truetype'); font-weight: bold; font-style: normal; }\n";
        }

        return $css;
    }

    /**
     * Stack font-family untuk seluruh PDF LJK.
     */
    public static function stack(): string
    {
        $family = (string) config('ljk.pdf.fonts.family', 'LJK-Cambria');

        if (self::faces() !== []) {
            return "'{$family}', Cambria, Caladea, 'DejaVu Serif', serif";
        }

        // Tanpa berkas Cambria: Cambria/Caladea bila terpasang di sistem,
        // selebihnya serif bawaan Dompdf (keduanya didaftarkan Dompdf bila ada).
        return "Cambria, Caladea, 'DejaVu Serif', serif";
    }

    /**
     * Berkas font Arab terdaftar: ['normal' => path, 'bold' => path].
     *
     * @var array{normal: ?string, bold: ?string}|null
     */
    private static ?array $arabicFaces = null;

    /**
     * Pilihan font Arab eksplisit dari pengaturan rapor
     * (lihat RaporDistributionSetting::arabicFontOptions()).
     */
    private static ?string $arabicPreference = null;

    /**
     * Pola nama berkas untuk setiap pilihan font Arab.
     *
     * @var array<string, string>
     */
    private const ARABIC_PREFERENCE_PATTERNS = [
        'amiri' => '/amiri/i',
        'noto-naskh' => '/noto\s*naskh/i',
        'lateef' => '/lateef/i',
        // "Arial Unicode" sengaja tidak dipilih: berkasnya 22 MB dan gagal
        // disematkan Dompdf. Yang dipakai Arial biasa (cakupan bentuk 263).
        'arial' => '/arial(?!\s*unicode)/i',
        'times-new-roman' => '/times(\s|_|-)*new(\s|_|-)*roman|timesnr/i',
    ];

    /**
     * Font pengganti bila berkas pilihan tidak lolos syarat bentuk presentasi.
     *
     * Lateef (SIL) tidak memuat blok Arabic Presentation Forms-B — hanya huruf
     * dasar + fitur OpenType GSUB. Dompdf tidak punya mesin OpenType, jadi
     * naskah Arab akan tampil kotak bila berkas itu dipakai langsung. Noto
     * Naskh dipilih sebagai pengganti karena gaya naskh-nya paling dekat.
     *
     * @var array<string, string>
     */
    private const ARABIC_FALLBACK = [
        'lateef' => 'noto-naskh',
    ];

    /**
     * Paksa font Arab tertentu untuk render berikutnya. Null = otomatis.
     */
    public static function useArabicFont(?string $id): void
    {
        $id = strtolower(trim((string) $id));

        self::$arabicPreference = $id === '' ? null : $id;
        self::$arabicFaces = null;
    }

    /**
     * Font Arab untuk rapor satu sekolah. Null = belum diatur.
     */
    public static function schoolArabicFont(?string $schoolId): ?string
    {
        if (! filled($schoolId)) {
            return null;
        }

        $value = RaporDistributionSetting::query()
            ->where('school_id', $schoolId)
            ->whereNotNull('arabic_font')
            ->orderByDesc('updated_at')
            ->value('arabic_font');

        return filled($value) ? strtolower((string) $value) : null;
    }

    /**
     * Font Arab pilihan sekolah (pengaturan rapor). Null bila belum ada
     * pengaturan — dipakai urutan preferensi bawaan.
     */
    private static function preferredArabicFont(): ?string
    {
        $schoolId = null;

        try {
            $schoolId = app(OrganizationContext::class)->schoolId;
        } catch (\Throwable) {
            // Di luar request (CLI, antrean) konteks sekolah bisa kosong.
        }

        return self::schoolArabicFont($schoolId);
    }

    /**
     * @return array{normal: ?string, bold: ?string}
     */
    public static function arabicFaces(): array
    {
        if (self::$arabicFaces !== null) {
            return self::$arabicFaces;
        }

        // Font pilihan pengaturan rapor selalu dihormati; urutan preferensi
        // hanya dipakai bila pengaturan tidak memilih font tertentu.
        self::$arabicPreference ??= self::preferredArabicFont();

        $candidates = [];
        $forcedPattern = self::ARABIC_PREFERENCE_PATTERNS[self::$arabicPreference ?? ''] ?? null;

        foreach ((array) config('ljk.pdf.fonts.arabic_paths', []) as $dir) {
            if (! is_string($dir) || ! is_dir($dir)) {
                continue;
            }

            foreach (self::filesIn($dir) as $file) {
                $name = basename($file);

                if (! preg_match(self::ARABIC_NAME_PATTERN, $name)) {
                    continue;
                }

                // Font pilihan eksplisit boleh dipakai meski cakupan bentuk
                // presentasinya tidak selengkap Amiri. Arial hanya memuat 263
                // bentuk; sisanya diambil dari DejaVu Sans lewat stack font.
                // Batas 200 menjaga font yang benar-benar tidak layak (Lateef:
                // 4 bentuk) tetap diganti font lain.
                $isForced = $forcedPattern !== null && preg_match($forcedPattern, $name) === 1;

                if (self::hasArabicPresentationForms($file)
                    || ($isForced && self::presentationFormCoverage($file) >= 200)) {
                    $candidates[] = $file;
                }
            }
        }

        if ($candidates === []) {
            return self::$arabicFaces = ['normal' => null, 'bold' => null];
        }

        $preferred = (array) config('ljk.pdf.fonts.arabic_preferred', []);

        // Pengaturan rapor bisa memaksa satu keluarga font. Saat dipaksa,
        // berkas keluarga itu saja yang boleh dipakai (urutan preferensi
        // bawaan diabaikan) supaya tidak terselip font lain — mis. Noto
        // Naskh menang atas Amiri hanya karena kata "naskh" lebih awal di
        // daftar preferensi. Bila berkasnya tidak ada, kembali ke otomatis.
        $forced = self::ARABIC_PREFERENCE_PATTERNS[self::$arabicPreference ?? ''] ?? null;

        if ($forced !== null) {
            $matched = array_values(array_filter(
                $candidates,
                static fn (string $file) => preg_match($forced, basename($file)) === 1
            ));

            // Berkas pilihan tidak ada / tidak layak untuk Dompdf. Pakai font
            // pengganti yang masih memuat bentuk presentasi Arab agar teks
            // tidak tercetak sebagai kotak.
            if ($matched === [] && isset(self::ARABIC_FALLBACK[self::$arabicPreference ?? ''])) {
                $fallback = self::ARABIC_FALLBACK[self::$arabicPreference];
                $forced = self::ARABIC_PREFERENCE_PATTERNS[$fallback] ?? null;
                $matched = $forced === null ? [] : array_values(array_filter(
                    $candidates,
                    static fn (string $file) => preg_match($forced, basename($file)) === 1
                ));
            }

            if ($matched !== []) {
                $candidates = $matched;
                $preferred = array_map(
                    static fn (string $file) => mb_strtolower(pathinfo($file, PATHINFO_FILENAME)),
                    $matched
                );
            }
        }

        usort($candidates, function (string $a, string $b) use ($preferred) {
            $score = function (string $file) use ($preferred): int {
                $name = mb_strtolower(basename($file));
                foreach ($preferred as $i => $needle) {
                    if ($needle !== '' && str_contains($name, mb_strtolower((string) $needle))) {
                        return $i;
                    }
                }

                return count($preferred) + 1;
            };

            return $score($a) <=> $score($b) ?: strcmp($a, $b);
        });

        $normal = null;
        $bold = null;

        foreach ($candidates as $file) {
            $name = mb_strtolower(basename($file));
            $isBold = str_contains($name, 'bold');
            $isItalic = str_contains($name, 'italic') || str_contains($name, 'oblique');

            if (! $isItalic && ! $isBold && $normal === null) {
                $normal = $file;
            }
            if (! $isItalic && $isBold && $bold === null) {
                $bold = $file;
            }
        }

        // Bila pengaturan meminta satu keluarga font, jangan biarkan varian
        // tebal dari keluarga lain menyelip (mis. Amiri-Bold saat memilih
        // Noto Naskh yang hanya punya satu berkas).
        $forced = self::ARABIC_PREFERENCE_PATTERNS[self::$arabicPreference ?? ''] ?? null;

        if ($forced !== null && $normal !== null && preg_match($forced, basename($normal)) === 1) {
            if ($bold !== null && preg_match($forced, basename($bold)) !== 1) {
                $bold = null;
            }

            $candidates = array_values(array_filter(
                $candidates,
                static fn (string $file) => preg_match($forced, basename($file)) === 1
            ));
        }

        $normal ??= $candidates[0];
        $bold ??= $normal;

        // Normal & bold HARUS satu keluarga font. Bila berbeda, harakat dan
        // bentuk huruf berubah di tengah naskah (teks tebal memakai metrik
        // font lain). Bila pasangan sepadan tidak ada, pakai satu file untuk
        // keduanya agar bentuk huruf tetap seragam.
        if (! self::sameFontFamily($normal, $bold)) {
            $family = self::fontFamilyStem($normal);
            $paired = null;

            foreach ($candidates as $file) {
                if (str_contains(mb_strtolower(basename($file)), 'bold')
                    && self::fontFamilyStem($file) === $family) {
                    $paired = $file;

                    break;
                }
            }

            $bold = $paired ?? $normal;
        }

        return self::$arabicFaces = ['normal' => $normal, 'bold' => $bold];
    }

    /**
     * Nama keluarga font tanpa penanda tebal/miring, mis. "Amiri-Bold.ttf"
     * dan "Amiri-Regular.ttf" sama-sama menjadi "amiri".
     */
    private static function fontFamilyStem(string $path): string
    {
        $stem = mb_strtolower(pathinfo($path, PATHINFO_FILENAME));
        $stem = preg_replace('/[-_ ]?(bold|regular|normal|italic|oblique|light|medium|semibold|black|thin)+$/i', '', $stem) ?? $stem;

        return trim($stem, '-_ ');
    }

    private static function sameFontFamily(string $a, string $b): bool
    {
        return self::fontFamilyStem($a) === self::fontFamilyStem($b);
    }

    /**
     * Font Arab utama (varian Regular).
     */
    public static function arabicFontPath(): ?string
    {
        return self::arabicFaces()['normal'];
    }

    /**
     * @font-face untuk font Arab terdaftar (normal + bold).
     */
    public static function arabicFaceCss(): string
    {
        $faces = self::arabicFaces();
        $normal = $faces['normal'];
        $bold = $faces['bold'];

        if ($normal === null) {
            return '';
        }

        $css = "@font-face { font-family: 'LJK-Arabic'; src: url('file://".$normal."') format('truetype'); font-weight: normal; font-style: normal; }\n";

        // Varian tebal: berkas tebal sekeluarga bila ada, selain itu berkas
        // yang sama. Tanpa entri tebal, teks tebal jatuh ke font Latin
        // (Times) dan huruf Arabnya hilang.
        $boldFile = $bold ?? $normal;
        $css .= "@font-face { font-family: 'LJK-Arabic'; src: url('file://".$boldFile."') format('truetype'); font-weight: bold; font-style: normal; }\n";

        return $css;
    }

    /**
     * Stack font untuk teks Arab.
     *
     * Bila berkas font Arab terdaftar di `arabic_paths`, keluarga itulah yang
     * dipakai. Selebihnya dipakai daftar cadangan yang mencakup font Arab
     * umum di Windows/macOS/Linux; Dompdf akan memakai yang bisa dimuat.
     */
    public static function arabicStack(): string
    {
        if (self::arabicFontPath() !== null) {
            return "'LJK-Arabic', 'DejaVu Sans', sans-serif";
        }

        // Cadangan terurut: font Arab sistem lebih dulu, DejaVu Sans (bawaan
        // Dompdf, selalu tersedia) sebagai jaring pengaman terakhir.
        $fallbacks = [
            'Amiri', 'Scheherazade New', 'Scheherazade', 'KFGQPC Uthmanic Script HAFS',
            'Noto Naskh Arabic', 'Noto Sans Arabic', 'Traditional Arabic', 'Simplified Arabic',
            'Arabic Typesetting', 'Sakkal Majalla', 'Microsoft Uighur', 'Tahoma',
            'Geeza Pro', 'Al Bayan', 'Baghdad', 'Nadeem', 'Diwan Kufi', 'DecoType Naskh',
            'Al Nile', 'Farah', 'Dubai', 'Cairo', 'Tajawal', 'Almarai',
            'DejaVu Sans',
        ];

        return "'".implode("', '", $fallbacks)."', sans-serif";
    }

    /**
     * Cek apakah berkas font memuat bentuk presentasi Arab (ctx: U+FEE0/U+FEFB).
     *
     * Cakupan cmap saja tidak cukup: Dompdf membangun tabel glyph sendiri saat
     * menyematkan font. Berkas yang terlalu besar gagal disematkan dan
     * Dompdf diam-diam mengganti seluruh teks Arab dengan "?" — persis yang
     * terjadi pada "Arial Unicode.ttf" (23 MB, cakupan 790, tetapi tidak
     * dapat disematkan). Karena itu ukuran berkas juga dibatasi.
     */
    public static function hasArabicPresentationForms(string $ttfPath): bool
    {
        // filesize() pada symlink mengembalikan ukuran tautan (puluhan byte),
        // bukan berkas aslinya. Resolve dulu agar batas ukuran benar-benar
        // menolak font raksasa seperti "Arial Unicode.ttf" (22 MB).
        $size = @filesize(realpath($ttfPath) ?: $ttfPath);

        if ($size !== false && $size > self::MAX_FONT_BYTES) {
            return false;
        }

        return self::presentationFormCoverage($ttfPath) >= self::MIN_PRESENTATION_COVERAGE;
    }

    /**
     * Jumlah codepoint bentuk presentasi Arab (U+FB50–U+FEFC) yang benar-benar
     * dipetakan font ini.
     *
     * Pipeline cetak membalik teks ke bentuk presentasi sebelum diserahkan ke
     * Dompdf (Dompdf tidak punya mesin shaping). Font yang hanya memuat
     * sebagian kecil bentuk itu akan mencetak KOTAK kosong untuk huruf yang
     * tidak ada — persis yang terjadi pada "Traditional Arabic" versi
     * Glyph Systems 1996 yang cuma memuat 243 dari 941 codepoint.
     *
     * Karena itu kelayakan font diukur dari CAKUPAN, bukan dari ada-tidaknya
     * dua codepoint sampel.
     */
    public static function presentationFormCoverage(string $ttfPath): int
    {
        try {
            return (int) Cache::rememberForever(
                'ljk:arabic-forms-count:'.sha1($ttfPath.':'.@filemtime($ttfPath)),
                function () use ($ttfPath) {
                    $font = Font::load($ttfPath);
                    $font->parse();
                    $map = $font->getUnicodeCharMap();

                    $n = 0;
                    for ($cp = 0xFB50; $cp <= 0xFEFC; $cp++) {
                        if (isset($map[$cp])) {
                            $n++;
                        }
                    }

                    return $n;
                }
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return array<int, string>
     */
    private static function filesIn(string $dir): array
    {
        $files = [];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            $limit = 0;
            foreach ($iterator as $file) {
                if ($limit++ > 400) {
                    break;
                }
                if ($file instanceof \SplFileInfo && $file->isFile() && preg_match('/\.(ttf|otf|ttc)$/i', $file->getFilename())) {
                    $files[] = $file->getPathname();
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $files;
    }

    /**
     * Apakah font Cambria/Caladea tersedia (bukan font pengganti serif bawaan).
     */
    public static function hasCambria(): bool
    {
        $faces = self::faces();

        if ($faces === []) {
            return false;
        }

        $name = mb_strtolower((string) ($faces['normal'] ?? ''));

        return str_contains($name, 'cambria') || str_contains($name, 'caladea');
    }

    /**
     * Faktor skala ukuran font agar setara Cambria pada pt yang sama.
     */
    public static function sizeScale(): float
    {
        return self::hasCambria() ? 1.0 : (float) config('ljk.soal.font_size_fallback_scale', 0.9);
    }

    /**
     * Label font Arab aktif (untuk keterangan di UI).
     */
    public static function arabicFontLabel(): string
    {
        $file = self::arabicFontPath();

        return $file !== null
            ? pathinfo((string) $file, PATHINFO_FILENAME).' (font Arab terpasang)'
            : 'DejaVu Sans (bawaan Dompdf)';
    }

    /**
     * Label font aktif untuk keterangan di UI.
     */
    public static function activeLabel(): string
    {
        $faces = self::faces();

        if ($faces === []) {
            return 'DejaVu Serif (Cambria/Caladea belum dipasang)';
        }

        return str_contains(mb_strtolower($faces['normal']), 'cambria')
            ? 'Cambria (dari berkas sekolah)'
            : 'Caladea — metrik Cambria (lisensi terbuka)';
    }

    /**
     * Petunjuk pemasangan font untuk UI.
     */
    public static function installHint(): string
    {
        return 'Letakkan Cambria.ttf/Cambria-Bold.ttf (atau Caladea-*.ttf) di storage/app/fonts/ agar PDF memakai font Cambria.';
    }
}

<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Satu sumber kebenaran untuk urutan daftar santri.
 *
 * Bawaan sekolah disimpan di system_settings, sedangkan setiap halaman daftar
 * boleh membatalkannya sesaat lewat query `?sort=`. Karena semua modul memakai
 * scope ini, urutan santri tidak akan berbeda-beda antar halaman.
 */
class StudentOrder
{
    public const NAME = 'name';

    public const NIS = 'nis';

    /** Urutan yang boleh dipakai; nilai lain diabaikan dan kembali ke bawaan. */
    public const ALLOWED = [self::NAME, self::NIS];

    /** Parameter query untuk membatalkan bawaan sekolah di satu halaman. */
    public const QUERY_KEY = 'sort';

    /** Parameter query arah urutan: asc (bawaan) atau desc. */
    public const DIRECTION_KEY = 'sort_dir';

    public const ASC = 'asc';

    public const DESC = 'desc';

    /** Huruf beraksen → huruf dasar, dipakai PHP (strtr) dan SQL (REPLACE). */
    private const ACCENT_MAP = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
    ];

    // ── Pengaturan bawaan per sekolah ───────────────────────────────

    public static function settingKey(?string $schoolId): string
    {
        return 'student_sort_order:'.($schoolId ?: 'default');
    }

    public static function defaultFor(?string $schoolId): string
    {
        $value = SystemSetting::get(self::settingKey($schoolId));

        // Bawaan aplikasi: urut NIS. Daftar santri di seluruh modul mengikuti
        // nomor induk agar sejalan dengan buku induk dan rekap administrasi.
        return self::isAllowed($value) ? $value : self::NIS;
    }

    public static function saveDefault(?string $schoolId, string $order): void
    {
        if (! self::isAllowed($order) || ! $schoolId) {
            return;
        }

        SystemSetting::set(self::settingKey($schoolId), $order, 'students');
    }

    // ── Penyelesaian urutan yang berlaku di sebuah request ──────────

    /**
     * Urutan efektif: `?sort=` pada request → bawaan sekolah → NIS.
     */
    public static function resolve(?Request $request, ?string $schoolId): string
    {
        $fromQuery = $request?->query(self::QUERY_KEY);

        if (self::isAllowed($fromQuery)) {
            return $fromQuery;
        }

        return self::defaultFor($schoolId);
    }

    /**
     * Arah urutan efektif dari request; nilai lain kembali ke menaik.
     */
    public static function resolveDirection(?Request $request): string
    {
        return $request?->query(self::DIRECTION_KEY) === self::DESC ? self::DESC : self::ASC;
    }

    /**
     * Urutan efektif untuk daftar santri milik sebuah rombel/sekolah.
     *
     * Halaman nilai (leger, buku nilai, tahfidz) selalu dibuka dari rombel,
     * jadi bawaannya memakai sekolah rombel itu — bukan sekolah konteks
     * login, yang bisa berbeda saat pimpinan memantau unit lain.
     */
    public static function resolveFor(?Request $request, ?string $schoolId): string
    {
        return self::resolve($request, $schoolId);
    }

    public static function isDirection(mixed $value): bool
    {
        return in_array($value, [self::ASC, self::DESC], true);
    }

    public static function isAllowed(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::ALLOWED, true);
    }

    public static function options(): array
    {
        return [
            self::NIS => 'NIS (kecil ke besar)',
            self::NAME => 'Nama (A–Z)',
        ];
    }

    public static function label(string $order): string
    {
        return self::options()[$order] ?? self::options()[self::NIS];
    }

    // ── Penerapan ke query ──────────────────────────────────────────

    /**
     * Terapkan urutan ke query santri.
     *
     * Urutan NIS memakai angka, bukan teks: NIS di sistem ini panjangnya
     * campur (4–18 karakter), sehingga pengurutan teks menaruh "10" sebelum
     * "9". Santri tanpa NIS diletakkan paling akhir, lalu diurutkan nama.
     */
    public static function apply(Builder $query, ?string $order = null, ?string $direction = null): Builder
    {
        $order = self::isAllowed($order) ? $order : self::NIS;
        $direction = self::isDirection($direction) ? $direction : self::ASC;

        if ($order === self::NIS) {
            return self::applyNisOrder($query, $direction);
        }

        $name = $query->getModel()->qualifyColumn('name');

        return $query->orderByRaw(
            self::nameSortKeySql($name, $query->getConnection()->getDriverName()).' '.$direction
        );
    }

    /**
     * Urutkan koleksi yang sudah terlanjur diambil dari database
     * (mis. baris penghuni asrama) dengan aturan yang sama.
     *
     * @param  Collection  $items
     * @param  callable(mixed): (object|null)  $studentOf  pengambil objek santri per baris
     */
    public static function sortCollection($items, callable $studentOf, ?string $order = null)
    {
        $order = self::isAllowed($order) ? $order : self::NIS;

        if ($order !== self::NIS) {
            return $items->sortBy(
                fn ($item) => self::nameSortKey($studentOf($item)?->name)
            )->values();
        }

        return $items->sortBy(function ($item) use ($studentOf) {
            $student = $studentOf($item);
            $nis = trim((string) ($student?->nis ?? ''));

            // Panjang key harus SELALU sama: PHP membandingkan array lebih
            // dulu menurut jumlah elemen.
            return [
                $nis === '' ? 1 : 0,
                ...self::numericKey($nis),
                $nis,
                mb_strtolower((string) ($student?->name ?? '')),
            ];
        })->values();
    }

    /**
     * Urutkan koleksi objek Student langsung (hasil pluck('student')) dengan
     * aturan yang sama: bawaan sekolah $schoolId, atau urutan pilihan di
     * `?sort=`. Dipakai daftar santri yang sudah terlanjur diambil.
     */
    public static function sortStudents($students, ?string $schoolId = null)
    {
        return self::sortCollection($students, fn ($student) => $student, self::resolveFor(request(), $schoolId));
    }

    /**
     * Kunci angka dari sebuah NIS, sejajar dengan nisOrderExpressions().
     *
     * @return array{0: float, 1: int}
     */
    public static function numericKey(string $nis): array
    {
        return [
            // Seluruh digit NIS sebagai angka: 9 < 10 < 100.
            (float) (preg_replace('/\D/', '', $nis) ?: 0),
            strlen($nis),
        ];
    }

    /**
     * Kunci urut nama: string berpanjang tetap yang dipakai seluruh aplikasi.
     *
     * Aturan ini SENGAJA tidak memakai collation database maupun locale
     * browser. COLLATE di SQLite/MySQL berbeda hasilnya (di MySQL huruf besar
     * didahulukan) dan localeCompare bergantung bahasa browser, sehingga
     * "Aisyah" bisa muncul setelah "AQEELA" — daftar tampak terkelompok
     * menurut nama depan, bukan abjad.
     *
     * Spasi = 00, ' (petik) = 01, a = 02 … z = 27, huruf beraksen
     * diturunkan ke huruf dasar, karakter lain = 99, tanpa karakter = 00.
     * Setiap nama menghasilkan tepat 60 kode (2 digit masing-masing)
     * sehingga "AKILA" tidak dianggap lebih panjang dari "AKIFAH".
     *
     * Nama berpetik ("'Abdullah") dianggap DUA kunci: huruf petik lebih dulu
     * (petik mendahului semua huruf), lalu versi tanpa petik ("abdullah").
     * Jadi "'Abdurrahman" < "'Abdullah" < "Ahmad", dan petik di tengah kata
     * ("Ma'ruf") tidak menggeser urutan kata ke belakang abjad.
     */
    public static function nameSortKey(?string $name): string
    {
        return self::packName((string) $name, self::NAME_KEY_LENGTH).self::packName((string) $name, self::NAME_KEY_LENGTH, true);
    }

    /**
     * Ekspresi SQL untuk kunci urut nama, hasilnya harus sama dengan
     * nameSortKey() (portabel SQLite & MySQL).
     */
    public static function nameSortKeySql(string $column = 'name', string $driver = 'sqlite'): string
    {
        $when = self::nameCodeWhen('00');
        $normalized = self::normalizedNameSql($column);
        // Kunci utama memakai petik (01); kunci kedua mengabaikan semua
        // petik agar pembandingan lanjut ke huruf sesudahnya.
        $withoutApostrophe = $normalized;

        foreach (self::CURLY_APOSTROPHES as $apostrophe) {
            $withoutApostrophe = "REPLACE({$withoutApostrophe}, '{$apostrophe}', '')";
        }

        $withoutApostrophe = "REPLACE({$withoutApostrophe}, ".self::APOSTROPHE_SQL.", '')";
        $packs = [];

        foreach ([$normalized, $withoutApostrophe] as $source) {
            for ($pos = 1; $pos <= self::NAME_KEY_LENGTH; $pos++) {
                // Lewat akhir nama = 00, sama dengan packName(); '99' akan
                // membuat "Zaki" tertahan di antara "Za" dan "Zak…".
                $packs[] = "(CASE SUBSTR({$source}, {$pos}, 1) {$when} END)";
            }
        }

        // MySQL: `||` berarti OR, jadi penyambungan memakai CONCAT.
        return $driver === 'mysql'
            ? 'CONCAT('.implode(', ', $packs).')'
            : '('.implode(' || ', $packs).')';
    }

    /** Panjang kunci nama (jumlah karakter pertama yang dibandingkan). */
    private const NAME_KEY_LENGTH = 60;

    /** Petik lurus dan petik miring (’ / ‘) diperlakukan sama. */
    private const APOSTROPHES = ["'", '’', '‘'];

    /** Petik miring saja; petik lurus memakai APOSTROPHE_SQL. */
    private const CURLY_APOSTROPHES = ['’', '‘'];

    /**
     * Petik lurus ditulis CHAR(39), bukan ''''.
     *
     * SQLite salah membaca '''' di dalam CASE (dianggap tanda kutip ganda
     * lalu gagal di "01"); CHAR() dipahami SQLite maupun MySQL/MariaDB.
     */
    private const APOSTROPHE_SQL = 'CHAR(39)';

    /**
     * Rantai CASE untuk satu karakter: kode 2 digit, sama dengan packName().
     * `default` dipakai saat SUBSTR melewati akhir nama (posisi kosong).
     */
    private static function nameCodeWhen(string $default = '99'): string
    {
        $arms = ["WHEN ' ' THEN '00'"];

        foreach (self::CURLY_APOSTROPHES as $apostrophe) {
            $arms[] = "WHEN '{$apostrophe}' THEN '01'";
        }

        $arms[] = 'WHEN '.self::APOSTROPHE_SQL." THEN '01'";

        foreach (range('a', 'z') as $index => $char) {
            $arms[] = "WHEN '{$char}' THEN '".str_pad((string) ($index + 2), 2, '0', STR_PAD_LEFT)."'";
        }

        return implode(' ', $arms)." ELSE '{$default}'";
    }

    /**
     * Nama untuk pengurutan: LF/CR/tab dan spasi tak putus jadi spasi,
     * di-trim, huruf kecil, lalu aksen diturunkan ("Á" → "a").
     */
    private static function normalizedNameSql(string $column): string
    {
        $expr = $column;

        foreach (['CHAR(9)', 'CHAR(10)', 'CHAR(13)', 'CHAR(160)', 'CHAR(8239)'] as $char) {
            $expr = "REPLACE({$expr}, {$char}, ' ')";
        }

        // Aksen diturunkan SEBELUM LOWER: di MySQL, LOWER('Á') tetap 'Á'
        // untuk sebagian collation, sehingga huruf besar beraksen lolos.
        foreach (self::ACCENT_MAP as $from => $to) {
            $expr = "REPLACE({$expr}, '{$from}', '{$to}')";
            $expr = "REPLACE({$expr}, '".mb_strtoupper($from)."', '{$to}')";
        }

        $expr = 'LOWER(TRIM('.$expr.'))';

        return $expr;
    }

    private static function packName(string $name, int $length, bool $ignoreApostrophe = false): string
    {
        $name = strtr(trim($name), self::ACCENT_MAP);

        foreach (self::ACCENT_MAP as $from => $to) {
            $name = str_replace(mb_strtoupper($from), $to, $name);
        }

        if ($ignoreApostrophe) {
            $name = str_replace(self::APOSTROPHES, '', $name);
        }
        $name = mb_strtolower($name);
        $chars = mb_str_split($name);
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $chars[$i] ?? ' ';
            $code = match (true) {
                $char === ' ' => 0,
                in_array($char, self::APOSTROPHES, true) => 1,
                strlen($char) === 1 && ctype_lower($char) && ctype_alpha($char) => ord($char) - 95,
                default => 99,
            };
            $out .= str_pad((string) $code, 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }

    /**
     * Potongan angka berurutan pada sebuah NIS ("AMPi 024001" → [24, 24001]).
     *
     * @return list<float>
     */
    public static function numericRuns(string $nis): array
    {
        preg_match_all('/\d+/', $nis, $matches);

        return array_map('floatval', $matches[0] ?: []);
    }

    private static function applyNisOrder(Builder $query, string $direction = self::ASC): Builder
    {
        $nis = $query->getModel()->qualifyColumn('nis');
        $expressions = self::nisOrderExpressions($query->getConnection()->getDriverName(), $nis);

        foreach ($expressions as $index => $expression) {
            // Santri tanpa NIS tetap di akhir pada kedua arah; sisanya
            // mengikuti arah pilihan pengguna.
            $sql = $index === 0 ? $expression.' '.self::ASC : $expression.' '.$direction;
            $query->orderByRaw($sql);
        }

        return $query;
    }

    /**
     * Daftar ekspresi ORDER BY untuk urutan NIS.
     *
     * NIS di sistem ini panjangnya campur (4–18 karakter) dan sebagian
     * berawalan huruf ("AMPi 025001", "2024/AB/001"), sehingga urutan teks
     * biasa menaruh "10" sebelum "9".
     *
     * Pendekatannya: buang semua non-angka lalu bandingkan sebagai angka.
     * Cara ini portabel (SQLite produksi & MySQL lokal) dan — penting —
     * tidak memotong angka di tengah, karena pemotongan tetap membuat
     * "024001" terbelah menjadi 240 dan 1 sehingga tahun yang berbeda
     * bertabrakan dan urutannya jadi tidak pasti.
     *
     * @return list<string>
     */
    public static function nisOrderExpressions(string $driver, string $nis): array
    {
        $digits = self::numericRunSql($driver, $nis);
        // REAL tidak ada di MariaDB; DECIMAL(30,0) menampung 18 digit dan
        // juga dipahami SQLite.
        $numericType = $driver === 'sqlite' ? 'REAL' : 'DECIMAL(30,0)';

        return [
            // 0) Santri tanpa NIS diletakkan paling akhir.
            "CASE WHEN {$nis} IS NULL OR TRIM({$nis}) = '' THEN 1 ELSE 0 END",
            // 1) Angka penuh NIS (desimal lebar agar 18 digit tetap terurut).
            "COALESCE(CAST({$digits} AS {$numericType}), 0)",
            // 2) NIS kembar (NULL dan '') disamakan agar diurut nama.
            "CASE WHEN {$nis} IS NULL OR TRIM({$nis}) = '' THEN '' ELSE {$nis} END",
            'name',
        ];
    }

    /**
     * SQL untuk mengambil hanya digit dari kolom NIS ("" bila tanpa angka).
     *
     * MariaDB (dipakai di mesin pengembang) tidak punya REGEXP_REPLACE,
     * sehingga jalur MySQL sengaja dibangun dari REPLACE biasa agar SQL-nya
     * sama di semua server MySQL/MariaDB.
     */
    private static function numericRunSql(string $driver, string $nis): string
    {
        $stripped = $nis;

        foreach ([' ', '/', '-', '.', ',', '#', '_'] as $char) {
            $stripped = "REPLACE({$stripped}, '{$char}', '')";
        }

        return $stripped;
    }
}

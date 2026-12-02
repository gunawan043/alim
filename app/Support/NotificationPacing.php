<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Jeda pengiriman notifikasi — penjaga nomor WhatsApp agar tidak diblokir.
 *
 * WhatsApp memblokir nomor yang mengirim pesan identik secara beruntun, dalam
 * jumlah besar, atau pada jam yang tidak wajar. Pengaturan di sini mengatur
 * jeda global (semua notifikasi) dan jeda khusus per jenis notifikasi, supaya
 * pesan penting (OTP, keamanan) tetap cepat sementara broadcast tetap lambat.
 *
 * Sumber nilai: `system_settings` grup `notifications`. Bila key jeda per jenis
 * kosong, jenis itu mengikuti jeda global — jadi menaikkan satu angka langsung
 * berlaku ke semua notifikasi.
 */
class NotificationPacing
{
    public const GROUP = 'notifications';

    public const KEY_GAP = 'wa_send_gap';

    public const KEY_BURST = 'wa_send_burst';

    public const KEY_WINDOW = 'wa_send_window';

    public const KEY_JITTER = 'wa_send_jitter';

    public const KEY_HOURLY_LIMIT = 'wa_send_hourly_limit';

    public const KEY_QUIET_ENABLED = 'wa_quiet_hours_enabled';

    public const KEY_QUIET_START = 'wa_quiet_hours_start';

    public const KEY_QUIET_END = 'wa_quiet_hours_end';

    /** Prefix key pengaturan jeda per jenis notifikasi. */
    public const EVENT_PREFIX = 'wa_event_gap_';

    /** Key pengaturan jeda per channel (email/push/wa). */
    public const CHANNEL_PREFIX = 'notif_channel_gap_';

    /** Channel yang bisa diatur jedanya. */
    public const CHANNELS = [
        'wa' => ['label' => 'WhatsApp', 'icon' => 'ri-whatsapp-line', 'default' => 6],
        'email' => ['label' => 'Email', 'icon' => 'ri-mail-line', 'default' => 1],
        'push' => ['label' => 'Push', 'icon' => 'ri-notification-badge-line', 'default' => 0],
    ];

    /** Batas hard agar satu broadcast tidak menahan request berjam-jam. */
    public const MAX_GAP = 120;

    /**
     * Angka jeda global, lengkap dengan nilai turunan bila belum diatur.
     *
     * @return array{gap:int, burst:int, window:int, jitter:int, hourly_limit:int}
     */
    public static function global(): array
    {
        return [
            'gap' => self::int(self::KEY_GAP, 6, 0, self::MAX_GAP),
            'burst' => self::int(self::KEY_BURST, 5, 1, 500),
            'window' => self::int(self::KEY_WINDOW, 60, 10, 3600),
            'jitter' => self::int(self::KEY_JITTER, 2, 0, 30),
            'hourly_limit' => self::int(self::KEY_HOURLY_LIMIT, 200, 0, 2000),
        ];
    }

    /**
     * Jeda efektif untuk satu jenis notifikasi pada satu channel.
     *
     * Urutan: jeda khusus event → jeda channel → jeda global.
     *
     * @return array{gap:int, burst:int, window:int, jitter:int, hourly_limit:int}
     */
    public static function forEvent(?string $event, string $channel = 'wa'): array
    {
        $base = self::global();

        $channelGap = self::int(self::CHANNEL_PREFIX.$channel, -1, -1, self::MAX_GAP);
        if ($channelGap >= 0) {
            $base['gap'] = $channelGap;
        }

        if ($event !== null && $event !== '') {
            $eventGap = self::int(self::EVENT_PREFIX.$event, -1, -1, self::MAX_GAP);
            if ($eventGap >= 0) {
                $base['gap'] = $eventGap;
            }
        }

        return $base;
    }

    /**
     * Nilai jeda per jenis notifikasi seperti diketik operator.
     * String kosong berarti "ikut jeda global" (null).
     */
    public static function eventGapInput(string $event): ?string
    {
        return self::input(self::EVENT_PREFIX.$event);
    }

    public static function channelGapInput(string $channel): ?string
    {
        return self::input(self::CHANNEL_PREFIX.$channel);
    }

    /**
     * Baca nilai mentah untuk isian form. Beda dengan `int()`, fungsi ini
     * membedakan "belum diisi" (null) dan "diisi 0" — 0 berarti benar-benar
     * tanpa jeda, bukan ikut default.
     */
    private static function input(string $key): ?string
    {
        $value = setting($key, null);

        if ($value === null) {
            $value = SystemSetting::query()->where('key', $key)->value('value');
        }

        return ($value === null || $value === '') ? null : (string) $value;
    }

    // ── Jam tenang ──────────────────────────────────────────────────────

    /**
     * @return array{enabled:bool, start:string, end:string}
     */
    public static function quietHours(): array
    {
        $start = (string) setting(self::KEY_QUIET_START, '22:00');
        $end = (string) setting(self::KEY_QUIET_END, '06:00');

        return [
            'enabled' => setting(self::KEY_QUIET_ENABLED, '0') === '1',
            'start' => self::validTime($start) ? $start : '22:00',
            'end' => self::validTime($end) ? $end : '06:00',
        ];
    }

    /**
     * Apakah waktu `$at` berada di dalam jam tenang.
     *
     * Rentang yang melewati tengah malam (22:00–06:00) ditangani dengan dua
     * perbandingan, bukan selisih jam.
     */
    public static function isQuietNow(?Carbon $at = null): bool
    {
        $quiet = self::quietHours();

        if (! $quiet['enabled']) {
            return false;
        }

        $now = ($at ?? now())->format('H:i');

        if ($quiet['start'] === $quiet['end']) {
            return false;
        }

        return $quiet['start'] < $quiet['end']
            ? ($now >= $quiet['start'] && $now < $quiet['end'])
            : ($now >= $quiet['start'] || $now < $quiet['end']);
    }

    // ── Statistik untuk halaman pengaturan ─────────────────────────────

    /**
     * Ringkasan pengiriman WhatsApp. Dihitung dari `wa_message_logs` agar
     * operator melihat beban nyata, bukan perkiraan.
     *
     * @return array{hour:int, day:int, failed_day:int, deferred_day:int, last_at:?string, busiest_hour:?string, busiest_count:int}
     */
    public static function stats(): array
    {
        $stats = [
            'hour' => 0,
            'day' => 0,
            'failed_day' => 0,
            'deferred_day' => 0,
            'last_at' => null,
            'busiest_hour' => null,
            'busiest_count' => 0,
        ];

        try {
            $stats['hour'] = DB::table('wa_message_logs')
                ->where('created_at', '>=', now()->subHour())
                ->whereIn('status', ['sent', 'logged'])
                ->count();

            $stats['day'] = DB::table('wa_message_logs')
                ->where('created_at', '>=', now()->startOfDay())
                ->whereIn('status', ['sent', 'logged'])
                ->count();

            $stats['failed_day'] = DB::table('wa_message_logs')
                ->where('created_at', '>=', now()->startOfDay())
                ->where('status', 'failed')
                ->count();

            $stats['deferred_day'] = DB::table('wa_message_logs')
                ->where('created_at', '>=', now()->startOfDay())
                ->where('status', 'deferred')
                ->count();

            $last = DB::table('wa_message_logs')
                ->whereIn('status', ['sent', 'logged'])
                ->orderByDesc('created_at')
                ->value('created_at');

            $stats['last_at'] = $last ? (string) $last : null;

            // Jam tersibuk 7 hari terakhir: sinyal pertama bahwa nomor mulai
            // dipakai tanpa jeda cukup.
            $rows = DB::table('wa_message_logs')
                ->selectRaw('HOUR(created_at) as jam, COUNT(*) as jumlah')
                ->where('created_at', '>=', now()->subDays(7))
                ->whereIn('status', ['sent', 'logged'])
                ->groupByRaw('HOUR(created_at)')
                ->orderByDesc('jumlah')
                ->first();

            if ($rows) {
                $stats['busiest_hour'] = str_pad((string) $rows->jam, 2, '0', STR_PAD_LEFT).':00';
                $stats['busiest_count'] = (int) $rows->jumlah;
            }
        } catch (\Throwable) {
            // Tabel log belum ada — halaman tetap tampil dengan angka nol.
        }

        return $stats;
    }

    /**
     * Perkiraan waktu kirim untuk N penerima pada jeda tertentu (detik).
     * Dipakai untuk kalimat "akibat pengaturan saat ini".
     */
    public static function estimateSeconds(array $pacing, int $recipients): int
    {
        $delayed = max(0, $recipients - $pacing['burst']);
        $perMessage = $pacing['gap'] + intdiv($pacing['jitter'], 2);

        return $delayed * $perMessage;
    }

    /**
     * Simpan per bagian agar satu tombol simpan tidak menimpa bagian lain.
     * Kunci `$data` menentukan bagian yang ditulis:
     *  - `gap` / `channel_gap`: jeda global + jeda per channel,
     *  - `event_gap`: jeda per jenis notifikasi,
     *  - `quiet_enabled`: jam tenang.
     *
     * Nilai jeda kosong berarti "ikut jeda global" (disimpan sebagai string
     * kosong, bukan 0, supaya tetap bisa dibedakan).
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $eventKeys
     */
    public static function save(array $data, array $eventKeys): void
    {
        if (array_key_exists('gap', $data)) {
            self::put(self::KEY_GAP, (string) self::clamp($data['gap'], 0, self::MAX_GAP));
            self::put(self::KEY_BURST, (string) self::clamp($data['burst'] ?? self::global()['burst'], 1, 500));
            self::put(self::KEY_WINDOW, (string) self::clamp($data['window'] ?? self::global()['window'], 10, 3600));
            self::put(self::KEY_JITTER, (string) self::clamp($data['jitter'] ?? self::global()['jitter'], 0, 30));
            self::put(self::KEY_HOURLY_LIMIT, (string) self::clamp($data['hourly_limit'] ?? self::global()['hourly_limit'], 0, 2000));
        }

        if (array_key_exists('channel_gap', $data)) {
            foreach (self::CHANNELS as $channel => $meta) {
                $value = $data['channel_gap'][$channel] ?? null;
                self::put(self::CHANNEL_PREFIX.$channel, self::gapValue($value));
            }
        }

        if (array_key_exists('event_gap', $data)) {
            foreach ($eventKeys as $event) {
                self::put(self::EVENT_PREFIX.$event, self::gapValue($data['event_gap'][$event] ?? null));
            }
        }

        if (array_key_exists('quiet_enabled', $data) || array_key_exists('quiet_start', $data)) {
            self::put(self::KEY_QUIET_ENABLED, ! empty($data['quiet_enabled']) ? '1' : '0');
            self::put(self::KEY_QUIET_START, self::validTime((string) ($data['quiet_start'] ?? '')) ? (string) $data['quiet_start'] : '22:00');
            self::put(self::KEY_QUIET_END, self::validTime((string) ($data['quiet_end'] ?? '')) ? (string) $data['quiet_end'] : '06:00');
        }
    }

    /**
     * Normalisasi nilai jeda multi-kolom (`channel_gap[wa]`, dsb.).
     *
     * `wa` wajib punya angka; kolom lain boleh kosong (berarti jeda channel
     * tidak diatur). Ini mencegah `channel_gap[wa]` kosong membuat WhatsApp
     * tanpa jeda karena salah ketik.
     *
     * @param  array<string, mixed>|null  $data
     * @return array<string, string>
     */
    public static function normalizeGapInput(?array $data, bool $waRequired = false): array
    {
        $out = [];

        foreach (self::CHANNELS as $channel => $meta) {
            $provided = is_array($data) && array_key_exists($channel, $data);
            $raw = trim((string) (is_array($data) ? ($data[$channel] ?? '') : ''));

            // Field tidak terkirim: jangan diubah, supaya tombol simpan bagian
            // lain tidak menimpa channel yang tidak ikut terkirim.
            if (! $provided) {
                continue;
            }

            if ($raw === '') {
                // `wa` wajib berangka agar nomor tidak jatuh ke tanpa jeda
                // karena field kosong/salah ketik; pakai default.
                $out[$channel] = $waRequired && $channel === 'wa' ? (string) self::global()['gap'] : '';
                continue;
            }

            $out[$channel] = (string) self::clamp($raw, 0, self::MAX_GAP);
        }

        return $out;
    }

    /**
     * Normalisasi jeda per jenis notifikasi: semua kunci yang dikirim dipakai
     * (tidak terikat daftar channel), kosong = ikut default.
     *
     * @param  array<string, mixed>|null  $data
     * @return array<string, string>
     */
    public static function normalizeEventGapInput(?array $data): array
    {
        $out = [];

        foreach ((array) $data as $event => $raw) {
            if (! is_string($event)) {
                continue;
            }

            $raw = trim((string) $raw);
            $out[$event] = $raw === '' ? '' : (string) self::clamp($raw, 0, self::MAX_GAP);
        }

        return $out;
    }

    private static function gapValue(mixed $value): string
    {
        return ($value === null || $value === '') ? '' : (string) self::clamp($value, 0, self::MAX_GAP);
    }

    /**
     * Catat satu pengiriman ke penghitung laju di cache.
     *
     * Mengembalikan jumlah detik yang harus ditunggu sebelum pesan berikutnya
     * boleh dikirim. Penghitung disimpan di cache (bukan memori proses) karena
     * broadcast berjalan pada request/job terpisah.
     */
    public static function reserve(array $pacing): int
    {
        $now = time();
        $window = $pacing['window'];

        $countKey = 'wa:pace:count';
        $lastKey = 'wa:pace:last';

        $last = (int) Cache::get($lastKey, 0);
        $idle = $last === 0 || ($now - $last) >= $window;
        $count = $idle ? 0 : (int) Cache::get($countKey, 0);

        $wait = 0;

        if ($count >= $pacing['burst'] && $pacing['gap'] > 0) {
            $wait = max(0, ($last + $pacing['gap']) - $now);

            if ($pacing['jitter'] > 0 && $wait > 0) {
                // Jeda acak: pola kirim tetap (mis. tepat 5 detik terus) juga
                // terdeteksi sebagai otomatisasi.
                $wait += random_int(0, $pacing['jitter']);
            }
        }

        Cache::put($countKey, $idle ? 1 : $count + 1, max(60, $window * 4));
        Cache::put($lastKey, $now + $wait, max(60, $window * 4));

        return $wait;
    }

    /**
     * Catat satu pengiriman sukses untuk batas per jam.
     *
     * @return array{sent:int, limit:int, reached:bool}
     */
    public static function recordHourly(string $channel = 'wa'): array
    {
        $limit = self::global()['hourly_limit'];
        $key = 'wa:pace:hourly:'.$channel.':'.now()->format('YmdH');

        $sent = (int) Cache::increment($key);

        if ($sent === 1) {
            Cache::put($key, 1, now()->addHours(2));
        }

        return [
            'sent' => $sent,
            'limit' => $limit,
            'reached' => $limit > 0 && $sent > $limit,
        ];
    }

    public static function hourlyCount(string $channel = 'wa'): int
    {
        return (int) Cache::get('wa:pace:hourly:'.$channel.':'.now()->format('YmdH'), 0);
    }

    // ── Internal ────────────────────────────────────────────────────────

    private static function int(string $key, int $default, int $min, int $max): int
    {
        $value = setting($key, null);

        // `setting()` hanya membaca memori proses; nilai baru dari request yang
        // sama harus terlihat tanpa menunggu cache dibuang di luar kelas ini.
        if ($value === null || $value === '') {
            $row = SystemSetting::query()->where('key', $key)->first();
            $value = $row?->value;
        }

        if ($value === null || $value === '') {
            return $default;
        }

        return self::clamp($value, $min, $max);
    }

    private static function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }

    private static function validTime(string $value): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
    }

    private static function put(string $key, string $value): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => self::GROUP]
        );

        Cache::forget('system_settings_map');
    }
}

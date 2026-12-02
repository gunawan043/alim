<?php

namespace App\Services\Notifications;

use App\Services\Connect\ConnectWhatsAppClient;
use App\Support\ConnectApiConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gateway WhatsApp provider-agnostic (alternatif tanpa API resmi).
 *
 * Driver: fonnte | wablas | generic | log (gratis/manual).
 * Konfigurasi: config/whatsapp.php, dapat ditimpa lewat settings:
 *   wa.enabled, wa.provider, wa.token, wa.url, wa.sender
 */
class WhatsAppGatewayService
{
    /**
     * Notifikasi yang tidak boleh ditahan — pengguna butuh saat itu juga.
     * OTP/2FA dan peringatan keamanan harus lolos walau jam tenang aktif.
     */
    private const URGENT_EVENTS = [
        'otp', 'login_otp', 'two_factor', '2fa', 'security', 'security_alert',
        'password_reset', 'account_locked',
    ];

    private string $lastResponseBody = '';

    private ?string $lastProviderMessageId = null;

    /** Jeda yang benar-benar ditunggu pada pengiriman terakhir (detik). */
    private int $appliedGap = 0;

    private bool $deferredUntilQuietEnd = false;

    private bool $deferredForHourlyLimit = false;

    public function enabled(): bool
    {
        return (bool) $this->config('enabled', true);
    }

    public function provider(): string
    {
        return strtolower((string) $this->config('provider', 'log'));
    }

    public function lastProviderMessageId(): ?string
    {
        return $this->lastProviderMessageId;
    }

    /**
     * Detail respons provider terakhir (untuk pesan flash/uji kirim).
     */
    public function lastResponseDetail(): string
    {
        $json = json_decode($this->lastResponseBody, true);

        if (is_array($json)) {
            return (string) ($json['detail'] ?? $json['reason'] ?? mb_substr($this->lastResponseBody, 0, 160));
        }

        return mb_substr($this->lastResponseBody, 0, 160);
    }

    /**
     * Cek status device di provider (khusus Fonnte) untuk diagnosa.
     *
     * @return array<string, mixed>
     */
    public function checkDevice(): array
    {
        if ($this->provider() === 'meta') {
            return $this->checkMetaDevice();
        }

        $token = (string) $this->config('token');

        if ($token === '') {
            return ['ok' => false, 'error' => 'Token belum diisi.'];
        }

        try {
            $response = Http::withHeaders(['Authorization' => $token])
                ->post('https://api.fonnte.com/device');

            $json = $response->json() ?? [];

            return [
                'ok' => (bool) ($json['status'] ?? false),
                'http' => $response->status(),
                'device' => $json['device'] ?? null,
                'device_status' => $json['device_status'] ?? null,
                'quota' => $json['quota'] ?? null,
                'expired' => $json['expired'] ?? null,
                'package' => $json['package'] ?? null,
                'raw' => mb_substr((string) $response->body(), 0, 300),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** Nomor admin ALIM untuk pemberitahuan terpusat. */
    public function centralNumber(): ?string
    {
        $number = $this->config('central_number');

        return $number ? $this->normalizePhone((string) $number) : null;
    }

    /**
     * Mode penerima: central (default — semua ke nomor admin ALIM),
     * guardian (ke wali), both (keduanya).
     */
    public function deliveryMode(): string
    {
        $mode = strtolower((string) $this->config('delivery_mode', 'central'));

        return in_array($mode, ['central', 'guardian', 'both'], true) ? $mode : 'central';
    }

    /**
     * Kirim pesan WA. Mengembalikan true bila berhasil (atau dicatat pada driver log).
     */
    public function send(?string $phone, string $message, array $context = []): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $target = $this->normalizePhone($phone);

        if (! $target || trim($message) === '') {
            return false;
        }

        $this->appliedGap = 0;
        $this->deferredUntilQuietEnd = false;
        $this->deferredForHourlyLimit = false;

        // Footer dipasang di sini, bukan di tiap pemanggil, supaya SEMUA jalur
        // (OTP, keamanan, wali, antrean job, uji kirim) memakai tulisan yang
        // sama dan tidak ada yang terlewat saat pemanggil baru ditambahkan.
        $message = $this->withBrandFooter($message);

        $provider = $this->provider();

        // Jeda diambil SEBELUM kirim. Kiriman pertama sebuah rentetan tidak
        // menunggu; kiriman berikutnya menunggu jeda khusus jenis notifikasi
        // (bila diatur) atau jeda global. Hitungannya disimpan di cache
        // sehingga tetap berlaku lintas request/job.
        $this->respectSendGap((string) ($context['event'] ?? ''));

        if ($this->wasDeferred()) {
            // Ditahan, bukan gagal: simpan sebagai 'deferred' agar operator
            // melihat antrean dan bisa mengirim ulang di luar jam tenang.
            $this->persistLog($target, $message, $context, $provider, false, $this->deferredUntilQuietEnd ? 'deferred_quiet' : 'deferred_limit');

            return false;
        }

        try {
            $sent = match ($provider) {
                'meta' => $this->sendViaMeta($target, $message, $context),
                'fonnte' => $this->sendViaFonnte($target, $message),
                'connect' => $this->sendViaConnect($target, $message),
                'wablas' => $this->sendViaWablas($target, $message),
                'generic' => $this->sendViaGeneric($target, $message),
                default => $this->sendViaLog($target, $message, $context),
            };

            if ($sent && class_exists(\App\Support\NotificationPacing::class)) {
                \App\Support\NotificationPacing::recordHourly('wa');
            }

            $this->logDelivery($target, $message, $context, $provider, $sent);
            $this->persistLog($target, $message, $context, $provider, $sent);

            return $sent;
        } catch (\Throwable $e) {
            Log::warning('WhatsAppGateway gagal mengirim', [
                'provider' => $provider,
                'target' => $target,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Batasi laju pengiriman agar nomor WhatsApp tidak diblokir.
     *
     * Urutan pengaturan:
     *  1. Jeda per jenis notifikasi (`wa_event_gap_*`) bila diisi.
     *  2. Jeda per channel WhatsApp (`wa_channel_gap_wa`).
     *  3. Jeda global (`wa_send_gap`).
     *
     * Sejumlah `send_burst` pesan pertama dalam satu rentetan dikirim tanpa
     * jeda; sesudahnya setiap pesan menunggu jeda + jitter acak. Rentetan
     * dihitung ulang setelah diam selama `send_window` detik.
     *
     * Batas per jam dan jam tenang diambil dari `NotificationPacing`. OTP dan
     * notifikasi keamanan sengaja dibebaskan dari jam tenang karena tujuannya
     * membuat pengguna bisa masuk saat itu juga.
     */
    private function respectSendGap(string $event = '', ?array $override = null): void
    {
        if (in_array($event, self::URGENT_EVENTS, true)) {
            return;
        }

        if (class_exists(\App\Support\NotificationPacing::class) && \App\Support\NotificationPacing::isQuietNow()) {
            $this->deferredUntilQuietEnd = true;

            Log::info('WhatsApp ditahan jam tenang', ['event' => $event]);

            return;
        }

        $pacing = $override ?? $this->pacing($event);

        if ($pacing['hourly_limit'] > 0
            && \App\Support\NotificationPacing::hourlyCount() >= $pacing['hourly_limit']) {
            $this->deferredForHourlyLimit = true;

            Log::warning('Batas kirim per jam tercapai; pesan ditunda', [
                'event' => $event,
                'limit' => $pacing['hourly_limit'],
            ]);

            return;
        }

        $wait = \App\Support\NotificationPacing::reserve($pacing);

        if ($wait > 0) {
            sleep($wait);
        }

        $this->appliedGap = $wait > 0 ? $pacing['gap'] : 0;
    }

    /**
     * Jeda efektif yang dipakai saat pengiriman terakhir (untuk antrean & log).
     */
    public function lastAppliedGap(): int
    {
        return $this->appliedGap;
    }

    /**
     * Pesan terakhir ditahan oleh jam tenang / batas per jam, bukan benar-benar
     * dikirim? Pemanggil bisa memakai ini untuk menjadwalkan ulang.
     */
    public function wasDeferred(): bool
    {
        return $this->deferredUntilQuietEnd || $this->deferredForHourlyLimit;
    }

    /**
     * @return array{gap:int, burst:int, window:int, jitter:int, hourly_limit:int}
     */
    private function pacing(string $event): array
    {
        if (class_exists(\App\Support\NotificationPacing::class)) {
            return \App\Support\NotificationPacing::forEvent($event !== '' ? $event : null);
        }

        // Cadangan bila kelas pacing belum ada (instalasi lama).
        return [
            'gap' => min(120, max(0, (int) $this->config('send_gap', 0))),
            'burst' => max(1, (int) $this->config('send_burst', 10)),
            'window' => max(1, (int) $this->config('send_window', 60)),
            'jitter' => 0,
            'hourly_limit' => 0,
        ];
    }

    /**
     * Tambahkan footer branding di akhir pesan.
     *
     * Teks footer disimpan pada setting `wa_brand_footer`; bila kosong dipakai
     * `config('whatsapp.brand_footer')`. Pesan yang sudah mengandung footer
     * tidak ditambahi lagi agar pengiriman ulang tidak menumpuk.
     */
    public function withBrandFooter(string $message): string
    {
        $footer = trim((string) $this->config('brand_footer', ''));

        if ($footer === '' || str_contains($message, $footer)) {
            return $message;
        }

        return rtrim($message)."\n\n".$footer;
    }

    /**
     * Normalisasi nomor Indonesia: 08xxx / 8xxx → 628xxx.
     */
    public function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '62')) {
            return $digits;
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    // ── Drivers ─────────────────────────────────────────────────────

    /**
     * WhatsApp Cloud API resmi (Meta).
     *
     * - Dalam jendela layanan 24 jam: pesan teks bebas.
     * - Di luar jendela: wajib template yang sudah disetujui Meta.
     *   Aktifkan `meta_template_enabled` dan isi nama template + bahasa.
     *   Parameter template diambil dari context `template_params`.
     */
    private function sendViaMeta(string $target, string $message, array $context = []): bool
    {
        $phoneNumberId = trim((string) $this->config('meta_phone_number_id'));
        $token = trim((string) $this->config('meta_access_token'));

        if ($phoneNumberId === '' || $token === '') {
            $this->lastResponseBody = 'Meta Cloud API: Phone Number ID atau Access Token belum diisi.';

            return false;
        }

        $version = trim((string) $this->config('meta_api_version', 'v20.0')) ?: 'v20.0';
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $target,
        ];

        $templateName = trim((string) $this->config('meta_template_name'));
        $templateEnabled = filter_var($this->config('meta_template_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $templateParams = array_values(array_filter(
            array_map('strval', (array) ($context['template_params'] ?? [])),
            fn (string $value) => trim($value) !== ''
        ));

        if ($templateEnabled && $templateName !== '' && $templateParams !== []) {
            $payload['type'] = 'template';
            $payload['template'] = [
                'name' => $templateName,
                'language' => ['code' => (string) $this->config('meta_template_language', 'id')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(
                        fn (string $value) => ['type' => 'text', 'text' => $value],
                        $templateParams
                    ),
                ]],
            ];
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['preview_url' => false, 'body' => $message];
        }

        $response = Http::withToken($token)->acceptJson()->post($url, $payload);

        $this->lastResponseBody = (string) $response->body();
        $json = $response->json() ?? [];
        $this->lastProviderMessageId = $json['messages'][0]['id'] ?? null;

        if (isset($json['error'])) {
            Log::warning('Meta Cloud API error', [
                'http' => $response->status(),
                'error' => $json['error'],
                'target' => $target,
            ]);
        }

        return $response->successful() && ! isset($json['error']);
    }

    /**
     * @return array<string, mixed>
     */
    private function checkMetaDevice(): array
    {
        $phoneNumberId = trim((string) $this->config('meta_phone_number_id'));
        $token = trim((string) $this->config('meta_access_token'));

        if ($phoneNumberId === '' || $token === '') {
            return ['ok' => false, 'error' => 'Phone Number ID / Access Token Meta belum diisi.'];
        }

        $version = trim((string) $this->config('meta_api_version', 'v20.0')) ?: 'v20.0';

        try {
            $response = Http::withToken($token)->get(
                "https://graph.facebook.com/{$version}/{$phoneNumberId}",
                ['fields' => 'display_phone_number,verified_name,quality_rating']
            );

            $json = $response->json() ?? [];

            return [
                'ok' => $response->successful() && ! isset($json['error']),
                'http' => $response->status(),
                'device' => $json['display_phone_number'] ?? null,
                'device_status' => $json['verified_name'] ?? null,
                'quota' => $json['quality_rating'] ?? null,
                'raw' => mb_substr((string) $response->body(), 0, 300),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function sendViaFonnte(string $target, string $message): bool
    {
        $response = Http::withHeaders([
            'Authorization' => (string) $this->config('token'),
        ])->asForm()->post($this->config('url') ?: 'https://api.fonnte.com/send', [
            'target' => $target,
            'message' => $message,
            'countryCode' => '62',
        ]);

        $this->lastResponseBody = (string) $response->body();

        // Fonnte mengembalikan status:true meski HTTP 200 — hormati field itu.
        $json = $response->json();

        if (is_array($json) && array_key_exists('status', $json)) {
            return (bool) $json['status'];
        }

        return $response->successful();
    }

    /**
     * ALIM Connect (WhatsApp Web pribadi lewat gateway sendiri).
     *
     * Alamat, session id, dan API key disimpan di Pengaturan Sistem
     * (lihat ConnectApiConfig), sehingga berpindah provider cukup dengan
     * mengubah `wa.provider` — tanpa mengubah kode.
     *
     * Bila Connect gagal, pesan ditandai gagal; pemanggil tetap menerima
     * alasan yang bisa dibaca lewat lastResponseDetail().
     */
    private function sendViaConnect(string $target, string $message): bool
    {
        $missing = ConnectApiConfig::missing();

        if ($missing !== []) {
            $this->lastResponseBody = implode(' ', $missing);

            return false;
        }

        $result = app(ConnectWhatsAppClient::class)->sendText($target, $message);

        $this->lastResponseBody = (string) ($result['raw'] ?? $result['message'] ?? '');

        return (bool) ($result['ok'] ?? false);
    }

    private function sendViaWablas(string $target, string $message): bool
    {
        $url = rtrim((string) ($this->config('url') ?: ''), '/');

        if ($url === '') {
            return false;
        }

        $response = Http::withHeaders([
            'Authorization' => (string) $this->config('token'),
        ])->asForm()->post($url.'/api/send-message', [
            'phone' => $target,
            'message' => $message,
        ]);

        return $response->successful();
    }

    private function sendViaGeneric(string $target, string $message): bool
    {
        $url = (string) ($this->config('url') ?: '');

        if ($url === '') {
            return false;
        }

        $response = Http::withHeaders([
            'Authorization' => (string) $this->config('token'),
        ])->post($url, [
            'phone' => $target,
            'message' => $message,
            'sender' => $this->config('sender'),
        ]);

        return $response->successful();
    }

    /**
     * Mode GRATIS: catat pesan ke log + link wa.me untuk dikirim manual.
     */
    private function sendViaLog(string $target, string $message, array $context): bool
    {
        Log::info('[WA-LOG] Pesan wali santri siap dikirim manual', [
            'target' => $target,
            'wa_me' => 'https://wa.me/'.$target.'?text='.rawurlencode($message),
            'message' => $message,
            'context' => $context,
        ]);

        return true;
    }

    /**
     * Catat pengiriman ke IntegrationEventLog (riwayat sukses/gagal).
     */
    private function logDelivery(string $target, string $message, array $context, string $provider, bool $sent): void
    {
        try {
            \App\Models\IntegrationEventLog::record(
                eventName: 'wa.message',
                sourceModule: 'notifications',
                targetModule: 'whatsapp',
                aggregateId: (string) ($context['reference_id'] ?? $target),
                aggregateType: 'WhatsAppMessage',
                payload: [
                    'event' => $context['event'] ?? null,
                    'provider' => $provider,
                    'target' => $target,
                    'sent' => $sent,
                    'preview' => mb_substr($message, 0, 140),
                ],
                status: $sent
                    ? \App\Models\IntegrationEventLog::STATUS_PROCESSED
                    : \App\Models\IntegrationEventLog::STATUS_FAILED,
            );
        } catch (\Throwable) {
            // Riwayat tidak boleh memblokir pengiriman.
        }
    }

    /**
     * Simpan riwayat pengiriman ke wa_message_logs (tanpa memblokir alur).
     */
    private function persistLog(
        string $target,
        string $message,
        array $context,
        string $provider,
        bool $sent,
        ?string $deferredReason = null,
    ): void {
        try {
            $status = match (true) {
                $deferredReason !== null => 'deferred',
                $sent => $provider === 'log' ? 'logged' : 'sent',
                default => 'failed',
            };

            $error = match (true) {
                $deferredReason === 'deferred_quiet' => 'Ditunda: jam tenang WhatsApp aktif',
                $deferredReason === 'deferred_limit' => 'Ditunda: batas kirim per jam tercapai',
                $sent => null,
                $this->lastResponseBody !== '' => mb_substr($this->lastResponseBody, 0, 500),
                default => 'Pengiriman gagal',
            };

            \Illuminate\Support\Facades\DB::table('wa_message_logs')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'phone' => $target,
                'event' => $context['event'] ?? null,
                'reference_type' => $context['reference_type'] ?? null,
                'reference_id' => $context['reference_id'] ?? null,
                'provider' => $provider,
                'provider_message_id' => $this->lastProviderMessageId,
                'channel' => 'wa',
                'gap_seconds' => $this->appliedGap,
                'status' => $status,
                'message' => $message,
                'error' => $error,
                'sent_at' => $sent ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            // riwayat tidak boleh memblokir
        }
    }

    private function config(string $key, mixed $default = null): mixed
    {
        if (function_exists('setting')) {
            $candidates = ['wa.'.$key, 'wa_'.$key];

            // Halaman pengaturan menyimpan token/URL sebagai wa_api_token/wa_api_url.
            if ($key === 'token') { $candidates[] = 'wa_api_token'; }
            if ($key === 'url') { $candidates[] = 'wa_api_url'; }

            // Meta Cloud API (resmi): disimpan dengan prefiks wa_meta_*.
            $metaAliases = [
                'meta_phone_number_id' => 'wa_meta_phone_number_id',
                'meta_access_token' => 'wa_meta_access_token',
                'meta_api_version' => 'wa_meta_api_version',
                'meta_template_name' => 'wa_meta_template_name',
                'meta_template_language' => 'wa_meta_template_language',
                'meta_template_enabled' => 'wa_meta_template_enabled',
                'meta_verify_token' => 'wa_meta_verify_token',
            ];
            if (isset($metaAliases[$key])) { $candidates[] = $metaAliases[$key]; }

            foreach ($candidates as $settingKey) {
                $value = setting($settingKey, null);

                if ($value !== null && $value !== '') {
                    return $value;
                }
            }
        }

        return config('whatsapp.'.$key, $default);
    }
}

<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Service Center: jalur cepat menghubungi pusat (Super Admin) lewat WhatsApp.
 *
 * Bukan pengiriman otomatis. Menu di sidebar hanya menyiapkan tautan `wa.me`
 * dengan template laporan yang sudah terisi, lalu pengguna melengkapi sendiri
 * judul, keterangan, dan dampaknya di aplikasi WhatsApp. Karena itu nomor
 * tujuan dan template bisa diubah dari Pengaturan Sistem tanpa deploy.
 *
 * Nilai disimpan di `system_settings` (grup `service_center`) dengan template
 * menggunakan penanda {{token}} yang diisi saat menu dibuka:
 *   {{nama}}         — nama pengguna yang login
 *   {{jabatan}}      — jabatan dari employment
 *   {{satuan_kerja}} — nama work unit tempat menu dibuka
 *   {{sekolah}}      — nama sekolah konteks halaman (opsional)
 *   {{tahun_ajaran}} — tahun ajaran aktif (opsional)
 */
class ServiceCenter
{
    public const GROUP = 'service_center';

    public const KEY_ENABLED = 'service_center_enabled';

    public const KEY_NUMBER = 'service_center_number';

    public const KEY_TEMPLATE = 'service_center_template';

    /** Nilai `type` untuk baris template agar mudah dikenali di database. */
    public const TEMPLATE_TYPE = 'whatsapp_template';

    /** Penanda default sesuai permintaan pemilik sistem. */
    public const DEFAULT_TEMPLATE = "Assalamu'alaikum warahmatullahi wabarakatuh.\n\n"
        ."Izin melaporkan terkait sistem ALIM.\n\n"
        ."*Perihal:* _[Judul laporan]_\n\n"
        ."*Keterangan:*\n"
        ."_[Uraikan masalah, kendala, atau kondisi yang ditemukan secara singkat dan jelas.]_\n\n"
        ."*Dampak:*\n"
        ."_[Jelaskan bagian atau pengguna yang terdampak.]_\n\n"
        ."*Tindak lanjut yang diperlukan:*\n"
        ."_[Jelaskan tindakan yang diharapkan dari Super Admin.]_\n\n"
        ."Mohon bantuan untuk pemeriksaan dan tindak lanjutnya.\n\n"
        ."Terima kasih.";

    public static function isEnabled(): bool
    {
        // Belum pernah disimpan = aktif, supaya menu langsung berguna setelah
        // nomor diisi; operator hanya perlu mematikannya bila memang mau.
        return setting(self::KEY_ENABLED, '1') === '1';
    }

    /**
     * Nomor tujuan yang diatur operator, sudah dinormalisasi ke `62...`.
     * Kosong berarti belum diatur.
     */
    public static function number(): string
    {
        return ConnectApiConfig::normalizePhone(setting(self::KEY_NUMBER, '')) ?? '';
    }

    public static function template(): string
    {
        $stored = trim((string) setting(self::KEY_TEMPLATE, ''));

        return $stored !== '' ? $stored : self::DEFAULT_TEMPLATE;
    }

    /**
     * Nomor pengirim sesi WhatsApp gateway.
     *
     * Dipakai sebagai petunjuk supaya pengguna tahu dari nomor mana pesan
     * balasan akan datang — termasuk saat laporan dikirim ke nomor pribadi
     * pengelola lewat WhatsApp yang terhubung ke sistem.
     */
    public static function senderNumber(): ?string
    {
        return ConnectApiConfig::senderNumber();
    }

    /**
     * Tautan WhatsApp yang siap dibuka, atau null bila Service Center
     * dinonaktifkan / nomor tujuan belum diatur.
     *
     * @param  array<string, string|null>  $context  token tambahan untuk template
     */
    public static function whatsappUrl(array $context = []): ?string
    {
        $number = self::number();

        if (! self::isEnabled() || $number === '') {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode(self::render($context));
    }

    /**
     * @param  array<string, string|null>  $context
     */
    public static function render(array $context = []): string
    {
        $replacements = [];

        foreach (self::tokens($context) as $token => $value) {
            $replacements['{{'.$token.'}}'] = (string) ($value ?? '');
        }

        return strtr(self::template(), $replacements);
    }

    /**
     * Nilai bawaan penanda templat, ditambah isian manual dari pemanggil.
     *
     * @param  array<string, string|null>  $context
     * @return array<string, string|null>
     */
    private static function tokens(array $context): array
    {
        return array_merge([
            'nama' => auth()->user()?->name,
            'jabatan' => auth()->user()?->employment?->jabatan,
            'satuan_kerja' => self::workUnitName(),
            'sekolah' => null,
            'tahun_ajaran' => self::academicYearName(),
        ], $context);
    }

    private static function workUnitName(): ?string
    {
        $userId = auth()->id();

        if (! $userId) {
            return null;
        }

        try {
            return \App\Models\GtkWorkUnit::query()
                ->where('user_id', $userId)
                ->orderByDesc('is_primary')
                ->with('workUnit:id,name')
                ->first()
                ?->workUnit
                ?->name;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function academicYearName(): ?string
    {
        try {
            return AcademicYear::query()->active()->value('name');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function storeEnabled(bool $enabled): void
    {
        self::put(self::KEY_ENABLED, $enabled ? '1' : '0');
    }

    public static function storeNumber(string $number): void
    {
        self::put(self::KEY_NUMBER, ConnectApiConfig::normalizePhone($number) ?? '');
    }

    public static function storeTemplate(string $template): void
    {
        SystemSetting::updateOrCreate(
            ['key' => self::KEY_TEMPLATE],
            [
                'value' => $template,
                'group' => self::GROUP,
                'type' => self::TEMPLATE_TYPE,
                'description' => 'Template pesan WhatsApp pada menu Service Center.',
            ]
        );

        Cache::forget('system_settings_map');
    }

    private static function put(string $key, string $value): void
    {
        SystemSetting::set($key, $value, self::GROUP);
        Cache::forget('system_settings_map');
    }
}

<?php

namespace App\Support;

/**
 * Sumber tunggal untuk membangun header Content-Security-Policy.
 *
 * Middleware global dan halaman yang butuh kebijakan khusus (mis. iframe
 * WhatsApp Connect) memakai builder yang sama, sehingga direktif global
 * tidak pernah hilang saat satu direktif ditimpa.
 */
class CspPolicy
{
    public static function isReportOnly(): bool
    {
        return (bool) config('security.csp.report_only', false);
    }

    public static function headerName(): string
    {
        return self::isReportOnly()
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';
    }

    /**
     * Anggap konteks aman bila request HTTPS atau APP_URL memang https.
     * Cara kedua membuat HSTS/upgrade-insecure-requests tetap terkirim
     * ketika TLS diterminasi di CDN/proxy dan deteksi proxy belum lengkap.
     */
    public static function isSecureContext(bool $requestIsSecure = false): bool
    {
        return $requestIsSecure || str_starts_with((string) config('app.url'), 'https://');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function directives(): array
    {
        $configured = config('security.csp.directives', []);

        if (! is_array($configured) || $configured === []) {
            $configured = [
                'default-src' => ["'self'"],
                'object-src' => ["'none'"],
                'base-uri' => ["'self'"],
                'frame-ancestors' => ["'self'"],
            ];
        }

        $directives = [];

        foreach ($configured as $name => $sources) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            $directives[$name] = array_values(array_filter(
                array_map(fn ($source) => trim((string) $source), (array) $sources),
                fn (string $source) => $source !== ''
            ));
        }

        return $directives;
    }

    /**
     * Bangun nilai header CSP.
     *
     * @param  array<string, array<int, string>>  $overrides  Direktif yang diganti/ditambah.
     */
    public static function build(array $overrides = [], bool $secure = false): string
    {
        $directives = self::directives();

        foreach ($overrides as $name => $sources) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            $directives[$name] = array_values(array_filter(
                array_map(fn ($source) => trim((string) $source), (array) $sources),
                fn (string $source) => $source !== ''
            ));
        }

        if ($secure && ! array_key_exists('upgrade-insecure-requests', $directives)) {
            $directives['upgrade-insecure-requests'] = [];
        }

        $reportUri = trim((string) config('security.csp.report_uri', ''));

        if ($reportUri !== '' && ! array_key_exists('report-uri', $directives)) {
            $directives['report-uri'] = [$reportUri];
        }

        return self::serialize($directives);
    }

    /**
     * @param  array<string, array<int, string>>  $directives
     */
    public static function serialize(array $directives): string
    {
        $parts = [];

        foreach ($directives as $name => $sources) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            $sources = array_values(array_filter(
                array_map(fn ($source) => trim((string) $source), (array) $sources),
                fn (string $source) => $source !== ''
            ));

            $parts[] = $sources === [] ? $name : $name.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }
}

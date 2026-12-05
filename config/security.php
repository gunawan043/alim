<?php

// Host Pusher dibangun dari cluster yang dikonfigurasi agar CSP tidak perlu
// memakai wildcard subdomain. Override PUSHER_HOST tetap didukung.
$pusherCluster = trim((string) env('PUSHER_CLUSTER', 'ap1')) ?: 'ap1';
$pusherHost = preg_replace(
    '#^https?://#',
    '',
    trim((string) env('PUSHER_HOST', 'api-'.$pusherCluster.'.pusher.com'))
) ?: 'api-'.$pusherCluster.'.pusher.com';

$pusherHosts = array_values(array_unique(array_filter([
    'https://'.$pusherHost,
    'wss://'.$pusherHost,
    'https://ws-'.$pusherCluster.'.pusher.com',
    'wss://ws-'.$pusherCluster.'.pusher.com',
    'https://sockjs-'.$pusherCluster.'.pusher.com',
])));

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Kebijakan global untuk seluruh response web. Secara default CSP
    | dikirim sebagai header yang *memblokir* (enforced). Set
    | CSP_REPORT_ONLY=true hanya bila sedang memantau pelanggaran sebelum
    | enforcement; jangan biarkan nilai itu aktif di produksi.
    |
    | UI ALIM masih memakai inline script/style dan beberapa pustaka
    | (LordIcon, SweetAlert2) memakai eval/new Function, sehingga
    | 'unsafe-inline' dan 'unsafe-eval' belum bisa dihapus tanpa refactor
    | besar. Yang sudah dikerjakan: origin script/style dibatasi ke CDN yang
    | benar-benar dipakai, bukan wildcard `https:`.
    |
    | Penguatan berikutnya: migrasi 473 inline script ke nonce/hash dan
    | ganti player LordIcon/SweetAlert2 dengan versi tanpa eval.
    |
    */

    'csp' => [
        'report_only' => (bool) env('CSP_REPORT_ONLY', false),

        'report_uri' => env('CSP_REPORT_URI'),

        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => [
                "'self'",
                "'unsafe-inline'",
                "'unsafe-eval'",
                'https://cdn.jsdelivr.net',
                'https://cdn.lordicon.com',
                'https://cdnjs.cloudflare.com',
                'https://js.pusher.com',
                'https://code.jquery.com',
                'https://stackpath.bootstrapcdn.com',
            ],
            'style-src' => [
                "'self'",
                "'unsafe-inline'",
                'https://fonts.googleapis.com',
                'https://fonts.bunny.net',
                'https://cdn.jsdelivr.net',
                'https://cdnjs.cloudflare.com',
                'https://stackpath.bootstrapcdn.com',
            ],
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'font-src' => [
                "'self'",
                'data:',
                'https://fonts.gstatic.com',
                'https://fonts.bunny.net',
                'https://cdn.jsdelivr.net',
                'https://cdnjs.cloudflare.com',
            ],
            'connect-src' => array_merge([
                "'self'",
                'https://cdn.lordicon.com',
                'https://media.lordicon.com',
                'https://nominatim.openstreetmap.org',
            ], $pusherHosts),
            'media-src' => ["'self'", 'https:', 'data:', 'blob:'],
            'frame-src' => [
                "'self'",
                'https://www.google.com',
                'https://maps.google.com',
                'https://drive.google.com',
            ],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Strict Transport Security
    |--------------------------------------------------------------------------
    |
    | Header HSTS hanya dikirim pada request HTTPS. Preload tidak diaktifkan
    | secara default karena pendaftaran preload bersifat permanen dan sulit
    | dibatalkan.
    |
    */

    'hsts' => [
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', true),
        'preload' => (bool) env('SECURITY_HSTS_PRELOAD', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Minimum PHP Version
    |--------------------------------------------------------------------------
    |
    | Dipakai oleh `php artisan security:preflight`. Nilai default mengikuti
    | versi yang dipakai produksi dan sudah memuat patch keamanan terbaru.
    | Ubah lewat SECURITY_MIN_PHP_VERSION bila server memakai rilis lain.
    |
    */

    'min_php_version' => env('SECURITY_MIN_PHP_VERSION', '8.4.28'),

];

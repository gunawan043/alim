<?php

return [
    'driver' => env('SESSION_DRIVER', 'database'),
    'lifetime' => env('SESSION_LIFETIME', 120),
    'expire_on_close' => false,
    'encrypt' => false,
    'files' => storage_path('framework/sessions'),
    'connection' => env('SESSION_CONNECTION'),
    'table' => 'sessions',
    'store' => env('SESSION_STORE'),
    'lottery' => [2, 100],
    'cookie' => env('SESSION_COOKIE', 'laravel_session'),
    'path' => '/',
    'domain' => env('SESSION_DOMAIN', '.localhost'),
    // Cookie session wajib Secure di produksi. Jangan hanya bergantung pada
    // APP_URL: salah tulis scheme di sana tidak boleh membuat cookie turun
    // menjadi non-Secure.
    'secure' => (bool) env(
        'SESSION_SECURE_COOKIE',
        env('APP_ENV', 'production') === 'production'
            || str_starts_with((string) env('APP_URL', ''), 'https://')
    ),
    'http_only' => true,
    'same_site' => env('SESSION_SAME_SITE', 'lax'),
];

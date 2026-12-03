<?php

/*
|--------------------------------------------------------------------------
| SEO & Agent Discovery
|--------------------------------------------------------------------------
| Nilai kontak organisasi dipakai oleh JSON-LD Organization di halaman
| publik. Isi lewat variabel lingkungan agar halaman rilis tidak perlu
| diubah saat data berubah.
*/

return [

    // Tanggal terakhir konten publik diperbarui (SITEMAP_LASTMOD).
    'lastmod' => env('SEO_SITEMAP_LASTMOD', '2026-12-03'),

    // Versi aplikasi yang dipakai MCP Server Card.
    'version' => env('APP_VERSION', '1.0.0'),

    'organization' => [
        'name' => env('SEO_ORG_NAME', 'ALIM'),
        'legal_name' => env('SEO_ORG_LEGAL_NAME', 'Ponpes Abu Hurairah Mataram'),
        'url' => env('SEO_ORG_URL', 'https://alim.abuhurairah.id'),
        'email' => env('SEO_ORG_EMAIL', ''),
        'phone' => env('SEO_ORG_PHONE', ''),
        'address' => env('SEO_ORG_ADDRESS', 'Mataram, Nusa Tenggara Barat, Indonesia'),
        'logo' => env('SEO_ORG_LOGO', '/build/images/alim-sm-light.png'),
        // Pisahkan dengan koma; kosongkan bila belum ada profil resmi.
        'same_as' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SEO_ORG_SAME_AS', ''))
        ))),
    ],

];

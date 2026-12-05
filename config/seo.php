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
        'locality' => env('SEO_ORG_LOCALITY', 'Mataram'),
        'region' => env('SEO_ORG_REGION', 'Nusa Tenggara Barat'),
        'country' => env('SEO_ORG_COUNTRY', 'ID'),
        'logo' => env('SEO_ORG_LOGO', '/build/images/alim-sm-light.png'),
        'description' => 'ALIM (Academic Learning & Information Management) adalah sistem informasi manajemen pendidikan untuk sekolah dan pesantren: data GTK, santri, akademik, keasramaan, dan administrasi dalam satu platform.',
        // Profil resmi di luar situs (sosial, direktori) agar agen dapat
        // memastikan entitas yang sama. Pisahkan dengan koma; kosongkan bila
        // belum ada profil resmi — node sameAs hanya muncul bila terisi.
        'same_as' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SEO_ORG_SAME_AS', ''))
        ))),
        // Halaman/fitur yang ditawarkan ALIM; dipakai untuk node
        // ItemList/Service pada JSON-LD halaman masuk.
        'services' => [
            ['name' => 'Data GTK', 'description' => 'Profil guru dan tenaga kependidikan, jabatan, dan beban kerja.'],
            ['name' => 'Akademik', 'description' => 'Tahun ajaran, kelas, jadwal KBM, penilaian, dan rapor.'],
            ['name' => 'Keasramaan', 'description' => 'Santri mukim, kamar, izin, dan kegiatan asrama.'],
            ['name' => 'Administrasi', 'description' => 'Surat, surat keputusan, arsip, dan verifikasi dokumen.'],
            ['name' => 'Keuangan dan sarpras', 'description' => 'Tagihan, inventaris, dan pemeliharaan.'],
        ],
    ],

];

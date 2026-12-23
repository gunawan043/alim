<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // Feed Instagram resmi pondok untuk Beranda aplikasi wali.
    'instagram' => [
        'handle' => env('INSTAGRAM_HANDLE', 'ponpesabuhurairah'),
        'access_token' => env('INSTAGRAM_ACCESS_TOKEN'),
        'graph_url' => env('INSTAGRAM_GRAPH_URL', 'https://graph.instagram.com'),
        'cache_minutes' => (int) env('INSTAGRAM_CACHE_MINUTES', 60),
    ],

    /*
    | Login Google aplikasi mobile wali: daftar client ID OAuth (Android, iOS,
    | web) yang boleh menjadi `aud` Google ID token, dipisah koma. Kosong =
    | login Google ditolak (fail closed).
    */
    'google_mobile' => [
        'client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GOOGLE_MOBILE_CLIENT_IDS', ''))
        ))),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Recruitment API (untuk Applicant App)
    |--------------------------------------------------------------------------
    |
    | Konfigurasi untuk koneksi ke Applicant App (recruitment) untuk
    | mengirim notifikasi email ke applicant melalui shared database.
    |
    */
    'recruitment_api' => [
        'url' => env('RECRUITMENT_API_URL', 'http://localhost:8000'),
        'token' => env('RECRUITMENT_API_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | POS / Kasir Integration API
    |--------------------------------------------------------------------------
    |
    | Static API key used by the external POS (kasir) application to pull
    | master data (satuan kerja, kepegawaian, santri, sekolah, dll) from ALIM.
    |
    | - POS_API_KEY          : long random secret (min. 32 chars), empty disables
    |                          the whole /api/pos/v1 integration.
    | - POS_API_HEADER       : custom header name carrying the key. Defaults to
    |                          a non-generic name so automated scanners miss it.
    | - POS_ALLOWED_IPS      : optional comma-separated IP allowlist of the POS
    |                          server(s). Empty = any IP. Supports CIDR.
    |
    | The key is also accepted via `Authorization: Bearer <key>` for tooling.
    |
    */
    'pos' => [
        'api_key' => env('POS_API_KEY', ''),
        'header' => env('POS_API_HEADER', 'X-ALIM-POS-KEY'),
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('POS_ALLOWED_IPS', ''))
        ))),

        // Tolak request non-HTTPS saat APP_ENV=production.
        'require_https' => env('POS_REQUIRE_HTTPS', true),

        // Batas percobaan autentikasi gagal per IP per menit.
        'auth_fail_limit' => env('POS_AUTH_FAIL_LIMIT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Recruitment Integration API (inbound)
    |--------------------------------------------------------------------------
    |
    | Digunakan oleh aplikasi recruitment (applicant app) untuk menarik data
    | referensi milik Personalia: pegawai/GTK, satuan kerja, jabatan, jenis
    | GTK, sekolah, dan role. Endpoint: /api/recruitment/v1/*.
    |
    | Catatan: RECRUITMENT_API_URL/TOKEN di bawah adalah arah keluar (ALIM
    | memanggil aplikasi recruitment untuk dokumen/notifikasi) — berbeda
    | dengan kunci masuk di sini.
    |
    */
    'recruitment' => [
        'api_key' => env('RECRUITMENT_INTEGRATION_KEY', ''),
        'header' => env('RECRUITMENT_INTEGRATION_HEADER', 'X-ALIM-RECRUITMENT-KEY'),
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('RECRUITMENT_INTEGRATION_ALLOWED_IPS', ''))
        ))),
        'require_https' => env('RECRUITMENT_INTEGRATION_REQUIRE_HTTPS', true),
        'auth_fail_limit' => env('RECRUITMENT_INTEGRATION_AUTH_FAIL_LIMIT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | ALIM Connect Approval Command API (inbound)
    |--------------------------------------------------------------------------
    |
    | Dedicated key for POST /api/connect/v1/approval-commands. It is separate
    | from POS/Recruitment and from the future read-only organization API.
    | The key grants approval-command access only; it is not a generic write
    | credential.
    |
    */
    'connect_approval' => [
        'api_key' => env('CONNECT_APPROVAL_API_KEY', ''),
        'header' => env('CONNECT_APPROVAL_API_HEADER', 'X-ALIM-CONNECT-APPROVAL-KEY'),
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CONNECT_APPROVAL_ALLOWED_IPS', ''))
        ))),
        'require_https' => env('CONNECT_APPROVAL_REQUIRE_HTTPS', true),
        'auth_fail_limit' => env('CONNECT_APPROVAL_AUTH_FAIL_LIMIT', 10),

        // Cakupan key. Hanya `approval:command` yang diizinkan; key ini tidak
        // boleh dipakai untuk membaca master organisasi atau menulis entitas
        // Core lainnya.
        'scopes' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CONNECT_APPROVAL_SCOPES', 'approval:command'))
        ))),

        // Batas atas durasi izin yang boleh diputuskan lewat command. Ini
        // pengaman operasional, bukan aturan bisnis baru: tanggal tetap
        // dihitung dari waktu keberangkatan yang sudah tercatat di Core.
        'max_duration_days' => (int) env('CONNECT_APPROVAL_MAX_DURATION_DAYS', 365),

        // Redaksi/retensi awal pesan WhatsApp: simpan hanya cuplikan terbatas.
        // Kebijakan retensi final tetap memerlukan keputusan pemilik sistem.
        'message_text_max_length' => (int) env('CONNECT_APPROVAL_MESSAGE_TEXT_MAX_LENGTH', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | ALIM Connect SSO Handoff (inbound exchange)
    |--------------------------------------------------------------------------
    |
    | Dedicated service key used by Connect to exchange a one-time handoff code
    | server-side. It grants only sso:exchange and is not a generic write key.
    |
    */
    'connect_sso' => [
        'api_key' => env('CONNECT_SSO_API_KEY', ''),
        'header' => env('CONNECT_SSO_API_HEADER', 'X-ALIM-CONNECT-SSO-KEY'),
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CONNECT_SSO_ALLOWED_IPS', ''))
        ))),
        'require_https' => env('CONNECT_SSO_REQUIRE_HTTPS', true),
        'auth_fail_limit' => env('CONNECT_SSO_AUTH_FAIL_LIMIT', 10),
        'scopes' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CONNECT_SSO_SCOPES', 'sso:exchange'))
        ))),
        'handoff_url' => env('CONNECT_SSO_HANDOFF_URL', ''),
        'handoff_ttl' => (int) env('CONNECT_SSO_HANDOFF_TTL', 60),
        'frame_origin' => env('CONNECT_SSO_FRAME_ORIGIN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Connect — Core memanggil Connect (arah keluar)
    |--------------------------------------------------------------------------
    |
    | Berbeda dari `connect_sso` di atas, yang mengatur kepercayaan Connect
    | terhadap Core. Di sini alamat API dan key ber-role OPERATOR yang
    | dipakai Core untuk mengirim pesan lewat sesi WhatsApp Connect.
    | Nilai database (Pengaturan Sistem) lebih dulu; env hanya fallback.
    |
    */
    'connect' => [
        'base_url' => env('CONNECT_BASE_URL', ''),
        'session_id' => env('CONNECT_SESSION_ID', ''),
        'api_key' => env('CONNECT_API_KEY', ''),
        'header' => 'X-API-Key',
    ],

    /*
    |--------------------------------------------------------------------------
    | POS Procurement (ALIM → POS)
    |--------------------------------------------------------------------------
    |
    | ALIM memanggil API pengadaan POS untuk katalog, pengajuan, dan status.
    | Nilai database di Pengaturan → Integrasi POS menjadi sumber utama;
    | env di bawah hanya fallback.
    |
    */
    'pos_procurement' => [
        'base_url' => env('POS_PROCUREMENT_URL', ''),
        'api_key' => env('POS_PROCUREMENT_KEY', ''),
        'header' => env('POS_PROCUREMENT_HEADER', 'X-POS-PROCUREMENT-KEY'),
        'timeout' => env('POS_PROCUREMENT_TIMEOUT', 15),
        'verify_ssl' => env('POS_PROCUREMENT_VERIFY_SSL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Push Notification Native — FCM + APNs
    |--------------------------------------------------------------------------
    |
    | FCM memakai service account Firebase (JSON). APNs memakai auth key .p8.
    | Nilai ini adalah fallback environment; pengaturan utama tersedia di
    | Super Admin > Pengaturan Sistem > Push Mobile dan disimpan terenkripsi.
    |
    */
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID', ''),
        'service_account_json' => env('FCM_SERVICE_ACCOUNT_JSON', ''),
        'service_account_path' => env('FCM_SERVICE_ACCOUNT_PATH', ''),
    ],

    'web_push' => [
        'vapid_public_key' => env('WEB_PUSH_VAPID_PUBLIC_KEY', ''),
        'vapid_private_key' => env('WEB_PUSH_VAPID_PRIVATE_KEY', ''),
        'vapid_subject' => env('WEB_PUSH_VAPID_SUBJECT', ''),
    ],

    'apns' => [
        'key_id' => env('APNS_KEY_ID', ''),
        'team_id' => env('APNS_TEAM_ID', ''),
        'bundle_id' => env('APNS_BUNDLE_ID', env('IOS_BUNDLE_ID', 'com.alim.app')),
        'private_key' => env('APNS_PRIVATE_KEY', ''),
        'private_key_path' => env('APNS_PRIVATE_KEY_PATH', ''),
        'environment' => env('APNS_ENVIRONMENT', 'production'),
    ],

];

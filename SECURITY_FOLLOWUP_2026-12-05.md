# TINDAK LANJUT PEMERIKSAAN KEAMANAN — ALIM

**Tanggal:** 2026-12-05
**Target:** https://alim.abuhurairah.id
**Stack:** Laravel 12 / PHP 8.4.x / Hostinger (hcdn)
**Ruang lingkup:** menindaklanjuti temuan laporan pemeriksaan awal (CSP report-only, cookie/session, CSRF, endpoint publik, dan kerentanan dependensi).

---

## 1. RINGKASAN TINDAKAN

| Temuan awal | Tindakan | Status |
|---|---|---|
| CSP masih `REPORT-ONLY` | CSP kini dikirim sebagai header **enforced** (`Content-Security-Policy`), dengan opsi rollback via `CSP_REPORT_ONLY=true` | Selesai |
| Kebijakan CSP tersebar & route-specific bisa kehilangan direktif global | Dibuat builder terpusat `App\Support\CspPolicy`; halaman WhatsApp Connect memakai kebijakan global + override `frame-src`/`form-action` | Selesai |
| Cookie/session perlu diverifikasi | `Secure` otomatis aktif di produksi (tidak hanya bergantung `APP_URL`); `HttpOnly` dan `SameSite` diuji | Selesai |
| Session management perlu diuji | Ditambah regresi session fixation: ID sesi wajib berubah setelah login | Selesai |
| CSRF perlu dipastikan | Middleware CSRF tetap aktif pada grup `web`; `/api/*` memakai token/API key. Tidak ada perubahan yang melemahkan CSRF | Terverifikasi |
| Endpoint publik berpotensi membocorkan data | `llms.txt`, `index.md`, `.well-known/mcp/server-card.json` hanya memuat informasi produk publik; tidak ada kredensial/data internal | Terverifikasi |
| Webhook WhatsApp **fail-open** bila app secret kosong | `WhatsAppWebhookController` kini menolak semua request bila `wa_meta_app_secret` belum diset (fail closed) | Selesai |
| Artefak debug di document root (`public/tmp-*.html`) | Dipindah ke `storage/app/tmp/`; `deploy.sh` membersihkan `public/tmp-*.html` setiap deploy | Selesai |
| File unggahan berpotensi dieksekusi sebagai PHP | `public/.htaccess` menolak PHP di `/storage/`; `storage/app/public/.htaccess` mematikan handler PHP | Selesai |
| Halaman terautentikasi bisa tersimpan di cache | Response login memakai `Cache-Control: no-store, no-cache, must-revalidate, private` | Selesai |
| Enumerasi token verifikasi surat | `/verifikasi-surat/{token}` diberi rate limit 30/menit | Selesai |
| Endpoint mobile publik membocorkan versi Laravel/PHP, driver DB, latensi | `/api/mobile/v1/build`, `system/status`, dan `health` kini hanya mengembalikan versi aplikasi + status sehat/tidak | Selesai |
| Login/OTP/registrasi mobile tanpa limiter khusus | Endpoint auth mobile memakai `throttle:login`; limiter membaca `email` selain `identity` | Selesai |
| Kerentanan dependensi (tidak disebut di laporan awal) | `composer audit` menemukan **49 advisory pada 9 paket**; seluruhnya diperbarui hingga **0 advisory** | Selesai |
| Versi PHP | `security:preflight` kini memeriksa versi minimum PHP (default 8.4.28) | Selesai |

---

## 2. PERUBAHAN KODE

### 2.1 CSP enforced & terpusat

- **Baru:** `config/security.php`
  - `security.csp.report_only` (default `false`)
  - `security.csp.report_uri`
  - daftar direktif CSP
  - konfigurasi HSTS
  - `security.min_php_version`
- **Baru:** `app/Support/CspPolicy.php`
  - Sumber tunggal pembentukan header CSP.
  - Mendukung override direktif tanpa menghapus direktif global lain.
  - Menambahkan `upgrade-insecure-requests` hanya pada request HTTPS.
- **Diubah:** `app/Http/Middleware/WebSecurityHeaders.php`
  - Mengirim `Content-Security-Policy` (bukan report-only) secara default.
  - Tidak menimpa CSP route-specific yang sudah dipasang controller.
  - HSTS memakai konfigurasi `security.hsts.*`.
  - Deteksi HTTPS memakai `request->isSecure()` **atau** `APP_URL` https, sehingga HSTS/`upgrade-insecure-requests` tetap aktif bila TLS diterminasi CDN dan `TRUSTED_PROXIES` belum lengkap.
- **Diperketat:** daftar direktif CSP
  - `default-src 'self'` (tidak lagi `https: data: blob:`).
  - `script-src`/`style-src` hanya mengizinkan CDN yang benar-benar dipakai: jsDelivr, LordIcon, cdnjs, Pusher, Google Fonts, Bunny Fonts, jQuery, BootstrapCDN.
  - `connect-src` hanya `'self'`, LordIcon, Nominatim, dan host Pusher sesuai cluster (`api-`, `ws-`, `sockjs-`), tanpa wildcard.
  - `frame-src` eksplisit: `'self'`, Google Maps, Google Drive.
  - `worker-src`, `media-src`, dan `manifest-src` didefinisikan eksplisit.
- **Diubah:** `app/Http/Controllers/WhatsAppConnectController.php`
  - Kebijakan CSP halaman Connect dibangun dari kebijakan global.
  - `frame-src` dan `form-action` mengizinkan origin Connect yang dikonfigurasi (agar iframe + form handoff tidak diblokir saat enforcement aktif).

### 2.2 CORS

- **Diubah:** `config/cors.php`
  - Origin di-`trim` dan difilter agar spasi tidak membuat origin valid gagal cocok.
  - `X-CSRF-TOKEN` dan `X-XSRF-TOKEN` masuk allowlist header.
  - Preflight cache `max_age` menjadi 86400 detik.
  - Bila `*` dipakai, `supports_credentials` otomatis `false` agar tidak menghasilkan kombinasi tidak valid yang ditolak browser.

### 2.3 Cookie & session

- **Diubah:** `config/session.php`
  - `session.secure` bernilai `true` bila `APP_ENV=production`, walaupun `APP_URL` salah tulis scheme.
  - `HttpOnly` tetap `true`; `SameSite` default `lax`.
- **Test baru:** `tests/Feature/Auth/AuthenticationTest.php`
  - `test_successful_login_regenerates_session_id` — mencegah session fixation.
- **Cache:** response untuk pengguna terautentikasi kini memakai
  `Cache-Control: no-store, no-cache, must-revalidate, private` agar data
  pribadi tidak tersimpan di browser atau CDN. Aset statis tidak terpengaruh.

### 2.4 Webhook, unggahan, dan endpoint publik

- **Diubah:** `app/Http/Controllers/WhatsAppWebhookController.php`
  - Sebelumnya signature hanya divalidasi jika secret diisi; tanpa secret, request apa pun diterima.
  - Sekarang secret kosong → **403** dan log peringatan (fail closed).
- **Diubah:** `public/.htaccess`
  - `RewriteRule ^storage/.*\.(php|phtml|phar|php[0-9])$ - [F,L,NC]` menolak eksekusi skrip dari direktori unggahan.
- **Baru:** `storage/app/public/.htaccess`
  - `Options -Indexes` dan `FilesMatch` menolak ekstensi skrip (php, phtml, phar, php7/8).
- **Diubah:** `deploy.sh`
  - Membersihkan `public/tmp-*.html` setelah `git reset` agar artefak debug tidak tersaji web.
- **Diubah:** `routes/web.php`
  - `/verifikasi-surat/{token}` memakai `throttle:30,1` untuk mencegah enumerasi token.
- **Diubah:** `app/Http/Middleware/WebSecurityHeaders.php`
  - Response pengguna terautentikasi memakai `Cache-Control: no-store` (lihat §2.3).
- **Diubah:** `app/Http/Middleware/SecurityHeadersMiddleware.php`
  - CSP API diperketat menjadi `default-src 'none'; frame-ancestors 'none'` (respons JSON tidak butuh script/style).
  - `X-Frame-Options: DENY`, `Permissions-Policy` minimal, HSTS memakai konfigurasi yang sama dengan web.
- **Diubah:** `app/Http/Controllers/Api/Mobile/V1/VersionController.php`
  - `build` tidak lagi mengirim `laravel_version`/`php_version`; `git_commit` dipotong 7 karakter.
  - `system/status` dan `health` hanya mengirim flag `healthy`, tanpa driver, latensi, atau pesan error internal.
  - Test `MobileVersionEndpointTest` diperbarui untuk memastikan tidak ada kebocoran tersebut.
- **Diubah:** `routes/api.php` dan `app/Providers/RouteServiceProvider.php`
  - `login`, `register`, `google`, `two-factor/verify`, `two-factor/resend`, `forgot-password`, dan `reset-password` mobile memakai `throttle:login`.
  - Limiter `login` membaca `email` bila `identity` tidak ada, sehingga limit per-identitas juga berlaku di mobile.

### 2.5 Preflight keamanan

- **Diubah:** `app/Console/Commands/SecurityPreflightCommand.php`
  - Pemeriksaan baru: `PHP >= SECURITY_MIN_PHP_VERSION`, `CSP enforced`, `HSTS >= 1 tahun`, `CORS bukan wildcard`.
  - Pemeriksaan lama tetap: `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL` HTTPS, cookie session, log level, database bukan root, trusted proxies, 2FA, admin IP allowlist, backup.

---

## 3. PEMBARUAN DEPENDENSI

`composer audit` sebelum pembaruan: **49 security advisories pada 9 paket**.

| Paket | Sebelum | Sesudah |
|---|---|---|
| laravel/framework | v12.70.1 | **v12.75.0** |
| symfony/http-foundation | v7.4.21 | **v7.4.25** |
| symfony/http-kernel | v7.4.21 | **v7.4.25** |
| symfony/mailer | v7.4.19 | **v7.4.24** |
| symfony/mime | v7.4.19 | **v7.4.24** |
| symfony/routing | v7.4.21 | **v7.4.24** |
| symfony/yaml | v7.4.21 | **v7.4.25** |
| web-token/jwt-library | 4.2.3 | **4.3.1** |
| firebase/php-jwt | v6.11.1 | **v7.2.2** |

Hasil akhir:

```text
composer audit
No security vulnerability advisories found.
```

Catatan: `firebase/php-jwt` naik dari v6 ke v7. Pemakaian di `FcmService` dan `ApnsService` hanya `JWT::encode(...)` dengan kunci RSA/EC yang valid, sehingga tetap kompatibel. Test push terkait lulus.

---

## 4. VERIFIKASI

Perintah yang dijalankan:

```bash
php -l <file yang diubah>
php artisan test tests/Feature/SecurityHardeningTest.php \
  tests/Feature/WhatsAppConnectSsoTest.php \
  tests/Feature/SecurityAuthorizationTest.php \
  tests/Feature/Auth/AuthenticationTest.php \
  tests/Feature/WhatsAppOfficialGatewayTest.php \
  tests/Feature/SuratMenyuratSmokeTest.php \
  tests/Feature/AgentDiscoveryTest.php \
  tests/Feature/DeployRouteAndHealthTest.php \
  tests/Feature/MobileVersionEndpointTest.php \
  tests/Feature/SuperAdmin/PushSettingsTest.php \
  tests/Feature/WebPushNotificationTest.php \
  tests/Feature/Mobile/PushNotificationTest.php \
  tests/Feature/MobileAuthTest.php \
  tests/Feature/MobileAuthSprint2Test.php \
  tests/Feature/MobileTwoFactorTest.php \
  tests/Feature/MobileWaliSecurityTest.php
php artisan security:preflight
composer audit
```

Hasil:

- **137 test lulus** (563 assertion), 11 test di-skip, pada batch akhir yang mencakup keamanan header, CSP, SSO Connect, otorisasi, autentikasi/session fixation, webhook WhatsApp, verifikasi surat, agent discovery, deploy/health, endpoint versi mobile, auth mobile, dan push.
- `security:preflight`: tidak ada kegagalan kritis pada konfigurasi yang diperiksa.
- `composer audit`: **0 advisory**.
- Pint: seluruh file yang diubah lolos pemeriksaan gaya.

Header yang diharapkan setelah deploy:

```text
Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net ...; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com ...; connect-src 'self' ...; frame-src 'self' https://www.google.com ...; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'; upgrade-insecure-requests
Strict-Transport-Security: max-age=31536000; includeSubDomains
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Referrer-Policy: strict-origin-when-cross-origin
Cache-Control: no-store, no-cache, must-revalidate, private   # hanya saat login
```

Tidak lagi ada `Content-Security-Policy-Report-Only` pada halaman web biasa.

---

## 5. LANGKAH DEPLOY

1. **Pasang dependensi baru** (composer.lock berubah):
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
   atau, bila server melakukan update langsung:
   ```bash
   composer update --no-dev --optimize-autoloader
   ```

2. **Pastikan environment produksi:**
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://alim.abuhurairah.id
   LOG_LEVEL=info

   SESSION_DRIVER=redis        # atau database/file sesuai server
   SESSION_SECURE_COOKIE=true
   SESSION_SAME_SITE=lax
   SESSION_LIFETIME=120

   CSP_REPORT_ONLY=false
   CSP_REPORT_URI=
   SECURITY_HSTS_MAX_AGE=31536000
   SECURITY_HSTS_INCLUDE_SUBDOMAINS=true
   SECURITY_HSTS_PRELOAD=false
   SECURITY_MIN_PHP_VERSION=8.4.28
   ```

3. **Bersihkan & bangun cache konfigurasi:**
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

4. **Jalankan preflight:**
   ```bash
   php artisan security:preflight
   ```

5. **Verifikasi header dari luar:**
   ```bash
   curl -sI https://alim.abuhurairah.id/login | grep -iE 'content-security|strict-transport|x-frame|x-content|referrer|permissions'
   ```

6. **Uji manual halaman penting** setelah CSP enforced:
   - Login dan dashboard.
   - Halaman dengan grafik/editor (CKEditor, chart, DataTables).
   - Halaman WhatsApp Connect (iframe + tombol handoff).
   - Unggah berkas dan formulir yang memakai `form.action` dinamis.

   Jika ada aset yang terblokir, lihat Console browser. Untuk rollback sementara:
   ```dotenv
   CSP_REPORT_ONLY=true
   ```
   lalu `php artisan config:cache`. Setelah akar masalah diperbaiki, kembalikan ke `false`.

---

## 6. SISA RISIKO & REKOMENDASI BERIKUTNYA

1. **CSP masih memakai `'unsafe-inline'` dan `'unsafe-eval'`.** Ini disengaja dan sudah diukur:
   - Ada **473 inline `<script>`** di **430 file Blade**, **4.962 inline style attribute**, dan **1.075 inline event handler**. Menghapus `'unsafe-inline'` tanpa refactor akan mematikan UI.
   - `'unsafe-eval'` dibutuhkan oleh **LordIcon** (Lottie expression) dan **SweetAlert2** (`swal-function-param`). Menghapusnya akan merusak ikon animasi dan sebagian dialog.
   - Wildcard `https:` sudah **dihapus** dari `default-src`, `script-src`, `style-src`, `font-src`, dan `connect-src`; hanya origin yang terinventarisasi yang diizinkan.
   - Jalur penuntasan berikutnya: migrasi `<script>`/`<style>` ke nonce/hash, ganti handler `on*=` dengan `addEventListener`, lalu ganti player LordIcon/SweetAlert2 dengan versi tanpa eval. Setelah itu `'unsafe-inline'`/`'unsafe-eval'` bisa dihapus dan `script-src-attr`/`style-src-attr` dinonaktifkan.
2. **PHP server:** terverifikasi PHP 8.4.28 (web & CLI). Tetap cek rilis patch terbaru secara berkala; CVE yang disebut laporan awal tidak dapat diverifikasi dari repositori.
3. **2FA:** setelah admin memasang TOTP melalui Profil → Keamanan Akun, kebijakan global `super_admin` aktif otomatis (lihat §7). Preflight `2FA aktif` dan `Admin TOTP` akan hijau setelah itu. Backup sudah terjadwal dan preflight produksi OK.
4. **Admin IP allowlist** tetap opsional. Perlindungan utama area admin kini 2FA TOTP; allowlist bisa diisi bila IP admin stabil.
5. **Trusted proxies:** audit log produksi menunjukkan IP klien asli yang beragam, jadi `$request->ip()`/rate limit bekerja tanpa `TRUSTED_PROXIES`. Jangan isi dengan nilai yang tidak pasti karena bisa merusak deteksi IP.
6. **Audit dependensi berkala.** Workflow `.github/workflows/security-audit.yml` menjalankan `composer audit` pada perubahan `composer.json`/`composer.lock`, setiap PR, dan setiap Senin 02:00 UTC. Advisory baru akan menggagalkan CI.
7. **Rate limiting & monitoring login** sudah ada di aplikasi; pastikan log dan alert benar-benar dipantau di produksi.
8. **Audit npm frontend** menemukan 5 advisory (1 moderate, 4 high) pada `echarts@5.6.0`, `lodash-es@4.17.21` (via simplebar), serta `socket.io-client`/`engine.io-client`/`ws` (via laravel-echo). Jalur socket.io/ws tidak dipakai karena aplikasi memakai Pusher, tetapi `echarts` dan `lodash-es` ikut ter-bundle di `public/build`. Perbaikannya memerlukan upgrade dependensi frontend **dan rebuild `public/build`** dengan pipeline aset yang ada, diikuti uji visual seluruh halaman chart/UI. Ini tidak dilakukan otomatis di sesi ini karena `npm run build` akan menghapus isi `public/build` dan hanya membangun Vite entry, sementara vendor libs disalin lewat proses terpisah.

---

## 7. 2FA TOTP-FIRST (TINDAK LANJUT LANJUTAN)

Masalah: satu-satunya Super Admin aktif tidak memiliki nomor HP/WhatsApp, sehingga OTP WhatsApp tidak mungkin dikirim; email juga kadang terputus. Setup TOTP sebelumnya baru bisa dilakukan setelah 2FA global aktif — ayam-dan-telur.

Perbaikan:

- **TOTP bisa dipasang sebelum 2FA global aktif** (`ProfileSecurityController::setupTotp`).
- **Login memakai TOTP sebagai kanal utama** bila authenticator sudah aktif; email/WhatsApp tidak lagi ditunggu (`LoginController::startTwoFactorChallenge`).
- **Pengguna dengan TOTP selalu memakai 2FA**, bahkan bila kebijakan global belum aktif (`shouldUseTwoFactor`).
- **Aktivasi otomatis dan aman**: saat semua Super Admin aktif sudah mengonfirmasi TOTP, kebijakan global otomatis diset `security_2fa_enabled=1` dan `security_2fa_scope=super_admin` (`enableTwoFactorPolicyWhenReady`).
- **Command baru** `php artisan security:enable-2fa --scope=super_admin` menolak aktivasi bila masih ada Super Admin tanpa TOTP (kecuali `--force`).
- **Nonaktifkan TOTP wajib konfirmasi password** untuk mencegah sesi yang dibajak melemahkan 2FA.
- **Kode pemulihan** bisa dibuat setelah TOTP aktif, tanpa menunggu 2FA global.
- **Preflight** menambah pemeriksaan `Admin TOTP` (semua Super Admin punya authenticator).

Langkah untuk admin:
1. Login ke ALIM.
2. Buka menu profil (kanan atas) → **Keamanan Akun**.
3. Klik **Aktifkan Authenticator**, scan QR dengan Google Authenticator / Microsoft Authenticator / Authy.
4. Masukkan kode 6 digit untuk konfirmasi.
5. Buat **Kode Pemulihan** dan simpan di tempat aman.
6. Setelah semua Super Admin melakukannya, 2FA global `super_admin` aktif otomatis.

Catatan: OTP WhatsApp untuk akun admin tetap tidak bisa dipakai selama akun belum memiliki nomor HP/WA. TOTP menghilangkan ketergantungan itu. Jika ingin WA sebagai cadangan, isi nomor WA pada profil admin.

## 8. CATATAN PENTING

- Perubahan ini **tidak menyentuh** `.env` berisi rahasia. Variabel baru hanya ditambahkan ke `.env.example` dan `.env.production.example`; nilai produksi harus diisi di server.
- Worktree memiliki perubahan lain yang **bukan bagian dari tindak lanjut ini** (fitur akademik/nilai/SK). Perubahan tersebut tidak diubah atau dikembalikan.
- Setelah deploy, jalankan kembali `php artisan security:preflight` dan `composer audit` sebagai bukti akhir.

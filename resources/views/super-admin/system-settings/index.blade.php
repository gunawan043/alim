@extends('layouts.master')
@section('title') Pengaturan Sistem @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Super Admin @endslot
        @slot('title') Pengaturan Sistem @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Tanpa blok ini, kegagalan (alamat tak valid, validasi, atau SMTP
         menolak) kembali ke halaman tanpa penjelasan — persis gejala
         "tombol Test Email tidak berpengaruh". --}}
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {!! nl2br(e(session('error'))) !!}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Pengaturan belum disimpan.</strong> Periksa isian berikut:
            <ul class="mb-0 mt-1">
                @foreach($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'general' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'general']) }}">
                                <i class="ri-settings-3-line me-1"></i> Umum
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'qr' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'qr']) }}">
                                <i class="ri-qr-code-line me-1"></i> QR Code
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'email' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'email']) }}">
                                <i class="ri-mail-settings-line me-1"></i> Email
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'security' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'security']) }}">
                                <i class="ri-shield-keyhole-line me-1"></i> Keamanan
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'asrama' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'asrama']) }}">
                                <i class="ri-home-heart-line me-1"></i> Asrama
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'notifications' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'notifications']) }}">
                                <i class="ri-notification-3-line me-1"></i> Notifikasi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'push' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'push']) }}">
                                <i class="ri-smartphone-line me-1"></i> Push Mobile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'pos-api' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'pos-api']) }}">
                                <i class="ri-plug-line me-1"></i> Integrasi POS
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'recruitment-api' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'recruitment-api']) }}">
                                <i class="ri-user-search-line me-1"></i> Integrasi Recruitment
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'connect-sso' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'connect-sso']) }}">
                                <i class="ri-whatsapp-line me-1"></i> WhatsApp Connect
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'google-drive' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'google-drive']) }}">
                                <i class="ri-google-line me-1"></i> Google Drive
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'service-center' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'service-center']) }}">
                                <i class="ri-customer-service-2-line me-1"></i> Service Center
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'cache' ? 'active' : '' }}"
                                href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'cache']) }}">
                                <i class="ri-database-2-line me-1"></i> Cache & Utils
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="card-body">
                    <form method="POST" action="{{ route('user.sa.system-settings.update', ['userId' => $userId]) }}" enctype="multipart/form-data">
                        @csrf

                        {{-- TAB: QR --}}
                        @if($tab === 'qr')
                            <input type="hidden" name="qr_settings" value="1">
                            <div class="row g-4">
                                <div class="col-md-6">
                                    <label class="form-label d-block">Logo pada QR Code</label>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                            name="qr_logo_enabled" id="qr_logo_enabled" value="1"
                                            {{ ($settings['qr_logo_enabled'] ?? '1') === '1' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="qr_logo_enabled">
                                            Tampilkan logo di tengah QR
                                        </label>
                                    </div>
                                    <div class="form-text">
                                        Berlaku untuk QR aset, QR kelas, QR perizinan, dan QR kunjungan.
                                        Error correction otomatis dinaikkan ke level H agar tetap terbaca.
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Ukuran logo</label>
                                    <select name="qr_logo_ratio" class="form-select">
                                        @foreach([0.18, 0.20, 0.22, 0.25] as $ratioOption)
                                            <option value="{{ $ratioOption }}"
                                                {{ (string) ($settings['qr_logo_ratio'] ?? '0.22') === (string) $ratioOption ? 'selected' : '' }}>
                                                {{ (int) round($ratioOption * 100) }}% lebar QR
                                            </option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">Semakin besar logo, semakin kecil toleransi kerusakan QR.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Upload logo baru</label>
                                    <input type="file" name="qr_logo" class="form-control" accept="image/png,image/jpeg,image/webp">
                                    <div class="form-text">PNG/JPG/WebP, maksimal 2 MB. Sebaiknya persegi dan berlatar transparan.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label d-block">Logo aktif</label>
                                    <div class="d-flex align-items-center gap-3">
                                        @if($qrLogoUrl)
                                            <img src="{{ $qrLogoUrl }}" alt="Logo QR aktif"
                                                style="height:56px;width:56px;object-fit:contain;border:1px solid #e5e7eb;border-radius:8px;padding:4px;background:#fff;">
                                        @else
                                            <span class="text-muted small">Belum ada logo.</span>
                                        @endif

                                        @if(!empty($settings['qr_logo_path']))
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="qr_logo_remove" value="1" id="qr_logo_remove">
                                                <label class="form-check-label" for="qr_logo_remove">
                                                    Hapus logo upload, kembali ke default
                                                </label>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: General --}}
                        @if($tab === 'general')
                            <div class="row g-4">
                                <div class="col-md-6">
                                    <label class="form-label">Nama Aplikasi</label>
                                    <input type="text" name="app_name" class="form-control"
                                        value="{{ $settings['app_name'] ?? '' }}" placeholder="Alim">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Tagline</label>
                                    <input type="text" name="app_tagline" class="form-control"
                                        value="{{ $settings['app_tagline'] ?? '' }}" placeholder="Sistem Manajemen GTK">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">URL Aplikasi</label>
                                    <input type="url" name="app_url" class="form-control"
                                        value="{{ $settings['app_url'] ?? '' }}" placeholder="https://Alim.example.com">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Email resmi</label>
                                    <input type="email" name="app_email" class="form-control"
                                        value="{{ $settings['app_email'] ?? '' }}" placeholder="admin@Alim.ac.id">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Telepon</label>
                                    <input type="text" name="app_phone" class="form-control"
                                        value="{{ $settings['app_phone'] ?? '' }}" placeholder="+62xxx">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Alamat</label>
                                    <input type="text" name="app_address" class="form-control"
                                        value="{{ $settings['app_address'] ?? '' }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Timezone</label>
                                    <select name="timezone" class="form-control">
                                        <option value="Asia/Jakarta" {{ ($settings['timezone'] ?? '') === 'Asia/Jakarta' ? 'selected' : '' }}>Asia/Jakarta (WIB)</option>
                                        <option value="Asia/Makassar" {{ ($settings['timezone'] ?? '') === 'Asia/Makassar' ? 'selected' : '' }}>Asia/Makassar (WITA)</option>
                                        <option value="Asia/Jayapura" {{ ($settings['timezone'] ?? '') === 'Asia/Jayapura' ? 'selected' : '' }}>Asia/Jayapura (WIT)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Format Tanggal</label>
                                    <select name="date_format" class="form-control">
                                        <option value="d/m/Y" {{ ($settings['date_format'] ?? '') === 'd/m/Y' ? 'selected' : '' }}>dd/mm/yyyy</option>
                                        <option value="Y-m-d" {{ ($settings['date_format'] ?? '') === 'Y-m-d' ? 'selected' : '' }}>yyyy-mm-dd</option>
                                        <option value="m/d/Y" {{ ($settings['date_format'] ?? '') === 'm/d/Y' ? 'selected' : '' }}>mm/dd/yyyy</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Pagination Default</label>
                                    <input type="number" name="pagination_default" class="form-control"
                                        value="{{ $settings['pagination_default'] ?? 20 }}" min="5" max="100">
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="registration_enabled" value="1"
                                            id="reg-enabled" {{ ($settings['registration_enabled'] ?? '1') == '1' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="reg-enabled">Registrasi user dibolehkan</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="maintenance_mode" value="1"
                                            id="maint-mode" {{ ($settings['maintenance_mode'] ?? '0') == '1' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="maint-mode">Mode Maintenance</label>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Email --}}
                        @if($tab === 'email')
                            <input type="hidden" name="mail_settings" value="1">
                            <div class="row g-4">
                                <div class="col-lg-8">
                                    <div class="card border h-100">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <h6 class="mb-0"><i class="ri-mail-settings-line me-1"></i>Konfigurasi Email Sistem</h6>
                                                <small class="text-muted">Dipakai untuk OTP, reset password, dan notifikasi email. Perubahan pada form ini ikut disimpan saat Test Email.</small>
                                            </div>
                                            <button type="submit"
                                                formaction="{{ route('user.sa.system-settings.test-email', ['userId' => $userId]) }}"
                                                class="btn btn-sm btn-soft-info flex-shrink-0">
                                                <i class="ri-mail-send-line me-1"></i>Test Email
                                            </button>
                                        </div>
                                        <div class="card-body">
                                            @if(($mailSettings['mail_mailer'] ?? '') === 'smtp' && in_array($mailSettings['mail_host'] ?? '', ['', 'smtp.example.com'], true))
                                                <div class="alert alert-danger small">
                                                    <i class="ri-error-warning-line me-1"></i>
                                                    <strong>Email belum siap.</strong>
                                                    Isi host SMTP dan kredensial di bawah, lalu klik <strong>Test Email</strong>.
                                                </div>
                                            @elseif(($mailSettings['mail_mailer'] ?? '') === 'log')
                                                <div class="alert alert-info small">
                                                    <i class="ri-information-line me-1"></i>
                                                    Mode <strong>log</strong> aktif. Email tidak dikirim ke inbox, tetapi dicatat di
                                                    <code>storage/logs/laravel.log</code>.
                                                </div>
                                            @endif

                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <label class="form-label">Mailer</label>
                                                    <select name="mail_mailer" class="form-select">
                                                        @foreach(['smtp' => 'SMTP', 'log' => 'Log (development)', 'sendmail' => 'Sendmail', 'failover' => 'Failover'] as $value => $label)
                                                            <option value="{{ $value }}" {{ ($mailSettings['mail_mailer'] ?? 'smtp') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">Host SMTP</label>
                                                    <input type="text" name="mail_host" class="form-control"
                                                        value="{{ $mailSettings['mail_host'] ?? '' }}" placeholder="mail.domain.com">
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="form-label">Port</label>
                                                    <input type="number" name="mail_port" class="form-control"
                                                        value="{{ $mailSettings['mail_port'] ?? 587 }}" min="1" max="65535">
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="form-label">Enkripsi</label>
                                                    <select name="mail_encryption" class="form-select">
                                                        @foreach(['tls' => 'TLS', 'ssl' => 'SSL', 'none' => 'Tanpa Enkripsi'] as $value => $label)
                                                            <option value="{{ $value }}" {{ ($mailSettings['mail_encryption'] ?? 'tls') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Username SMTP</label>
                                                    <input type="text" name="mail_username" class="form-control"
                                                        value="{{ $mailSettings['mail_username'] ?? '' }}" autocomplete="off"
                                                        placeholder="biasanya alamat email lengkap">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">
                                                        Password SMTP
                                                        @if($mailSettings['mail_password_set'] ?? false)
                                                            <span class="badge bg-success-subtle text-success ms-1">Tersimpan</span>
                                                        @endif
                                                    </label>
                                                    <input type="password" name="mail_password" class="form-control"
                                                        value="" autocomplete="new-password"
                                                        placeholder="{{ ($mailSettings['mail_password_set'] ?? false) ? 'Kosongkan jika tidak diubah' : 'Masukkan password SMTP' }}">
                                                    <div class="form-text">Password disimpan terenkripsi. Kosongkan bila tidak ingin mengubah.</div>
                                                    @if($mailSettings['mail_password_set'] ?? false)
                                                        <div class="form-check mt-2">
                                                            <input class="form-check-input" type="checkbox" name="mail_password_clear" value="1" id="mail-password-clear">
                                                            <label class="form-check-label small" for="mail-password-clear">Hapus password SMTP tersimpan</label>
                                                        </div>
                                                    @endif
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Email Pengirim</label>
                                                    <input type="email" name="mail_from_address" class="form-control"
                                                        value="{{ $mailSettings['mail_from_address'] ?? '' }}" placeholder="noreply@domain.com">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Nama Pengirim</label>
                                                    <input type="text" name="mail_from_name" class="form-control"
                                                        value="{{ $mailSettings['mail_from_name'] ?? '' }}" placeholder="ALIM">
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">URL Logo Email</label>
                                                    <input type="url" name="mail_logo_url" class="form-control"
                                                        value="{{ $mailSettings['mail_logo_url'] ?: 'https://cdn.jsdelivr.net/gh/gunawan043/alim@main/public/build/images/alim-light-name.png' }}"
                                                        placeholder="https://cdn.jsdelivr.net/gh/.../alim-light-name.png">
                                                    <div class="form-text">
                                                        Logo harus berupa URL publik yang dapat diakses penerima email.
                                                        Default memakai logo ALIM dari repository GitHub.
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Email Tujuan Uji Coba</label>
                                                    <input type="email" name="test_email_to" class="form-control"
                                                        value="{{ old('test_email_to', $mailSettings['test_email_to'] ?? (auth()->user()->email ?? '')) }}"
                                                        placeholder="email@contoh.com">
                                                    <div class="form-text">Khusus tombol Test Email. Kosongkan untuk memakai email akun yang sedang login.</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="card border h-100">
                                        <div class="card-header"><h6 class="mb-0">Status Konfigurasi</h6></div>
                                        <div class="card-body small">
                                            <div class="mb-2 d-flex justify-content-between">
                                                <span class="text-muted">Mailer</span>
                                                <strong>{{ strtoupper($mailSettings['mail_mailer'] ?? 'smtp') }}</strong>
                                            </div>
                                            <div class="mb-2 d-flex justify-content-between">
                                                <span class="text-muted">Host</span>
                                                <strong>{{ $mailSettings['mail_host'] ?: '(dari .env)' }}</strong>
                                            </div>
                                            <div class="mb-2 d-flex justify-content-between">
                                                <span class="text-muted">Port</span>
                                                <strong>{{ $mailSettings['mail_port'] ?: '(default)' }}</strong>
                                            </div>
                                            <div class="mb-3 d-flex justify-content-between">
                                                <span class="text-muted">Password</span>
                                                @if($mailSettings['mail_password_set'] ?? false)
                                                    <span class="badge bg-success-subtle text-success">Tersimpan</span>
                                                @else
                                                    <span class="badge bg-warning-subtle text-warning">Belum diisi</span>
                                                @endif
                                            </div>
                                            <div class="alert alert-info mb-0">
                                                <i class="ri-shield-lock-line me-1"></i>
                                                Nilai kosong akan memakai konfigurasi <code>.env</code>.
                                                Gunakan <code>MAIL_MAILER=log</code> untuk development tanpa SMTP.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Asrama --}}
                        @if($tab === 'asrama')
                            <input type="hidden" name="asrama_settings" value="1">
                            @php $consentRequired = old('asrama_consent_required', \App\Support\AsramaConfig::consentRequired() ? '1' : '0'); @endphp
                            <div class="row g-4">
                                <div class="col-lg-8">
                                    <div class="card border h-100">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-shield-user-line me-1"></i>Persetujuan Data Wali (PDP)</h6>
                                            <small class="text-muted">Pengaturan ini berlaku untuk pengajuan kunjungan dan izin asrama baru.</small>
                                        </div>
                                        <div class="card-body">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox"
                                                       name="asrama_consent_required" value="1"
                                                       id="asrama-consent-required"
                                                       {{ $consentRequired === '1' ? 'checked' : '' }}>
                                                <label class="form-check-label fw-semibold" for="asrama-consent-required">
                                                    Wajibkan consent data wali sebelum kunjungan/izin diajukan
                                                </label>
                                            </div>
                                            <div class="form-text mt-2">
                                                Jika dimatikan, pengajuan kunjungan dan izin tetap dapat dilakukan
                                                meskipun consent PDP belum dicatat. Data consent yang sudah ada tidak dihapus
                                                dan dapat dicatat kapan saja di Detail Santri.
                                            </div>
                                            <div class="alert alert-info small mt-3 mb-0">
                                                <i class="ri-information-line me-1"></i>
                                                Nonaktifkan sementara bila proses pencatatan consent wali belum siap.
                                                Aktifkan kembali setelah data consent seluruh santri lengkap.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Security --}}
                        @if($tab === 'security')
                            <input type="hidden" name="security_settings" value="1">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <label class="form-label">OTP Expiry (menit)</label>
                                    <input type="number" name="otp_expiry_minutes" class="form-control"
                                        value="{{ $settings['otp_expiry_minutes'] ?? 10 }}" min="1" max="60">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Password Minimal</label>
                                    <input type="number" name="password_min_length" class="form-control"
                                        value="{{ $settings['password_min_length'] ?? 8 }}" min="8" max="64">
                                    <small class="text-muted">Minimal 8 karakter.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Max Login Attempts</label>
                                    <input type="number" name="max_login_attempts" class="form-control"
                                        value="{{ $settings['max_login_attempts'] ?? 9 }}" min="1" max="20">
                                    <small class="text-muted">Berlaku untuk akun dan pembatasan IP.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Lockout Duration (menit)</label>
                                    <input type="number" name="lockout_duration_minutes" class="form-control"
                                        value="{{ $settings['lockout_duration_minutes'] ?? 1440 }}" min="1" max="1440">
                                    <small class="text-muted">Default 1440 menit (24 jam), sama dengan perilaku sebelumnya.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Session Lifetime (menit)</label>
                                    <input type="number" name="session_lifetime_minutes" class="form-control"
                                        value="{{ $settings['session_lifetime_minutes'] ?? config('session.lifetime', 120) }}" min="1" max="10080">
                                    <small class="text-muted">Diterapkan sebelum session dimulai. Max: 10080 menit (7 hari).</small>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">IP Allowlist Area Admin</label>
                                    <textarea name="security_admin_ip_allowlist" class="form-control" rows="2"
                                        placeholder="Contoh: 103.10.20.30, 10.0.0.0/8">{{ $settings['security_admin_ip_allowlist'] ?? '' }}</textarea>
                                    <small class="text-muted">Kosong = semua IP diizinkan. Pisahkan dengan koma. IP Anda saat ini: <code>{{ request()->ip() }}</code></small>
                                </div>
                            </div>

                            <div class="row g-4 mt-1">
                                <div class="col-lg-6">
                                    <div class="card h-100 border">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <h6 class="mb-0"><i class="ri-shield-check-line me-1"></i>Notifikasi Keamanan Akun</h6>
                                                <small class="text-muted">Kirim peringatan ke email, WhatsApp, dan notifikasi sistem.</small>
                                            </div>
                                            <button type="submit"
                                                formaction="{{ route('user.sa.system-settings.test-email', ['userId' => $userId]) }}"
                                                class="btn btn-sm btn-soft-info flex-shrink-0">
                                                <i class="ri-mail-send-line me-1"></i>Test Email
                                            </button>
                                        </div>
                                        <div class="card-body">
                                            @if(($mailSettings['mail_mailer'] ?? '') === 'smtp' && in_array($mailSettings['mail_host'] ?? '', ['', 'smtp.example.com'], true))
                                                <div class="alert alert-danger small">
                                                    <i class="ri-error-warning-line me-1"></i>
                                                    <strong>Email belum dikonfigurasi.</strong>
                                                    Host SMTP masih placeholder. OTP 2FA dan email notifikasi tidak akan terkirim
                                                    sampai konfigurasi Email Sistem diisi.
                                                </div>
                                            @elseif(($mailSettings['mail_mailer'] ?? '') === 'log')
                                                <div class="alert alert-info small">
                                                    <i class="ri-information-line me-1"></i>
                                                    Mode email saat ini <strong>log</strong>. Email tidak benar-benar dikirim;
                                                    isinya tercatat di <code>storage/logs/laravel.log</code>.
                                                </div>
                                            @endif
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" name="security_notify_login" value="1"
                                                    id="security-notify-login" {{ ($settings['security_notify_login'] ?? '1') == '1' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security-notify-login">Login berhasil</label>
                                                <div class="form-text">Email + WhatsApp + notifikasi sistem setiap login berhasil.</div>
                                            </div>
                                            <div class="ms-4 mb-3">
                                                <label class="form-label small mb-1">Mode notifikasi login</label>
                                                <select name="security_login_notify_mode" class="form-select form-select-sm">
                                                    <option value="all" {{ ($settings['security_login_notify_mode'] ?? 'all') === 'all' ? 'selected' : '' }}>Setiap login</option>
                                                    <option value="new_device" {{ ($settings['security_login_notify_mode'] ?? 'all') === 'new_device' ? 'selected' : '' }}>Hanya perangkat/IP baru</option>
                                                </select>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" name="security_notify_password_forgot" value="1"
                                                    id="security-notify-forgot" {{ ($settings['security_notify_password_forgot'] ?? '1') == '1' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security-notify-forgot">Permintaan lupa password</label>
                                                <div class="form-text">Email OTP tetap dikirim; WhatsApp + notifikasi sistem mencatat permintaan.</div>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" name="security_notify_password_reset" value="1"
                                                    id="security-notify-reset" {{ ($settings['security_notify_password_reset'] ?? '1') == '1' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security-notify-reset">Password berhasil direset</label>
                                                <div class="form-text">Email pemberitahuan + WhatsApp + notifikasi sistem.</div>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="security_notify_password_changed" value="1"
                                                    id="security-notify-changed" {{ ($settings['security_notify_password_changed'] ?? '1') == '1' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security-notify-changed">Password diubah dari profil</label>
                                                <div class="form-text">Email pemberitahuan + WhatsApp + notifikasi sistem.</div>
                                            </div>
                                            <div class="alert alert-info small mb-0 mt-3">
                                                <i class="ri-links-line me-1"></i>
                                                Jika notifikasi tidak muncul, periksa juga
                                                <a href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'notifications']) }}">Matriks Channel Notifikasi</a>.
                                                Channel yang dimatikan di matriks tidak akan mengirim pesan.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-6">
                                    <div class="card h-100 border">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-lock-password-line me-1"></i>Two-Factor Authentication (2FA)</h6>
                                            @if(($settings['security_2fa_enabled'] ?? '0') == '1')
                                                <span class="badge bg-success-subtle text-success">Aktif</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                            @endif
                                        </div>
                                        <div class="card-body">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" name="security_2fa_enabled" value="1"
                                                    id="security-2fa-enabled" {{ ($settings['security_2fa_enabled'] ?? '0') == '1' ? 'checked' : '' }}>
                                                <label class="form-check-label fw-medium" for="security-2fa-enabled">Aktifkan 2FA saat login</label>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" name="security_2fa_mobile_enabled" value="1"
                                                    id="security-2fa-mobile" {{ ($settings['security_2fa_mobile_enabled'] ?? '0') == '1' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security-2fa-mobile">Terapkan 2FA pada login aplikasi mobile</label>
                                                <div class="form-text">Default nonaktif. Aktifkan hanya setelah aplikasi mobile mendukung challenge 2FA.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Berlaku untuk</label>
                                                <select name="security_2fa_scope" class="form-select form-select-sm">
                                                    <option value="all" {{ ($settings['security_2fa_scope'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua pengguna web</option>
                                                    <option value="super_admin" {{ ($settings['security_2fa_scope'] ?? 'all') === 'super_admin' ? 'selected' : '' }}>Super Admin / System Admin saja</option>
                                                </select>
                                                <div class="form-text">Disarankan Super Admin saja jika 2FA baru diuji.</div>
                                            </div>
                                            <div class="alert alert-warning small mb-0">
                                                <i class="ri-information-line me-1"></i>
                                                Default <strong>nonaktif</strong> agar development tidak terganggu.
                                                Jika diaktifkan, pengguna yang login melalui web akan diminta kode OTP email setelah password benar.
                                                Kode berlaku sesuai <strong>OTP Expiry</strong> di atas. Perubahan berlaku pada login berikutnya.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Notifications --}}
                        @if($tab === 'notifications')
                            <input type="hidden" name="notification_settings" value="1">

                            <style>
                                .notif-nav { gap: .25rem; }
                                .notif-nav .nav-link { border-radius: .5rem; font-size: .85rem; }
                                .stat-tile { background: var(--vz-light); border-radius: .6rem; padding: .85rem 1rem; height: 100%; }
                                .notif-template-card { background: var(--vz-light); }
                                .notif-event-table td, .notif-event-table th { padding: .5rem .75rem; }
                                .notif-event-table .gap-input { max-width: 96px; margin-inline: auto; }
                                .notif-event-table .gap-input.is-default { background: transparent; border-style: dashed; }
                                .notif-block { scroll-margin-top: 90px; }
                                .notif-savebar { position: sticky; top: 0; z-index: 5; background: var(--vz-card-bg);
                                                 border: 1px solid var(--vz-border-color); border-radius: .6rem;
                                                 padding: .6rem .9rem; }
                                .wa-preview { background: #e5ddd5; border-radius: .75rem; padding: .85rem 1rem;
                                              white-space: pre-line; font-size: .8rem; color: #111b21;
                                              max-height: 220px; overflow: auto; }
                            </style>

                            {{-- Tombol utama taruh di atas: bagian bawah tab ini
                                 sangat panjang, sehingga tombol di akhir halaman
                                 sulit dijangkau. Tombol per bagian tetap ada. --}}
                            <div class="notif-savebar d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                <div class="small text-muted">
                                    Tab ini punya tombol simpan per bagian: <strong>Jeda</strong>,
                                    <strong>Channel &amp; jeda</strong>, dan <strong>Jam tenang</strong>.
                                    Simpan semuanya sekaligus dengan tombol ini.
                                </div>
                                <button type="submit" id="notifSaveAll" value="1" class="btn btn-success btn-sm flex-shrink-0">
                                    <i class="ri-save-3-line me-1"></i>Simpan semua pengaturan notifikasi
                                </button>
                            </div>

                            <nav class="notif-nav nav nav-pills mb-4 flex-wrap">
                                <a class="nav-link" href="#notif-gateway"><i class="ri-whatsapp-line me-1"></i>Gateway</a>
                                <a class="nav-link" href="#notif-pacing"><i class="ri-timer-flash-line me-1"></i>Jeda</a>
                                <a class="nav-link" href="#notif-channel"><i class="ri-links-line me-1"></i>Channel &amp; jenis</a>
                                <a class="nav-link" href="#notif-template"><i class="ri-file-text-line me-1"></i>Template</a>
                                <a class="nav-link" href="#notif-log"><i class="ri-history-line me-1"></i>Riwayat</a>
                            </nav>

                            <div id="notif-gateway" class="mb-4 notif-block">
                                <div class="row g-4">
                                    <div class="col-lg-4">
                                        <div class="card border-0 shadow-sm h-100">
                                            <div class="card-header border-bottom-dashed"><h6 class="mb-0"><i class="ri-notification-3-line me-1"></i>Notifikasi Umum</h6></div>
                                            <div class="card-body">
                                                @foreach([
                                                    'email_notifications' => ['Notifikasi Email', 'Pesan sistem lewat email'],
                                                    'whatsapp_notifications' => ['Notifikasi WhatsApp', 'Pesan sistem lewat WhatsApp'],
                                                    'push_notifications' => ['Push Notifications', 'Notifikasi aplikasi mobile/web'],
                                                ] as $toggleKey => [$toggleLabel, $toggleHint])
                                                    <div class="d-flex justify-content-between align-items-center {{ $loop->last ? '' : 'mb-3' }}">
                                                        <div>
                                                            <div class="small fw-medium">{{ $toggleLabel }}</div>
                                                            <div class="text-muted" style="font-size:.72rem">{{ $toggleHint }}</div>
                                                        </div>
                                                        <div class="form-check form-switch mb-0">
                                                            <input class="form-check-input" type="checkbox" name="{{ $toggleKey }}" value="1"
                                                                   id="toggle-{{ $toggleKey }}" {{ ($settings[$toggleKey] ?? '1') == '1' ? 'checked' : '' }}>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-lg-8">
                                        <div class="card border-0 shadow-sm h-100">
                                            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center gap-2">
                                                <div class="d-flex align-items-center gap-2">
                                                    <h6 class="mb-0"><i class="ri-whatsapp-line me-1"></i>Gateway WhatsApp</h6>
                                                    @php $providerNow = $settings['wa_provider'] ?? 'log'; @endphp
                                                    <span class="badge bg-{{ $providerNow === 'log' ? 'secondary' : 'success' }}-subtle text-{{ $providerNow === 'log' ? 'secondary' : 'success' }}">
                                                        {{ $providerNow === 'log' ? 'Mode manual wa.me' : strtoupper($providerNow) }}
                                                    </span>
                                                </div>
                                                <div class="d-flex gap-2 flex-shrink-0">
                                                    <button type="submit" name="check_device" value="1" class="btn btn-sm btn-soft-info">
                                                        <i class="ri-signal-tower-line me-1"></i>Cek Status
                                                    </button>
                                                    <button type="submit" name="test_wa" value="1" class="btn btn-sm btn-soft-success">
                                                        <i class="ri-send-plane-line me-1"></i>Uji Kirim
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="card-body">
                                                @if($providerNow === 'log')
                                                    <div class="alert alert-info small">
                                                        Provider <strong>Log / Gratis</strong> tidak mengirim otomatis. Notifikasi dicatat di riwayat dan
                                                        dibuka manual lewat tombol WhatsApp di tabel riwayat — pola ini paling aman untuk nomor pribadi.
                                                    </div>
                                                @endif
                                                <div class="row g-3">
                                                    <div class="col-md-4">
                                                        <label class="form-label small">Status Gateway</label>
                                                        <select name="wa_enabled" class="form-select form-select-sm">
                                                            <option value="1" {{ ($settings['wa_enabled'] ?? '1') == '1' ? 'selected' : '' }}>Aktif</option>
                                                            <option value="0" {{ ($settings['wa_enabled'] ?? '1') == '0' ? 'selected' : '' }}>Nonaktif</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small">Provider</label>
                                                        <select name="wa_provider" class="form-select form-select-sm">
                                                            @foreach(['log' => 'Log / Gratis (wa.me manual)', 'connect' => 'ALIM Connect (WhatsApp pribadi)', 'fonnte' => 'Fonnte (tidak resmi)', 'meta' => 'Meta WhatsApp Cloud API (resmi)', 'wablas' => 'Wablas', 'generic' => 'Generic Webhook'] as $value => $label)
                                                                <option value="{{ $value }}" {{ $providerNow === $value ? 'selected' : '' }}>{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                        @if($providerNow === 'connect')
                                                            @php $connectMissing = \App\Support\ConnectApiConfig::missing(); @endphp
                                                            <div class="form-text {{ $connectMissing === [] ? 'text-success' : 'text-danger' }}">
                                                                @if($connectMissing === [])
                                                                    Alamat, sesi, dan key Connect sudah lengkap.
                                                                @else
                                                                    Belum bisa mengirim: {{ implode(' ', $connectMissing) }} — lengkapi di tab <strong>WhatsApp Connect</strong>.
                                                                @endif
                                                            </div>
                                                        @endif
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small">Mode Penerima</label>
                                                        <select name="wa_delivery_mode" class="form-select form-select-sm">
                                                            <option value="central" {{ ($settings['wa_delivery_mode'] ?? 'central') === 'central' ? 'selected' : '' }}>Terpusat — nomor admin ALIM</option>
                                                            <option value="guardian" {{ ($settings['wa_delivery_mode'] ?? '') === 'guardian' ? 'selected' : '' }}>Ke wali santri</option>
                                                            <option value="both" {{ ($settings['wa_delivery_mode'] ?? '') === 'both' ? 'selected' : '' }}>Keduanya</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small">Nomor Admin ALIM (pusat)</label>
                                                        <input type="text" name="wa_central_number" class="form-control form-control-sm" value="{{ $settings['wa_central_number'] ?? '' }}" placeholder="08xxxxxxxxxx">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small">API Token</label>
                                                        <input type="text" name="wa_api_token" class="form-control form-control-sm" value="{{ $settings['wa_api_token'] ?? '' }}" placeholder="token Fonnte/Wablas">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small">API URL (opsional)</label>
                                                        <input type="text" name="wa_api_url" class="form-control form-control-sm" value="{{ $settings['wa_api_url'] ?? '' }}" placeholder="https://api.fonnte.com/send">
                                                    </div>
                                                    <input type="hidden" name="wa_sender" value="{{ $settings['wa_sender'] ?? '' }}">
                                                </div>

                                                <details class="mt-3" {{ in_array($providerNow, ['meta', 'fonnte', 'wablas', 'generic'], true) ? 'open' : '' }}>
                                                    <summary class="small text-muted" style="cursor:pointer">Pengaturan lanjutan Meta Cloud API</summary>
                                                    <div class="row g-3 mt-1">
                                                        <div class="col-12">
                                                            <div class="alert alert-info small mb-0">
                                                                Webhook: <code>{{ url('/webhook/whatsapp') }}</code> ·
                                                                Verify token: <code>{{ $settings['wa_meta_verify_token'] ?? '(isi di bawah)' }}</code>
                                                                <br><span class="text-muted">Di luar jendela 24 jam, Meta wajib memakai template yang disetujui (berbiaya).</span>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label small">Phone Number ID</label>
                                                            <input type="text" name="wa_meta_phone_number_id" class="form-control form-control-sm" value="{{ $settings['wa_meta_phone_number_id'] ?? '' }}">
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label small">Access Token (permanent)</label>
                                                            <input type="password" name="wa_meta_access_token" class="form-control form-control-sm" value="{{ $settings['wa_meta_access_token'] ?? '' }}" placeholder="EAAG...">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label small">API Version</label>
                                                            <input type="text" name="wa_meta_api_version" class="form-control form-control-sm" value="{{ $settings['wa_meta_api_version'] ?? 'v20.0' }}">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label small">Verify Token</label>
                                                            <input type="text" name="wa_meta_verify_token" class="form-control form-control-sm" value="{{ $settings['wa_meta_verify_token'] ?? '' }}">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label small">App Secret</label>
                                                            <input type="password" name="wa_meta_app_secret" class="form-control form-control-sm" value="{{ $settings['wa_meta_app_secret'] ?? '' }}">
                                                        </div>
                                                        <div class="col-md-3 d-flex align-items-end">
                                                            <div class="form-check form-switch mb-2">
                                                                <input class="form-check-input" type="checkbox" name="wa_meta_template_enabled" value="1"
                                                                       id="waMetaTemplateEnabled" {{ ($settings['wa_meta_template_enabled'] ?? '0') == '1' ? 'checked' : '' }}>
                                                                <label class="form-check-label small" for="waMetaTemplateEnabled">Gunakan template Meta</label>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <label class="form-label small">Nama Template</label>
                                                            <input type="text" name="wa_meta_template_name" class="form-control form-control-sm" value="{{ $settings['wa_meta_template_name'] ?? '' }}" placeholder="alim_lesson_reminder">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label small">Bahasa</label>
                                                            <input type="text" name="wa_meta_template_language" class="form-control form-control-sm" value="{{ $settings['wa_meta_template_language'] ?? 'id' }}" placeholder="id">
                                                        </div>
                                                        <div class="col-md-4 d-flex align-items-end">
                                                            <div class="form-text small mt-0">Template pengingat 5 menit memakai 3 parameter:
                                                                <code>@{{1}}</code> mapel, <code>@{{2}}</code> kelas, <code>@{{3}}</code> jam mulai.</div>
                                                        </div>
                                                    </div>
                                                </details>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div id="notif-pacing" class="mb-4 notif-block">
                                @include('super-admin.system-settings.partials.notif-pacing', ['stats' => $notifStats])
                            </div>

                            <div id="notif-channel" class="mb-4 notif-block">
                                <div class="row g-4">
                                    <div class="col-lg-9">
                                        @include('super-admin.system-settings.partials.notif-event-table')
                                    </div>
                                    <div class="col-lg-3">
                                        @include('super-admin.system-settings.partials.notif-quiet')
                                    </div>
                                </div>
                            </div>

                            <div id="notif-template" class="mb-4 notif-block">
                                <div class="row g-4">
                                    <div class="col-lg-8">
                                        @include('super-admin.system-settings.partials.notif-templates')
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="card border-0 shadow-sm h-100">
                                            <div class="card-header border-bottom-dashed">
                                                <h6 class="mb-0"><i class="ri-at-line me-1"></i>Footer pesan</h6>
                                            </div>
                                            <div class="card-body">
                                                <label class="form-label small">Tulisan di akhir setiap pesan</label>
                                                <input type="text" name="wa_brand_footer" class="form-control form-control-sm font-monospace"
                                                       value="{{ $settings['wa_brand_footer'] ?? '' }}"
                                                       placeholder="_Pesan otomatis dari aplikasi ALIM_">
                                                <div class="form-text">
                                                    Ditambahkan ke semua pesan — OTP, notifikasi wali, keamanan, uji kirim.
                                                    Kosongkan untuk mematikan.
                                                </div>
                                                <div class="mt-3">
                                                    <div class="text-muted small mb-1">Contoh di WhatsApp:</div>
                                                    <div class="wa-preview font-monospace">{{ filled($settings['wa_brand_footer'] ?? null) ? $settings['wa_brand_footer'] : '_Pesan otomatis dari aplikasi ALIM | Pondok Pesantren Abu Hurairah_' }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div id="notif-log" class="notif-block">
                                <div class="card border-0 shadow-sm">
                                    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                        <h6 class="mb-0"><i class="ri-history-line me-1"></i>Riwayat Pengiriman Terakhir</h6>
                                        <a href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'notifications']) }}" class="btn btn-sm btn-soft-secondary">
                                            <i class="ri-refresh-line me-1"></i>Muat ulang
                                        </a>
                                    </div>
                                    <div class="card-body p-0">
                                        @if(!empty($waLogs) && $waLogs->count() > 0)
                                            <div class="table-responsive">
                                                <table class="table table-hover align-middle mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th style="width:110px">Waktu</th>
                                                            <th>Nomor</th>
                                                            <th>Jenis</th>
                                                            <th class="text-center" style="width:110px">Jeda</th>
                                                            <th style="width:110px">Status</th>
                                                            <th>Pratinjau</th>
                                                            <th class="text-center" style="width:80px">Manual</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($waLogs as $log)
                                                            @php
                                                                $statusTone = match ($log->status) {
                                                                    'sent' => 'success',
                                                                    'logged' => 'info',
                                                                    'deferred' => 'warning',
                                                                    default => 'danger',
                                                                };
                                                                $statusLabel = match ($log->status) {
                                                                    'sent' => 'Terkirim',
                                                                    'logged' => 'Dicatat',
                                                                    'deferred' => 'Ditunda',
                                                                    default => 'Gagal',
                                                                };
                                                            @endphp
                                                            <tr>
                                                                <td class="small text-muted">{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d/m H:i') }}</td>
                                                                <td class="small font-monospace">{{ $log->phone }}</td>
                                                                <td class="small">{{ $log->event ?? '-' }}</td>
                                                                <td class="small text-center text-muted">{{ isset($log->gap_seconds) && $log->gap_seconds !== null ? $log->gap_seconds.'s' : '—' }}</td>
                                                                <td><span class="badge bg-{{ $statusTone }}-subtle text-{{ $statusTone }}">{{ $statusLabel }}</span></td>
                                                                <td class="small">
                                                                    {{ \Illuminate\Support\Str::limit($log->message, 70) }}
                                                                    @if(!empty($log->error))
                                                                        <div class="text-danger" style="font-size:0.7rem">{{ \Illuminate\Support\Str::limit($log->error, 90) }}</div>
                                                                    @endif
                                                                </td>
                                                                <td class="text-center">
                                                                    <a href="https://wa.me/{{ $log->phone }}?text={{ rawurlencode((string) $log->message) }}"
                                                                       target="_blank" rel="noopener" class="btn btn-sm btn-soft-success" title="Buka WhatsApp untuk kirim manual">
                                                                        <i class="ri-whatsapp-line"></i>
                                                                    </a>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @else
                                            <div class="p-4 text-center text-muted small">Belum ada riwayat pengiriman.</div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Push Mobile (FCM + APNs) --}}
                        @if($tab === 'push')
                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-0"><i class="ri-android-line me-1"></i>FCM — Android</h6>
                                                <small class="text-muted">Firebase Cloud Messaging HTTP v1. Gratis, tanpa biaya per pesan.</small>
                                            </div>
                                            <span class="badge bg-{{ $push['fcm']['configured'] ? 'success' : 'warning' }}-subtle text-{{ $push['fcm']['configured'] ? 'success' : 'warning' }}">
                                                {{ $push['fcm']['configured'] ? 'Siap' : 'Belum lengkap' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label small">Firebase Project ID</label>
                                                <input type="text" name="fcm_project_id" class="form-control font-monospace"
                                                    value="{{ $push['fcm']['project_id'] }}" placeholder="alim-app">
                                                <div class="form-text">
                                                    Boleh dikosongkan jika project_id sudah ada di service account JSON.
                                                    @if($push['fcm']['project_id_from_env'])
                                                        <span class="badge bg-warning-subtle text-warning">dari .env</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small">Service Account JSON</label>
                                                <textarea name="fcm_service_account_json" rows="8" class="form-control font-monospace"
                                                    placeholder="{{ $push['fcm']['has_stored_service_account'] ? 'Sudah tersimpan — kosongkan jika tidak diubah' : 'Tempel isi file service-account.json di sini' }}"
                                                    spellcheck="false"></textarea>
                                                <div class="form-text">
                                                    Firebase Console → Project settings → Service accounts → Generate new private key.
                                                    @if($push['fcm']['has_stored_service_account'])
                                                        <span class="badge bg-info-subtle text-info">tersimpan</span>
                                                        @if($push['fcm']['service_account_encrypted'])
                                                            <span class="badge bg-success-subtle text-success"><i class="ri-lock-2-line me-1"></i>terenkripsi</span>
                                                        @endif
                                                    @else
                                                        <span class="badge bg-danger-subtle text-danger">belum ada</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="form-check mb-3">
                                                <input class="form-check-input" type="checkbox" name="fcm_service_account_clear" value="1"
                                                    id="fcm-service-account-clear">
                                                <label class="form-check-label small" for="fcm-service-account-clear">
                                                    Hapus service account FCM yang tersimpan
                                                </label>
                                            </div>

                                            <div class="alert alert-info small mb-0">
                                                <i class="ri-information-line me-1"></i>
                                                Android memakai token FCM dari Expo Notifications. Tidak ada biaya pengiriman per notifikasi.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-0"><i class="ri-apple-line me-1"></i>APNs — iOS</h6>
                                                <small class="text-muted">Apple Push Notification service token-based.</small>
                                            </div>
                                            <span class="badge bg-{{ $push['apns']['configured'] ? 'success' : 'warning' }}-subtle text-{{ $push['apns']['configured'] ? 'success' : 'warning' }}">
                                                {{ $push['apns']['configured'] ? 'Siap' : 'Belum lengkap' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label small">Key ID</label>
                                                    <input type="text" name="apns_key_id" class="form-control font-monospace"
                                                        value="{{ $push['apns']['key_id'] }}" placeholder="ABC123DEFG">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small">Team ID</label>
                                                    <input type="text" name="apns_team_id" class="form-control font-monospace"
                                                        value="{{ $push['apns']['team_id'] }}" placeholder="TEAM123456">
                                                </div>
                                                <div class="col-md-8">
                                                    <label class="form-label small">Bundle ID</label>
                                                    <input type="text" name="apns_bundle_id" class="form-control font-monospace"
                                                        value="{{ $push['apns']['bundle_id'] }}" placeholder="com.alim.app">
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label small">Environment</label>
                                                    <select name="apns_environment" class="form-select">
                                                        <option value="sandbox" {{ $push['apns']['environment'] === 'sandbox' ? 'selected' : '' }}>Sandbox (development)</option>
                                                        <option value="production" {{ $push['apns']['environment'] === 'production' ? 'selected' : '' }}>Production</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="mt-3">
                                                <label class="form-label small">Private Key (.p8)</label>
                                                <textarea name="apns_private_key" rows="7" class="form-control font-monospace"
                                                    placeholder="{{ $push['apns']['has_stored_key'] ? 'Sudah tersimpan — kosongkan jika tidak diubah' : 'Tempel isi file AuthKey_XXXXXXXXXX.p8' }}"
                                                    spellcheck="false"></textarea>
                                                <div class="form-text">
                                                    Apple Developer → Certificates, Identifiers & Profiles → Keys → APNs.
                                                    @if($push['apns']['has_stored_key'])
                                                        <span class="badge bg-info-subtle text-info">tersimpan</span>
                                                        @if($push['apns']['key_encrypted'])
                                                            <span class="badge bg-success-subtle text-success"><i class="ri-lock-2-line me-1"></i>terenkripsi</span>
                                                        @endif
                                                    @else
                                                        <span class="badge bg-danger-subtle text-danger">belum ada</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="form-check mt-3">
                                                <input class="form-check-input" type="checkbox" name="apns_private_key_clear" value="1"
                                                    id="apns-private-key-clear">
                                                <label class="form-check-label small" for="apns-private-key-clear">
                                                    Hapus private key APNs yang tersimpan
                                                </label>
                                            </div>

                                            <div class="alert alert-info small mt-3 mb-0">
                                                <i class="ri-information-line me-1"></i>
                                                Gunakan <strong>sandbox</strong> untuk development build dan <strong>production</strong> untuk TestFlight/App Store.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-0"><i class="ri-global-line me-1"></i>Web Push — Browser</h6>
                                                <small class="text-muted">VAPID; notifikasi muncul saat tab/browser ditutup.</small>
                                            </div>
                                            <span class="badge bg-{{ $webPush['configured'] ? 'success' : 'warning' }}-subtle text-{{ $webPush['configured'] ? 'success' : 'warning' }}">
                                                {{ $webPush['configured'] ? 'Siap' : 'Belum lengkap' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            @if(! $webPush['configured'])
                                                <div class="alert alert-warning small">
                                                    <i class="ri-error-warning-line me-1"></i>
                                                    Generate VAPID key terlebih dahulu. Setelah itu buka web dan klik
                                                    <strong>Aktifkan Notifikasi Browser</strong> di lonceng notifikasi.
                                                </div>
                                            @endif

                                            <div class="row g-3">
                                                <div class="col-md-8">
                                                    <label class="form-label small">VAPID Public Key</label>
                                                    <div class="input-group">
                                                        <input type="text" id="web-push-public-key" class="form-control font-monospace"
                                                            value="{{ $webPush['public_key'] }}" readonly>
                                                        <button type="button" class="btn btn-soft-secondary" onclick="webPushCopyKey()">
                                                            <i class="ri-file-copy-line"></i>
                                                        </button>
                                                    </div>
                                                    <div class="form-text">
                                                        Public key aman diketahui browser. Private key disimpan terenkripsi di server.
                                                        @if($webPush['public_from_env'])
                                                            <span class="badge bg-warning-subtle text-warning">dari .env</span>
                                                        @elseif($webPush['has_public_key'])
                                                            <span class="badge bg-info-subtle text-info">database</span>
                                                        @endif
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label small">Jumlah Browser</label>
                                                    <div class="form-control bg-light">{{ number_format($webPush['subscription_count']) }}</div>
                                                    <div class="form-text">Browser yang sudah subscribe.</div>
                                                </div>
                                                <div class="col-md-8">
                                                    <label class="form-label small">VAPID Subject</label>
                                                    <input type="text" name="web_push_vapid_subject" class="form-control"
                                                        value="{{ $webPush['subject'] }}" placeholder="mailto:admin@sekolah.sch.id">
                                                    <div class="form-text">Gunakan <code>mailto:</code> atau URL resmi sekolah.</div>
                                                </div>
                                                <div class="col-md-4 d-flex align-items-end">
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <button type="submit" name="generate_web_push_keys" value="1" class="btn btn-sm btn-primary"
                                                            onclick="return confirm('Generate key baru akan membuat subscription browser lama tidak valid. Lanjutkan?')">
                                                            <i class="ri-refresh-line me-1"></i>{{ $webPush['configured'] ? 'Regenerate VAPID' : 'Generate VAPID' }}
                                                        </button>
                                                        @if($webPush['has_public_key'] || $webPush['has_private_key'])
                                                            <button type="submit" name="web_push_vapid_clear" value="1" class="btn btn-sm btn-soft-danger"
                                                                onclick="return confirm('Hapus VAPID key? Browser tidak akan menerima Web Push sampai key dibuat ulang.')">
                                                                <i class="ri-delete-bin-line me-1"></i>Hapus
                                                            </button>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="alert alert-info small mt-3 mb-0">
                                                <i class="ri-information-line me-1"></i>
                                                Web Push memerlukan HTTPS (localhost dikecualikan) dan izin notifikasi browser.
                                                Mendukung Chrome/Edge/Firefox; Safari memerlukan dukungan Web Push/PWA sesuai versi OS.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-radar-line me-1"></i>Status Push</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-md-3">
                                                    <div class="text-muted small">FCM</div>
                                                    <div class="fw-semibold">{{ $push['fcm']['configured'] ? 'Siap' : 'Belum lengkap' }}</div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="text-muted small">APNs</div>
                                                    <div class="fw-semibold">{{ $push['apns']['configured'] ? 'Siap' : 'Belum lengkap' }}</div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="text-muted small">Perangkat FCM</div>
                                                    <div class="fw-semibold">{{ number_format($push['fcm_device_count']) }}</div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="text-muted small">Perangkat APNs</div>
                                                    <div class="fw-semibold">{{ number_format($push['apns_device_count']) }}</div>
                                                </div>
                                            </div>
                                            <hr>
                                            <div class="small text-muted">
                                                Total perangkat aktif: <strong>{{ number_format($push['device_count']) }}</strong>.
                                                Perangkat mendaftar setelah login melalui <code>POST /api/mobile/v1/devices</code>.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Integrasi POS --}}
                        @if($tab === 'pos-api')
                            @php
                                $posEnabled = \App\Support\PosApiConfig::enabled();
                                $posKey = \App\Support\PosApiConfig::key();
                                $posHeader = \App\Support\PosApiConfig::header();
                                $posAllowedIps = implode(',', \App\Support\PosApiConfig::allowedIps());
                                $posGeneratedAt = $settings['pos_api_key_generated_at'] ?? null;
                                $posBaseUrl = url('/api/pos/v1');
                                $posKeyFromEnv = ! \App\Support\PosApiConfig::hasStoredKey() && $posKey !== '';
                                $posKeyEncrypted = \App\Support\PosApiConfig::isEncrypted($settings['pos_api_key'] ?? null);
                                $posProcEnabled = \App\Support\PosProcurementConfig::enabled();
                                $posProcBase = \App\Support\PosProcurementConfig::baseUrl();
                                $posProcHeader = \App\Support\PosProcurementConfig::header();
                                $posProcHasToken = \App\Support\PosProcurementConfig::hasStoredToken() || \App\Support\PosProcurementConfig::token() !== null;
                                $posProcEndpoints = [
                                    ['ping', 'Tes koneksi + ringkasan jumlah data', 'Untuk tombol "Tes Koneksi" di aplikasi POS'],
                                    ['satuan-kerja', 'Satuan kerja / unit kerja', 'Filter: type, divisi_id, is_active, search'],
                                    ['kepegawaian', 'Data pegawai (GTK): biodata, no. WhatsApp, satuan kerja', 'Filter: satuan_kerja, status_kepegawaian, jenis_gtk, jabatan, updated_since, search'],
                                    ['divisi', 'Master divisi', 'Filter: is_active, search'],
                                    ['jabatan', 'Master jabatan & jenis GTK', 'Filter: jenis_gtk_id, is_active, search'],
                                    ['jenis-gtk', 'Master jenis GTK', 'Filter: is_active, search'],
                                    ['sekolah', 'Profil sekolah / lembaga', 'Filter: school_level, work_unit_id, is_active, search'],
                                    ['santri', 'Data santri: NIS/NISN, kelas, sekolah, status', 'Filter: status, sekolah, kelas, jenis_kelamin, updated_since, search'],
                                ];
                            @endphp

                            <input type="hidden" name="pos_tab" value="1">

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    {{-- Token --}}
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-key-2-line me-1"></i>Token API</h6>
                                            <span class="badge bg-{{ $posEnabled ? 'success' : 'secondary' }}-subtle text-{{ $posEnabled ? 'success' : 'secondary' }}">
                                                {{ $posEnabled ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <label class="form-label small">Token</label>
                                            <div class="input-group">
                                                <input type="password" id="pos-api-key" class="form-control font-monospace"
                                                    value="{{ $posKey }}" readonly autocomplete="off">
                                                <button type="button" class="btn btn-soft-secondary" onclick="posToggleKey()"
                                                    title="Tampilkan / sembunyikan">
                                                    <i class="ri-eye-line" id="pos-api-key-icon"></i>
                                                </button>
                                                <button type="button" class="btn btn-soft-primary" onclick="posCopy(this)">
                                                    <i class="ri-file-copy-line me-1"></i>Salin
                                                </button>
                                            </div>
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                                <small class="text-muted">
                                                    Sumber:
                                                    @if($posKeyFromEnv)
                                                        <span class="badge bg-warning-subtle text-warning">.env — belum disimpan ke database</span>
                                                    @elseif($posKey !== '')
                                                        <span class="badge bg-info-subtle text-info">Database</span>
                                                        @if($posKeyEncrypted)
                                                            <span class="badge bg-success-subtle text-success" title="Token disimpan terenkripsi dengan APP_KEY">
                                                                <i class="ri-lock-2-line me-1"></i>terenkripsi
                                                            </span>
                                                        @endif
                                                        @if($posGeneratedAt)
                                                            <span class="text-muted">· dibuat {{ \Illuminate\Support\Carbon::parse($posGeneratedAt)->format('d/m/Y H:i') }}</span>
                                                        @endif
                                                    @else
                                                        <span class="badge bg-danger-subtle text-danger">Belum ada token</span>
                                                    @endif
                                                </small>
                                                <small class="text-muted">Header: <code>{{ $posHeader }}</code></small>
                                            </div>
                                            <hr class="my-3">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <button type="submit" name="regenerate_pos_key" value="1" class="btn btn-sm btn-warning"
                                                    onclick="return confirm('Token lama akan langsung tidak berlaku dan POS harus diganti tokennya. Lanjutkan?')">
                                                    <i class="ri-refresh-line me-1"></i>Generate Token Baru
                                                </button>
                                                <span class="text-muted small">Gunakan bila token bocor atau saat serah terima ke tim POS.</span>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Pengaturan akses --}}
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-shield-check-line me-1"></i>Pengaturan Akses</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="pos_api_enabled" value="1"
                                                            id="pos-enabled" {{ $posEnabled ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="pos-enabled">Aktifkan API POS</label>
                                                    </div>
                                                    <small class="text-muted">Jika dimatikan, semua request ke <code>/api/pos/v1/*</code> ditolak (503).</small>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small">Nama Header Token</label>
                                                    <input type="text" name="pos_api_header" class="form-control form-control-sm font-monospace"
                                                        value="{{ $posHeader }}" placeholder="X-ALIM-POS-KEY">
                                                    <small class="text-muted">POS mengirim token lewat header ini.</small>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small">Whitelist IP (opsional)</label>
                                                    <textarea name="pos_api_allowed_ips" rows="2" class="form-control form-control-sm font-monospace"
                                                        placeholder="103.10.20.30, 10.0.0.0/8">{{ $posAllowedIps }}</textarea>
                                                    <small class="text-muted">Kosongkan = semua IP boleh (cukup token). Isi bila server POS ber-IP tetap.</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Koneksi ALIM → POS: API pengadaan --}}
                                    <div class="card border mt-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-shopping-bag-3-line me-1"></i>API SIPLah POS (ALIM → BUMP)</h6>
                                            <span class="badge bg-{{ $posProcEnabled ? 'success' : 'secondary' }}-subtle text-{{ $posProcEnabled ? 'success' : 'secondary' }}">{{ $posProcEnabled ? 'Aktif' : 'Nonaktif' }}</span>
                                        </div>
                                        <div class="card-body">
                                            <p class="text-muted small">Dipakai halaman <strong>Pengajuan SIPLah</strong> untuk proposal, persetujuan, dan pemantauan status dari BUMP. Token berasal dari POS (Pengaturan → API Pengadaan).</p>
                                            <div class="row g-3">
                                                <div class="col-md-8">
                                                    <label class="form-label small">Base URL POS</label>
                                                    <input type="url" name="pos_procurement_base_url" class="form-control form-control-sm font-monospace" value="{{ $posProcBase }}" placeholder="https://pos.example.com">
                                                    <small class="text-muted">Tanpa akhiran <code>/api/procurement/v1</code>.</small>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label small">Header Token</label>
                                                    <input name="pos_procurement_header" class="form-control form-control-sm font-monospace" value="{{ $posProcHeader }}" placeholder="X-POS-PROCUREMENT-KEY">
                                                </div>
                                                <div class="col-md-8">
                                                    <label class="form-label small">Token API Pengadaan POS</label>
                                                    <input type="password" name="pos_procurement_api_key" class="form-control form-control-sm font-monospace" placeholder="{{ $posProcHasToken ? 'Sudah tersimpan — isi hanya bila ingin mengganti' : 'Tempel token dari POS' }}" autocomplete="off">
                                                </div>
                                                <div class="col-md-4 d-flex flex-column justify-content-end">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="pos_procurement_enabled" value="1" id="pos-procurement-enabled" {{ $posProcEnabled ? 'checked' : '' }}>
                                                        <label class="form-check-label small" for="pos-procurement-enabled">Aktifkan koneksi</label>
                                                    </div>
                                                    @if($posProcHasToken)
                                                        <div class="form-check mt-1">
                                                            <input class="form-check-input" type="checkbox" name="pos_procurement_api_key_clear" value="1" id="pos-procurement-token-clear">
                                                            <label class="form-check-label small text-danger" for="pos-procurement-token-clear">Hapus token</label>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    {{-- Alamat API --}}
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-links-line me-1"></i>Alamat API</h6>
                                            <button type="button" class="btn btn-sm btn-soft-primary" onclick="posCopyUrl(this)">
                                                <i class="ri-file-copy-line me-1"></i>Salin
                                            </button>
                                        </div>
                                        <div class="card-body">
                                            <div class="p-2 bg-light rounded font-monospace small text-break" id="pos-base-url">{{ $posBaseUrl }}</div>
                                            <small class="text-muted">Tambahkan <code>?page=1&per_page=100</code> untuk menarik data per halaman. Wajib HTTPS di produksi.</small>
                                        </div>
                                    </div>

                                    {{-- Dokumentasi singkat --}}
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-code-s-slash-line me-1"></i>Contoh Pemakaian</h6>
                                        </div>
                                        <div class="card-body">
                                            <pre class="bg-dark text-light p-3 rounded small mb-3" style="white-space: pre-wrap;">curl -H "{{ $posHeader }}: {{ $posKey ?: '<TOKEN>' }}" \
  "{{ $posBaseUrl }}/kepegawaian?per_page=100"</pre>
                                            <div class="table-responsive">
                                                <table class="table table-sm align-middle mb-0">
                                                    <thead class="table-light">
                                                        <tr><th>Endpoint</th><th>Isi</th></tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($posProcEndpoints as [$path, $label, $hint])
                                                            <tr>
                                                                <td class="font-monospace small">GET /{{ $path }}</td>
                                                                <td class="small">
                                                                    {{ $label }}
                                                                    <div class="text-muted" style="font-size:0.72rem;">{{ $hint }}</div>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: WhatsApp Connect (SSO) --}}
                        @if($tab === 'connect-sso')
                            @php
                                $csHandoffUrl = \App\Support\ConnectSsoConfig::handoffUrl();
                                $csFrameOrigin = \App\Support\ConnectSsoConfig::frameOrigin();
                                $csHeader = \App\Support\ConnectSsoConfig::header();
                                $csAllowedIps = implode(',', \App\Support\ConnectSsoConfig::allowedIps());
                                $csHasKey = \App\Support\ConnectSsoConfig::hasStoredKey() || \App\Support\ConnectSsoConfig::apiKey() !== '';
                                $csKeyEncrypted = \App\Support\ConnectSsoConfig::isEncrypted($settings['connect_sso_api_key'] ?? null);
                                $csGeneratedAt = $settings['connect_sso_api_key_generated_at'] ?? null;
                                $csOriginValid = \App\Support\ConnectSsoConfig::originOf($csFrameOrigin) !== null;
                                $csActive = $csHasKey && $csHandoffUrl !== '' && $csOriginValid;
                                $csPageUrl = $userId ? route('user.whatsapp-connect.index', ['userId' => $userId]) : null;
                            @endphp

                            <input type="hidden" name="connect_sso_tab" value="1">

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-whatsapp-line me-1"></i>Status SSO</h6>
                                            <span class="badge bg-{{ $csActive ? 'success' : 'warning' }}-subtle text-{{ $csActive ? 'success' : 'warning' }}">
                                                {{ $csActive ? 'Siap' : 'Belum lengkap' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <ul class="list-unstyled small mb-0">
                                                <li class="d-flex justify-content-between border-bottom py-1">
                                                    <span>URL handoff Connect</span>
                                                    <span>{!! $csHandoffUrl !== '' ? '<span class="badge bg-success-subtle text-success">terisi</span>' : '<span class="badge bg-danger-subtle text-danger">kosong</span>' !!}</span>
                                                </li>
                                                <li class="d-flex justify-content-between border-bottom py-1">
                                                    <span>Origin iframe Connect</span>
                                                    <span>{!! $csOriginValid ? '<span class="badge bg-success-subtle text-success">valid</span>' : '<span class="badge bg-danger-subtle text-danger">belum valid</span>' !!}</span>
                                                </li>
                                                <li class="d-flex justify-content-between py-1">
                                                    <span>Key SSO (connect_sso)</span>
                                                    <span>{!! $csHasKey ? '<span class="badge bg-success-subtle text-success">ada</span>' : '<span class="badge bg-danger-subtle text-danger">belum ada</span>' !!}</span>
                                                </li>
                                            </ul>
                                            @if($csPageUrl)
                                                <hr class="my-3">
                                                <a href="{{ $csPageUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-soft-primary">
                                                    <i class="ri-external-link-line me-1"></i>Buka halaman WhatsApp Connect
                                                </a>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-links-line me-1"></i>Alamat Connect</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label small">URL halaman handoff Connect</label>
                                                <input type="url" name="connect_sso_handoff_url" class="form-control form-control-sm font-monospace"
                                                    value="{{ $csHandoffUrl }}" placeholder="https://connect.contoh.id/sso/handoff">
                                                <small class="text-muted">Halaman Connect yang menerima form POST kode handoff. Harus https.</small>
                                            </div>
                                            <div class="mb-0">
                                                <label class="form-label small">Origin Connect (iframe)</label>
                                                <input type="url" name="connect_sso_frame_origin" class="form-control form-control-sm font-monospace"
                                                    value="{{ $csFrameOrigin }}" placeholder="https://connect.contoh.id">
                                                <small class="text-muted">Hanya origin (scheme + host + port), tanpa path. Satu-satunya origin yang boleh memuat iframe di halaman Core.</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-key-2-line me-1"></i>Kredensial SSO</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="d-flex flex-wrap gap-1 mb-2">
                                                @if($csHasKey)
                                                    <span class="badge bg-info-subtle text-info">Tersimpan</span>
                                                    @if($csKeyEncrypted)
                                                        <span class="badge bg-success-subtle text-success"><i class="ri-lock-2-line me-1"></i>terenkripsi</span>
                                                    @endif
                                                    @if($csGeneratedAt)
                                                        <span class="text-muted small">· dibuat {{ \Illuminate\Support\Carbon::parse($csGeneratedAt)->format('d/m/Y H:i') }}</span>
                                                    @endif
                                                @else
                                                    <span class="badge bg-danger-subtle text-danger">Belum ada key</span>
                                                @endif
                                            </div>
                                            <p class="small text-muted mb-2">
                                                Nilai key tidak pernah ditampilkan di halaman ini. Partner Connect memakai key ini
                                                sebagai <code>ALIM_CONNECT_SSO_KEY</code>.
                                            </p>

                                            <div class="mb-3">
                                                <label class="form-label small">Pasang key yang sudah ada</label>
                                                <input type="password" name="connect_sso_api_key_input" id="connect-sso-key-input"
                                                    class="form-control form-control-sm font-monospace" autocomplete="new-password"
                                                    spellcheck="false" placeholder="Tempel key dari ALIM Connect" value="">
                                                <small class="text-muted">
                                                    Dipakai bila key dibuat di sisi ALIM Connect. Disimpan terenkripsi dan tidak
                                                    bisa dilihat lagi setelah disimpan. Kosongkan bila tidak ingin mengubah key.
                                                </small>
                                            </div>

                                            <div class="d-flex flex-wrap gap-2">
                                                @if($csHasKey)
                                                    <button type="button" class="btn btn-sm btn-primary" id="copy-connect-sso-key"
                                                        data-url="{{ route('user.sa.system-settings.connect-sso-key', ['userId' => $userId]) }}">
                                                        <i class="ri-file-copy-line me-1"></i>Salin key
                                                    </button>
                                                @endif
                                                <button type="submit" name="regenerate_connect_sso_key" value="1" class="btn btn-sm btn-warning"
                                                    onclick="return confirm('Key SSO lama langsung tidak berlaku dan Connect harus diganti sebelum SSO bisa dipakai lagi. Lanjutkan?')">
                                                    <i class="ri-refresh-line me-1"></i>{{ $csHasKey ? 'Buat key SSO baru' : 'Buat key SSO' }}
                                                </button>
                                                @if($csHasKey)
                                                    <button type="submit" name="clear_connect_sso_key" value="1" class="btn btn-sm btn-outline-danger"
                                                        onclick="return confirm('Key SSO dihapus dan SSO berhenti sampai key baru dipasang. Lanjutkan?')">
                                                        <i class="ri-delete-bin-line me-1"></i>Hapus key
                                                    </button>
                                                @endif
                                            </div>

                                            <div class="alert alert-success small mt-3 d-none" id="connect-sso-key-result">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <strong>Tempel ini di server ALIM Connect:</strong>
                                                    <span class="badge bg-success-subtle text-success" id="connect-sso-key-badge">tersalin</span>
                                                </div>
                                                <textarea id="connect-sso-key-env" class="form-control form-control-sm font-monospace" rows="2" readonly></textarea>
                                                <small class="text-muted d-block mt-1">
                                                    Nilai ini tidak akan tampil lagi setelah halaman ditutup. Disalin ke clipboard —
                                                    tempel ke berkas environment Connect, lalu tutup panel ini.
                                                </small>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-shield-check-line me-1"></i>Pembatasan Akses</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label small">Nama header key</label>
                                                <input type="text" name="connect_sso_api_header" class="form-control form-control-sm font-monospace"
                                                    value="{{ $csHeader }}" placeholder="X-ALIM-CONNECT-SSO-KEY">
                                            </div>
                                            <div class="mb-0">
                                                <label class="form-label small">Whitelist IP (opsional)</label>
                                                <textarea name="connect_sso_api_allowed_ips" rows="2" class="form-control form-control-sm font-monospace"
                                                    placeholder="103.10.20.30, 10.0.0.0/8">{{ $csAllowedIps }}</textarea>
                                                <small class="text-muted">Kosongkan = semua IP boleh selama membawa key. Isi bila egress server Connect memiliki IP tetap.</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4">

                            {{-- Kredensial Approval: key terpisah dari key SSO --}}
                            @php
                                $caHeader = \App\Support\ConnectApprovalConfig::header();
                                $caAllowedIps = implode(',', \App\Support\ConnectApprovalConfig::allowedIps());
                                $caHasKey = \App\Support\ConnectApprovalConfig::hasStoredKey() || \App\Support\ConnectApprovalConfig::apiKey() !== '';
                                $caKeyEncrypted = \App\Support\ConnectApprovalConfig::isEncrypted($settings['connect_approval_api_key'] ?? null);
                                $caGeneratedAt = $settings['connect_approval_api_key_generated_at'] ?? null;
                                $caScopes = \App\Support\ConnectApprovalConfig::scopes();
                                $caScopeOk = in_array('approval:command', $caScopes, true);
                            @endphp

                            <input type="hidden" name="connect_approval_tab" value="1">

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-checkbox-circle-line me-1"></i>Approval API</h6>
                                            <span class="badge bg-{{ $caScopeOk ? 'success' : 'danger' }}-subtle text-{{ $caScopeOk ? 'success' : 'danger' }}">
                                                {{ $caScopeOk ? 'cakupan benar' : 'cakupan salah' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <p class="small text-muted mb-3">
                                                Key ini dipakai Connect untuk mengirim <strong>perintah persetujuan</strong> ke Core
                                                (mis. menyetujui izin asrama lewat WhatsApp). Berbeda dari key SSO dan tidak boleh dipakai
                                                bergantian: key Approval hanya berlaku untuk <code>approval:command</code>.
                                            </p>
                                            <ul class="list-unstyled small mb-0">
                                                <li class="d-flex justify-content-between border-bottom py-1">
                                                    <span>Key Approval</span>
                                                    <span>{!! $caHasKey ? '<span class="badge bg-success-subtle text-success">ada</span>' : '<span class="badge bg-danger-subtle text-danger">belum ada</span>' !!}</span>
                                                </li>
                                                <li class="d-flex justify-content-between border-bottom py-1">
                                                    <span>Cakupan key</span>
                                                    <span class="font-monospace">{{ implode(', ', $caScopes) ?: '—' }}</span>
                                                </li>
                                                <li class="d-flex justify-content-between py-1">
                                                    <span>Endpoint</span>
                                                    <span class="font-monospace small">POST /api/connect/v1/approval-commands</span>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-key-2-line me-1"></i>Kredensial Approval</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="d-flex flex-wrap gap-1 mb-2">
                                                @if($caHasKey)
                                                    <span class="badge bg-info-subtle text-info">Tersimpan</span>
                                                    @if($caKeyEncrypted)
                                                        <span class="badge bg-success-subtle text-success"><i class="ri-lock-2-line me-1"></i>terenkripsi</span>
                                                    @endif
                                                    @if($caGeneratedAt)
                                                        <span class="text-muted small">· dibuat {{ \Illuminate\Support\Carbon::parse($caGeneratedAt)->format('d/m/Y H:i') }}</span>
                                                    @endif
                                                @else
                                                    <span class="badge bg-danger-subtle text-danger">Belum ada key</span>
                                                @endif
                                            </div>
                                            <p class="small text-muted mb-2">
                                                Nilai tidak pernah ditampilkan di halaman ini. Partner Connect memakai key ini
                                                sebagai <code>ALIM_CONNECT_APPROVAL_KEY</code>.
                                            </p>

                                            <div class="mb-3">
                                                <label class="form-label small">Pasang key yang sudah ada</label>
                                                <input type="password" name="connect_approval_api_key_input"
                                                    class="form-control form-control-sm font-monospace" autocomplete="new-password"
                                                    spellcheck="false" placeholder="Tempel key dari ALIM Connect" value="">
                                                <small class="text-muted">Kosongkan bila tidak ingin mengubah key.</small>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small">Nama header key</label>
                                                <input type="text" name="connect_approval_api_header" class="form-control form-control-sm font-monospace"
                                                    value="{{ $caHeader }}" placeholder="X-ALIM-CONNECT-APPROVAL-KEY">
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small">Whitelist IP (opsional)</label>
                                                <textarea name="connect_approval_api_allowed_ips" rows="2" class="form-control form-control-sm font-monospace"
                                                    placeholder="103.10.20.30, 10.0.0.0/8">{{ $caAllowedIps }}</textarea>
                                            </div>

                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="submit" name="regenerate_connect_approval_key" value="1" class="btn btn-sm btn-warning"
                                                    onclick="return confirm('Key Approval lama langsung tidak berlaku; Connect harus diganti sebelum persetujuan bisa masuk lagi. Lanjutkan?')">
                                                    <i class="ri-refresh-line me-1"></i>{{ $caHasKey ? 'Buat key baru' : 'Buat key' }}
                                                </button>
                                                @if($caHasKey)
                                                    <button type="submit" name="clear_connect_approval_key" value="1" class="btn btn-sm btn-outline-danger"
                                                        onclick="return confirm('Key Approval dihapus dan Connect tidak bisa mengirim persetujuan. Lanjutkan?')">
                                                        <i class="ri-delete-bin-line me-1"></i>Hapus key
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4">

                            {{-- Pengiriman: arah keluar Core → Connect --}}
                            @php
                                $coBaseUrl = \App\Support\ConnectApiConfig::baseUrl();
                                $coSessionId = \App\Support\ConnectApiConfig::sessionId();
                                $coHasKey = \App\Support\ConnectApiConfig::hasStoredKey() || \App\Support\ConnectApiConfig::apiKey() !== '';
                                $coMissing = \App\Support\ConnectApiConfig::missing();
                                $coResult = session('connect_outbound_result');
                            @endphp

                            <input type="hidden" name="connect_outbound_tab" value="1">

                            <h6 class="mb-3"><i class="ri-send-plane-line me-1"></i>Pengiriman WhatsApp dari ALIM</h6>

                            @if(!empty($coResult))
                                @php
                                    $coTone = $coResult['tone'] ?? 'info';
                                    $coAlert = match ($coTone) {
                                        'ok' => 'alert-success',
                                        'warn' => 'alert-warning',
                                        'error' => 'alert-danger',
                                        default => 'alert-secondary',
                                    };
                                @endphp
                                <div class="alert {{ $coAlert }} py-2 px-3 small">
                                    <div>{{ $coResult['headline'] ?? '' }}</div>
                                    @if(!empty($coResult['rows']))
                                        <ul class="list-unstyled mb-0 mt-2">
                                            @foreach($coResult['rows'] as $row)
                                                <li><span class="text-muted">{{ $row['label'] }}:</span> <code>{{ $row['value'] }}</code></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if(!empty($coResult['raw']))
                                        <pre class="mt-2 mb-0 p-2 bg-body-tertiary rounded text-wrap">{{ $coResult['raw'] }}</pre>
                                    @endif
                                </div>
                            @endif

                            @if($coMissing !== [])
                                <div class="alert alert-warning py-2 px-3 small">
                                    <div class="fw-semibold mb-1">Belum siap mengirim:</div>
                                    <ul class="mb-0 ps-3">
                                        @foreach($coMissing as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0">Alamat &amp; sesi pengirim</h6>
                                            <span class="badge bg-{{ $coMissing === [] ? 'success' : 'warning' }}-subtle text-{{ $coMissing === [] ? 'success' : 'warning' }}">
                                                {{ $coMissing === [] ? 'Lengkap' : 'Belum lengkap' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label small">Base URL Connect</label>
                                                <input type="url" name="connect_base_url" class="form-control form-control-sm font-monospace"
                                                    value="{{ $coBaseUrl }}" placeholder="https://alim-wa.contoh.id">
                                                <small class="text-muted">Tanpa path dan tanpa garis miring akhir. Wajib https di production.</small>
                                            </div>
                                            <div class="mb-0">
                                                <label class="form-label small">Session ID WhatsApp</label>
                                                <input type="text" name="connect_session_id" class="form-control form-control-sm font-monospace"
                                                    value="{{ $coSessionId }}" placeholder="ID sesi dari halaman Connect">
                                                <small class="text-muted">Sesi yang sudah terhubung (sudah scan QR) di Connect.</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border h-100">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-key-2-line me-1"></i>API key pengiriman</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-2">
                                                @if($coHasKey)
                                                    <span class="badge bg-success-subtle text-success">Tersimpan terenkripsi</span>
                                                @else
                                                    <span class="badge bg-danger-subtle text-danger">Belum ada key</span>
                                                @endif
                                            </div>
                                            <p class="small text-muted mb-2">
                                                Dibuat di ALIM Connect (key ber-role <strong>OPERATOR</strong>) dan dikirim lewat header
                                                <code>X-API-Key</code>. Berbeda dari key SSO di atas.
                                            </p>
                                            <div class="mb-2">
                                                <label class="form-label small">Tempel API key</label>
                                                <input type="password" name="connect_api_key_input" class="form-control form-control-sm font-monospace"
                                                    autocomplete="new-password" spellcheck="false" placeholder="Kosongkan bila tidak ingin mengganti" value="">
                                            </div>
                                            @if($coHasKey)
                                                <div class="form-check small">
                                                    <input class="form-check-input" type="checkbox" name="clear_connect_api_key" value="1" id="clear-connect-api-key">
                                                    <label class="form-check-label" for="clear-connect-api-key">Hapus key tersimpan</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                                                        </div>

                                                        </div>

                            <div class="card border mt-4">
                                <div class="card-header border-bottom-dashed">
                                    <h6 class="mb-0"><i class="ri-radar-line me-1"></i>Uji koneksi &amp; kirim</h6>
                                </div>
                                <div class="card-body">
                                    <p class="small text-muted mb-3">
                                        Pengiriman notifikasi ALIM yang sebenarnya masih lewat Fonnte. Uji ini hanya membuktikan
                                        jalur ALIM → Connect → WhatsApp hidup, dan setiap percobaan dicatat sebagai
                                        <code>wa.connect_test</code>.
                                    </p>

                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label small">Cek status sesi</label>
                                            <button type="submit" name="connect_check_session" value="1" class="btn btn-sm btn-outline-primary w-100">
                                                <i class="ri-refresh-line me-1"></i>Cek sesi sekarang
                                            </button>
                                            <small class="text-muted d-block mt-1">Hanya membaca status, tidak mengirim apa pun.</small>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small" for="connect_test_phone">Nomor tujuan</label>
                                            <input type="tel" id="connect_test_phone" name="connect_test_phone" class="form-control form-control-sm"
                                                value="{{ old('connect_test_phone') }}" placeholder="08xxxxxxxxxx">
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label small" for="connect_test_text">Isi pesan uji</label>
                                            <input type="text" id="connect_test_text" name="connect_test_text" class="form-control form-control-sm" maxlength="1000"
                                                value="{{ old('connect_test_text', 'Uji kirim WhatsApp ALIM Connect '.now()->format('d/m/Y H:i')) }}">
                                        </div>
                                    </div>

                                    <div class="mt-3">
                                        <button type="submit" name="connect_send_test" value="1" class="btn btn-sm btn-success">
                                            <i class="ri-send-plane-line me-1"></i>Kirim pesan uji
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="alert alert-info small mt-4 mb-0">
                                <i class="ri-information-line me-1"></i>
                                <strong>Yang harus disetel di sisi ALIM Connect:</strong>
                                <code>ALIM_CORE_BASE_URL</code>, <code>ALIM_CORE_WEB_ORIGIN</code>,
                                <code>ALIM_CONNECT_SSO_KEY</code> (sama dengan key SSO di atas), dan
                                <code>ALIM_CONNECT_APPROVAL_KEY</code> (sama dengan key Approval di atas).
                                Nilai key tidak dapat ditampilkan ulang — bila hilang, buat key baru di sini lalu perbarui Connect.
                            </div>
                        @endif

                        {{-- TAB: Google Drive --}}
                        @if($tab === 'google-drive')
                            <div class="row g-4">
                                <div class="col-lg-8">
                                    <div class="alert alert-info small"><i class="ri-information-line me-1"></i>Buat Service Account di Google Cloud Console, aktifkan Google Drive API, lalu bagikan folder Drive kepada email service account sebagai <strong>Editor</strong>. Tempel ID folder dan JSON service account di bawah.</div>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Status</label>
                                            <select name="google_drive_enabled" class="form-select">
                                                <option value="1" {{ ($settings['google_drive_enabled'] ?? '0') === '1' ? 'selected' : '' }}>Aktif</option>
                                                <option value="0" {{ ($settings['google_drive_enabled'] ?? '0') !== '1' ? 'selected' : '' }}>Nonaktif</option>
                                            </select>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label">ID Folder Google Drive</label>
                                            <input type="text" name="google_drive_folder_id" class="form-control" value="{{ $settings['google_drive_folder_id'] ?? '' }}" placeholder="1AbCdEfGhIjKlMnOpQrStUvWxYz">
                                            <small class="text-muted">Ambil dari URL folder: drive.google.com/drive/folders/<strong>ID_FOLDER</strong></small>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">URL Folder (opsional)</label>
                                            <input type="url" name="google_drive_folder_url" class="form-control" value="{{ $settings['google_drive_folder_url'] ?? '' }}" placeholder="https://drive.google.com/drive/folders/...">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Shared Drive ID (opsional)</label>
                                            <input type="text" name="google_drive_shared_drive_id" class="form-control" value="{{ $settings['google_drive_shared_drive_id'] ?? '' }}" placeholder="Khusus Google Shared Drive">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Service Account JSON</label>
                                            <textarea name="google_drive_service_account_json" class="form-control font-monospace" rows="9" placeholder='{"type":"service_account","project_id":"...","private_key":"...","client_email":"..."}'>{{ old('google_drive_service_account_json') }}</textarea>
                                            <small class="text-muted">Kosongkan jika tidak ingin mengganti kredensial yang sudah tersimpan.</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="card border h-100">
                                        <div class="card-header"><h6 class="mb-0">Status Konfigurasi</h6></div>
                                        <div class="card-body small">
                                            <div class="mb-2 d-flex justify-content-between"><span class="text-muted">Status</span>@if(($settings['google_drive_enabled'] ?? '0') === '1')<span class="badge bg-success-subtle text-success">Aktif</span>@else<span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>@endif</div>
                                            <div class="mb-2"><span class="text-muted">Service Account:</span><br><strong>{{ $settings['google_drive_service_account_email'] ?? 'Belum diset' }}</strong></div>
                                            <div class="mb-2"><span class="text-muted">Project ID:</span><br><strong>{{ $settings['google_drive_project_id'] ?? '-' }}</strong></div>
                                            <div class="mb-2"><span class="text-muted">Folder:</span><br><strong>{{ $settings['google_drive_folder_id'] ?? 'Belum diset' }}</strong></div>
                                            <div class="mb-3"><span class="text-muted">JSON Service Account:</span><br>@if(!empty($settings['google_drive_service_account_email']))<span class="badge bg-success-subtle text-success">Tersimpan terenkripsi</span>@else<span class="badge bg-danger-subtle text-danger">Belum diisi</span>@endif</div>
                                            @if(empty($settings['google_drive_service_account_email']))
                                                <div class="alert alert-warning py-2 px-2 mb-3" style="font-size:.75rem">Tempel JSON service account, lalu klik <strong>Test Koneksi Drive</strong>. Tombol Test akan menyimpan kredensial terlebih dahulu.</div>
                                            @endif
                                            <button type="submit" class="btn btn-outline-primary w-100" formaction="{{ route('user.sa.system-settings.test-google-drive', ['userId' => $userId]) }}"><i class="ri-plug-line me-1"></i>Test Koneksi Drive</button>
                                            <div class="text-muted mt-2" style="font-size:.72rem">Jika aktif, foto bukti diunggah ke Drive. Jika gagal, sistem fallback ke penyimpanan lokal.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Integrasi Recruitment --}}
                        @if($tab === 'recruitment-api')
                            @php
                                $recruitmentEnabled = \App\Support\RecruitmentApiConfig::enabled();
                                $recruitmentKey = \App\Support\RecruitmentApiConfig::key();
                                $recruitmentHeader = \App\Support\RecruitmentApiConfig::header();
                                $recruitmentAllowedIps = implode(',', \App\Support\RecruitmentApiConfig::allowedIps());
                                $recruitmentGeneratedAt = $settings['recruitment_api_key_generated_at'] ?? null;
                                $recruitmentBaseUrl = url('/api/recruitment/v1');
                                $recruitmentKeyFromEnv = ! \App\Support\RecruitmentApiConfig::hasStoredKey() && $recruitmentKey !== '';
                                $recruitmentKeyEncrypted = \App\Support\RecruitmentApiConfig::isEncrypted($settings['recruitment_api_key'] ?? null);
                                $recruitmentOutboundUrl = \App\Support\RecruitmentOutboundConfig::baseUrl();
                                $recruitmentHasOutboundToken = \App\Support\RecruitmentOutboundConfig::token() !== null;
                                $recruitmentOutboundFromEnv = ! \App\Support\RecruitmentOutboundConfig::hasStoredToken()
                                    && config('services.recruitment_api.token');
                                $recruitmentEndpoints = [
                                    ['ping', 'Tes koneksi + ringkasan data Personalia'],
                                    ['pegawai', 'Pegawai/GTK: email, no. WA, unit kerja, jabatan, role'],
                                    ['satuan-kerja', 'Master satuan kerja'],
                                    ['jabatan', 'Master jabatan'],
                                    ['jenis-gtk', 'Master jenis GTK'],
                                    ['sekolah', 'Profil sekolah/lembaga'],
                                    ['role', 'Daftar role & jumlah pengguna'],
                                ];
                            @endphp

                            <input type="hidden" name="recruitment_tab" value="1">

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-key-2-line me-1"></i>Token API Recruitment</h6>
                                            <span class="badge bg-{{ $recruitmentEnabled ? 'success' : 'secondary' }}-subtle text-{{ $recruitmentEnabled ? 'success' : 'secondary' }}">
                                                {{ $recruitmentEnabled ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <label class="form-label small">Token</label>
                                            <div class="input-group">
                                                <input type="password" id="recruitment-api-key" class="form-control font-monospace"
                                                    value="{{ $recruitmentKey }}" readonly autocomplete="off">
                                                <button type="button" class="btn btn-soft-secondary" onclick="recruitmentToggleKey()"
                                                    title="Tampilkan / sembunyikan">
                                                    <i class="ri-eye-line" id="recruitment-api-key-icon"></i>
                                                </button>
                                                <button type="button" class="btn btn-soft-primary" onclick="recruitmentCopy(this)">
                                                    <i class="ri-file-copy-line me-1"></i>Salin
                                                </button>
                                            </div>
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                                <small class="text-muted">
                                                    Sumber:
                                                    @if($recruitmentKeyFromEnv)
                                                        <span class="badge bg-warning-subtle text-warning">.env — belum disimpan ke database</span>
                                                    @elseif($recruitmentKey !== '')
                                                        <span class="badge bg-info-subtle text-info">Database</span>
                                                        @if($recruitmentKeyEncrypted)
                                                            <span class="badge bg-success-subtle text-success"><i class="ri-lock-2-line me-1"></i>terenkripsi</span>
                                                        @endif
                                                        @if($recruitmentGeneratedAt)
                                                            <span class="text-muted">· dibuat {{ \Illuminate\Support\Carbon::parse($recruitmentGeneratedAt)->format('d/m/Y H:i') }}</span>
                                                        @endif
                                                    @else
                                                        <span class="badge bg-danger-subtle text-danger">Belum ada token</span>
                                                    @endif
                                                </small>
                                                <small class="text-muted">Header: <code>{{ $recruitmentHeader }}</code></small>
                                            </div>
                                            <hr class="my-3">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <button type="submit" name="regenerate_recruitment_key" value="1" class="btn btn-sm btn-warning"
                                                    onclick="return confirm('Token lama akan langsung tidak berlaku dan aplikasi recruitment harus diganti tokennya. Lanjutkan?')">
                                                    <i class="ri-refresh-line me-1"></i>Generate Token Baru
                                                </button>
                                                <span class="text-muted small">Gunakan bila token bocor atau saat serah terima ke tim recruitment.</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-shield-check-line me-1"></i>Pengaturan Akses</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="recruitment_api_enabled" value="1"
                                                            id="recruitment-enabled" {{ $recruitmentEnabled ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="recruitment-enabled">Aktifkan API Recruitment</label>
                                                    </div>
                                                    <small class="text-muted">Jika dimatikan, semua request ke <code>/api/recruitment/v1/*</code> ditolak (503).</small>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small">Nama Header Token</label>
                                                    <input type="text" name="recruitment_api_header" class="form-control form-control-sm font-monospace"
                                                        value="{{ $recruitmentHeader }}" placeholder="X-ALIM-RECRUITMENT-KEY">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small">Whitelist IP (opsional)</label>
                                                    <textarea name="recruitment_api_allowed_ips" rows="2" class="form-control form-control-sm font-monospace"
                                                        placeholder="103.10.20.30, 10.0.0.0/8">{{ $recruitmentAllowedIps }}</textarea>
                                                    <small class="text-muted">Kosongkan = semua IP boleh (cukup token).</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-arrow-left-right-line me-1"></i>Koneksi ke Aplikasi Recruitment (Outbound)</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label class="form-label small">Base URL</label>
                                                    <input type="url" name="recruitment_outbound_url" class="form-control form-control-sm"
                                                        value="{{ $recruitmentOutboundUrl }}" placeholder="https://recruitment.contoh.id">
                                                    <small class="text-muted">Tanpa akhiran <code>/api</code>; sistem menormalisasi otomatis.</small>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label small">Token (Bearer)</label>
                                                    <input type="password" name="recruitment_outbound_token" class="form-control form-control-sm"
                                                        placeholder="{{ $recruitmentHasOutboundToken ? '•••••• (kosongkan = tidak berubah)' : 'Token API recruitment' }}"
                                                        autocomplete="off">
                                                    <div class="form-check mt-2">
                                                        <input class="form-check-input" type="checkbox" name="recruitment_outbound_token_clear"
                                                            value="1" id="recruitment-outbound-token-clear">
                                                        <label class="form-check-label small" for="recruitment-outbound-token-clear">Hapus token tersimpan</label>
                                                    </div>
                                                    @if($recruitmentOutboundFromEnv)
                                                        <small class="text-muted">Sumber token saat ini: <code>.env</code></small>
                                                    @endif
                                                </div>
                                                <div class="col-12">
                                                    <button type="submit" name="test_recruitment_connection" value="1" class="btn btn-sm btn-soft-info">
                                                        <i class="ri-signal-tower-line me-1"></i>Tes Koneksi
                                                    </button>
                                                </div>
                                            </div>
                                            <small class="text-muted d-block mt-2">
                                                Dipakai ALIM untuk mengambil dokumen/foto pelamar dan mengirim notifikasi.
                                                Client API (lamaran/lowongan) siap dipakai saat migrasi ATS selesai.
                                            </small>
                                        </div>
                                    </div>

                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-links-line me-1"></i>Alamat API</h6>
                                            <button type="button" class="btn btn-sm btn-soft-primary" onclick="recruitmentCopyUrl(this)">
                                                <i class="ri-file-copy-line me-1"></i>Salin
                                            </button>
                                        </div>
                                        <div class="card-body">
                                            <div class="p-2 bg-light rounded font-monospace small text-break" id="recruitment-base-url">{{ $recruitmentBaseUrl }}</div>
                                            <small class="text-muted">Tambahkan <code>?page=1&per_page=100</code>. Wajib HTTPS di produksi.</small>
                                        </div>
                                    </div>

                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-code-s-slash-line me-1"></i>Contoh & Endpoint</h6>
                                        </div>
                                        <div class="card-body">
                                            <pre class="bg-dark text-light p-3 rounded small mb-3" style="white-space: pre-wrap;">curl -H "{{ $recruitmentHeader }}: {{ $recruitmentKey ?: '<TOKEN>' }}" \
  "{{ $recruitmentBaseUrl }}/pegawai?per_page=100"</pre>
                                            <div class="table-responsive">
                                                <table class="table table-sm align-middle mb-0">
                                                    <thead class="table-light"><tr><th>Endpoint</th><th>Isi</th></tr></thead>
                                                    <tbody>
                                                        @foreach($recruitmentEndpoints as [$path, $label])
                                                            <tr>
                                                                <td class="font-monospace small">GET /{{ $path }}</td>
                                                                <td class="small">{{ $label }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Service Center --}}
                        @if($tab === 'service-center')
                            @php
                                $scPreviewContext = [
                                    'nama' => auth()->user()?->name,
                                    'jabatan' => auth()->user()?->employment?->jabatan,
                                    'satuan_kerja' => 'Satuan Kerja',
                                    'sekolah' => 'Nama Sekolah',
                                    'tahun_ajaran' => '2026/2027',
                                ];
                                $scUrlPreview = $serviceCenter['number']
                                    ? 'https://wa.me/'.$serviceCenter['number']
                                    : null;
                            @endphp

                            <input type="hidden" name="service_center_settings" value="1">

                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="card border mb-4">
                                        <div class="card-header border-bottom-dashed">
                                            <h6 class="mb-0"><i class="ri-customer-service-2-line me-1"></i>Nomor Service Center</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" role="switch"
                                                    name="service_center_enabled" id="service_center_enabled" value="1"
                                                    {{ $serviceCenter['enabled'] ? 'checked' : '' }}>
                                                <label class="form-check-label" for="service_center_enabled">
                                                    Tampilkan menu Service Center di sidebar semua satuan kerja
                                                </label>
                                            </div>

                                            <label class="form-label">Nomor WhatsApp tujuan laporan</label>
                                            <input type="text" name="service_center_numbers" class="form-control @error('service_center_numbers') is-invalid @enderror"
                                                value="{{ old('service_center_numbers', $serviceCenter['number']) }}"
                                                placeholder="0812xxxxxxx" inputmode="tel" autocomplete="off">
                                            @error('service_center_numbers')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">
                                                Boleh diawali <code>08</code> atau <code>62</code>; sistem menyimpannya sebagai
                                                <code>62...</code>. Kosongkan hanya bila menunggu nomor resmi.
                                            </div>

                                            <div class="mt-3 small text-muted">
                                                Nomor pengirim sesi WhatsApp gateway saat ini:
                                                @if($serviceCenter['sender_number'])
                                                    <strong>{{ $serviceCenter['sender_number'] }}</strong>.
                                                    Bila laporan dikirim ke nomor pribadi pengelola, jelaskan di template bahwa
                                                    balasan akan datang dari nomor ini.
                                                @else
                                                    <span class="badge bg-warning-subtle text-warning">belum terbaca</span> —
                                                    periksa koneksi WhatsApp gateway.
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card border">
                                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><i class="ri-message-2-line me-1"></i>Template Pesan</h6>
                                            <span class="badge bg-secondary-subtle text-secondary">Pakai penanda</span>
                                        </div>
                                        <div class="card-body">
                                            <textarea name="service_center_template" rows="16" class="form-control font-monospace"
                                                style="font-size:.85rem">{{ old('service_center_template', $serviceCenter['template']) }}</textarea>
                                            <div class="form-text">
                                                Teks ini yang muncul di WhatsApp. Penanda yang dikenali:
                                                @foreach(['nama', 'jabatan', 'satuan_kerja', 'sekolah', 'tahun_ajaran'] as $scToken)
                                                    <code>&#123;&#123;{{ $scToken }}&#125;&#125;</code>@if(! $loop->last), @endif
                                                @endforeach.
                                                Bagian dalam kurung siku sengaja dibiarkan agar pengguna mengisinya sendiri.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border h-100">
                                        <div class="card-header border-bottom-dashed"><h6 class="mb-0">Pratinjau</h6></div>
                                        <div class="card-body small">
                                            <div class="mb-2 d-flex justify-content-between">
                                                <span class="text-muted">Status menu</span>
                                                @if($serviceCenter['enabled'] && $serviceCenter['number'])
                                                    <span class="badge bg-success-subtle text-success">Tampil</span>
                                                @elseif($serviceCenter['enabled'])
                                                    <span class="badge bg-warning-subtle text-warning">Belum tampil — nomor kosong</span>
                                                @else
                                                    <span class="badge bg-secondary-subtle text-secondary">Disembunyikan</span>
                                                @endif
                                            </div>
                                            <div class="mb-3">
                                                <span class="text-muted">Tautan:</span><br>
                                                @if($scUrlPreview)
                                                    <a href="{{ $scUrlPreview }}" target="_blank" rel="noopener">{{ $scUrlPreview }}</a>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </div>
                                            <div class="text-muted mb-1">Pesan yang terisi (dengan contoh isian penanda):</div>
                                            <div class="border rounded p-2 bg-light" style="white-space:pre-wrap;font-size:.8rem">{{ \App\Support\ServiceCenter::render($scPreviewContext) }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- TAB: Cache & Utils --}}
                        @if($tab === 'cache')
                            <div class="row">
                                <div class="col-lg-6">
                                    <div class="card border">
                                        <div class="card-header bg-light"><h6 class="mb-0">Cache Management</h6></div>
                                        <div class="card-body">
                                            <p class="text-muted small">Hapus semua cache aplikasi. Ini akan memaksa aplikasi memuat ulang konfigurasi.</p>
                                            {{-- Tombol ini berada di dalam form pengaturan; formaction mengirim
                                                 token CSRF form tersebut ke route clear-cache (POST). --}}
                                            <button type="submit"
                                                formaction="{{ route('user.sa.system-settings.clear-cache', ['userId' => $userId]) }}"
                                                formmethod="post"
                                                formnovalidate
                                                class="btn btn-warning"
                                                onclick="return confirm('Bersihkan semua cache?')">
                                                <i class="ri-delete-database-2-line me-1"></i> Bersihkan semua cache
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if($tab !== 'cache' && $tab !== 'notifications')
                            <div class="mt-4 d-flex flex-wrap align-items-center gap-2">
                                <button type="submit" class="btn btn-success"><i class="ri-save-line me-1"></i> Simpan Pengaturan</button>
                            </div>
                        @endif
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@if($tab === 'push')
    @push('scripts')
        <script>
            function webPushCopyKey() {
                const input = document.getElementById('web-push-public-key');
                if (!input) return;

                navigator.clipboard?.writeText(input.value).then(function () {
                    if (typeof Toastify !== 'undefined') {
                        Toastify({
                            text: 'VAPID public key tersalin',
                            duration: 1500,
                            gravity: 'top',
                            position: 'right',
                            style: { background: '#0ab39c' }
                        }).showToast();
                    }
                }).catch(function () {});
            }
        </script>
    @endpush
@endif

@if($tab === 'notifications')
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                // Tombol "Simpan semua" mengirim semua bagian sekaligus.
                document.getElementById('notifSaveAll')?.addEventListener('click', function () {
                    var form = this.form;
                    if (!form) return;
                    ['save_pacing', 'save_events', 'save_quiet'].forEach(function (name) {
                        if (form.querySelector('input[name="' + name + '"]')) return;
                        var hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = name;
                        hidden.value = '1';
                        form.appendChild(hidden);
                    });
                });

                // Pencarian jenis notifikasi: saring baris berdasarkan nama,
                // grup, atau kode; judul grup ikut tersembunyi bila kosong.
                var eventSearch = document.getElementById('notifEventSearch');
                var eventSearchClear = document.getElementById('notifEventSearchClear');
                var eventSearchInfo = document.getElementById('notifEventSearchInfo');
                var eventTable = document.querySelector('.notif-event-table');

                function filterEventRows() {
                    if (!eventSearch || !eventTable) return;

                    var term = eventSearch.value.trim().toLowerCase();
                    var rows = eventTable.querySelectorAll('.notif-event-row');
                    var groups = eventTable.querySelectorAll('.notif-group-row');
                    var emptyRow = document.getElementById('notifEventEmpty');
                    var shown = 0;

                    rows.forEach(function (row) {
                        var match = term === '' || (row.dataset.search || '').indexOf(term) !== -1;
                        row.classList.toggle('d-none', !match);
                        if (match) shown++;
                    });

                    // Judul grup hanya tampil bila ada baris di bawahnya yang
                    // masih terlihat — hitung berdasarkan grup berikutnya.
                    groups.forEach(function (groupRow) {
                        var hasVisible = false;
                        var next = groupRow.nextElementSibling;
                        while (next && !next.classList.contains('notif-group-row')) {
                            if (next.classList.contains('notif-event-row') && !next.classList.contains('d-none')) {
                                hasVisible = true;
                                break;
                            }
                            next = next.nextElementSibling;
                        }
                        groupRow.classList.toggle('d-none', !hasVisible);
                    });

                    if (emptyRow) emptyRow.classList.toggle('d-none', shown > 0 || term === '');
                    eventSearchClear?.classList.toggle('d-none', term === '');
                    if (eventSearchInfo) {
                        eventSearchInfo.textContent = term === '' ? '' : shown + ' dari ' + rows.length + ' jenis notifikasi';
                    }
                }

                eventSearch?.addEventListener('input', filterEventRows);
                eventSearchClear?.addEventListener('click', function () {
                    eventSearch.value = '';
                    filterEventRows();
                    eventSearch.focus();
                });
                eventSearch?.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        eventSearch.value = '';
                        filterEventRows();
                    }
                });

                // Aktifkan semua channel sekaligus.
                document.getElementById('enable-all-notif')?.addEventListener('click', function () {
                    document.querySelectorAll('input[name^="notif_channels["]').forEach(function (checkbox) {
                        checkbox.checked = true;
                    });
                });

                // Navigasi bagian: pill ikut aktif saat digulir.
                document.querySelectorAll('.notif-nav .nav-link').forEach(function (link) {
                    link.addEventListener('click', function (event) {
                        var target = document.querySelector(link.getAttribute('href'));
                        if (!target) return;
                        event.preventDefault();
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        document.querySelectorAll('.notif-nav .nav-link').forEach(function (other) {
                            other.classList.toggle('active', other === link);
                        });
                    });
                });

                // Jeda kosong = ikut default; beri tanda visual agar jelas.
                function markGap(input) {
                    input.classList.toggle('is-default', input.value.trim() === '');
                    if (input.classList.contains('gap-input')) {
                        input.placeholder = 'ikut default';
                    }
                }
                document.querySelectorAll('.gap-input').forEach(function (input) {
                    markGap(input);
                    input.addEventListener('input', function () { markGap(input); });
                });

                // Pratinjau akibat jeda tanpa harus menyimpan.
                var gapInput = document.querySelector('input[name="channel_gap[wa]"]');
                var burstInput = document.querySelector('input[name="wa_send_burst"]');
                var preview = document.getElementById('gapPreview');
                var defaultLabel = document.getElementById('gap-default-label');

                function refreshPreview() {
                    if (!gapInput || !preview) return;
                    var gap = parseInt(gapInput.value || '0', 10) || 0;
                    var burst = parseInt((burstInput && burstInput.value) || '5', 10) || 5;
                    if (defaultLabel) defaultLabel.textContent = gap + ' detik';

                    if (gap <= 0) {
                        preview.innerHTML = '<span class="text-danger">Tanpa jeda — semua pesan dikirim secepat mungkin.</span>';
                        return;
                    }
                    var minutes = Math.ceil(Math.max(0, 100 - burst) * gap / 60);
                    preview.innerHTML = burst + ' pesan pertama langsung, lalu ± ' + gap +
                        ' detik per pesan. 100 penerima ≈ <strong>' + minutes + ' menit</strong>.';
                }
                [gapInput, burstInput].forEach(function (input) {
                    input?.addEventListener('input', refreshPreview);
                });

                // Jam tenang: sembunyikan isian jam saat nonaktif.
                var quietToggle = document.getElementById('quietEnabled');
                var quietFields = document.getElementById('quietFields');
                function refreshQuiet() {
                    if (!quietToggle || !quietFields) return;
                    quietFields.querySelectorAll('input[type="time"]').forEach(function (input) {
                        input.disabled = !quietToggle.checked;
                    });
                    quietFields.style.opacity = quietToggle.checked ? '1' : '.55';
                }
                quietToggle?.addEventListener('change', refreshQuiet);
                refreshQuiet();
            });
        </script>
    @endpush
@endif


@if($tab === 'pos-api')
    @push('scripts')
        <script>
            function posToggleKey() {
                const input = document.getElementById('pos-api-key');
                const icon = document.getElementById('pos-api-key-icon');
                if (!input) return;

                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('ri-eye-line');
                    icon.classList.add('ri-eye-off-line');
                } else {
                    input.type = 'password';
                    icon.classList.remove('ri-eye-off-line');
                    icon.classList.add('ri-eye-line');
                }
            }

            function posCopyText(text, button) {
                const done = function () {
                    if (typeof Toastify !== 'undefined') {
                        Toastify({
                            text: 'Tersalin ke clipboard',
                            duration: 1500,
                            gravity: 'top',
                            position: 'right',
                            style: { background: '#0ab39c' }
                        }).showToast();
                    }
                    if (button) {
                        const original = button.innerHTML;
                        button.innerHTML = '<i class="ri-check-line me-1"></i>Tersalin';
                        setTimeout(function () { button.innerHTML = original; }, 1500);
                    }
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done);
                } else {
                    const helper = document.createElement('textarea');
                    helper.value = text;
                    document.body.appendChild(helper);
                    helper.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    document.body.removeChild(helper);
                    done();
                }
            }

            function posCopy(button) {
                const input = document.getElementById('pos-api-key');
                if (input) posCopyText(input.value, button);
            }

            function posCopyUrl(button) {
                const el = document.getElementById('pos-base-url');
                if (el) posCopyText(el.textContent.trim(), button);
            }
        </script>
    @endpush
@endif

@if($tab === 'connect-sso')
    @push('scripts')
        <script>
            // Nilai key tidak pernah dirender ke HTML. Tombol ini meminta
            // nilainya sekali lewat POST ber-CSRF, lalu langsung menaruhnya di
            // clipboard dan panel sementara yang bisa ditutup operator.
            (function () {
                const button = document.getElementById('copy-connect-sso-key');
                if (!button) return;

                const panel = document.getElementById('connect-sso-key-result');
                const box = document.getElementById('connect-sso-key-env');
                const badge = document.getElementById('connect-sso-key-badge');

                button.addEventListener('click', async function () {
                    button.disabled = true;
                    const original = button.innerHTML;
                    button.innerHTML = '<i class="ri-loader-4-line me-1"></i>Membuka…';

                    try {
                        const response = await fetch(button.dataset.url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                        });

                        const body = await response.json().catch(() => ({}));

                        if (!response.ok || !body.success) {
                            throw new Error(body.message || 'Gagal membuka key.');
                        }

                        box.value = body.data.env;
                        panel.classList.remove('d-none');

                        try {
                            await navigator.clipboard.writeText(body.data.env);
                            badge.textContent = 'tersalin';
                        } catch (e) {
                            // Clipboard API butuh https + izin. Bila ditolak,
                            // nilainya tetap ada di kotak untuk disalin manual.
                            badge.textContent = 'salin manual';
                        }

                        box.focus();
                        box.select();
                    } catch (error) {
                        alert(error.message);
                    } finally {
                        button.disabled = false;
                        button.innerHTML = original;
                    }
                });
            })();
        </script>
    @endpush
@endif

@if($tab === 'recruitment-api')
    @push('scripts')
        <script>
            function recruitmentToggleKey() {
                const input = document.getElementById('recruitment-api-key');
                const icon = document.getElementById('recruitment-api-key-icon');
                if (!input) return;

                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('ri-eye-line');
                    icon.classList.add('ri-eye-off-line');
                } else {
                    input.type = 'password';
                    icon.classList.remove('ri-eye-off-line');
                    icon.classList.add('ri-eye-line');
                }
            }

            function recruitmentCopyText(text, button) {
                const done = function () {
                    if (typeof Toastify !== 'undefined') {
                        Toastify({
                            text: 'Tersalin ke clipboard',
                            duration: 1500,
                            gravity: 'top',
                            position: 'right',
                            style: { background: '#0ab39c' }
                        }).showToast();
                    }
                    if (button) {
                        const original = button.innerHTML;
                        button.innerHTML = '<i class="ri-check-line me-1"></i>Tersalin';
                        setTimeout(function () { button.innerHTML = original; }, 1500);
                    }
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done);
                } else {
                    const helper = document.createElement('textarea');
                    helper.value = text;
                    document.body.appendChild(helper);
                    helper.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    document.body.removeChild(helper);
                    done();
                }
            }

            function recruitmentCopy(button) {
                const input = document.getElementById('recruitment-api-key');
                if (input) recruitmentCopyText(input.value, button);
            }

            function recruitmentCopyUrl(button) {
                const el = document.getElementById('recruitment-base-url');
                if (el) recruitmentCopyText(el.textContent.trim(), button);
            }
        </script>
    @endpush
@endif

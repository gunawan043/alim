<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — ALIM | Academic Learning & Information Management</title>
    <meta name="description" content="Masuk ke ALIM (Academic Learning & Information Management) — platform manajemen sekolah dan pesantren untuk data GTK, santri, akademik, keasramaan, dan administrasi.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url('/login') }}">
    <link rel="alternate" type="text/markdown" href="{{ url('/index.md') }}" title="Markdown">
    <link rel="alternate" type="text/plain" href="{{ url('/llms.txt') }}" title="llms.txt">
    <meta name="theme-color" content="#005981">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="{{ asset('build/images/alim-sm-light.png') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="ALIM">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="Masuk — ALIM | Academic Learning & Information Management">
    <meta property="og:description" content="Platform manajemen sekolah dan pesantren: data GTK, santri, akademik, keasramaan, dan administrasi dalam satu sistem.">
    <meta property="og:url" content="{{ url('/login') }}">
    <meta property="og:image" content="{{ asset('build/images/og-alim.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <script type="application/ld+json">
    {!! json_encode([
        '@'.'context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebApplication',
                '@id' => url('/').'#app',
                'name' => 'ALIM',
                'alternateName' => 'Academic Learning & Information Management',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'url' => url('/'),
                'description' => 'Sistem informasi manajemen pendidikan untuk sekolah dan pesantren: data GTK, santri, akademik, keasramaan, dan administrasi.',
                'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'IDR'],
                'publisher' => ['@id' => url('/').'#organization'],
            ],
            [
                '@type' => 'FAQPage',
                '@id' => url('/login').'#faq',
                'mainEntity' => [
                    [
                        '@type' => 'Question',
                        'name' => 'Bagaimana cara masuk ke ALIM?',
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => 'Masuk menggunakan e-mail, NUPY, atau NIS yang diberikan oleh admin sekolah, lalu masukkan password Anda. Akun tidak dapat didaftarkan sendiri.',
                        ],
                    ],
                    [
                        '@type' => 'Question',
                        'name' => 'Siapa yang dapat memakai ALIM?',
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => 'ALIM adalah sistem internal sekolah dan pesantren. Akun diberikan kepada pegawai yang ditunjuk; pendaftaran terbuka tidak tersedia.',
                        ],
                    ],
                    [
                        '@type' => 'Question',
                        'name' => 'Bagaimana memverifikasi surat yang diterbitkan ALIM?',
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => 'Setiap surat membawa kode verifikasi. Bukti keaslian diperiksa tanpa login melalui tautan ber-token yang tercetak pada dokumen.',
                        ],
                    ],
                ],
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    @section('schema_extra')
    {!! json_encode([
        [
            '@type' => 'ItemList',
            '@id' => url('/login').'#services',
            'name' => 'Modul ALIM',
            'itemListElement' => collect(config('seo.organization.services', []))->values()->map(fn ($svc, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'item' => [
                    '@type' => 'Service',
                    'name' => $svc['name'],
                    'description' => $svc['description'],
                    'provider' => ['@id' => url('/').'#organization'],
                ],
            ])->all(),
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => url('/login').'#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => url('/login')],
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    @endsection
    @include('public.partials.schema')
    <link href="https://cdn.jsdelivr.net/npm/remixicon@4.2.0/fonts/remixicon.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700;900&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'IBM Plex Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: #001e2e;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow-x: hidden;
            position: relative;
        }

        .bg-grid {
            position: fixed;
            inset: 0;
            background-image:
                linear-gradient(rgba(0, 89, 129, 0.06) 1px, transparent 1px),
                linear-gradient(90deg, rgba(0, 89, 129, 0.06) 1px, transparent 1px);
            background-size: 60px 60px;
            pointer-events: none;
            z-index: 0;
        }

        .bg-glow {
            position: fixed;
            border-radius: 50%;
            filter: blur(140px);
            pointer-events: none;
            z-index: 0;
        }
        .glow-1 { width: 700px; height: 700px; background: #005981; opacity: 0.09; top: -200px; left: -150px; }
        .glow-2 { width: 500px; height: 500px; background: #ffae01; opacity: 0.07; bottom: -150px; right: -100px; }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .logo-mark {
            position: fixed;
            top: 1.5rem;
            left: 50%;
            transform: translateX(-50%);
            z-index: 20;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .logo-mark img { height: 70px;}
        .logo-mark span { font-size: 0.8rem; font-weight: 700; letter-spacing: 0.18em; text-transform: uppercase; color: rgba(0, 89, 129, 0.5); }

        .auth-wrapper {
            position: relative;
            z-index: 10;
            width: 100%;
            max-width: 440px;
            padding: 2rem 1.5rem;
            animation: fadeInUp 0.6s ease-out;
        }

        .auth-card {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(0, 89, 129, 0.2);
            border-radius: 24px;
            padding: 2.25rem;
            backdrop-filter: blur(12px);
        }

        .auth-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .auth-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 64px;
            height: 64px;
            background: rgba(0, 89, 129, 0.12);
            border: 1.5px solid rgba(0, 89, 129, 0.3);
            border-radius: 20px;
            margin-bottom: 1rem;
        }
        .auth-icon i { font-size: 1.75rem; color: #ffae01; }

        .auth-title-arabic {
            font-size: 1.5rem;
            font-weight: 700;
            color: #005981;
            margin-bottom: 0.25rem;
        }
        .auth-title-sub {
            font-size: 1rem;
            font-weight: 600;
            color: #005981;
        }

        .site-info {
            margin-top: 1.75rem;
            text-align: left;
        }
        .site-info-lede {
            font-size: 0.82rem;
            line-height: 1.6;
            color: #2a4a60;
            margin-bottom: 1.25rem;
        }
        .site-info-title {
            font-size: 0.8rem;
            font-weight: 600;
            color: #005981;
            margin-bottom: 0.5rem;
        }
        .site-info-list {
            list-style: none;
            padding: 0;
            margin: 0 0 1rem;
            font-size: 0.8rem;
            color: #2a4a60;
        }
        .site-info-list li {
            padding: 0.2rem 0;
        }
        .site-info-list li span {
            display: inline-block;
            min-width: 84px;
            font-weight: 600;
            color: #005981;
        }
        .site-info-list a {
            color: #005981;
        }
        .site-info-nav {
            display: flex;
            gap: 1rem;
            font-size: 0.8rem;
        }
        .site-info-nav a {
            color: #005981;
            text-decoration: none;
        }
        .site-info-nav a:hover {
            text-decoration: underline;
        }

        .auth-logo-img {
            height: 76px;
            margin-bottom: 0.75rem;
        }

        .form-label {
            display: block;
            font-size: 0.82rem;
            font-weight: 600;
            color: #7a9ab5;
            margin-bottom: 0.4rem;
            letter-spacing: 0.02em;
        }
        .form-label span { color: #ffae01; }

        .form-control {
            width: 100%;
            padding: 10px 14px;
            background: rgba(0, 89, 129, 0.06);
            border: 1.5px solid rgba(0, 89, 129, 0.2);
            border-radius: 12px;
            color: #00416c;
            font-size: 0.9rem;
            font-family: inherit;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            outline: none;
        }
        .form-control::placeholder { color: #4a6a80; }
        .form-control:focus {
            border-color: rgba(0, 89, 129, 0.6);
            box-shadow: 0 0 0 3px rgba(0, 89, 129, 0.1);
            background: rgba(0, 89, 129, 0.08);
        }
        .form-control.is-invalid { border-color: rgba(255, 174, 1, 0.5); }

        .input-group-wrap { position: relative; }
        .input-group-wrap .form-control { padding-right: 44px; }
        .input-group-wrap .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #4a6a80;
            font-size: 1.1rem;
            transition: color 0.2s;
            padding: 0;
        }
        .input-group-wrap .password-toggle:hover { color: #ffae01; }

        .invalid-feedback {
            display: block;
            font-size: 0.78rem;
            color: #ffae01;
            margin-top: 0.3rem;
        }

        .forgot-link {
            font-size: 0.8rem;
            color: #7a9ab5;
            text-decoration: none;
            transition: color 0.2s;
        }
        .forgot-link:hover { color: #ffae01; }

        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #005981, #004a67);
            color: #fff;
            border: 1px solid rgba(0, 89, 129, nil);
            border-radius: 12px;
            font-size: 0.9rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            margin-top: 1rem;
            transition: all 0.2s ease;
            box-shadow: 0 4px 14px rgba(0, 89, 129, nil);
        }
        .btn-submit:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(0, 89, 129, nil); }
        .btn-submit:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }

        .form-check { display: flex; align-items: center; gap: 8px; margin-top: 0.5rem; }
        .form-check-input {
            width: 16px;
            height: 16px;
            accent-color: #005981;
            cursor: pointer;
            margin: 0;
        }
        .form-check-label {
            font-size: 0.82rem;
            color: #7a9ab5;
            cursor: pointer;
        }

        .alert-box {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            border-radius: 12px;
            font-size: 0.85rem;
            margin-bottom: 1.25rem;
            text-align: left;
        }
        .alert-box i { font-size: 1.1rem; flex-shrink: 0; margin-top: 1px; }
        .alert-box strong { display: block; margin-bottom: -20px; }
        .alert-danger {
            background: rgba(255, 174, 1, nil);
            border: 1px solid rgba(255, 174, 1, nil);
            color: #e69500;
        }
        .alert-warning {
            background: rgba(255, 174, 1, nil);
            border: 1px solid rgba(255, 174, 1, nil);
            color: #b80000;
        }
        .alert-success {
            background: rgba(0, 89, 129, nil);
            border: 1px solid rgba(0, 89, 129, nil);
            color: #7a9ab5;
        }

        .footer-note {
            text-align: center;
            margin-top: 1.5rem;
            font-size: 0.73rem;
            color: #2a4a60;
        }

        @keyframes countdown-pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.6; }
        }
        .countdown-num {
            display: inline-block;
            font-weight: 700;
            min-width: 1.5ch;
            animation: countdown-pulse 1s ease-in-out infinite;
        }
    </style>
</head>
<body>
    <div class="bg-grid"></div>
    <div class="bg-glow glow-1"></div>
    <div class="bg-glow glow-2"></div>

    <a href="{{ url('/') }}" class="logo-mark mb-3">
        <img src="{{ URL::asset('build/images/alim-dark-name.png') }}" alt="ALIM">
    </a>

    <div class="auth-wrapper">
        <div class="auth-card">

            {{-- Akun terkunci --}}
            @if ($errors->has('account_locked'))
                <div class="alert-box alert-danger">
                    <i class="ri-error-warning-line"></i>
                    <div>
                        <strong>Akun Terkunci</strong><br>
                        {{ $errors->first('account_locked') }}
                    </div>
                </div>
            @endif

            {{-- Login gagal umum --}}
            @if ($errors->has('login_failed'))
                <div class="alert-box alert-danger">
                    <i class="ri-error-warning-line"></i>
                    <div>
                        <strong>Login Gagal</strong><br>
                        {{ $errors->first('login_failed') }}
                    </div>
                </div>
            @endif

            {{-- Countdown lockout --}}
            @if (session('lockout') && session('seconds', 0) > 0)
                <div class="alert-box alert-warning">
                    <i class="ri-time-line"></i>
                    <div>
                        <strong>Terlalu Banyak Percobaan</strong><br>
                        Silakan tunggu <b><span class="countdown-num" id="countdown" data-seconds="{{ session('seconds') }}">{{ session('seconds') }}</span></b> detik sebelum mencoba lagi.
                    </div>
                </div>
            @endif

            <div class="auth-header">
                <div class="auth-icon">
                    <i class="ri-shield-user-line"></i>
                </div>
                <div class="auth-title-arabic" aria-hidden="true">أهلا وسهلا</div>
                <h1 class="auth-title-sub">Masuk ke ALIM</h1>
            </div>

            <form action="{{ route('login.process') }}" method="POST" id="login-form">
                @csrf
                <div class="mb-3">
                    <label for="identity" class="form-label">Email, NUPY, atau NIS <span>*</span></label>
                    <input type="text" class="form-control @error('identity') is-invalid @enderror"
                           id="identity" name="identity"
                           placeholder="Masukkan email, NUPY, atau NIS"
                           value="{{ old('identity', '') }}"
                           required autofocus>
                    @error('identity')
                        <span class="invalid-feedback"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>

                <div class="mb-3">
                    <div style="display:flex;justify-content:flex-end">
                        <a href="{{ route('password.request') }}" class="forgot-link">Lupa password?</a>
                    </div>
                    <label for="password-input" class="form-label">Password <span>*</span></label>
                    <div class="input-group-wrap">
                        <input type="password" class="form-control @error('password') is-invalid @enderror"
                               name="password" placeholder="Masukkan password"
                               id="password-input" required>
                        <button class="password-toggle" type="button" id="password-addon">
                            <i class="ri-eye-off-line"></i>
                        </button>
                    </div>
                    @error('password')
                        <span class="invalid-feedback"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="auth-remember-check" name="remember">
                    <label class="form-check-label" for="auth-remember-check">Ingat saya</label>
                </div>

                <button class="btn-submit" type="submit" id="login-btn">
                    <i class="ri-login-box-line"></i> Masuk
                </button>
            </form>
        </div>

        <section class="site-info" aria-labelledby="site-info-title">
            <p class="site-info-lede">
                ALIM (Academic Learning &amp; Information Management) adalah sistem informasi
                manajemen pendidikan untuk sekolah dan pesantren: data GTK, santri, akademik,
                keasramaan, dan administrasi dalam satu platform.
            </p>
            <h2 id="site-info-title" class="site-info-title">Tentang instansi dan kontak</h2>
            @php($org = config('seo.organization'))
            <ul class="site-info-list">
                <li><span>Organisasi</span> {{ $org['legal_name'] }}</li>
                <li><span>Alamat</span> {{ $org['address'] }}</li>
                @if (! empty($org['email']))
                    <li><span>E-mail</span> <a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a></li>
                @endif
                @if (! empty($org['phone']))
                    <li><span>Telepon</span> <a href="tel:{{ preg_replace('/[^0-9+]/', '', $org['phone']) }}">{{ $org['phone'] }}</a></li>
                @endif
            </ul>
            <nav class="site-info-nav" aria-label="Halaman informasi">
                <a href="{{ url('/tentang') }}">Tentang</a>
                <a href="{{ url('/kontak') }}">Kontak</a>
                <a href="{{ url('/syarat') }}">Ketentuan layanan</a>
            </nav>
            @if (! empty($org['same_as']))
                <nav class="site-info-nav" aria-label="Profil resmi" style="margin-top:.5rem;flex-wrap:wrap">
                    @foreach ($org['same_as'] as $profile)
                        <a href="{{ $profile }}" rel="me noopener" target="_blank">{{ parse_url($profile, PHP_URL_HOST) ?: $profile }}</a>
                    @endforeach
                </nav>
            @endif
        </section>

        <div class="footer-note">&copy; {{ date('Y') }} ALIM &mdash; Ponpes Abu Hurairah Mataram</div>
    </div>

    <script>
        // Password toggle
        document.getElementById('password-addon')?.addEventListener('click', function () {
            var input = document.getElementById('password-input');
            var icon = this.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'ri-eye-line';
            } else {
                input.type = 'password';
                icon.className = 'ri-eye-off-line';
            }
        });

        // Countdown
        (function () {
            var el = document.getElementById('countdown');
            if (!el) return;
            var seconds = parseInt(el.dataset.seconds, 10);
            var btn = document.getElementById('login-btn');
            var form = document.getElementById('login-form');

            if (btn) btn.disabled = true;
            if (form) form.addEventListener('submit', function (e) { e.preventDefault(); });

            var timer = setInterval(function () {
                seconds--;
                if (el) el.textContent = seconds;
                if (seconds <= 0) {
                    clearInterval(timer);
                    if (btn) btn.disabled = false;
                    if (form) form.removeEventListener('submit', arguments.callee);
                }
            }, 1000);
        })();
    </script>
    <script src="{{ URL::asset('build/js/pages/password-addon.init.js') }}"></script>

    {{-- WebMCP: daftarkan alat untuk agen di dalam browser. Hanya info publik, tanpa data internal. --}}
    <script>
        (function () {
            var ctx = navigator.modelContext;
            if (!ctx || typeof ctx.registerTool !== 'function') return;

            var facts = {
                tentang: 'ALIM (Academic Learning & Information Management) adalah sistem informasi manajemen pendidikan untuk sekolah dan pesantren: data GTK, santri, akademik, keasramaan, dan administrasi.',
                akun: 'Akun ALIM hanya diberikan kepada pegawai yang ditunjuk; pendaftaran terbuka tidak tersedia. Hubungi admin sekolah.',
                kontak: 'Kontak resmi tersedia di ' + window.location.origin + '/kontak.',
                verifikasi: 'Surat yang diterbitkan ALIM diverifikasi tanpa login melalui tautan ber-token yang tercetak pada dokumen.',
            };

            try {
                ctx.registerTool({
                    name: 'alim_info',
                    description: 'Dapatkan informasi publik tentang ALIM: tentang produk, cara memperoleh akun, kontak, dan verifikasi surat.',
                    inputSchema: {
                        type: 'object',
                        properties: {
                            topik: {
                                type: 'string',
                                enum: ['tentang', 'akun', 'kontak', 'verifikasi'],
                                description: 'Topik informasi yang diminta.'
                            }
                        },
                        required: ['topik']
                    },
                    execute: async function (input) {
                        var topik = input && input.topik;
                        var text = facts[topik] || Object.values(facts).join(' ');
                        return { content: [{ type: 'text', text: text }] };
                    }
                });
            } catch (e) {
                // Browser tanpa dukungan WebMCP: abaikan.
            }
        })();
    </script>
</body>
</html>
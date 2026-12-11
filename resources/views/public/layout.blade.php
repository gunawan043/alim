<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'ALIM') — ALIM</title>
    <meta name="description" content="@yield('description', 'ALIM (Academic Learning & Information Management) — sistem informasi manajemen sekolah dan pesantren.')">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="alternate" type="text/markdown" href="{{ url('/index.md') }}" title="Markdown">
    <link rel="alternate" type="text/plain" href="{{ url('/llms.txt') }}" title="llms.txt">
    <meta name="theme-color" content="#005981">
    @include('public.partials.schema')
    <link href="https://cdn.jsdelivr.net/npm/remixicon@4.2.0/fonts/remixicon.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'IBM Plex Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: #1c2b36;
            background: #f5f7f9;
            line-height: 1.65;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        a { color: #005981; }
        .site-header {
            background: #00416c;
            color: #fff;
            padding: 0 24px;
        }
        .site-header .inner {
            max-width: 880px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            gap: 24px;
            min-height: 64px;
            flex-wrap: wrap;
        }
        .site-header .brand {
            font-weight: 700;
            font-size: 18px;
            letter-spacing: 0.02em;
            color: #fff;
            text-decoration: none;
        }
        .site-header nav {
            display: flex;
            gap: 20px;
            margin-left: auto;
            flex-wrap: wrap;
        }
        .site-header nav a {
            color: #e6eef3;
            text-decoration: none;
            font-size: 14px;
        }
        .site-header nav a:hover { color: #fff; }
        .site-header nav a.nav-cta {
            background: #ffae01;
            color: #1c2b36;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 6px;
        }
        main {
            flex: 1;
            width: 100%;
            max-width: 880px;
            margin: 0 auto;
            padding: 48px 24px 56px;
        }
        h1 {
            font-size: 30px;
            line-height: 1.25;
            color: #00416c;
            margin-bottom: 12px;
        }
        h2 {
            font-size: 20px;
            color: #00416c;
            margin: 32px 0 8px;
        }
        p, li { font-size: 16px; }
        p { margin-bottom: 14px; }
        ul { padding-left: 22px; margin-bottom: 14px; }
        li { margin-bottom: 6px; }
        .lede { font-size: 18px; color: #3c4f5c; }
        .card {
            background: #fff;
            border: 1px solid #e1e7ec;
            border-radius: 10px;
            padding: 24px;
            margin-top: 24px;
        }
        .contact-list { list-style: none; padding: 0; }
        .contact-list li {
            padding: 10px 0;
            border-bottom: 1px solid #edf1f4;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
        .contact-list li:last-child { border-bottom: 0; }
        .contact-list .label {
            font-weight: 600;
            color: #00416c;
            min-width: 96px;
        }
        .site-footer {
            background: #00416c;
            color: #c9d9e3;
            padding: 28px 24px;
        }
        .site-footer .inner {
            max-width: 880px;
            margin: 0 auto;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            font-size: 14px;
        }
        .site-footer a { color: #e6eef3; }
        .site-footer .meta { margin-left: auto; }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="inner">
            <a href="{{ url('/login') }}" class="brand">ALIM</a>
            <nav aria-label="Navigasi utama">
                <a href="{{ url('/tentang') }}" @if(request()->is('tentang')) aria-current="page" @endif>Tentang</a>
                <a href="{{ url('/kontak') }}" @if(request()->is('kontak')) aria-current="page" @endif>Kontak</a>
                <a href="{{ url('/syarat') }}" @if(request()->is('syarat')) aria-current="page" @endif>Ketentuan</a>
                <a href="{{ url('/login') }}" class="nav-cta">Masuk</a>
            </nav>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="inner">
            <span>&copy; {{ date('Y') }} ALIM</span>
            <a href="{{ url('/tentang') }}">Tentang</a>
            <a href="{{ url('/privasi') }}">Privasi</a>
            <a href="{{ url('/hapus-akun') }}">Hapus akun</a>
            <a href="{{ url('/kontak') }}">Kontak</a>
            <a href="{{ url('/syarat') }}">Ketentuan layanan</a>
            <a href="{{ url('/llms.txt') }}">llms.txt</a>
            <span class="meta">Ponpes Abu Hurairah Mataram</span>
        </div>
    </footer>
</body>
</html>

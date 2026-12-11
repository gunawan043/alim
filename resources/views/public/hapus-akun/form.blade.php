@extends('public.layout')

@section('title', 'Hapus Akun Aplikasi ALIM')
@section('description', 'Ajukan penghapusan akun wali santri di aplikasi ALIM Pondok Pesantren Abu Hurairah Mataram.')

@section('content')
    @include('public.hapus-akun._styles')

    <h1>Hapus Akun Aplikasi ALIM</h1>

    <p class="lede">
        Halaman ini untuk wali santri yang ingin menghapus akun aplikasi ALIM.
        Bila masih bisa masuk ke aplikasi, Anda juga bisa memakai menu
        <strong>Akun › Keamanan › Hapus akun</strong>.
    </p>

    <h2>Langkah</h2>
    <ol class="steps">
        <li>Masukkan email akun wali Anda di bawah.</li>
        <li>Buka email dari ALIM dan klik <em>Lanjutkan hapus akun</em> (berlaku 60 menit).</li>
        <li>Konfirmasi di halaman yang terbuka. Akun langsung dinonaktifkan.</li>
    </ol>

    <h2>Data yang dihapus dan yang disimpan</h2>
    <ul>
        <li><strong>Dihapus</strong> setelah {{ $graceDays }} hari: nama, email, nomor HP, kata sandi, sesi
            perangkat, token notifikasi, dan tautan ke anak.</li>
        <li><strong>Tetap disimpan sekolah</strong>: arsip akademik santri (nilai, kehadiran, rapor) sesuai
            ketentuan pendidikan.</li>
        <li>Selama masa tenggang {{ $graceDays }} hari, hubungi sekolah bila ingin membatalkan.</li>
    </ul>

    @if (session('status') === 'sent')
        <div class="notice" role="status">
            Jika email tersebut terdaftar sebagai akun wali, tautan konfirmasi sudah kami kirim.
            Periksa juga folder spam.
        </div>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('public.hapus-akun.send') }}" class="deletion-form" novalidate>
            @csrf
            <div>
                <label for="email">Email akun wali</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
                @error('email') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="hp" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit">Kirim tautan konfirmasi</button>
        </form>
    </div>

    <p>
        Tidak punya akses ke email tersebut? Hubungi sekolah di (0370) 633295 atau datang ke
        Jl. Majapahit No. 54B, Mataram. Lihat juga <a href="{{ url('/privasi') }}">kebijakan privasi</a>.
    </p>
@endsection

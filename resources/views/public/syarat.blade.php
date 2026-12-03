@extends('public.layout')

@section('title', 'Ketentuan Layanan ALIM')
@section('description', 'Syarat penggunaan ALIM dan kebijakan pengelolaan data pengguna, termasuk data santri dan pegawai.')

@section('content')
    <h1>Ketentuan Layanan</h1>

    <p class="lede">
        Ketentuan ini mengatur penggunaan ALIM. Dengan masuk ke ALIM, pengguna
        dianggap menyetujui ketentuan berikut.
    </p>

    <h2>1. Akses akun</h2>
    <p>
        Akun bersifat pribadi dan hanya diberikan kepada pegawai yang ditunjuk.
        Pengguna wajib menjaga kerahasiaan kata sandi serta tidak membagikan akun
        kepada pihak lain. Pelanggaran dapat menyebabkan akun dikunci.
    </p>

    <h2>2. Penggunaan yang diperbolehkan</h2>
    <ul>
        <li>Mengakses data sesuai peran dan kewenangan yang diberikan.</li>
        <li>Menggunakan data hanya untuk keperluan pendidikan dan administrasi sekolah.</li>
        <li>Melaporkan dugaan kebocoran data kepada admin sekolah.</li>
    </ul>

    <h2>3. Data pribadi</h2>
    <p>
        ALIM menyimpan data pribadi santri, wali, dan pegawai. Data tersebut
        digunakan semata-mata untuk penyelenggaraan pendidikan dan administrasi,
        dibatasi sesuai peran, serta tidak diperjualbelikan. Seluruh akses dicatat
        untuk keperluan audit.
    </p>

    <h2>4. Ketersediaan dan perubahan</h2>
    <p>
        Layanan dapat dihentikan sementara untuk pemeliharaan. Ketentuan ini dapat
        diperbarui sewaktu-waktu; versi terbaru selalu ditampilkan pada halaman ini.
    </p>

    <div class="card">
        <p style="margin-bottom:0">
            Pertanyaan tentang ketentuan ini dapat disampaikan melalui
            <a href="{{ url('/kontak') }}">halaman kontak</a>.
        </p>
    </div>
@endsection

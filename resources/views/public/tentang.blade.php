@extends('public.layout')

@section('title', 'Tentang ALIM')
@section('description', 'Tentang ALIM, sistem informasi manajemen pendidikan yang dikembangkan untuk Ponpes Abu Hurairah Mataram: cakupan, modul, dan tujuan.')

@section('content')
    <h1>Tentang ALIM</h1>

    <p class="lede">
        ALIM (Academic Learning &amp; Information Management) adalah sistem informasi
        manajemen pendidikan yang menyatukan data akademik, kepegawaian, keasramaan,
        dan administrasi dalam satu platform web.
    </p>

    <p>
        ALIM digunakan oleh Ponpes Abu Hurairah Mataram sebagai sistem tunggal untuk
        mengelola kegiatan pendidikan harian. Sebelumnya data tersebar di berkas dan
        lembar kerja terpisah; ALIM menyatukannya agar guru, tenaga kependidikan, dan
        pimpinan bekerja dari sumber data yang sama.
    </p>

    <h2>Yang dicakup</h2>
    <ul>
        <li><strong>Data GTK</strong> — profil guru dan tenaga kependidikan, jabatan, dan beban kerja.</li>
        <li><strong>Akademik</strong> — tahun ajaran, kelas, jadwal KBM, penilaian, dan rapor.</li>
        <li><strong>Keasramaan</strong> — santri mukim, kamar, izin, dan kegiatan asrama.</li>
        <li><strong>Administrasi</strong> — surat, surat keputusan, arsip, dan verifikasi dokumen.</li>
        <li><strong>Keuangan dan sarpras</strong> — tagihan, inventaris, dan pemeliharaan.</li>
    </ul>

    <h2>Siapa yang memakai</h2>
    <p>
        ALIM adalah alat kerja internal. Akun diberikan kepada pegawai yang ditunjuk
        oleh sekolah; pendaftaran terbuka tidak tersedia. Orang tua dan santri
        memperoleh akses terbatas melalui tautan atau pemberitahuan resmi.
    </p>

    <div class="card">
        <h2 style="margin-top:0">Lihat juga</h2>
        <ul style="margin-bottom:0">
            <li><a href="{{ url('/kontak') }}">Kontak resmi</a> — alamat, e-mail, dan telepon.</li>
            <li><a href="{{ url('/syarat') }}">Ketentuan layanan</a> — aturan penggunaan dan kebijakan data.</li>
            <li><a href="{{ url('/login') }}">Masuk ke ALIM</a>.</li>
        </ul>
    </div>
@endsection

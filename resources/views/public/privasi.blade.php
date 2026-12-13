@extends('public.layout')

@section('title', 'Kebijakan Privasi Aplikasi ALIM')
@section('description', 'Kebijakan privasi aplikasi ALIM untuk wali santri Pondok Pesantren Abu Hurairah Mataram: data yang dikumpulkan, penggunaan, perlindungan, dan penghapusan akun.')

@section('content')
    <h1>Kebijakan Privasi Aplikasi ALIM</h1>

    <p class="lede">
        Aplikasi ALIM dipakai wali santri Pondok Pesantren Abu Hurairah Mataram untuk
        memantau perkembangan anak. Data santri adalah amanah: aplikasi hanya menampilkan
        apa yang diperlukan wali dan tidak membagikannya kepada pihak lain.
    </p>
    <p><small>Berlaku sejak 12 Desember 2026.</small></p>

    <h2>1. Data yang dikumpulkan</h2>
    <ul>
        <li><strong>Data akun wali</strong> — nama, email, nomor HP, dan hubungan dengan santri.</li>
        <li><strong>Data perangkat</strong> — nama/jenis perangkat untuk daftar sesi, serta token notifikasi.</li>
        <li><strong>Lokasi perkiraan</strong> — bukan lokasi persis, hanya saat Anda membuka arah kiblat atau
            jadwal shalat. Lokasi diolah di ponsel dan tidak dikirim ke server.</li>
        <li><strong>Suara (mikrofon)</strong> — hanya saat Anda menekan tombol Simak di Muraja'ah, untuk mengikuti
            bacaan anak. Suara diubah menjadi teks oleh layanan pengenal suara bawaan ponsel (Google atau Apple),
            tidak direkam, tidak disimpan, dan tidak dikirim ke server ALIM. Catatan muraja'ah hanya tersimpan di
            ponsel.</li>
    </ul>

    <h2>2. Asal data santri</h2>
    <p>
        Nilai, kehadiran, rapor, tahfidz, kesehatan, dan perizinan berasal dari sistem ALIM milik
        Pondok Pesantren Abu Hurairah. Aplikasi hanya menampilkannya kepada wali yang terhubung;
        sekolah tetap menjadi pengelola data tersebut.
    </p>

    <h2>3. Penggunaan data</h2>
    <p>
        Data dipakai untuk masuk ke akun, menampilkan perkembangan anak, mengirim pengajuan
        (izin, kunjungan, saran), dan mengirim pemberitahuan yang Anda pilih.
        Data <strong>tidak</strong> dipakai untuk iklan dan <strong>tidak</strong> dijual.
    </p>

    <h2>4. Berbagi data</h2>
    <p>
        Data tidak dibagikan untuk kepentingan pihak lain. Layanan pendukung yang dipakai:
        Google (masuk dengan Google, pengiriman notifikasi, dan pengenal suara di Android) serta Apple (pengenal suara di iPhone). Teks dan audio Al-Qur'an diambil
        dari layanan Al-Qur'an publik tanpa mengirim data pribadi Anda.
    </p>

    <h2>5. Perlindungan data</h2>
    <p>
        Semua komunikasi memakai koneksi terenkripsi (HTTPS). Kunci masuk disimpan di penyimpanan
        aman perangkat dan dihapus saat Anda keluar. Akses data di server dibatasi sesuai peran
        dan dicatat untuk audit.
    </p>

    <h2>6. Penyimpanan dan penghapusan</h2>
    <p>
        Data akun disimpan selama akun aktif. Anda dapat meminta penghapusan akun kapan saja:
    </p>
    <ul>
        <li>di aplikasi: <strong>Akun › Keamanan › Hapus akun</strong>, atau</li>
        <li>lewat web: <a href="{{ route('public.hapus-akun.index') }}">{{ url('/hapus-akun') }}</a>.</li>
    </ul>
    <p>
        Akun langsung dinonaktifkan, lalu nama, email, nomor HP, sesi perangkat, dan tautan ke
        anak dihapus permanen setelah 30 hari. Arsip akademik santri tetap disimpan sekolah
        sesuai ketentuan pendidikan.
    </p>

    <h2>7. Anak-anak</h2>
    <p>
        Aplikasi ditujukan untuk wali (orang dewasa). Santri tidak membuat akun di aplikasi ini.
    </p>

    <h2>8. Perubahan kebijakan</h2>
    <p>
        Kebijakan ini dapat diperbarui. Versi terbaru selalu ditampilkan di halaman ini dan
        di aplikasi (Akun › Privasi dan data).
    </p>

    <div class="card">
        <h2 style="margin-top:0">Kontak</h2>
        <p style="margin-bottom:0">
            Pondok Pesantren Abu Hurairah<br>
            Jl. Majapahit No. 54B, Kekalik Jaya, Kec. Sekarbela, Kota Mataram, NTB 83115<br>
            Telp. (0370) 633295
        </p>
    </div>
@endsection

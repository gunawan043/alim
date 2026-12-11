@extends('emails.layouts.base')

@section('title', 'Konfirmasi Hapus Akun')
@section('heading', 'Konfirmasi Hapus Akun')

@section('salutation')
    <p>Ykh. <strong>{{ $userName }}</strong>,</p>
@endsection

@section('content')
    <p>Kami menerima permintaan untuk menghapus akun wali Anda di aplikasi ALIM.</p>

    <p>Untuk melanjutkan, buka tautan berikut. Tautan berlaku {{ $expiryMinutes }} menit.</p>

    <p><a href="{{ $link }}" class="email-button">Lanjutkan hapus akun</a></p>

    <p>
        Jika Anda tidak merasa meminta penghapusan akun, abaikan email ini.
        Akun Anda tidak akan berubah.
    </p>
@endsection

@extends('public.layout')

@section('title', 'Permintaan Hapus Akun Diterima')

@section('content')
    <h1>Permintaan Diterima</h1>

    <p class="lede">
        Akun Anda sudah dinonaktifkan dan semua sesi di perangkat sudah dicabut.
        Data akun akan dihapus permanen setelah {{ $graceDays }} hari.
    </p>

    <div class="card">
        <p style="margin-bottom:0">
            Ingin membatalkan? Hubungi sekolah sebelum masa tenggang berakhir:
            (0370) 633295, Jl. Majapahit No. 54B, Kekalik Jaya, Kota Mataram.
        </p>
    </div>
@endsection

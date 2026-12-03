@extends('public.layout')

@section('title', 'Kontak ALIM')
@section('description', 'Alamat, e-mail, dan telepon resmi ALIM dan Ponpes Abu Hurairah Mataram untuk pertanyaan tentang platform.')

@section('content')
    @php($org = config('seo.organization'))

    <h1>Kontak</h1>

    <p class="lede">
        Untuk pertanyaan tentang akun, penggunaan, atau kerja sama, hubungi kami
        melalui salah satu kanal berikut.
    </p>

    <ul class="contact-list">
        @if (! empty($org['email']))
            <li>
                <span class="label">E-mail</span>
                <a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a>
            </li>
        @endif
        @if (! empty($org['phone']))
            <li>
                <span class="label">Telepon</span>
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $org['phone']) }}">{{ $org['phone'] }}</a>
            </li>
        @endif
        <li>
            <span class="label">Alamat</span>
            <span>{{ $org['address'] }}</span>
        </li>
        <li>
            <span class="label">Organisasi</span>
            <span>{{ $org['legal_name'] }}</span>
        </li>
    </ul>

    <div class="card">
        <h2 style="margin-top:0">Verifikasi dokumen</h2>
        <p style="margin-bottom:0">
            Surat dan dokumen resmi yang diterbitkan melalui ALIM membawa kode
            verifikasi. Bukti keaslian diperiksa tanpa login melalui tautan
            ber-token yang tercetak pada dokumen tersebut.
        </p>
    </div>
@endsection

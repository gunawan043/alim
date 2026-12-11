@extends('public.layout')

@section('title', 'Konfirmasi Hapus Akun')


@section('content')
    @include('public.hapus-akun._styles')

    <h1>Konfirmasi Hapus Akun</h1>

    @if ($account === null)
        <p class="lede">Akun ini sudah tidak aktif atau permintaan hapus akun sudah diterima.</p>
        <p><a href="{{ url('/privasi') }}">Kebijakan privasi</a></p>
    @else
        <p class="lede">
            Anda akan menghapus akun wali <strong>{{ $account->name }}</strong>.
            Akun langsung dinonaktifkan dan dihapus permanen setelah {{ $graceDays }} hari.
        </p>

        <div class="card">
            <form method="POST" action="{{ request()->fullUrl() }}" class="deletion-form">
                @csrf
                <div>
                    <label for="reason">Alasan (opsional)</label>
                    <textarea id="reason" name="reason" rows="3" maxlength="300" placeholder="Mis. anak sudah lulus">{{ old('reason') }}</textarea>
                    @error('reason') <p class="error">{{ $message }}</p> @enderror
                </div>
                <button type="submit">Hapus akun saya</button>
            </form>
        </div>

        <p>Berubah pikiran? Tutup halaman ini — akun Anda tidak berubah.</p>
    @endif
@endsection

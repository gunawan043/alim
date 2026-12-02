@extends('layouts.master')
@section('title', 'Mapel Kembar')

@section('content')
    @php $userId = $userId ?? auth()->id(); @endphp

    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.subjects.index', ['userId' => $userId]) }}">Mata Pelajaran</a> @endslot
        @slot('title') Mapel Kembar @endslot
    @endcomponent

    <div class="alert alert-info small">
        <i class="ri-information-line me-1"></i>
        <strong>Mapel kembar</strong> adalah beberapa data mapel dengan nama sama di satu satuan pendidikan
        (mis. tiga “Bahasa Inggris”). Cukup satu data untuk satu mapel: baris Peta per jurusan
        (IPA 3 JP, Bahasa 2 JP) tetap terpisah, tetapi memakai mapel yang sama.
        Penggabungan memindahkan baris Peta yang belum ada di induk, jadwal rombel, penugasan SK, dan buku nilai;
        duplikat dinonaktifkan dan data lamanya tetap tersimpan. JP tiap jurusan tidak berubah.
    </div>

    @forelse(collect($laporan)->groupBy('school_id') as $schoolId => $kelompokSekolah)
        <h6 class="text-uppercase text-muted small mb-2">
            {{ $kelompokSekolah->first()['sekolah'] }} — {{ $kelompokSekolah->count() }} kelompok mapel kembar
        </h6>

        @foreach($kelompokSekolah as $kelompok)
            <div class="card mb-3">
                <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h6 class="mb-0">{{ $kelompok['nama'] }}</h6>
                        <p class="text-muted mb-0 small">
                            {{ count($kelompok['kelompok']) }} data dengan nama sama
                            @if($kelompok['induk'])
                                · induk: <span class="badge bg-primary-subtle text-primary">{{ $kelompok['induk'] }}</span>
                                · {{ $kelompok['baris_peta'] }} baris Peta
                            @else
                                · <span class="badge bg-warning-subtle text-warning">Tidak ada yang dipakai Peta — perlu dipilih manual.</span>
                            @endif
                        </p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama</th>
                                <th class="text-center">Baris Peta</th>
                                <th class="text-center">Jadwal Rombel</th>
                                <th class="text-center">Penugasan SK</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($kelompok['kelompok'] as $item)
                                <tr>
                                    <td class="fw-medium">{{ $item['code'] }}</td>
                                    <td>{{ $item['nama'] }}</td>
                                    <td class="text-center">{{ $item['peta'] }}</td>
                                    <td class="text-center">{{ $item['jadwal'] }}</td>
                                    <td class="text-center">{{ $item['sk'] }}</td>
                                    <td class="text-end">
                                        @if($kelompok['induk'] === $item['code'])
                                            <span class="badge bg-success-subtle text-success">Mapel induk</span>
                                        @else
                                            <span class="text-muted small">digabung ke induk</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    @empty
        <div class="card">
            <div class="card-body text-center text-muted py-5">
                <i class="ri-checkbox-circle-line fs-1 d-block mb-2 text-success"></i>
                Tidak ada mapel kembar. Setiap nama mapel hanya punya satu data.
            </div>
        </div>
    @endforelse

    <div class="d-flex flex-wrap gap-2">
        @if($laporan !== [])
            <form method="POST" action="{{ route('user.subjects.kembar.gabung', ['userId' => $userId]) }}"
                  onsubmit="return confirm('Gabungkan semua mapel kembar ke mapel induknya? Peta, jadwal rombel, SK, dan buku nilai ikut dipindah; duplikat dinonaktifkan.');">
                @csrf
                <button class="btn btn-primary">
                    <i class="ri-merge-cells-horizontal me-1"></i>Gabungkan Semua
                </button>
            </form>
        @endif
        <a href="{{ route('user.subjects.index', ['userId' => $userId]) }}" class="btn btn-light">Kembali</a>
    </div>
@endsection

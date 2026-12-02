@extends('layouts.master')
@section('title', 'Pratinjau Import Penempatan Santri')
@php $userId = $userId ?? request()->route('userId'); @endphp

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Asrama @endslot
        @slot('li_2') <a href="{{ route('user.asrama.show', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">{{ $dormitory->name ?? 'Asrama' }}</a> @endslot
        @slot('li_3') <a href="{{ route('user.asrama.imports.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">Import Data</a> @endslot
        @slot('title') Pratinjau Penempatan Santri @endslot
    @endcomponent

    @php
        $labels = [
            'placed' => ['Ditempatkan', 'success'],
            'moved' => ['Dipindah kamar', 'primary'],
            'unchecked' => ['Dikeluarkan', 'warning'],
            'unchanged' => ['Tetap (sudah sesuai)', 'secondary'],
            'invalid' => ['Ditolak', 'danger'],
            'empty' => ['Dibiarkan kosong', 'secondary'],
        ];
        $totalChanges = ($summary['placed'] ?? 0) + ($summary['moved'] ?? 0) + ($summary['unchecked'] ?? 0);
    @endphp

    <div class="alert alert-info d-flex gap-2 align-items-start" role="alert">
        <i class="ri-information-line fs-18"></i>
        <div>
            <strong>Belum ada data yang berubah.</strong>
            Periksa rencana di bawah. Setelah ditekan <em>Terapkan</em>, penempatan santri disimpan dalam satu proses;
            santri yang dipindah akan tercatat di riwayat pindah kamar.
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3 d-flex flex-wrap align-items-center gap-3">
            @foreach ($labels as $key => [$label, $variant])
                @if (($summary[$key] ?? 0) > 0)
                    <span class="badge bg-{{ $variant }}-subtle text-{{ $variant }} fs-12 py-2 px-3">
                        {{ $label }}: {{ number_format($summary[$key]) }}
                    </span>
                @endif
            @endforeach

            <div class="d-flex flex-wrap gap-2 ms-auto">
                <form method="POST"
                      action="{{ route('user.asrama.imports.placement.apply', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-sm" @disabled($totalChanges === 0)>
                        <i class="ri-check-double-line me-1"></i> Terapkan Penempatan
                    </button>
                </form>
                <a href="{{ route('user.asrama.imports.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                   class="btn btn-light btn-sm">
                    <i class="ri-arrow-left-line me-1"></i> Batal
                </a>
            </div>
        </div>
    </div>

    {{-- ============================================================
         REFERENSI: GEDUNG → LANTAI → BLOK & STAF ASRAMA
    ============================================================ --}}
    <div class="row mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0"><i class="ri-building-2-line me-1 text-primary"></i>Daftar Gedung Terdaftar</h5>
                    <p class="text-muted mb-0 small">Seluruh gedung pada satuan kerja asrama ini. Baris kuning = belum punya kamar asrama.</p>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode</th>
                                    <th>Gedung</th>
                                    <th class="text-center">Lantai</th>
                                    <th class="text-center">Kamar</th>
                                    <th class="text-center">Terisi / Kapasitas</th>
                                    <th class="text-center">Sisa</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($buildings as $building)
                                    <tr class="{{ $building['tercatat'] ? '' : 'table-warning' }}">
                                        <td class="small">{{ $building['building_code'] ?: '—' }}</td>
                                        <td class="small">{{ $building['gedung'] ?: '—' }}</td>
                                        <td class="text-center small">{{ $building['lantai'] ?? '—' }}</td>
                                        <td class="text-center small">{{ $building['kamar'] }}</td>
                                        <td class="text-center small">{{ $building['terisi'] }} / {{ $building['kapasitas'] }}</td>
                                        <td class="small">
                                            <span class="badge bg-{{ $building['sisa_ranjang'] > 0 ? 'success' : 'secondary' }}-subtle text-{{ $building['sisa_ranjang'] > 0 ? 'success' : 'secondary' }}">
                                                {{ $building['sisa_ranjang'] }} ranjang
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                                @if ($buildings->isEmpty())
                                    <tr><td colspan="6" class="text-center text-muted small py-3">Belum ada gedung terdaftar di satuan kerja asrama ini.</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0"><i class="ri-team-line me-1 text-primary"></i>Staf Asrama Lengkap</h5>
                    <p class="text-muted mb-0 small">Seluruh GTK satuan kerja asrama ini + wali kamar yang ditugaskan.</p>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 420px;">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                                <tr>
                                    <th>Nama</th>
                                    <th>Peran</th>
                                    <th>Kamar</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($staff as $person)
                                    <tr>
                                        <td class="small">{{ $person['nama'] }}</td>
                                        <td class="small text-muted">{{ $person['peran'] }}</td>
                                        <td class="small text-muted">{{ $person['kamar'] }}</td>
                                    </tr>
                                @endforeach
                                @if (count($staff) === 0)
                                    <tr><td colspan="3" class="text-center text-muted small py-3">Belum ada GTK terdaftar di satuan kerja asrama ini.</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom-dashed">
            <h5 class="card-title mb-0">Rencana per Santri ({{ number_format(count($items)) }} baris)</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 70vh;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                        <tr>
                            <th class="text-center" style="width: 60px;">Baris</th>
                            <th>NISN</th>
                            <th>Nama</th>
                            <th class="text-center" style="width: 80px;">KM</th>
                            <th style="width: 170px;">Status</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            @php [$label, $variant] = $labels[$item['status']] ?? ['-', 'secondary']; @endphp
                            <tr class="{{ $item['status'] === 'invalid' ? 'table-danger' : '' }}">
                                <td class="text-center text-muted small">{{ $item['row'] }}</td>
                                <td class="small">{{ $item['nisn'] !== '' ? $item['nisn'] : '—' }}</td>
                                <td class="small">{{ $item['nama'] !== '' ? $item['nama'] : '—' }}</td>
                                <td class="text-center small">{{ $item['km'] !== '' ? $item['km'] : '—' }}</td>
                                <td>
                                    <span class="badge bg-{{ $variant }}-subtle text-{{ $variant }}">{{ $label }}</span>
                                </td>
                                <td class="small text-muted">{{ $item['message'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

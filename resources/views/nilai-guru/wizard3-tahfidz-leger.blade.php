@extends('layouts.master')
@section('title') Leger Tahfidz @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Leger Tahfidz @endslot
        @slot('title') Leger Tahfidz @endslot
    @endcomponent

    @php
        $ab = $book['adminBook'];
        $rows = collect($rekap['rows']);
        $months = collect($rekap['months']);
        $weeks = collect($rekap['weeks']);
        $nilai = fn ($value) => $value !== null ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '—';
        $angka = fn ($value) => $value !== null ? number_format((float) $value, 2) : '—';
        $baseQuery = ['userId' => $userId, 'adminBookId' => $ab->id];
        $stepUrl = fn ($kode) => route('user.schools.guru-mapel.w3.leger', array_merge($baseQuery, ['step' => $kode]));
        $statusBadge = function (?string $status) {
            return match ($status) {
                'lulus' => ['Lulus', 'bg-success-subtle text-success'],
                'tidak_lulus' => ['Tidak Lulus', 'bg-danger-subtle text-danger'],
                default => ['—', 'bg-secondary-subtle text-secondary'],
            };
        };
    @endphp

    <style>
        .leger-tahfidz { --leger-navy: #00416c; }
        .leger-tahfidz .nav-pills { flex-wrap: wrap; }
        .leger-tahfidz .nav-link { border-radius: 8px; font-size: .82rem; padding: .4rem .8rem; color: #495057; border: 1px solid #dee2e6; }
        .leger-tahfidz .nav-link.active { background: var(--leger-navy); color: #fff; }
        .leger-tahfidz .leger-group { font-size: .68rem; letter-spacing: .6px; text-transform: uppercase; color: #6c757d; margin: 0 0 .35rem; }
        .leger-tahfidz .table { font-size: .8rem; }
        .leger-tahfidz .table th { font-weight: 600; white-space: nowrap; vertical-align: middle; }
        .leger-tahfidz .table thead th { background: #f8f9fa; position: sticky; top: 0; z-index: 2; }
        .leger-tahfidz .table td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .leger-tahfidz .table th.num { text-align: right; }
        .leger-tahfidz .week-head { font-size: .68rem; color: #6c757d; font-weight: 500; }
        .leger-tahfidz .month-head { background: #eef2f6 !important; color: var(--leger-navy); font-weight: 600; }
        .leger-tahfidz .nrr-head { background: #fff8e6 !important; color: #7a5200; }
        .leger-tahfidz .scroll { max-height: 70vh; overflow: auto; }
        .leger-tahfidz .row-total td { background: #f8f9fa; font-weight: 600; }
        @media (max-width: 767px) {
            .leger-tahfidz .table { font-size: .72rem; }
        }
    </style>

    <div class="leger-tahfidz">
        {{-- Identitas buku --}}
        <div class="card mb-3">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="d-flex flex-wrap gap-2 mb-1">
                            <span class="badge bg-primary-subtle text-primary">{{ $ab->subject?->name }}</span>
                            <span class="badge bg-secondary-subtle text-secondary">Kelas {{ $ab->studyGroup?->name }}</span>
                            <span class="badge bg-secondary-subtle text-secondary">{{ ucfirst($semester) }}</span>
                            <span class="badge bg-secondary-subtle text-secondary">{{ $ab->academicYear?->name }}</span>
                        </div>
                        <div class="text-muted small">
                            Rekap dari setoran guru tahfidz · {{ $rekap['period']['start']->translatedFormat('d M Y') }} – {{ $rekap['period']['end']->translatedFormat('d M Y') }}
                            · {{ $rows->count() }} santri
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('user.schools.guru-mapel.w3', $baseQuery) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="ri-arrow-left-line me-1"></i>Kembali ke input nilai
                        </a>
                    </div>
                </div>
            </div>
        </div>

        {{-- Navigasi tujuh tahap --}}
        <div class="card mb-3">
            <div class="card-body py-3">
                <div class="leger-group">Nilai harian dari setoran</div>
                <ul class="nav nav-pills gap-2 mb-3">
                    @foreach(['ziyadah', 'rabt', 'tikrar'] as $kode)
                        <li class="nav-item">
                            <a class="nav-link {{ $step === $kode ? 'active' : '' }}" href="{{ $stepUrl($kode) }}">{{ $steps[$kode] }}</a>
                        </li>
                    @endforeach
                </ul>
                <div class="leger-group">Pencapaian target</div>
                <ul class="nav nav-pills gap-2 mb-3">
                    @foreach(['npt-sts', 'npt-sas'] as $kode)
                        <li class="nav-item">
                            <a class="nav-link {{ $step === $kode ? 'active' : '' }}" href="{{ $stepUrl($kode) }}">{{ $steps[$kode] }}</a>
                        </li>
                    @endforeach
                </ul>
                <div class="leger-group">Nilai rapor</div>
                <ul class="nav nav-pills gap-2 mb-0">
                    @foreach(['rapor-sts', 'rapor-sas'] as $kode)
                        <li class="nav-item">
                            <a class="nav-link {{ $step === $kode ? 'active' : '' }}" href="{{ $stepUrl($kode) }}">{{ $steps[$kode] }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="card">
            <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="card-title mb-0">{{ $steps[$step] }}</h6>
                    <div class="text-muted small">
                        @if(in_array($step, ['ziyadah', 'rabt', 'tikrar'], true))
                            Nilai pekan {{ $step === 'rabt' ? 'Rabt' : ($step === 'tikrar' ? 'Tikrar' : 'Ziadah') }}; kolom pekan mengikuti isian pekan guru di setoran.
                        @elseif($step === 'npt-sts')
                            Capaian dihitung per baris Mushaf Madinah (15 baris = 1 halaman) untuk Juli–September.
                        @elseif($step === 'npt-sas')
                            Capaian dihitung per baris Mushaf Madinah (15 baris = 1 halaman) untuk Juli–November.
                        @elseif($step === 'rapor-sts')
                            Rapor STS = rata-rata berbobot tanpa SAS; kolom STS adalah nilai ujian STS.
                        @else
                            Rapor SAS = rata-rata berbobot seluruh komponen termasuk SAS; kolom STS adalah nilai ujian STS.
                        @endif
                    </div>
                </div>
                <span class="text-muted small">
                    Bobot: @foreach($weights as $key => $value)@if((float) $value > 0){{ strtoupper($key) }} {{ $nilai($value) }}%@if(! $loop->last) · @endif @endif @endforeach
                </span>
            </div>

            <div class="scroll">
                @if(in_array($step, ['ziyadah', 'rabt', 'tikrar'], true))
                    {{-- ── Leger pekan: Ziadah / Rabt / Tikrar ────────────────── --}}
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                <th rowspan="2">Nama</th>
                                <th rowspan="2">Kelas</th>
                                <th rowspan="2">Pengampu</th>
                                @foreach($months as $month)
                                    @php $milik = collect($weeks)->where('month', $month['key']); @endphp
                                    @if($milik->isNotEmpty())
                                        <th colspan="{{ $milik->count() + 1 }}" class="text-center month-head">{{ $month['name'] }}</th>
                                    @endif
                                @endforeach
                            </tr>
                            <tr class="week-head">
                                @foreach($months as $month)
                                    @php $milik = collect($weeks)->where('month', $month['key']); @endphp
                                    @if($milik->isNotEmpty())
                                        @foreach($milik as $week)
                                            <th class="text-center" style="min-width:38px;">{{ $week['index'] }}</th>
                                        @endforeach
                                        <th class="text-center nrr-head" style="min-width:44px;">NRr</th>
                                    @endif
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                <tr>
                                    <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                    <td class="fw-medium">{{ mb_strtoupper($row['name']) }}</td>
                                    <td>{{ $row['class'] }}</td>
                                    <td class="small text-muted">{{ $row['pengampu'] ?? '—' }}</td>
                                    @foreach($months as $month)
                                        @php $milik = collect($weeks)->where('month', $month['key']); @endphp
                                        @if($milik->isNotEmpty())
                                            @foreach($milik as $week)
                                                <td class="num">{{ $nilai($row['weeks'][$week['key']][$step] ?? null) }}</td>
                                            @endforeach
                                            <td class="num nrr-head">{{ $nilai($row['nrr'][$month['key']][$step] ?? null) }}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ 4 + $weeks->count() + $months->count() }}" class="text-center text-muted py-4">Belum ada santri aktif di rombel ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @elseif(in_array($step, ['npt-sts', 'npt-sas'], true))
                    {{-- ── Pencapaian target ───────────────────────────────────── --}}
                    @php $kunci = $step === 'npt-sts' ? 'sts' : 'sas'; @endphp
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                <th rowspan="2">Nama</th>
                                <th rowspan="2">Kls</th>
                                <th rowspan="2">Pengampu</th>
                                <th colspan="2" class="text-center">Target Hafalan {{ strtoupper($kunci) }} (Halaman)</th>
                                <th colspan="2" class="text-center">Total Capaian Hafalan</th>
                                <th rowspan="2" class="num">Kredit</th>
                                <th rowspan="2" class="num">PTS</th>
                                <th rowspan="2" class="num">NPT</th>
                            </tr>
                            <tr>
                                <th class="num">Hlm</th>
                                <th class="num">Juz</th>
                                <th class="num">Hlm</th>
                                <th class="num">Juz</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                @php
                                    $periode = $row[$kunci];
                                    $targetJuz = ($row['target']['juz_start'] && $row['target']['juz_end'])
                                        ? ($row['target']['juz_end'] - $row['target']['juz_start'] + 1)
                                        : null;
                                    $kredit = $periode['npt'] !== null ? round($periode['npt'] * (float) ($weights['npt'] ?? 0) / 100, 2) : null;
                                @endphp
                                <tr>
                                    <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                    <td class="fw-medium">{{ mb_strtoupper($row['name']) }}</td>
                                    <td>{{ $row['class'] }}</td>
                                    <td class="small text-muted">{{ $row['pengampu'] ?? '—' }}</td>
                                    <td class="num">{{ $nilai($row['target']['pages'] ?: null) }}</td>
                                    <td class="num">{{ $targetJuz ?? '—' }}</td>
                                    <td class="num">{{ $nilai($periode['pages'] ?: null) }}</td>
                                    <td class="num">{{ $nilai($periode['juz']) }}</td>
                                    <td class="num">{{ $nilai($kredit) }}</td>
                                    <td class="num">{{ $nilai($periode['npt']) }}</td>
                                    <td class="num fw-semibold">{{ $nilai($periode['npt']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="11" class="text-center text-muted py-4">Belum ada santri aktif di rombel ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @else
                    {{-- ── Nilai rapor STS / SAS ───────────────────────────────── --}}
                    @php
                        $kunci = $step === 'rapor-sts' ? 'sts' : 'sas';
                        $akhir = $step === 'rapor-sts' ? 2 : 4;
                        $bulanPeriode = $months->take($akhir + 1);
                    @endphp
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                <th rowspan="2">Nama</th>
                                <th rowspan="2">Kelas</th>
                                <th rowspan="2">Pengampu</th>
                                <th colspan="{{ $bulanPeriode->count() }}" class="text-center month-head">Nilai Ziyadah Harian (NZH)</th>
                                <th colspan="{{ $bulanPeriode->count() }}" class="text-center month-head">Nilai Rabth Pekanan (NRP)</th>
                                <th colspan="{{ $bulanPeriode->count() }}" class="text-center month-head">Nilai Tikror (NTKR)</th>
                                <th colspan="2" class="text-center">Total Pencapaian Target (TPT)</th>
                                <th rowspan="2" class="num">Nilai Rata-rata</th>
                                <th rowspan="2" class="num">STS</th>
                                <th rowspan="2" class="num">Rapor</th>
                                <th rowspan="2" class="num">Total Hafalan</th>
                                <th rowspan="2" class="text-center">KKM</th>
                            </tr>
                            <tr class="week-head">
                                @foreach(['ziyadah', 'rabt', 'tikrar'] as $kolom)
                                    @foreach($bulanPeriode as $month)
                                        <th class="text-center">{{ $month['short'] }}</th>
                                    @endforeach
                                @endforeach
                                <th class="num">Jumlah Halaman</th>
                                <th class="num">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                @php
                                    $periode = $row[$kunci];
                                    [$label, $badge] = $statusBadge($row['status']);
                                @endphp
                                <tr>
                                    <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                    <td class="fw-medium">{{ mb_strtoupper($row['name']) }}</td>
                                    <td>{{ $row['class'] }}</td>
                                    <td class="small text-muted">{{ $row['pengampu'] ?? '—' }}</td>
                                    @foreach(['ziyadah', 'rabt', 'tikrar'] as $kolom)
                                        @foreach($bulanPeriode as $month)
                                            <td class="num">{{ $nilai($row['nrr'][$month['key']][$kolom] ?? null) }}</td>
                                        @endforeach
                                    @endforeach
                                    <td class="num">{{ $nilai($periode['pages'] ?: null) }}</td>
                                    <td class="num fw-semibold">{{ $nilai($periode['npt']) }}</td>
                                    <td class="num">{{ $nilai($row['rata_rata']) }}</td>
                                    <td class="num">{{ $nilai($periode['nilai']) }}</td>
                                    <td class="num fw-bold" style="color:#00416c;">{{ $nilai($periode['rapor']) }}</td>
                                    <td class="num">{{ $nilai($row['total_halaman']) }}</td>
                                    <td class="text-center"><span class="badge {{ $badge }}">{{ $label }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ 10 + 3 * $bulanPeriode->count() }}" class="text-center text-muted py-4">Belum ada santri aktif di rombel ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @endif
            </div>

            <div class="card-footer border-top-dashed bg-light">
                <div class="d-flex flex-wrap justify-content-between gap-2 text-muted" style="font-size:.75rem;">
                    <span>
                        <i class="ri-information-line me-1"></i>
                        Semua angka berasal dari setoran guru tahfidz. Nilai STS/SAS mentah dan Total Hafalan diambil dari tabel input nilai.
                    </span>
                    <span>Halaman dihitung per baris Mushaf Madinah (15 baris/halaman) · Juz 1–29 = 20 hlm, Juz 30 = 24 hlm</span>
                </div>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.master')
@section('title') Leger Tahfidz {{ strtoupper($step === 'rapor-sas' ? 'sas' : 'sts') }} — {{ $ab->studyGroup?->name }} @endsection

@push('scripts')
<script>
    // Header dua baris: baris kedua menempel tepat di bawah baris pertama.
    document.addEventListener('DOMContentLoaded', function () {
        var head = document.querySelector('.leger-tahfidz .leger-scroll thead tr:first-child');
        if (head) document.querySelector('.leger-tahfidz .leger-scroll').style.setProperty('--head-row-1', head.offsetHeight + 'px');
    });
</script>
@endpush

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
        $desimal = fn ($value) => $value !== null ? number_format((float) $value, 1) : '—';
        $baseQuery = ['userId' => $userId, 'adminBookId' => $ab->id];
        $stepUrl = fn ($kode) => route('user.schools.guru-mapel.w3.leger', array_merge($baseQuery, ['step' => $kode]));
        $statusBadge = function (?string $status) {
            return match ($status) {
                'lulus' => ['Lulus', 'bg-success text-white'],
                'tidak_lulus' => ['Tidak Lulus', 'bg-danger text-white'],
                default => ['—', 'bg-light text-muted'],
            };
        };

        // Kolom yang tampil per langkah: nama + isi + penutup (jumlah/rata-rata/
        // peringkat/predikat/presensi) — mengikuti leger rombel.
        $isPekan = in_array($step, ['ziyadah', 'rabt', 'tikrar'], true);
        $isNpt = in_array($step, ['npt-sts', 'npt-sas'], true);

        // Rentang pekan: Ziadah & Rabt dinilai tiap pekan, Tikrar tiap bulan
        // (rata-rata pekan dalam bulan itu).
        $rentangKolom = $step === 'tikrar' ? 'Bulan' : 'Pekan';
        $kunciPeriode = $step === 'rapor-sts' || $step === 'npt-sts' ? 'sts' : 'sas';
        $bulanPeriode = $step === 'rapor-sts'
            ? $months->take(3)
            : ($step === 'rapor-sas' ? $months : collect());

        // Peringkat: nilai rapor STS sebagai dasar urutan, sama seperti
        // leger rombel memakai rata-rata mapel. Santri tanpa nilai tidak diberi
        // peringkat.
        $rankDasar = $rows->map(fn ($row) => $row['sts']['rapor'] ?? null)->filter(fn ($v) => $v !== null)->sortDesc();
        $rankMap = [];
        $rank = 1;
        foreach ($rankDasar as $sid => $value) {
            $rankMap[$sid] = $rank++;
        }
    @endphp

    <style>
        .leger-tahfidz { --leger-navy: #00416c; }
        .leger-tahfidz .leger-tabs { overflow-x: auto; flex-wrap: nowrap; white-space: nowrap; }
        .leger-tahfidz .leger-tabs .nav-link { font-size: 12px; color: #495057; border: none; border-bottom: 2px solid transparent; border-radius: 0; }
        .leger-tahfidz .leger-tabs .nav-link.active { color: var(--leger-navy); border-bottom-color: var(--leger-navy); background: transparent; font-weight: 600; }
        .leger-tahfidz .table { font-size: .8rem; }
        .leger-tahfidz .table th { font-weight: 600; white-space: nowrap; vertical-align: middle; }
        .leger-tahfidz .table thead th { background: var(--bs-tertiary-bg); vertical-align: middle; }
        .leger-tahfidz .leger-scroll thead th { position: sticky; z-index: 3; }
        .leger-tahfidz .leger-scroll thead tr:first-child th { top: 0; }
        .leger-tahfidz .leger-scroll thead tr:nth-child(2) th { top: var(--head-row-1, 37px); }
        .leger-tahfidz .table td.num, .leger-tahfidz .table th.num { text-align: center; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .leger-tahfidz .week-head th { font-size: .7rem; color: #6c757d; font-weight: 500; }
        .leger-tahfidz .month-head { background: #eef2f6 !important; color: var(--leger-navy); font-weight: 600; }
        .leger-tahfidz .nrr-head { background: #fff8e6 !important; color: #7a5200; }
        .leger-tahfidz .leger-scroll { max-height: 72vh; overflow: auto; }
        .leger-tahfidz .presensi-cell { font-weight: 600; }
        @media (max-width: 767px) {
            .leger-tahfidz .table { font-size: .72rem; }
        }
    </style>

    <div class="leger-tahfidz">
        {{-- Identitas buku (sama dengan w3) --}}
        <div class="card border-primary-subtle mb-3">
            <div class="card-body py-3">
                <div class="row align-items-center g-3">
                    <div class="col-md">
                        <h5 class="card-title mb-2"><i class="ri-table-line me-1 text-primary"></i>Leger Nilai Tahfidz — {{ $ab->studyGroup?->name }}</h5>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $ab->subject->name ?? '-' }}</span>
                            <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas - {{ $ab->studyGroup->name }}</span>
                            <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($semester) }}</span>
                            <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $ab->academicYear->name ?? '-' }}</span>
                            @if($isRosterMode)
                                <span class="badge bg-info-subtle text-info"><i class="ri-user-line me-1"></i>Dinilai per rombel</span>
                            @endif
                        </div>
                        <div class="text-muted small mt-2">
                            Rekap dari setoran guru tahfidz · {{ $rekap['period']['start']->translatedFormat('d M Y') }} – {{ $rekap['period']['end']->translatedFormat('d M Y') }}
                            · {{ $rows->count() }} santri
                        </div>
                    </div>
                    <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                        <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                            @foreach($books as $b)
                                <option value="{{ route('user.schools.guru-mapel.w3.leger', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $ab->id ? 'selected' : '' }}>
                                    {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                                </option>
                            @endforeach
                        </select>
                        <a href="{{ route('user.schools.guru-mapel.w3', $baseQuery) }}" class="btn btn-sm btn-outline-primary">
                            <i class="ri-edit-2-line me-1"></i>Input Nilai
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            {{-- Tabs: Input Nilai | tujuh tahap tahfidz — gaya tab leger rombel --}}
            <ul class="nav nav-tabs px-4 pt-3 leger-tabs" role="tablist">
                <li class="nav-item">
                    <a href="{{ route('user.schools.guru-mapel.w3', $baseQuery) }}" class="nav-link" style="font-size:12px;">
                        <i class="ri-edit-line me-1"></i>Input Nilai
                    </a>
                </li>
                @foreach($steps as $kode => $label)
                    <li class="nav-item">
                        <a href="{{ $stepUrl($kode) }}" class="nav-link {{ $step === $kode ? 'active' : '' }}">
                            <i class="ri-table-line me-1"></i>{{ $label }}
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                <div>
                    <h6 class="card-title mb-0">{{ $steps[$step] }}</h6>
                    <div class="text-muted small">
                        @if($isPekan)
                            Nilai {{ $rentangKolom === 'Bulan' ? 'bulanan' : 'pekanan' }} {{ $step === 'rabt' ? 'Rabt' : ($step === 'tikrar' ? 'Tikrar' : 'Ziadah') }}; kolom {{ strtolower($rentangKolom) }} mengikuti isian guru di setoran.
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

            <div class="leger-scroll">
                <table class="table table-bordered table-hover align-middle mb-0" style="min-width: max-content;">
                    <thead>
                        @if($isPekan)
                            @if($rentangKolom === 'Bulan')
                                <tr>
                                    <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                    <th rowspan="2" class="text-center" style="width:88px;">NIS</th>
                                    <th rowspan="2" class="text-start" style="min-width:220px;">Nama</th>
                                    <th rowspan="2" class="text-center">Pengampu</th>
                                    @foreach($months as $month)
                                        <th class="text-center month-head" style="min-width:64px;">{{ $month['name'] }}</th>
                                    @endforeach
                                    <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">Rata-rata</th>
                                    <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">Peringkat</th>
                                    <th rowspan="2" class="text-center" style="background:var(--bs-secondary-bg);">Predikat</th>
                                    <th rowspan="2" class="text-center bg-success-subtle text-success">S</th>
                                    <th rowspan="2" class="text-center bg-warning-subtle text-warning">I</th>
                                    <th rowspan="2" class="text-center bg-danger-subtle text-danger">A</th>
                                </tr>
                            @else
                                <tr>
                                    <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                    <th rowspan="2" class="text-center" style="width:88px;">NIS</th>
                                    <th rowspan="2" class="text-start" style="min-width:220px;">Nama</th>
                                    <th rowspan="2" class="text-center">Pengampu</th>
                                    @foreach($months as $month)
                                        @php $milik = $weeks->where('month', $month['key']); @endphp
                                        @if($milik->isNotEmpty())
                                            <th colspan="{{ $milik->count() + 1 }}" class="text-center month-head">{{ $month['name'] }}</th>
                                        @endif
                                    @endforeach
                                    <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">Rata-rata</th>
                                    <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">Peringkat</th>
                                    <th rowspan="2" class="text-center" style="background:var(--bs-secondary-bg);">Predikat</th>
                                    <th rowspan="2" class="text-center bg-success-subtle text-success">S</th>
                                    <th rowspan="2" class="text-center bg-warning-subtle text-warning">I</th>
                                    <th rowspan="2" class="text-center bg-danger-subtle text-danger">A</th>
                                </tr>
                                <tr class="week-head">
                                    @foreach($months as $month)
                                        @php $milik = $weeks->where('month', $month['key']); @endphp
                                        @if($milik->isNotEmpty())
                                            @foreach($milik as $week)
                                                <th class="text-center" style="min-width:38px;">{{ $week['index'] }}</th>
                                            @endforeach
                                            <th class="text-center nrr-head" style="min-width:48px;">NRr</th>
                                        @endif
                                    @endforeach
                                </tr>
                            @endif
                        @elseif($isNpt)
                            <tr>
                                <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                <th rowspan="2" class="text-center" style="width:88px;">NIS</th>
                                <th rowspan="2" class="text-start" style="min-width:220px;">Nama</th>
                                <th rowspan="2" class="text-center">Pengampu</th>
                                <th colspan="2" class="text-center month-head">Target Hafalan {{ strtoupper($kunciPeriode) }} (Halaman)</th>
                                <th colspan="2" class="text-center month-head">Total Capaian Hafalan</th>
                                <th rowspan="2" class="num">Kredit</th>
                                <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">PTS</th>
                                <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">NPT</th>
                                <th rowspan="2" class="text-center" style="background:var(--bs-secondary-bg);">KKM</th>
                                <th rowspan="2" class="text-center bg-success-subtle text-success">S</th>
                                <th rowspan="2" class="text-center bg-warning-subtle text-warning">I</th>
                                <th rowspan="2" class="text-center bg-danger-subtle text-danger">A</th>
                            </tr>
                            <tr class="week-head">
                                <th class="num">Hlm</th>
                                <th class="num">Juz</th>
                                <th class="num">Hlm</th>
                                <th class="num">Juz</th>
                            </tr>
                        @else
                            <tr>
                                <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                <th rowspan="2" class="text-center" style="width:88px;">NIS</th>
                                <th rowspan="2" class="text-start" style="min-width:220px;">Nama</th>
                                <th rowspan="2" class="text-center">Pengampu</th>
                                <th colspan="{{ $bulanPeriode->count() }}" class="text-center month-head">Nilai Ziyadah Harian (NZH)</th>
                                <th colspan="{{ $bulanPeriode->count() }}" class="text-center month-head">Nilai Rabth Pekanan (NRP)</th>
                                <th colspan="{{ $bulanPeriode->count() }}" class="text-center month-head">Nilai Tikror (NTKR)</th>
                                <th colspan="2" class="text-center month-head">Total Pencapaian Target (TPT)</th>
                                <th rowspan="2" class="num">Nilai Rata-rata</th>
                                <th rowspan="2" class="num">STS</th>
                                @if($step === 'rapor-sas')
                                    <th rowspan="2" class="num">SAS</th>
                                @endif
                                <th rowspan="2" class="num" style="background:var(--bs-secondary-bg);">Rapor</th>
                                <th rowspan="2" class="num">Total Hafalan</th>
                                <th rowspan="2" class="text-center" style="background:var(--bs-secondary-bg);">KKM</th>
                                <th rowspan="2" class="text-center bg-success-subtle text-success">S</th>
                                <th rowspan="2" class="text-center bg-warning-subtle text-warning">I</th>
                                <th rowspan="2" class="text-center bg-danger-subtle text-danger">A</th>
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
                        @endif
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            @php
                                $sid = $row['student_id'];
                                $avgVal = $row['rata_rata'];
                                $rankVal = $rankMap[$sid] ?? null;
                                $pres = $presensi[$sid] ?? ['s' => 0, 'i' => 0, 'a' => 0];

                                if ($avgVal === null) $predikat = '—';
                                elseif ($avgVal >= 95) $predikat = "Mumtaz Murtafi'";
                                elseif ($avgVal >= 90) $predikat = 'Mumtaz';
                                elseif ($avgVal >= 85) $predikat = 'Jayyid Jiddan';
                                elseif ($avgVal >= 80) $predikat = 'Jayyid';
                                elseif ($avgVal >= 75) $predikat = 'Maqbul';
                                else $predikat = 'Roosib';
                            @endphp
                            <tr>
                                <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                <td class="text-center text-muted"><code>{{ $row['nis'] ?? '-' }}</code></td>
                                <td class="text-start" style="white-space:nowrap;">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar-xs">
                                            <span class="avatar-title rounded-circle bg-primary text-white">
                                                {{ strtoupper(substr($row['name'], 0, 1)) }}
                                            </span>
                                        </div>
                                        <span class="fw-semibold">{{ mb_strtoupper($row['name']) }}</span>
                                    </div>
                                </td>
                                <td class="text-center small text-muted">{{ $row['pengampu'] ?? '—' }}</td>

                                @if($isPekan)
                                    @if($rentangKolom === 'Bulan')
                                        @foreach($months as $month)
                                            <td class="num">{{ $nilai($row['nrr'][$month['key']][$step] ?? null) }}</td>
                                        @endforeach
                                    @else
                                        @foreach($months as $month)
                                            @php $milik = $weeks->where('month', $month['key']); @endphp
                                            @if($milik->isNotEmpty())
                                                @foreach($milik as $week)
                                                    <td class="num">{{ $nilai($row['weeks'][$week['key']][$step] ?? null) }}</td>
                                                @endforeach
                                                <td class="num nrr-head">{{ $nilai($row['nrr'][$month['key']][$step] ?? null) }}</td>
                                            @endif
                                        @endforeach
                                    @endif
                                    <td class="num fw-bold" style="color:var(--leger-navy);">{{ $desimal($avgVal) }}</td>
                                    <td class="num">
                                        @if($rankVal)
                                            <span class="badge {{ $rankVal == 1 ? 'bg-warning text-dark' : 'bg-secondary-subtle text-secondary' }}" style="min-width:32px;">{{ $rankVal }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="num">
                                        <span class="badge fw-bold
                                            @if($avgVal === null) bg-light text-muted
                                            @elseif($avgVal >= 95) bg-success text-white
                                            @elseif($avgVal >= 90) bg-primary text-white
                                            @elseif($avgVal >= 85) bg-info text-white
                                            @elseif($avgVal >= 80) bg-warning text-dark
                                            @elseif($avgVal >= 75) bg-secondary text-white
                                            @else bg-danger text-white
                                            @endif"
                                            style="min-width:118px;padding:4px 6px;white-space:nowrap;">{{ $predikat }}</span>
                                    </td>
                                @elseif($isNpt)
                                    @php
                                        $periode = $row[$kunciPeriode];
                                        $targetJuz = ($row['target']['juz_start'] && $row['target']['juz_end'])
                                            ? ($row['target']['juz_end'] - $row['target']['juz_start'] + 1)
                                            : null;
                                        $kredit = $periode['npt'] !== null ? round($periode['npt'] * (float) ($weights['npt'] ?? 0) / 100, 2) : null;
                                        [$labelKkm, $badgeKkm] = $statusBadge($row['status_'.$kunciPeriode] ?? null);
                                    @endphp
                                    <td class="num">{{ $nilai($row['target']['pages'] ?: null) }}</td>
                                    <td class="num">{{ $targetJuz ?? '—' }}</td>
                                    <td class="num">{{ $nilai($periode['pages'] ?: null) }}</td>
                                    <td class="num">{{ $nilai($periode['juz']) }}</td>
                                    <td class="num">{{ $nilai($kredit) }}</td>
                                    <td class="num">{{ $nilai($periode['npt']) }}</td>
                                    <td class="num fw-bold" style="color:var(--leger-navy);">{{ $nilai($periode['npt']) }}</td>
                                    <td class="num"><span class="badge {{ $badgeKkm }}">{{ $labelKkm }}</span></td>
                                @else
                                    @php
                                        $periode = $row[$kunciPeriode];
                                        [$labelKkm, $badgeKkm] = $statusBadge($row['status_'.$kunciPeriode] ?? null);
                                    @endphp
                                    @foreach(['ziyadah', 'rabt', 'tikrar'] as $kolom)
                                        @foreach($bulanPeriode as $month)
                                            <td class="num">{{ $nilai($row['nrr'][$month['key']][$kolom] ?? null) }}</td>
                                        @endforeach
                                    @endforeach
                                    <td class="num">{{ $nilai($periode['pages'] ?: null) }}</td>
                                    <td class="num fw-semibold">{{ $nilai($periode['npt']) }}</td>
                                    <td class="num">{{ $nilai($avgVal) }}</td>
                                    <td class="num">{{ $nilai($periode['nilai']) }}</td>
                                    @if($step === 'rapor-sas')
                                        <td class="num">{{ $nilai($row['sas']['nilai']) }}</td>
                                    @endif
                                    <td class="num fw-bold" style="color:var(--leger-navy);">{{ $nilai($periode['rapor']) }}</td>
                                    <td class="num">{{ $nilai($row['total_halaman']) }}</td>
                                    <td class="num"><span class="badge {{ $badgeKkm }}">{{ $labelKkm }}</span></td>
                                @endif

                                <td class="num presensi-cell bg-success-subtle text-success">{{ $pres['s'] }}</td>
                                <td class="num presensi-cell bg-warning-subtle text-warning">{{ $pres['i'] }}</td>
                                <td class="num presensi-cell bg-danger-subtle text-danger">{{ $pres['a'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="30" class="text-center text-muted py-4">
                                    <i class="ri-group-line me-1"></i>Tidak ada Santri.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="card-footer border-top-dashed px-4 py-3">
                <div class="d-flex flex-wrap justify-content-between gap-2 text-muted" style="font-size:12px;">
                    <span>
                        <i class="ri-information-line me-1"></i>
                        Leger bersifat <strong>baca-saja</strong> — nilai diambil dari tabel <strong>Input Nilai</strong> dan setoran guru tahfidz.
                        Nilai STS/SAS mentah dan Total Hafalan diisi di Input Nilai.
                    </span>
                    <span>Halaman dihitung per baris Mushaf Madinah (15 baris/halaman) · Juz 1–29 = 20 hlm, Juz 30 = 24 hlm</span>
                </div>
            </div>
        </div>
    </div>
@endsection

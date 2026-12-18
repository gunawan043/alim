{{--
    Rekap nilai tahfidz — satu kartu berisi tab:
    Nilai Ziadah · Nilai Rabt · Nilai Tikrar · NPT STS · Nilai Rapor STS ·
    NPT SAS · Nilai Rapor SAS · Rekap Nilai.

    Tab "Rekap Nilai" adalah tabel isian nilai (NPT · Ziyadah · Rabt · Tikrar ·
    STS · SAS) yang dipakai guru untuk mengisi. Tujuh tab lain hanya membaca.
    Struktur kolom mengikuti format yang diberikan (tanpa menambah kolom lain).

    Variabel: $rekap, $legerWeights, $legerKkm, $tabAktif (opsional)
--}}
@php
    // JANGAN memakai $rows: nama itu milik tabel isian (NPT…SAS) yang
    // di-include di tab Rekap Nilai. Baris rekap disimpan terpisah agar
    // tabel isian tetap menerima semua anggota aktif.
    $rekapRows = collect($rekap['rows']);
    $months = collect($rekap['months']);
    $weeks = collect($rekap['weeks']);
    $nilai = fn ($value) => $value !== null
        ? \App\Support\NilaiRounding::formatTrimmed(
            (float) $value,
            $nilaiRounding ?? \App\Support\NilaiRounding::NEAREST,
            2
        )
        : '—';
    $kkmLabel = $legerKkm !== null ? rtrim(rtrim(number_format((float) $legerKkm, 2, '.', ''), '0'), '.') : 'belum diatur';

    $tahfidzTabel = [
        'ziyadah' => ['judul' => 'Nilai Ziadah', 'ket' => 'Nilai Ziadah per pekan; kolom pekan mengikuti nomor pekan yang diisi guru di setoran.'],
        'rabt' => ['judul' => 'Nilai Rabt', 'ket' => 'Nilai Rabt per pekan; kolom pekan mengikuti nomor pekan yang diisi guru di setoran.'],
        'tikrar' => ['judul' => 'Nilai Tikrar', 'ket' => 'Nilai Tikrar per pekan (rata-rata bulan tampil di NRr); kolom pekan mengikuti nomor pekan di setoran.'],
        'npt-sts' => ['judul' => 'NPT STS', 'ket' => 'Capaian dihitung per baris Mushaf Madinah (15 baris = 1 halaman), periode Juli–September.'],
        'rapor-sts' => ['judul' => 'Nilai Rapor STS', 'ket' => 'Rapor STS = rata-rata berbobot tanpa SAS; kolom STS adalah nilai ujian STS.'],
        'npt-sas' => ['judul' => 'NPT SAS', 'ket' => 'Capaian dihitung per baris Mushaf Madinah (15 baris = 1 halaman), periode Juli–November.'],
        'rapor-sas' => ['judul' => 'Nilai Rapor SAS', 'ket' => 'Rapor SAS = rata-rata berbobot seluruh komponen termasuk SAS; kolom STS adalah nilai ujian STS.'],
    ];
@endphp

<style>
    .rekap-tahfidz .table { font-size: .78rem; }
    .rekap-tahfidz .table th { font-weight: 600; white-space: nowrap; vertical-align: middle; }
    .rekap-tahfidz .table thead th { background: var(--bs-tertiary-bg); }
    .rekap-tahfidz .table td.num, .rekap-tahfidz .table th.num { text-align: center; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .rekap-tahfidz .week-head th { font-size: .68rem; color: #6c757d; font-weight: 500; }
    .rekap-tahfidz .month-head { background: #eef2f6 !important; color: #00416c; font-weight: 600; }
    .rekap-tahfidz .nrr-head { background: #fff8e6 !important; color: #7a5200; }
    .rekap-tahfidz .scroll { max-height: 70vh; overflow: auto; }
    .rekap-tahfidz .rekap-tabs { overflow-x: auto; flex-wrap: nowrap; white-space: nowrap; }
    .rekap-tahfidz .rekap-tabs .nav-link { font-size: 12px; color: #495057; border: none; border-bottom: 2px solid transparent; border-radius: 0; padding: .45rem .8rem; }
    .rekap-tahfidz .rekap-tabs .nav-link.active { color: #00416c; border-bottom-color: #00416c; background: transparent; font-weight: 600; }
</style>

@php
    // "rekap" = tabel isian nilai (NPT…SAS); sisanya rekap baca-saja.
    $tabAktif = isset($tabAktif) && array_key_exists((string) $tabAktif, $tahfidzTabel)
        ? (string) $tabAktif
        : 'rekap';

    // Tautan tab tetap di halaman yang sama (w3 atau tab Mapel rombel) —
    // semua parameter lain, termasuk admin_book_id, ikut terbawa.
    $tabUrl = fn (string $kode) => request()->fullUrlWithQuery(array_filter(['group_id' => $group?->id, 'tab' => $kode]));
@endphp

<div class="rekap-tahfidz" id="rekap-tahfidz">
    {{-- Tab rekap — satu baris dengan tujuh tabel, gaya tab leger rombel --}}
    <ul class="nav nav-tabs px-3 pt-2 rekap-tabs" role="tablist">
        @foreach($tahfidzTabel as $kode => $meta)
            <li class="nav-item">
                <a class="nav-link {{ $tabAktif === $kode ? 'active' : '' }}"
                   href="{{ $tabUrl($kode) }}">
                    {{ $meta['judul'] }}
                </a>
            </li>
        @endforeach
        <li class="nav-item">
            <a class="nav-link {{ $tabAktif === 'rekap' ? 'active' : '' }}"
               href="{{ $tabUrl('rekap') }}">
                Rekap Nilai
            </a>
        </li>
    </ul>

    <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
        <div>
            <h6 class="card-title mb-0">{{ $tabAktif === 'rekap' ? 'Rekap Nilai' : $tahfidzTabel[$tabAktif]['judul'] }}</h6>
            <div class="text-muted" style="font-size:12px;">
                @if($tabAktif === 'rekap')
                    Nilai {{ $group ? 'anggota aktif halaqah' : 'santri rombel' }} (NPT · Ziyadah · Rabt · Tikrar · STS · SAS).
                @else
                    {{ $tahfidzTabel[$tabAktif]['ket'] }}
                @endif
                · {{ $rekap['period']['start']->translatedFormat('d M Y') }} – {{ $rekap['period']['end']->translatedFormat('d M Y') }}
                · {{ $rekapRows->count() }} santri
            </div>
        </div>
        <span class="text-muted" style="font-size:12px;">
            Bobot: @foreach($legerWeights as $key => $value)@if((float) $value > 0){{ strtoupper($key) }} {{ $nilai($value) }}%@if(! $loop->last) · @endif @endif @endforeach
            · KKM {{ $kkmLabel }}
        </span>
    </div>

    <div class="card-body p-0">
        @if($tabAktif === 'rekap')
            @include('nilai-guru.partials.tabel-isian-tahfidz')
        @endif
        @foreach($tahfidzTabel as $kode => $meta)
            @continue($kode !== $tabAktif)
            @php
                $isPekan = in_array($kode, ['ziyadah', 'rabt', 'tikrar'], true);
                $isNpt = in_array($kode, ['npt-sts', 'npt-sas'], true);
                $kunci = str_ends_with($kode, 'sts') || $kode === 'npt-sts' ? 'sts' : 'sas';
                $bulanPeriode = $kode === 'rapor-sts' ? $months->take(3) : ($kode === 'rapor-sas' ? $months : collect());
            @endphp
            <div class="scroll px-3 pb-3">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead>
                        @if($isPekan)
                            <tr>
                                <th rowspan="2" class="text-center" style="width:44px;">No</th>
                                <th rowspan="2">Nama</th>
                                <th rowspan="2">Kelas</th>
                                <th rowspan="2">Pengampu</th>
                                @foreach($months as $month)
                                    @php $milik = $weeks->where('month', $month['key']); @endphp
                                    @if($milik->isNotEmpty())
                                        <th colspan="{{ $milik->count() + 1 }}" class="text-center month-head">{{ $month['name'] }}</th>
                                    @endif
                                @endforeach
                            </tr>
                            <tr class="week-head">
                                @foreach($months as $month)
                                    @php $milik = $weeks->where('month', $month['key']); @endphp
                                    @if($milik->isNotEmpty())
                                        @foreach($milik as $week)
                                            <th class="text-center" style="min-width:38px;">{{ $week['index'] }}</th>
                                        @endforeach
                                        <th class="text-center nrr-head" style="min-width:44px;">NRr</th>
                                    @endif
                                @endforeach
                            </tr>
                        @elseif($isNpt)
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
                        @else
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
                        @endif
                    </thead>
                    <tbody>
                        @forelse($rekapRows as $row)
                            @php
                                $periode = $row[$kunci];
                                $status = $kunci === 'sts' ? ($row['status'] ?? null) : ($row['status_sas'] ?? null);
                                [$label, $badge] = match ($status) {
                                    'lulus' => ['Lulus', 'bg-success-subtle text-success'],
                                    'tidak_lulus' => ['Tidak Lulus', 'bg-danger-subtle text-danger'],
                                    default => ['—', 'bg-secondary-subtle text-secondary'],
                                };
                            @endphp
                            <tr>
                                <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                <td class="fw-medium">{{ mb_strtoupper($row['name']) }}</td>
                                <td>{{ $row['class'] }}</td>
                                <td class="small text-muted">{{ $row['pengampu'] ?? '—' }}</td>
                                @if($isPekan)
                                    @foreach($months as $month)
                                        @php $milik = $weeks->where('month', $month['key']); @endphp
                                        @if($milik->isNotEmpty())
                                            @foreach($milik as $week)
                                                <td class="num">{{ $nilai($row['weeks'][$week['key']][$kode] ?? null) }}</td>
                                            @endforeach
                                            <td class="num nrr-head">{{ $nilai($row['nrr'][$month['key']][$kode] ?? null) }}</td>
                                        @endif
                                    @endforeach
                                @elseif($isNpt)
                                    @php
                                        $targetJuz = ($row['target']['juz_start'] && $row['target']['juz_end'])
                                            ? ($row['target']['juz_end'] - $row['target']['juz_start'] + 1)
                                            : null;
                                        $kredit = $periode['npt'] !== null ? round($periode['npt'] * (float) ($legerWeights['npt'] ?? 0) / 100, 2) : null;
                                    @endphp
                                    <td class="num">{{ $nilai($row['target']['pages'] ?: null) }}</td>
                                    <td class="num">{{ $targetJuz ?? '—' }}</td>
                                    <td class="num">{{ $nilai($periode['pages'] ?: null) }}</td>
                                    <td class="num">{{ $nilai($periode['juz']) }}</td>
                                    <td class="num">{{ $nilai($kredit) }}</td>
                                    <td class="num">{{ $nilai($periode['npt']) }}</td>
                                    <td class="num fw-semibold">{{ $nilai($periode['npt']) }}</td>
                                @else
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
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="30" class="text-center text-muted py-4">Belum ada santri aktif di {{ $group ? 'halaqah' : 'rombel' }} ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>

    <div class="card-footer border-top-dashed px-4 py-3">
        <div class="d-flex flex-wrap justify-content-between gap-2 text-muted" style="font-size:12px;">
            <span><i class="ri-information-line me-1"></i>Tab rekap bersifat <strong>baca-saja</strong>; nilai diisi di tab <strong>Rekap Nilai</strong>.</span>
            <span>Halaman dihitung per baris Mushaf Madinah (15 baris/halaman) · Juz 1–29 = 20 hlm, Juz 30 = 24 hlm</span>
        </div>
    </div>
</div>

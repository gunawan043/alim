{{-- Analisis GTK: Beban Kerja — hasil analisis tersimpan --}}
@extends('layouts.master')
@section('title') Analisis Beban Kerja @endsection

@push('css')
<style>
.ak-stat{border-left:3px solid var(--ak-aksen,#00416c)}
.ak-stat .ak-label{font-size:10px;letter-spacing:.5px}
.ak-stat h3{font-size:1.5rem;line-height:1.2}
.ak-tabs .nav-link{color:#64748b;font-weight:500;border:none;border-bottom:2px solid transparent;border-radius:0;padding:.6rem 1rem}
.ak-tabs .nav-link.active{color:#00416c;border-bottom-color:#ffae01;background:transparent}
.ak-tabel{width:100%;margin-bottom:0;font-size:.85rem}
.ak-tabel th{font-weight:600;font-size:.75rem;text-transform:uppercase;letter-spacing:.4px;color:#64748b;background:#f8fafc;border-bottom:1px solid #e2e8f0;padding:.6rem .75rem;white-space:nowrap}
.ak-tabel td{padding:.6rem .75rem;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.ak-tabel tbody tr:hover td{background:#f8fafc}
.ak-angka{font-variant-numeric:tabular-nums;font-weight:600}
.ak-negatif{color:#b91c1c}
.ak-positif{color:#15803d}
.ak-netral{color:#64748b}
.ak-bar{height:6px;border-radius:3px;background:#e2e8f0;overflow:hidden;min-width:70px}
.ak-bar span{display:block;height:100%;border-radius:3px}
.ak-kosong{padding:3rem 1rem;text-align:center;color:#64748b}
.ak-kosong i{font-size:2.5rem;opacity:.35;display:block;margin-bottom:.75rem}
@media print{.no-print{display:none!important}}
</style>
@endpush

@section('content')
@php $userId = request()->route('userId') ?? auth()->id(); @endphp

{{-- Kepala halaman --}}
<div class="card border-0 mb-4 no-print" style="background:linear-gradient(135deg,#00416c 0%,#005981 100%)">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3 py-4">
        <div>
            <h4 class="fw-bold text-white mb-1">Analisis Beban Kerja</h4>
            <p class="mb-0 text-white-50" style="font-size:.82rem">
                Jam kebutuhan vs jam tersedia per mapel, beban per guru, dan ketercakupan rombel.
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="GET" action="{{ route('user.analisis-gtk.beban-kerja', ['userId' => $userId]) }}" class="d-flex gap-2">
                <select name="academic_year_id" class="form-select form-select-sm" onchange="this.form.submit()" style="min-width:150px">
                    @foreach(\App\Models\AcademicYear::orderByDesc('start_date')->get(['id','name','semester']) as $ay)
                        <option value="{{ $ay->id }}" @selected(($academicYear->id ?? null) === $ay->id)>
                            {{ $ay->name }} — {{ ucfirst($ay->semester) }}
                        </option>
                    @endforeach
                </select>
            </form>
            <form method="POST" action="{{ route('user.analisis-gtk.beban-kerja.jalankan', ['userId' => $userId]) }}">
                @csrf
                <input type="hidden" name="academic_year_id" value="{{ $academicYear->id ?? '' }}">
                <button type="submit" class="btn btn-sm btn-light fw-semibold" id="btnJalankan">
                    <i class="ri-refresh-line me-1"></i>Jalankan Analisis
                </button>
            </form>
        </div>
    </div>
</div>

@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if(! $run)
    <div class="card border-0">
        <div class="ak-kosong">
            <i class="ri-bar-chart-box-line"></i>
            <div class="fw-semibold text-dark mb-1">Belum ada hasil analisis</div>
            <p class="mb-3" style="max-width:460px;margin:0 auto">
                Analisis tidak berjalan otomatis agar tidak membebani server.
                Tekan <strong>Jalankan Analisis</strong> untuk menghitung beban kerja
                {{ $academicYear ? $academicYear->name : 'tahun ajaran ini' }}.
            </p>
        </div>
    </div>
@else
    {{-- Ringkasan --}}
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card ak-stat h-100" style="--ak-aksen:#00416c">
                <div class="card-body py-3">
                    <p class="ak-label text-uppercase text-muted mb-1">Total GTK</p>
                    <h3 class="fw-bold mb-0">{{ $ringkasan['total_guru'] ?? 0 }}</h3>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card ak-stat h-100" style="--ak-aksen:#005981">
                <div class="card-body py-3">
                    <p class="ak-label text-uppercase text-muted mb-1">Jam Kebutuhan</p>
                    <h3 class="fw-bold mb-0">{{ number_format($ringkasan['total_kebutuhan'] ?? 0, 0, ',', '.') }}
                        <small class="fw-normal text-muted" style="font-size:.7rem">jam/pekan</small></h3>
                    <small class="text-muted">Tersedia: {{ number_format($ringkasan['total_tersedia'] ?? 0, 0, ',', '.') }} jam</small>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card ak-stat h-100" style="--ak-aksen:#b91c1c">
                <div class="card-body py-3">
                    <p class="ak-label text-uppercase text-muted mb-1">Mapel Bermasalah</p>
                    <h3 class="fw-bold mb-0">{{ $jumlahDefisit + $jumlahTakTercakup }}</h3>
                    <small class="text-muted">{{ $jumlahDefisit }} defisit · {{ $jumlahTakTercakup }} tak tercakup</small>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card ak-stat h-100" style="--ak-aksen:#15803d">
                <div class="card-body py-3">
                    <p class="ak-label text-uppercase text-muted mb-1">Mapel Surplus</p>
                    <h3 class="fw-bold mb-0">{{ $jumlahSurplus }}</h3>
                    <small class="text-muted">{{ $perMapel->count() }} mapel dianalisis</small>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <span class="text-muted" style="font-size:.8rem">
            <i class="ri-time-line me-1"></i>Analisis terakhir:
            <strong>{{ optional($run->finished_at)->translatedFormat('d M Y, H:i') ?? '-' }}</strong>
            <span class="text-muted">· {{ $academicYear?->name ?? 'Semua tahun ajaran' }}</span>
        </span>
    </div>

    {{-- Tabel per dimensi --}}
    <div class="card border-0">
        <div class="card-header bg-transparent border-bottom px-0 pt-0">
            <ul class="nav ak-tabs px-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-mapel" type="button">
                        Per Mapel <span class="badge bg-light text-dark ms-1">{{ $perMapel->count() }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-guru" type="button">
                        Per Guru <span class="badge bg-light text-dark ms-1">{{ $perGuru->count() }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-rombel" type="button">
                        Per Rombel <span class="badge bg-light text-dark ms-1">{{ $perRombel->count() }}</span>
                    </button>
                </li>
            </ul>
        </div>
        <div class="card-body p-0">
            <div class="tab-content">

                {{-- Mapel --}}
                <div class="tab-pane fade show active" id="tab-mapel">
                    @if($perMapel->isEmpty())
                        <div class="ak-kosong"><i class="ri-book-open-line"></i>Tidak ada data mapel.</div>
                    @else
                        <div class="table-responsive">
                            <table class="ak-tabel">
                                <thead>
                                    <tr>
                                        <th>Mata Pelajaran</th>
                                        <th class="text-end">Dibutuhkan</th>
                                        <th class="text-end">Tersedia</th>
                                        <th class="text-end">Selisih</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($perMapel as $row)
                                        @php
                                            $gap = (float) $row->hours_gap;
                                            $kelas = $gap < 0 ? 'ak-negatif' : ($gap > 0 ? 'ak-positif' : 'ak-netral');
                                            $maks = max((float) $row->hours_needed, (float) $row->hours_available, 1);
                                            $persen = min(100, round(((float) $row->hours_available / $maks) * 100));
                                        @endphp
                                        <tr>
                                            <td class="fw-semibold">{{ $row->subject?->name ?? $row->dimension_label ?? '—' }}</td>
                                            <td class="text-end ak-angka">{{ number_format((float) $row->hours_needed, 0, ',', '.') }}</td>
                                            <td class="text-end ak-angka">
                                                <div class="d-flex align-items-center justify-content-end gap-2">
                                                    <div class="ak-bar d-none d-md-block">
                                                        <span style="width:{{ $persen }}%;background:{{ $gap < 0 ? '#b91c1c' : '#005981' }}"></span>
                                                    </div>
                                                    {{ number_format((float) $row->hours_available, 0, ',', '.') }}
                                                </div>
                                            </td>
                                            <td class="text-end ak-angka {{ $kelas }}">{{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 0, ',', '.') }}</td>
                                            <td>
                                                @if($row->status === \App\Models\GtkGapSummary::STATUS_UNCOVERED)
                                                    <span class="badge bg-danger-subtle text-danger">Tak tercakup</span>
                                                @elseif($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                    <span class="badge bg-warning-subtle text-warning">Defisit</span>
                                                @elseif($row->status === \App\Models\GtkGapSummary::STATUS_SURPLUS)
                                                    <span class="badge bg-success-subtle text-success">Surplus</span>
                                                @else
                                                    <span class="badge bg-secondary-subtle text-secondary">Seimbang</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Guru --}}
                <div class="tab-pane fade" id="tab-guru">
                    @if($perGuru->isEmpty())
                        <div class="ak-kosong"><i class="ri-user-line"></i>Tidak ada data guru.</div>
                    @else
                        <div class="table-responsive">
                            <table class="ak-tabel">
                                <thead>
                                    <tr>
                                        <th>Guru</th>
                                        <th class="text-end">Mengajar</th>
                                        <th class="text-end">Tugas Tambahan</th>
                                        <th class="text-end">Total Jam</th>
                                        <th class="text-end">Mapel</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($perGuru as $row)
                                        <tr>
                                            <td class="fw-semibold">{{ $row->dimension_label ?? '—' }}</td>
                                            <td class="text-end ak-angka">{{ number_format((float) ($row->details['teaching_hours'] ?? 0), 0, ',', '.') }}</td>
                                            <td class="text-end ak-angka">{{ number_format((float) ($row->details['additional_hours'] ?? 0), 0, ',', '.') }}</td>
                                            <td class="text-end ak-angka">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                            <td class="text-end">{{ (int) ($row->details['subject_count'] ?? 0) }}</td>
                                            <td>
                                                @if($row->status === \App\Models\GtkGapSummary::STATUS_SURPLUS)
                                                    <span class="badge bg-danger-subtle text-danger">Berlebih</span>
                                                @elseif($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                    <span class="badge bg-warning-subtle text-warning">Kurang</span>
                                                @else
                                                    <span class="badge bg-success-subtle text-success">Ideal</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Rombel --}}
                <div class="tab-pane fade" id="tab-rombel">
                    @if($perRombel->isEmpty())
                        <div class="ak-kosong"><i class="ri-group-line"></i>Tidak ada data rombel.</div>
                    @else
                        <div class="table-responsive">
                            <table class="ak-tabel">
                                <thead>
                                    <tr>
                                        <th>Rombel</th>
                                        <th class="text-end">Jam Terencana</th>
                                        <th class="text-end">Jam Terpasang</th>
                                        <th class="text-end">Selisih</th>
                                        <th class="text-end">Mapel</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($perRombel as $row)
                                        @php $gap = (float) $row->hours_gap; @endphp
                                        <tr>
                                            <td class="fw-semibold">{{ $row->studyGroup?->name ?? $row->dimension_label ?? '—' }}</td>
                                            <td class="text-end ak-angka">{{ number_format((float) $row->hours_needed, 0, ',', '.') }}</td>
                                            <td class="text-end ak-angka">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                            <td class="text-end ak-angka {{ $gap < 0 ? 'ak-negatif' : 'ak-positif' }}">{{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 0, ',', '.') }}</td>
                                            <td class="text-end">{{ (int) ($row->details['covered_subjects'] ?? 0) }}/{{ (int) ($row->details['planned_subjects'] ?? 0) }}</td>
                                            <td>
                                                @if($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                    <span class="badge bg-warning-subtle text-warning">Kurang</span>
                                                @else
                                                    <span class="badge bg-success-subtle text-success">Lengkap</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            </div>
        </div>
    </div>
@endif

<div class="d-flex flex-wrap gap-2 mt-3 no-print">
    <a href="{{ route('user.analisis-gtk.rasio-ideal', $userId) }}" class="btn btn-light btn-sm">
        <i class="ri-pie-chart-2-line me-1"></i>Rasio Ideal
    </a>
    <a href="{{ route('user.analisis-gtk.proyeksi', $userId) }}" class="btn btn-light btn-sm">
        <i class="ri-line-chart-line me-1"></i>Proyeksi SDM
    </a>
    <a href="{{ route('user.analisis-gtk.gap', $userId) }}" class="btn btn-light btn-sm">
        <i class="ri-arrow-right-circle-line me-1"></i>Gap Analysis
    </a>
</div>
@endsection

@push('script')
<script>
document.getElementById('btnJalankan')?.addEventListener('click', function () {
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menganalisis…';
});
</script>
@endpush

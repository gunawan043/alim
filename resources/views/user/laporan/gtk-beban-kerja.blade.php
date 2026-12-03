{{-- Analisis GTK: Beban Kerja — hasil analisis tersimpan --}}
@extends('layouts.master')

@section('title') Analisis Beban Kerja @endsection

@section('css')
    @include('user.laporan.partials._css')
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.laporan.index', ['userId' => $userId]) }}">Laporan</a> @endslot
        @slot('li_2') <a href="{{ route('user.laporan.gtk', ['userId' => $userId]) }}">GTK</a> @endslot
        @slot('title') Analisis beban kerja @endslot
    @endcomponent

    <div class="laporan-page">
        <div class="lap-head">
            <div>
                <h1 class="lap-head-title">Analisis beban kerja</h1>
                <p class="lap-head-desc">
                    Jam kebutuhan dibanding jam tersedia per mata pelajaran, beban tiap guru, dan ketercakupan rombel.
                    Analisis tidak berjalan otomatis — tekan <strong>Jalankan analisis</strong> untuk menghitung ulang.
                </p>
            </div>
            <div class="lap-head-actions">
                <form method="POST" action="{{ route('user.laporan.gtk.beban-kerja.jalankan', ['userId' => $userId]) }}">
                    @csrf
                    <input type="hidden" name="academic_year_id" value="{{ $academicYear->id ?? '' }}">
                    <button type="submit" class="lap-btn lap-btn-primary" id="btnJalankan">
                        <i class="ri-refresh-line"></i>Jalankan analisis
                    </button>
                </form>
            </div>
        </div>

        @include('user.laporan.partials.tabs', [
            'tabs' => [
                ['route' => 'user.laporan.gtk', 'label' => 'Data GTK'],
                ['route' => 'user.laporan.gtk.beban-kerja', 'label' => 'Beban kerja'],
            ],
        ])

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        <div class="card">
            <div class="card-body">
                <form method="GET" action="{{ route('user.laporan.gtk.beban-kerja', ['userId' => $userId]) }}" class="lap-filters">
                    <div class="lap-field">
                        <label class="form-label" for="lap-ay">Tahun ajaran</label>
                        <select id="lap-ay" name="academic_year_id" class="form-select">
                            @foreach (\App\Models\AcademicYear::orderByDesc('start_date')->orderByDesc('name')->get() as $ay)
                                <option value="{{ $ay->id }}" @selected(($academicYear->id ?? null) === $ay->id)>{{ $ay->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lap-actions">
                        <button type="submit" class="lap-btn lap-btn-primary">Terapkan</button>
                    </div>
                </form>
            </div>
        </div>

        @if (! $run)
            @include('user.laporan.partials.empty', [
                'title' => 'Belum ada hasil analisis',
                'desc' => 'Tekan "Jalankan analisis" untuk menghitung beban kerja '.($academicYear?->name ?? 'tahun ajaran ini').'. Hasil akan disimpan dan dapat dibuka kembali tanpa menghitung ulang.',
                'height' => 220,
            ])
        @else
            @include('user.laporan.partials.period', [
                'period' => ($academicYear?->name ?? 'Semua tahun ajaran'),
                'note' => 'Hasil analisis '.optional($run->finished_at)->translatedFormat('d M Y, H:i').'. Tekan "Jalankan analisis" untuk memperbarui bila data berubah.',
            ])

            @include('user.laporan.partials.kpi', ['items' => [
                [
                    'label' => 'Total GTK',
                    'value' => $ringkasan['total_guru'] ?? 0,
                    'note' => 'guru pada satuan pendidikan ini',
                    'icon' => 'team',
                    'color' => 'info',
                ],
                [
                    'label' => 'Jam kebutuhan',
                    'value' => $ringkasan['total_kebutuhan'] ?? 0,
                    'unit' => 'jam',
                    'note' => 'tersedia '.number_format($ringkasan['total_tersedia'] ?? 0, 0, ',', '.').' jam/pekan',
                    'icon' => 'time',
                    'color' => 'primary',
                ],
                [
                    'label' => 'Mapel defisit',
                    'value' => $jumlahDefisit,
                    'note' => $jumlahTakTercakup.' mapel tanpa pengampu',
                    'tone' => ($jumlahDefisit + $jumlahTakTercakup) > 0 ? 'warn' : null,
                    'icon' => 'arrow-down-circle',
                    'color' => 'warning',
                ],
                [
                    'label' => 'Mapel surplus',
                    'value' => $jumlahSurplus,
                    'note' => $perMapel->count().' mapel dianalisis',
                    'icon' => 'arrow-up-circle',
                    'color' => 'success',
                ],
            ]])

            <div class="lap-grid lap-grid-main">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="ri-book-open-line"></i>Per mata pelajaran</h2>
                        <span class="lap-meta">{{ $perMapel->count() }} mapel</span>
                    </div>
                    <div class="card-body p-0">
                        @if ($perMapel->isEmpty())
                            @include('user.laporan.partials.empty', ['title' => 'Belum ada data mapel', 'height' => 200])
                        @else
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Mata pelajaran</th>
                                            <th class="text-end">Dibutuhkan</th>
                                            <th class="text-end">Tersedia</th>
                                            <th class="text-end">Selisih</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($perMapel as $row)
                                            @php $gap = (float) $row->hours_gap; @endphp
                                            <tr>
                                                <td class="lap-table-name">{{ $row->subject?->name ?? $row->dimension_label ?? '—' }}</td>
                                                <td class="text-end">{{ number_format((float) $row->hours_needed, 0, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                                <td class="text-end fw-semibold {{ $gap < 0 ? 'text-danger' : ($gap > 0 ? 'text-success' : 'text-muted') }}">
                                                    {{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 0, ',', '.') }}
                                                </td>
                                                <td>
                                                    @if ($row->status === \App\Models\GtkGapSummary::STATUS_UNCOVERED)
                                                        <span class="badge bg-danger-subtle text-danger">Tak tercakup</span>
                                                    @elseif ($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                        <span class="badge bg-warning-subtle text-warning">Defisit</span>
                                                    @elseif ($row->status === \App\Models\GtkGapSummary::STATUS_SURPLUS)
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
                </div>
            </div>

            <div class="lap-grid lap-grid-main">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="ri-user-line"></i>Per guru</h2>
                        <span class="lap-meta">{{ $perGuru->count() }} guru</span>
                    </div>
                    <div class="card-body p-0">
                        @if ($perGuru->isEmpty())
                            @include('user.laporan.partials.empty', ['title' => 'Belum ada data guru', 'height' => 200])
                        @else
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Guru</th>
                                            <th class="text-end">Mengajar</th>
                                            <th class="text-end">Tugas tambahan</th>
                                            <th class="text-end">Total jam</th>
                                            <th class="text-end">Mapel</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($perGuru as $row)
                                            <tr>
                                                <td class="lap-table-name">{{ $row->dimension_label ?? '—' }}</td>
                                                <td class="text-end">{{ number_format((float) ($row->details['teaching_hours'] ?? 0), 0, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format((float) ($row->details['additional_hours'] ?? 0), 0, ',', '.') }}</td>
                                                <td class="text-end fw-semibold">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                                <td class="text-end">{{ (int) ($row->details['subject_count'] ?? 0) }}</td>
                                                <td>
                                                    @if ($row->status === \App\Models\GtkGapSummary::STATUS_SURPLUS)
                                                        <span class="badge bg-danger-subtle text-danger">Berlebih</span>
                                                    @elseif ($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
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
                </div>
            </div>

            <div class="lap-grid lap-grid-main">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="ri-group-line"></i>Per rombel</h2>
                        <span class="lap-meta">{{ $perRombel->count() }} rombel</span>
                    </div>
                    <div class="card-body p-0">
                        @if ($perRombel->isEmpty())
                            @include('user.laporan.partials.empty', ['title' => 'Belum ada data rombel', 'height' => 200])
                        @else
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Rombel</th>
                                            <th class="text-end">Jam terencana</th>
                                            <th class="text-end">Jam terpasang</th>
                                            <th class="text-end">Selisih</th>
                                            <th class="text-end">Mapel</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($perRombel as $row)
                                            @php $gap = (float) $row->hours_gap; @endphp
                                            <tr>
                                                <td class="lap-table-name">{{ $row->studyGroup?->name ?? $row->dimension_label ?? '—' }}</td>
                                                <td class="text-end">{{ number_format((float) $row->hours_needed, 0, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                                <td class="text-end fw-semibold {{ $gap < 0 ? 'text-danger' : 'text-success' }}">
                                                    {{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 0, ',', '.') }}
                                                </td>
                                                <td class="text-end">{{ (int) ($row->details['covered_subjects'] ?? 0) }}/{{ (int) ($row->details['planned_subjects'] ?? 0) }}</td>
                                                <td>
                                                    @if ($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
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
        @endif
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

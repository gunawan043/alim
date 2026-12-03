{{-- Analisis GTK: Beban Kerja — hasil analisis tersimpan --}}
@extends('layouts.master')

@section('title') Beban Kerja GTK @endsection

@section('css')
    @include('user.laporan.partials._css')
    <style>
        /* Halaman beban kerja: tiga ringkasan, satu panel bertab. */
        .laporan-page .bk-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px 12px;
            margin-bottom: 16px;
        }

        .laporan-page .bk-toolbar .lap-field { max-width: 220px; }

        .laporan-page .bk-toolbar .lap-actions {
            margin-left: 0;
        }

        .laporan-page .bk-toolbar .bk-spacer { flex: 1 1 auto; }

        .laporan-page .bk-note {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 12px;
            color: var(--lap-ink-2);
            background: var(--lap-surface-2);
            border: 1px solid var(--lap-line);
            border-radius: var(--lap-radius-sm);
        }

        .laporan-page .bk-note i { color: var(--lap-ink-3); font-size: 14px; }

        /* Tiga angka utama */
        .laporan-page .bk-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0;
            border: 1px solid var(--lap-line);
            border-radius: var(--lap-radius);
            background: var(--lap-surface);
            overflow: hidden;
            margin-bottom: 16px;
        }

        .laporan-page .bk-stat {
            padding: 16px 20px;
            border-right: 1px solid var(--lap-line);
        }

        .laporan-page .bk-stat:last-child { border-right: 0; }

        .laporan-page .bk-stat-label {
            margin: 0 0 6px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: var(--lap-ink-3);
        }

        .laporan-page .bk-stat-value {
            display: flex;
            align-items: baseline;
            gap: 6px;
            font-size: 26px;
            font-weight: 650;
            line-height: 1.1;
            color: var(--lap-ink);
            letter-spacing: -.02em;
        }

        .laporan-page .bk-stat-value small {
            font-size: 12px;
            font-weight: 500;
            color: var(--lap-ink-3);
            letter-spacing: 0;
        }

        .laporan-page .bk-stat-note {
            margin: 6px 0 0;
            font-size: 12px;
            color: var(--lap-ink-2);
        }

        .laporan-page .bk-stat.is-warn .bk-stat-value { color: var(--lap-warn); }
        .laporan-page .bk-stat.is-bad .bk-stat-value { color: var(--lap-bad); }

        /* Panel bertab */
        .laporan-page .bk-panel {
            border: 1px solid var(--lap-line);
            border-radius: var(--lap-radius);
            background: var(--lap-surface);
            overflow: hidden;
        }

        .laporan-page .bk-switch {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            padding: 10px 12px;
            border-bottom: 1px solid var(--lap-line);
            background: var(--lap-surface-2);
        }

        .laporan-page .bk-switch button {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 30px;
            padding: 0 12px;
            font-size: 12px;
            font-weight: 600;
            color: var(--lap-ink-2);
            background: transparent;
            border: 0;
            border-radius: 8px;
            cursor: pointer;
            transition: background .18s var(--lap-ease), color .18s var(--lap-ease);
        }

        .laporan-page .bk-switch button:hover { color: var(--lap-ink); background: rgba(23, 33, 43, .05); }

        .laporan-page .bk-switch button.is-on {
            background: var(--lap-surface);
            color: var(--lap-navy);
            box-shadow: 0 1px 2px rgba(23, 33, 43, .10);
        }

        .laporan-page .bk-switch .bk-count {
            font-size: 11px;
            font-weight: 500;
            color: var(--lap-ink-3);
            font-variant-numeric: tabular-nums;
        }

        .laporan-page .bk-switch .bk-search {
            margin-left: auto;
            width: 200px;
            height: 30px;
            padding: 0 10px;
            font-size: 12px;
            color: var(--lap-ink);
            background: var(--lap-surface);
            border: 1px solid var(--lap-line-2);
            border-radius: 8px;
            box-shadow: none;
        }

        .laporan-page .bk-switch .bk-search:focus {
            outline: 0;
            border-color: var(--lap-navy-2);
            box-shadow: 0 0 0 3px var(--lap-navy-soft);
        }

        .laporan-page .bk-pane { display: none; }
        .laporan-page .bk-pane.is-on { display: block; }

        .laporan-page .bk-pane .table-responsive { max-height: 460px; overflow: auto; }

        .laporan-page .bk-pane thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: var(--lap-surface-2);
        }

        .laporan-page .bk-pane .table > tbody td { padding-top: 9px; padding-bottom: 9px; }

        .laporan-page .bk-empty {
            padding: 40px 16px;
            text-align: center;
            font-size: 13px;
            color: var(--lap-ink-3);
        }

        /* Bilah selisih: satu warna semantik, lebar mengikuti besar selisih */
        .laporan-page .bk-gap {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-width: 96px;
            justify-content: flex-end;
        }

        .laporan-page .bk-gap-bar {
            position: relative;
            width: 48px;
            height: 5px;
            border-radius: 999px;
            background: var(--lap-surface-3);
            overflow: hidden;
            flex: none;
        }

        .laporan-page .bk-gap-bar span {
            position: absolute;
            top: 0;
            bottom: 0;
            min-width: 4px;
            border-radius: 999px;
            background: var(--lap-ink-3);
        }

        .laporan-page .bk-gap.is-bad .bk-gap-bar span { background: var(--lap-bad); }
        .laporan-page .bk-gap.is-warn .bk-gap-bar span { background: var(--lap-warn); }
        .laporan-page .bk-gap-num { font-weight: 600; font-variant-numeric: tabular-nums; }
        .laporan-page .bk-gap.is-bad .bk-gap-num { color: var(--lap-bad); }
        .laporan-page .bk-gap.is-warn .bk-gap-num { color: var(--lap-warn); }
        .laporan-page .bk-gap.is-ok .bk-gap-num { color: var(--lap-ok); }
        .laporan-page .bk-gap.is-flat .bk-gap-num { color: var(--lap-ink-3); font-weight: 500; }

        @media (max-width: 767.98px) {
            .laporan-page .bk-stats { grid-template-columns: minmax(0, 1fr); }
            .laporan-page .bk-stat { border-right: 0; border-bottom: 1px solid var(--lap-line); }
            .laporan-page .bk-stat:last-child { border-bottom: 0; }
            .laporan-page .bk-switch .bk-search { margin-left: 0; width: 100%; }
        }
    </style>
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.laporan.index', ['userId' => $userId]) }}">Laporan</a> @endslot
        @slot('li_2') <a href="{{ route('user.laporan.gtk', ['userId' => $userId]) }}">GTK</a> @endslot
        @slot('title') Beban kerja @endslot
    @endcomponent

    @php
        $jumlahBaris = $perMapel->count() + $perGuru->count() + $perRombel->count();
        $selisihBesar = $perMapel->max(fn ($r) => abs((float) $r->hours_gap)) ?: 1;
        $selisihRombel = $perRombel->max(fn ($r) => abs((float) $r->hours_gap)) ?: 1;
    @endphp

    <div class="laporan-page">
        <div class="lap-head">
            <div>
                <h1 class="lap-head-title">Beban kerja GTK</h1>
                <p class="lap-head-desc">
                    Jam kebutuhan dibanding jam tersedia per mata pelajaran, beban tiap guru, dan ketercakupan rombel.
                    Analisis hanya berjalan saat Anda menekannya.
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

        <form method="GET" action="{{ route('user.laporan.gtk.beban-kerja', ['userId' => $userId]) }}" class="bk-toolbar">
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

        @if (! $run)
            @include('user.laporan.partials.empty', [
                'title' => 'Belum ada hasil analisis',
                'desc' => 'Tekan "Jalankan analisis" untuk menghitung beban kerja '.($academicYear?->name ?? 'tahun ajaran ini').'. Hasil disimpan dan dapat dibuka kembali tanpa menghitung ulang.',
                'height' => 220,
            ])
        @else
            <div class="bk-note">
                <i class="ri-time-line"></i>
                <span>
                    Hasil analisis {{ optional($run->finished_at)->translatedFormat('d M Y, H:i') }}
                    &middot; {{ $academicYear?->name ?? 'semua tahun ajaran' }}
                    &middot; {{ number_format($jumlahBaris, 0, ',', '.') }} baris
                </span>
            </div>

            <div class="bk-stats">
                <div class="bk-stat">
                    <p class="bk-stat-label">GTK dianalisis</p>
                    @php $jumlahGuru = (int) ($ringkasan['total_guru'] ?? 0) ?: $perGuru->count(); @endphp
                    <div class="bk-stat-value">{{ number_format($jumlahGuru, 0, ',', '.') }} <small>orang</small></div>
                    <p class="bk-stat-note">{{ $jumlahGuru }} guru punya beban tercatat</p>
                </div>
                <div class="bk-stat">
                    <p class="bk-stat-label">Jam kebutuhan</p>
                    <div class="bk-stat-value">{{ number_format($ringkasan['total_kebutuhan'] ?? 0, 0, ',', '.') }} <small>jam/pekan</small></div>
                    <p class="bk-stat-note">tersedia {{ number_format($ringkasan['total_tersedia'] ?? 0, 0, ',', '.') }} jam/pekan</p>
                </div>
                <div class="bk-stat {{ ($jumlahDefisit + $jumlahTakTercakup) > 0 ? 'is-warn' : '' }}">
                    <p class="bk-stat-label">Mapel perlu perhatian</p>
                    <div class="bk-stat-value">{{ number_format($jumlahDefisit + $jumlahTakTercakup, 0, ',', '.') }} <small>dari {{ $perMapel->count() }} mapel</small></div>
                    <p class="bk-stat-note">{{ $jumlahDefisit }} defisit &middot; {{ $jumlahTakTercakup }} tanpa pengampu &middot; {{ $jumlahSurplus }} surplus</p>
                </div>
            </div>

            <div class="bk-panel">
                <div class="bk-switch" role="tablist">
                    <button type="button" class="is-on" data-pane="mapel" role="tab">
                        Per mapel <span class="bk-count">{{ $perMapel->count() }}</span>
                    </button>
                    <button type="button" data-pane="guru" role="tab">
                        Per guru <span class="bk-count">{{ $perGuru->count() }}</span>
                    </button>
                    <button type="button" data-pane="rombel" role="tab">
                        Per rombel <span class="bk-count">{{ $perRombel->count() }}</span>
                    </button>
                    <input type="search" class="bk-search" id="bkSearch" placeholder="Saring nama…" aria-label="Saring baris">
                </div>

                {{-- Per mapel --}}
                <div class="bk-pane is-on" data-pane="mapel">
                    @if ($perMapel->isEmpty())
                        <div class="bk-empty">Belum ada data mata pelajaran.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Mata pelajaran</th>
                                        <th class="text-end">Dibutuhkan</th>
                                        <th class="text-end">Tersedia</th>
                                        <th class="text-end" style="width:170px">Selisih</th>
                                        <th style="width:120px">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($perMapel as $row)
                                        @php
                                            $gap = (float) $row->hours_gap;
                                            $tone = $row->status === \App\Models\GtkGapSummary::STATUS_UNCOVERED ? 'bad'
                                                : ($gap < 0 ? 'warn' : ($gap > 0 ? 'ok' : 'flat'));
                                            $lebar = min(100, round(abs($gap) / $selisihBesar * 100));
                                        @endphp
                                        <tr data-name="{{ strtolower($row->subject?->name ?? $row->dimension_label ?? '') }}">
                                            <td class="lap-table-name">{{ $row->subject?->name ?? $row->dimension_label ?? '—' }}</td>
                                            <td class="text-end">{{ number_format((float) $row->hours_needed, 0, ',', '.') }}</td>
                                            <td class="text-end">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                            <td class="text-end">
                                                <span class="bk-gap {{ $tone ? 'is-'.$tone : '' }}">
                                                    <span class="bk-gap-bar"><span style="width:{{ $lebar }}%; {{ $gap < 0 ? 'right:0' : 'left:0' }}"></span></span>
                                                    <span class="bk-gap-num">{{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 0, ',', '.') }}</span>
                                                </span>
                                            </td>
                                            <td>
                                                @if ($row->status === \App\Models\GtkGapSummary::STATUS_UNCOVERED)
                                                    <span class="lap-tag is-bad">Tak tercakup</span>
                                                @elseif ($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                    <span class="lap-tag is-warn">Defisit</span>
                                                @elseif ($row->status === \App\Models\GtkGapSummary::STATUS_SURPLUS)
                                                    <span class="lap-tag is-ok">Surplus</span>
                                                @else
                                                    <span class="lap-tag">Seimbang</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Per guru --}}
                <div class="bk-pane" data-pane="guru">
                    @if ($perGuru->isEmpty())
                        <div class="bk-empty">Belum ada data beban guru.</div>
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
                                        <th style="width:120px">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($perGuru as $row)
                                        <tr data-name="{{ strtolower($row->dimension_label ?? '') }}">
                                            <td class="lap-table-name">{{ $row->dimension_label ?? '—' }}</td>
                                            <td class="text-end">{{ number_format((float) ($row->details['teaching_hours'] ?? 0), 0, ',', '.') }}</td>
                                            <td class="text-end">{{ number_format((float) ($row->details['additional_hours'] ?? 0), 0, ',', '.') }}</td>
                                            <td class="text-end fw-semibold">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                            <td class="text-end">{{ (int) ($row->details['subject_count'] ?? 0) }}</td>
                                            <td>
                                                @if ($row->status === \App\Models\GtkGapSummary::STATUS_SURPLUS)
                                                    <span class="lap-tag is-bad">Berlebih</span>
                                                @elseif ($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                    <span class="lap-tag is-warn">Kurang</span>
                                                @else
                                                    <span class="lap-tag is-ok">Ideal</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Per rombel --}}
                <div class="bk-pane" data-pane="rombel">
                    @if ($perRombel->isEmpty())
                        <div class="bk-empty">Belum ada data rombel.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Rombel</th>
                                        <th class="text-end">Jam terencana</th>
                                        <th class="text-end">Jam terpasang</th>
                                        <th class="text-end" style="width:170px">Selisih</th>
                                        <th class="text-end">Mapel</th>
                                        <th style="width:120px">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($perRombel as $row)
                                        @php
                                            $gap = (float) $row->hours_gap;
                                            $tone = $gap < 0 ? 'warn' : 'ok';
                                            $lebar = min(100, round(abs($gap) / $selisihRombel * 100));
                                        @endphp
                                        <tr data-name="{{ strtolower($row->studyGroup?->name ?? $row->dimension_label ?? '') }}">
                                            <td class="lap-table-name">{{ $row->studyGroup?->name ?? $row->dimension_label ?? '—' }}</td>
                                            <td class="text-end">{{ number_format((float) $row->hours_needed, 0, ',', '.') }}</td>
                                            <td class="text-end">{{ number_format((float) $row->hours_available, 0, ',', '.') }}</td>
                                            <td class="text-end">
                                                <span class="bk-gap is-{{ $tone }}">
                                                    <span class="bk-gap-bar"><span style="width:{{ $lebar }}%; {{ $gap < 0 ? 'right:0' : 'left:0' }}"></span></span>
                                                    <span class="bk-gap-num">{{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 0, ',', '.') }}</span>
                                                </span>
                                            </td>
                                            <td class="text-end">{{ (int) ($row->details['covered_subjects'] ?? 0) }}/{{ (int) ($row->details['planned_subjects'] ?? 0) }}</td>
                                            <td>
                                                @if ($row->status === \App\Models\GtkGapSummary::STATUS_DEFICIT)
                                                    <span class="lap-tag is-warn">Kurang</span>
                                                @else
                                                    <span class="lap-tag is-ok">Lengkap</span>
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
        @endif
    </div>
@endsection

@push('script')
<script>
document.getElementById('btnJalankan')?.addEventListener('click', function () {
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menganalisis…';
});

(function () {
    const panel = document.querySelector('.bk-panel');
    if (!panel) return;

    const buttons = panel.querySelectorAll('.bk-switch button[data-pane]');
    const panes = panel.querySelectorAll('.bk-pane');
    const search = document.getElementById('bkSearch');

    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            buttons.forEach(function (b) { b.classList.toggle('is-on', b === btn); });
            panes.forEach(function (p) { p.classList.toggle('is-on', p.dataset.pane === btn.dataset.pane); });
            if (search) {
                search.value = '';
                saring('');
            }
        });
    });

    function saring(q) {
        const aktif = panel.querySelector('.bk-pane.is-on');
        if (!aktif) return;
        aktif.querySelectorAll('tbody tr[data-name]').forEach(function (tr) {
            tr.style.display = (!q || tr.dataset.name.includes(q)) ? '' : 'none';
        });
    }

    if (search) {
        let timer;
        search.addEventListener('input', function () {
            clearTimeout(timer);
            const q = search.value.trim().toLowerCase();
            timer = setTimeout(function () { saring(q); }, 120);
        });
    }
})();
</script>
@endpush

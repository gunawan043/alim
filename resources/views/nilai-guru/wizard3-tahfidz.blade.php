@extends('layouts.master')
@section('title') Nilai Tahfidz @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Nilai Tahfidz @endslot
        @slot('title') Nilai Tahfidz @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($weightError)
        <div class="alert alert-warning d-flex gap-2 align-items-start">
            <i class="ri-error-warning-line fs-5"></i>
            <div>{{ $weightError }}</div>
        </div>
    @endif

    <style>
        .form-control {
            border: none !important;
            box-shadow: none !important;
            outline: none;
        }

        .form-control:focus {
            border: none !important;
            box-shadow: none !important;
            outline: none;
        }
    </style>

    @php $ab = $book['adminBook']; @endphp

    {{-- Info Buku (gaya kartu Jurnal) --}}
    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Format Tahfidz</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $ab->subject->name ?? '-' }}</span>
                        <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas - {{ $ab->studyGroup->name }}</span>
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($ab->semester) }}</span>
                        <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $ab->academicYear->name ?? '-' }}</span>
                        @if($group)
                            <span class="badge bg-info-subtle text-info"><i class="ri-team-line me-1"></i>Halaqah {{ $group->name }}</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    @if($group)
                        <a class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" href="#collapseBobotTahfidz" role="button" aria-expanded="false" aria-controls="collapseBobotTahfidz">
                            <i class="ri-settings-3-line me-1"></i> Pengaturan Bobot
                        </a>
                    @endif
                    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $ab->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if($group)
                <div class="collapse mt-2" id="collapseBobotTahfidz">
                    <div class="border rounded p-2" style="background:#f8f9fa;">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="fw-semibold" style="font-size:.75rem;">Bobot NR Final (Departemen Tahfidz):</span>
                            @foreach(\App\Services\TahfidzGradebookCalculator::KEYS as $key)
                                <div class="input-group input-group-sm" style="width:118px;">
                                    <span class="input-group-text" style="font-size:.7rem;">{{ strtoupper($key) }} %</span>
                                    <input type="number" class="form-control text-center" value="{{ rtrim(rtrim(number_format((float) ($weights[$key] ?? 0), 2, '.', ''), '0'), '.') }}" readonly
                                           title="Bobot diatur Departemen Tahfidz">
                                </div>
                            @endforeach
                            <span class="badge bg-success" style="font-size:.7rem;">Total: {{ rtrim(rtrim(number_format((float) array_sum($weights), 2, '.', ''), '0'), '.') }}%</span>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <div class="card">
                <div class="card-header border-bottom-dashed py-2">
                    <div class="d-flex gap-1 flex-wrap">
                        <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Presensi Siswa</a>
                        <a href="{{ route('user.schools.guru-mapel.w2', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
                        <a href="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-primary">Nilai Tahfidz</a>
                        <a href="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Penghargaan Akademik</a>
                        <a href="{{ route('user.schools.guru-mapel.w6', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Catatan Guru</a>
                    </div>
                </div>

                @if($isRosterMode)
                    <div class="card-body pb-0">
                        <div class="alert alert-light border d-flex gap-2 align-items-start mb-0">
                            <i class="ri-information-line fs-5 text-primary"></i>
                            <div class="small">
                                <div class="fw-semibold">Dinilai per rombel.</div>
                                Rombel ini belum memiliki halaqah, sehingga nilai disimpan per rombel sesuai SK mengajar.
                            </div>
                        </div>
                    </div>
                @endif

                @if(! $group && ! $isRosterMode)
                    <div class="card-body">
                        <div class="alert alert-info d-flex gap-2 align-items-start mb-0">
                            <i class="ri-information-line fs-5"></i>
                            <div>
                                <div class="fw-semibold">Belum ada halaqah untuk rombel ini.</div>
                                <div class="small">
                                    Minta koordinator tahfidz membuat halaqah dan memasukkan santrinya, lalu muat ulang halaman ini.
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    @if($groups->count() > 1)
                        <div class="card-body pb-0">
                            <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
                                <label class="form-label small mb-0"><i class="ri-filter-3-line me-1"></i>Halaqah</label>
                                <select name="group_id" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                    @foreach($groups as $row)
                                        <option value="{{ $row['group']->id }}" {{ $group && $group->id === $row['group']->id ? 'selected' : '' }}>
                                            {{ $row['group']->name }} ({{ $row['member_count'] }} santri rombel ini)
                                        </option>
                                    @endforeach
                                </select>
                                <span class="text-muted small">Satu rombel dapat mengambil santri dari beberapa halaqah.</span>
                            </form>
                        </div>
                    @endif

                    <form id="form-tahfidz" method="POST" action="{{ route('user.schools.guru-mapel.w3.store', ['userId' => $userId, 'adminBookId' => $ab->id]) }}">
                        @csrf
                        <input type="hidden" name="tahfidz_group_id" value="{{ $group?->id }}">

                        <div class="table-responsive nilai-scroll mx-3 my-3">
                            <table id="tahfidz-table" class="table table-bordered table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="vertical-align:middle;text-align:center;width:50px;">#</th>
                                        <th style="vertical-align:middle;text-align:center;width:90px;">NIS</th>
                                        <th style="vertical-align:middle;min-width:200px;">Nama Siswa</th>
                                        <th style="vertical-align:middle;min-width:70px;text-align:center;">NPT<br><small style="font-size:.65rem;font-style:italic;color:#6c757d;">{{ rtrim(rtrim(number_format((float) ($weights['npt'] ?? 0), 2, '.', ''), '0'), '.') }}%</small></th>
                                        <th style="vertical-align:middle;min-width:70px;text-align:center;">Ziyadah<br><small style="font-size:.65rem;font-style:italic;color:#6c757d;">{{ rtrim(rtrim(number_format((float) ($weights['ziyadah'] ?? 0), 2, '.', ''), '0'), '.') }}%</small></th>
                                        <th style="vertical-align:middle;min-width:70px;text-align:center;">Rabt<br><small style="font-size:.65rem;font-style:italic;color:#6c757d;">{{ rtrim(rtrim(number_format((float) ($weights['rabt'] ?? 0), 2, '.', ''), '0'), '.') }}%</small></th>
                                        <th style="vertical-align:middle;min-width:70px;text-align:center;">Tikrar<br><small style="font-size:.65rem;font-style:italic;color:#6c757d;">{{ rtrim(rtrim(number_format((float) ($weights['tikrar'] ?? 0), 2, '.', ''), '0'), '.') }}%</small></th>
                                        <th style="vertical-align:middle;min-width:70px;text-align:center;">STS<br><small style="font-size:.65rem;font-style:italic;color:#6c757d;">{{ rtrim(rtrim(number_format((float) ($weights['sts'] ?? 0), 2, '.', ''), '0'), '.') }}%</small></th>
                                        <th style="vertical-align:middle;min-width:70px;text-align:center;">SAS<br><small style="font-size:.65rem;font-style:italic;color:#6c757d;">{{ rtrim(rtrim(number_format((float) ($weights['sas'] ?? 0), 2, '.', ''), '0'), '.') }}%</small></th>
                                        <th style="vertical-align:middle;min-width:80px;text-align:center;">NR Final</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($rows as $i => $row)
                                        @php
                                            $score = $row['score'];
                                            $sid = $row['member']['student_id'];
                                            $auto = $row['auto'];
                                            $locked = $ab->isPublished() && ! $ab->auto_publish;
                                        @endphp
                                        <tr>
                                            <td class="text-center fw-bold text-muted">{{ $i + 1 }}</td>
                                            <td class="text-muted text-center"><code>{{ $row['member']['nis'] ?? '-' }}</code></td>
                                            <td><span class="">{{ mb_strtoupper($row['member']['name']) }}</span></td>
                                            @foreach(\App\Services\TahfidzGradebookCalculator::KEYS as $key)
                                                @php
                                                    $val = $score?->{$key};
                                                    if ($val === null && in_array($key, ['npt', 'tikrar'], true)) {
                                                        $val = $auto[$key] ?? null;
                                                    }
                                                @endphp
                                                <td>
                                                    <input type="number" name="scores[{{ $sid }}][{{ $key }}]"
                                                           value="{{ $val !== null ? rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.') : '' }}"
                                                           min="0" max="100" step="0.01" placeholder="---"
                                                           data-student="{{ $sid }}" data-key="{{ $key }}"
                                                           class="score-input{{ $score?->{$key} === null && $val !== null ? ' auto-value' : '' }}"
                                                           {{ $locked ? 'readonly' : '' }}
                                                           style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;">
                                                </td>
                                            @endforeach
                                            <td class="bg-light text-center fw-bold" style="font-style:italic;color:#0d6efd;">
                                                <span id="nrf-{{ $sid }}">{{ $score?->nr_final !== null ? number_format((float) $score->nr_final, 2) : '-' }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="10" class="text-center text-muted py-3">Belum ada santri aktif di rombel ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer border-top-dashed bg-light">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span class="text-muted" style="font-size:.75rem;">
                                    NPT &amp; Tikrar bisa diisi manual atau otomatis (dari setoran &amp; target halaqah).
                                    &bull; NR Final = jumlah (nilai &times; bobot) dibagi total bobot kolom yang terisi.
                                </span>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span id="hit-status" class="text-muted" style="font-size:.8rem;"></span>
                                    @if($rows->isNotEmpty() && ! ($ab->isPublished() && ! $ab->auto_publish))
                                        <button type="submit" class="btn btn-primary">
                                            <i class="ri-save-line me-1"></i> Simpan Nilai
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header"><h6 class="mb-0"><i class="ri-help-line me-1 text-secondary"></i> Petunjuk Pengisian</h6></div>
                <div class="card-body" style="font-size:.75rem;">
                    <ol class="mb-0 ps-3">
                        <li class="mb-2">Isi <strong>NPT, Ziyadah, Rabt, Tikrar, STS,</strong> dan <strong>SAS</strong> untuk setiap santri (0–100).</li>
                        <li class="mb-2"><strong>NPT</strong> dan <strong>Tikrar</strong> otomatis terisi dari target hafalan dan setoran halaqah, tetapi tetap boleh disesuaikan manual.</li>
                        <li class="mb-2"><strong>NR Final</strong> dihitung otomatis = jumlah (nilai &times; bobot) dibagi total bobot kolom yang terisi, dengan bobot dari Departemen Tahfidz.</li>
                        <li>Klik <strong>Simpan Nilai</strong> untuk menyimpan.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <x-modal-success id="savedModalW3" title="Tersimpan!" message="{{ session('success') }}" />
    @endif
    <style>
    /* ── Buku Nilai Tahfidz — tabel gaya Leger (tema terang/gelap) ── */
    .nilai-scroll { max-height: 72vh; overflow: auto; }
    #tahfidz-table { font-size: 12px; }
    #tahfidz-table thead th {
        position: sticky; top: 0; z-index: 30;
        background: var(--bs-tertiary-bg); font-weight: 600;
    }
    #tahfidz-table thead tr:first-child th:nth-child(-n+3) { z-index: 40; }
    #tahfidz-table tbody td:nth-child(-n+3) {
        position: sticky; z-index: 10; background: var(--bs-body-bg);
    }
    #tahfidz-table thead tr:first-child th:nth-child(1), #tahfidz-table tbody td:nth-child(1) { left: 0; width: 50px; min-width: 50px; max-width: 50px; }
    #tahfidz-table thead tr:first-child th:nth-child(2), #tahfidz-table tbody td:nth-child(2) { left: 50px; width: 90px; min-width: 90px; max-width: 90px; }
    #tahfidz-table thead tr:first-child th:nth-child(3), #tahfidz-table tbody td:nth-child(3) { left: 140px; min-width: 200px; white-space: nowrap; }
    #tahfidz-table tbody td:nth-child(3) { box-shadow: inset -1px 0 0 var(--bs-border-color); }
    @media (max-width: 991.98px) {
        #tahfidz-table thead tr:first-child th:nth-child(-n+3),
        #tahfidz-table tbody td:nth-child(-n+3) { left: auto !important; }
    }
    #tahfidz-table tbody tr:hover td { background: rgba(var(--bs-primary-rgb), .05); }
    #tahfidz-table tbody tr:hover td:nth-child(-n+3) { background: var(--bs-secondary-bg); }
    #tahfidz-table input {
        width: 100%; height: 28px; border: 0; border-radius: 0;
        background: transparent; text-align: center;
        font-size: 12px; color: var(--bs-body-color);
    }
    #tahfidz-table input::placeholder { text-align: center; opacity: .45; }
    #tahfidz-table input:focus { outline: none; border: 0; box-shadow: none; background: rgba(var(--bs-primary-rgb), .06); }
    /* Nilai otomatis (NPT/Tikrar) tampil miring; begitu diubah manual jadi normal */
    #tahfidz-table input.auto-value { font-style: italic; color: var(--bs-secondary-color); }
    </style>
    @if(session('success'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var el = document.getElementById('savedModalW3');
                if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
            });
        </script>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    var weights = @json($weights);
    var table = document.getElementById('tahfidz-table');
    if (!table) return;

    var statusEl = document.getElementById('hit-status');

    function num(v) {
        var n = parseFloat(v);
        return isNaN(n) ? null : n;
    }

    function hitungNr(row) {
        var sum = 0, wsum = 0;
        row.querySelectorAll('.score-input').forEach(function (input) {
            var key = input.dataset.key;
            var w = parseFloat(weights[key] || 0);
            var v = num(input.value);
            if (v === null || v === '' || w <= 0) return;
            sum += v * w;
            wsum += w;
        });
        if (wsum <= 0) return null;
        return Math.round((sum / wsum) * 100) / 100;
    }

    function refreshRow(row) {
        var sid = row.querySelector('.score-input')?.dataset.student;
        var out = sid ? document.getElementById('nrf-' + sid) : null;
        var nr = hitungNr(row);
        if (out) out.textContent = nr !== null ? nr.toFixed(2) : '-';
    }

    table.addEventListener('input', function (e) {
        var input = e.target;
        if (!input.classList.contains('score-input')) return;
        input.classList.remove('auto-value');
        refreshRow(input.closest('tr'));
    });

    // Ganti nilai otomatis saat guru mulai mengetik (jangan menimpa isian manual).
    table.addEventListener('focusin', function (e) {
        var input = e.target;
        if (input.classList.contains('score-input') && input.classList.contains('auto-value')) {
            input.select();
        }
    });

    document.querySelectorAll('#tahfidz-table tbody tr').forEach(refreshRow);

    var form = document.getElementById('form-tahfidz');
    if (form && statusEl) {
        form.addEventListener('submit', function () { statusEl.textContent = 'Menyimpan…'; });
    }
})();
</script>
@endpush

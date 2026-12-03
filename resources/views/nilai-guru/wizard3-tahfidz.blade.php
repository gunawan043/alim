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
                        <span id="autosave-indicator" class="badge bg-light text-primary border d-flex align-items-center gap-1" style="font-size:.75rem;">
                            <span id="autosave-dot" class="rounded-circle bg-secondary" style="width:8px;height:8px;display:inline-block;"></span>
                            <span id="autosave-text">Menunggu perubahan…</span>
                        </span>
                    </div>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="autoPublishToggle"
                               {{ $ab->auto_publish ? 'checked' : '' }}>
                        <label class="form-check-label small" for="autoPublishToggle">
                            Auto publish
                        </label>
                    </div>
                    @if($ab->auto_publish)
                        <span class="badge bg-success-subtle text-success" style="font-size:11px;padding:6px 10px;">
                            <i class="ri-checkbox-circle-line me-1"></i>Terpublikasi ke wali
                        </span>
                    @endif
                    <a class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" href="#collapseBobotTahfidz" role="button" aria-expanded="false" aria-controls="collapseBobotTahfidz">
                        <i class="ri-settings-3-line me-1"></i> Pengaturan NR Final
                    </a>
                    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $ab->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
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
                        <a href="#rekap-tahfidz" class="btn btn-outline-primary"><i class="ri-table-line me-1"></i>Rekap Nilai</a>
                    </div>
                </div>

                @if($isRosterMode)
                    <div class="mx-3 mt-3">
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
                        <div class="mx-3 mt-3">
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

                    <form id="form-nilai" method="POST" action="{{ route('user.schools.guru-mapel.w3.store', ['userId' => $userId, 'adminBookId' => $ab->id]) }}">
                        @csrf
                        <input type="hidden" name="tahfidz_group_id" value="{{ $group?->id }}">
                        @php $autosaveUrl = route('user.schools.guru-mapel.autosave', ['userId' => $userId, 'adminBookId' => $ab->id]); @endphp

                        <div class="table-responsive nilai-scroll mx-3 my-3">
                            <div class="small text-muted mb-2">
                                <i class="ri-information-line me-1"></i>
                                <strong>Bobot Nilai Rapor:</strong>
                                @foreach(\App\Services\TahfidzGradebookCalculator::KEYS as $key)
                                    @if((float) ($weights[$key] ?? 0) > 0)
                                        {{ strtoupper($key) }} {{ rtrim(rtrim(number_format((float) $weights[$key], 2, '.', ''), '0'), '.') }}%@if(! $loop->last) · @endif
                                    @endif
                                @endforeach
                                <span class="ms-1">— total 100%</span>
                            </div>
                            <table id="tahfidz-table" class="table table-bordered table-hover align-middle mb-0 js-tools-table">
                                <thead class="table-light">
                                    <tr>
                                        <th rowspan="2" style="vertical-align:middle;text-align:center;width:50px;">#</th>
                                        <th rowspan="2" style="vertical-align:middle;text-align:center;width:90px;">NIS</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:200px;">Nama Siswa</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">NPT</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Ziyadah</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Rabt</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Tikrar</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">STS</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">SAS</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:75px;text-align:center;">Nilai Rapor<br>STS</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:75px;text-align:center;">Nilai Rapor<br>SAS</th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:85px;text-align:center;">Total Hafalan<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">halaman</small></th>
                                        <th rowspan="2" style="vertical-align:middle;min-width:95px;text-align:center;">KKM<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $kkm !== null ? rtrim(rtrim(number_format((float) $kkm, 2, '.', ''), '0'), '.') : 'belum diatur' }}</small></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($rows as $i => $row)
                                        @php
                                            $score = $row['score'];
                                            $sid = $row['member']['student_id'];
                                            $auto = $row['auto'];
                                            $locked = $ab->isPublished() && ! $ab->auto_publish;

                                            // Angka rapor ditampilkan dari nilai tersimpan;
                                            // bila belum pernah disimpan, dihitung dari kolom
                                            // saat ini agar guru langsung melihat hasilnya.
                                            $calc = app(\App\Services\TahfidzGradebookCalculator::class);
                                            $rowVals = [];
                                            foreach (\App\Services\TahfidzGradebookCalculator::KEYS as $k) {
                                                $rowVals[$k] = $score?->{$k} ?? ($auto[$k] ?? null);
                                            }
                                            $raporSts = $score?->rapor_sts ?? $calc->raporSts($rowVals, $weights);
                                            $raporSas = $score?->rapor_sas ?? $calc->raporSas($rowVals, $weights);
                                            $rowKkm = $score?->kkm ?? $kkm;
                                            $status = $score?->status_lulus ?? $calc->statusFor($raporSts, $rowKkm);
                                            $totalHafalan = $score?->total_hafalan;
                                        @endphp
                                        <tr>
                                            <td class="text-center fw-bold text-muted">{{ $i + 1 }}</td>
                                            <td class="text-muted text-center"><code>{{ $row['member']['nis'] ?? '-' }}</code></td>
                                            <td><span>{{ mb_strtoupper($row['member']['name']) }}</span></td>
                                            @foreach(\App\Services\TahfidzGradebookCalculator::KEYS as $key)
                                                @php
                                                    $val = $score?->{$key};
                                                    $isAuto = false;
                                                    if ($val === null && in_array($key, ['npt', 'tikrar'], true)) {
                                                        $val = $auto[$key] ?? null;
                                                        $isAuto = $val !== null;
                                                    }
                                                @endphp
                                                <td>
                                                    <input type="number" name="scores[{{ $sid }}][{{ $key }}]"
                                                           value="{{ $val !== null ? rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.') : '' }}"
                                                           min="0" max="100" step="0.01" placeholder="---"
                                                           data-student="{{ $sid }}" data-key="{{ $key }}"
                                                           class="input-tahfidz{{ $isAuto ? ' auto-value' : '' }}"
                                                           {{ $locked ? 'readonly' : '' }}
                                                           style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;{{ $isAuto ? 'font-style:italic;color:#6c757d;' : '' }}">
                                                </td>
                                            @endforeach
                                            <td class="bg-light text-center fw-bold" style="font-style:italic;color:#0d6efd;">
                                                <span id="rsts-{{ $sid }}">{{ $raporSts !== null ? number_format((float) $raporSts, 2) : '-' }}</span>
                                            </td>
                                            <td class="bg-light text-center fw-bold" style="font-style:italic;color:#0d6efd;">
                                                <span id="rsas-{{ $sid }}">{{ $raporSas !== null ? number_format((float) $raporSas, 2) : '-' }}</span>
                                            </td>
                                            <td class="text-center">
                                                <input type="number" name="scores[{{ $sid }}][total_hafalan]"
                                                       value="{{ $totalHafalan !== null ? rtrim(rtrim(number_format((float) $totalHafalan, 2, '.', ''), '0'), '.') : '' }}"
                                                       min="0" step="0.5" placeholder="---"
                                                       data-student="{{ $sid }}" data-key="total_hafalan"
                                                       class="input-hafalan" {{ $locked ? 'readonly' : '' }}
                                                       style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;">
                                            </td>
                                            <td class="text-center">
                                                @php
                                                    $badge = match ($status) {
                                                        'lulus' => 'bg-success-subtle text-success',
                                                        'tidak_lulus' => 'bg-danger-subtle text-danger',
                                                        default => 'bg-secondary-subtle text-secondary',
                                                    };
                                                    $label = match ($status) {
                                                        'lulus' => 'Lulus',
                                                        'tidak_lulus' => 'Tidak Lulus',
                                                        default => '—',
                                                    };
                                                @endphp
                                                <span class="badge {{ $badge }}" id="kkm-{{ $sid }}">{{ $label }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="12" class="text-center text-muted py-3">Belum ada santri aktif di rombel ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer border-top-dashed bg-light">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span class="text-muted" style="font-size:.75rem;">
                                    NPT &amp; Tikrar dapat diisi manual atau otomatis &bull; Nilai Rapor STS = rata-rata berbobot tanpa SAS &bull; Nilai Rapor SAS = rata-rata berbobot seluruh komponen termasuk SAS &bull; KKM = Lulus bila Nilai Rapor STS &ge; KKM
                                </span>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span id="save-status" class="text-muted" style="font-size:.8rem;"></span>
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

        {{-- Rekap tujuh tabel tahfidz — satu tempat dengan tabel isian --}}
        <div class="col-12">
            @include('nilai-guru.partials.rekap-tahfidz', [
                'rekap' => $rekap,
                'legerWeights' => $legerWeights,
                'legerKkm' => $legerKkm,
            ])
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header"><h6 class="mb-0"><i class="ri-help-line me-1 text-secondary"></i> Petunjuk Pengisian</h6></div>
                <div class="card-body" style="font-size:.75rem;">
                    <ol class="mb-0 ps-3">
                        <li class="mb-2">Isi <strong>NPT, Ziyadah, Rabt, Tikrar, STS,</strong> dan <strong>SAS</strong> untuk setiap santri (0–100).</li>
                        <li class="mb-2"><strong>NPT</strong> dan <strong>Tikrar</strong> otomatis terisi dari target hafalan dan setoran halaqah (tampil miring), tetapi tetap boleh diubah manual.</li>
                        <li class="mb-2"><strong>Nilai Rapor STS</strong> = rata-rata berbobot kolom NPT, Ziyadah, Rabt, Tikrar, dan STS (tanpa SAS), dibagi total bobot kolom yang terisi.</li>
                        <li class="mb-2"><strong>Nilai Rapor SAS</strong> = rata-rata berbobot seluruh komponen (termasuk SAS) dengan bobot yang sama. <strong>Total Hafalan</strong> = jumlah halaman ziyadah yang lulus.</li>
                        <li class="mb-2"><strong>KKM</strong> menampilkan <strong>Lulus</strong> bila Nilai Rapor STS &ge; KKM mapel, dan <strong>Tidak Lulus</strong> bila di bawahnya. KKM diatur di KKTP mapel, bukan di halaman ini.</li>
                        <li class="mb-2">Tempel (<kbd>Ctrl</kbd>+<kbd>V</kbd>) satu kolom atau matriks dari Excel mulai dari sel yang dipilih — sel terisi ke bawah/ke samping sesuai posisinya.</li>
                        <li class="mb-2"><kbd>Ctrl</kbd>+<kbd>Z</kbd> membatalkan perubahan terakhir, <kbd>Ctrl</kbd>+<kbd>Shift</kbd>+<kbd>Z</kbd> mengulanginya. Klik judul kolom untuk mengurutkan, kotak cari untuk menyaring santri.</li>
                        <li>Klik <strong>Simpan Nilai</strong> atau biarkan tersimpan otomatis (autosave) saat berpindah sel.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <style>
    .nilai-scroll { max-height: 72vh; overflow: auto; }
    </style>

    @include('nilai-guru.partials.table-tools')
@endsection

@push('scripts')
<script>
(function () {
    var weights = @json($weights);
    var table = document.getElementById('tahfidz-table');
    if (!table) return;

    var statusEl = document.getElementById('save-status');
    var dotEl = document.getElementById('autosave-dot');
    var textEl = document.getElementById('autosave-text');
    var form = document.getElementById('form-nilai');
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    var debounceTimer = null;
    var saveInFlight = false;
    var DEBOUNCE_MS = 1500;

    function setIndicator(dotColor, text) {
        if (!dotEl || !textEl) return;
        dotEl.className = 'rounded-circle ' + dotColor;
        textEl.textContent = text;
    }

    function showSuccess() {
        var time = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        setIndicator('bg-success', 'Tersimpan otomatis ' + time);
        if (statusEl) statusEl.textContent = '';
        window.setTimeout(function () { setIndicator('bg-secondary', 'Menunggu perubahan…'); }, 3000);
    }

    function showError(msg) {
        setIndicator('bg-danger', msg || 'Gagal menyimpan');
        if (statusEl) {
            statusEl.textContent = msg || 'Gagal menyimpan';
            statusEl.style.color = '#dc3545';
        }
        window.setTimeout(function () { setIndicator('bg-secondary', 'Menunggu perubahan…'); }, 4000);
    }

    // ── Nilai Rapor STS / SAS + status KKM (sama dengan kalkulator server) ──
    var KKM = @json($kkm);

    function hitungRapor(row) {
        var sumSts = 0, wsumSts = 0, sumSas = 0, wsumSas = 0;

        row.querySelectorAll('.input-tahfidz').forEach(function (input) {
            var key = input.dataset.key;
            var raw = input.value.trim();
            var v = raw === '' ? NaN : parseFloat(raw);
            var wt = parseFloat(weights[key] || 0);

            if (isNaN(v) || wt <= 0) return;

            // Rapor STS: semua komponen kecuali SAS.
            if (key !== 'sas') {
                sumSts += v * wt;
                wsumSts += wt;
            }

            // Rapor SAS: semua komponen termasuk SAS (bobot penuh).
            sumSas += v * wt;
            wsumSas += wt;
        });

        return {
            sts: wsumSts > 0 ? Math.round((sumSts / wsumSts) * 100) / 100 : null,
            sas: wsumSas > 0 ? Math.round((sumSas / wsumSas) * 100) / 100 : null,
        };
    }

    function refreshRow(row) {
        var inp = row.querySelector('.input-tahfidz');
        if (!inp) return;
        var sid = inp.dataset.student;
        var rapor = hitungRapor(row);

        var stsEl = document.getElementById('rsts-' + sid);
        if (stsEl) stsEl.textContent = rapor.sts !== null ? rapor.sts.toFixed(2) : '-';

        var sasEl = document.getElementById('rsas-' + sid);
        if (sasEl) sasEl.textContent = rapor.sas !== null ? rapor.sas.toFixed(2) : '-';

        var kkmEl = document.getElementById('kkm-' + sid);
        if (kkmEl) {
            var lulus = rapor.sts !== null && KKM !== null && rapor.sts >= parseFloat(KKM);
            var belum = rapor.sts === null || KKM === null;
            kkmEl.textContent = belum ? '—' : (lulus ? 'Lulus' : 'Tidak Lulus');
            kkmEl.className = 'badge ' + (belum ? 'bg-secondary-subtle text-secondary'
                : (lulus ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'));
        }

        // total_hafalan dihitung server; kirim ikut agar tersimpan.
    }

    function refreshAll() {
        table.querySelectorAll('tbody tr').forEach(function (row) {
            if (row.querySelector('.input-tahfidz')) refreshRow(row);
        });
    }

    table.addEventListener('input', function (e) {
        var input = e.target;

        // Total Hafalan: simpan tanpa mengubah angka rapor.
        if (input.classList && input.classList.contains('input-hafalan')) {
            triggerSave();
            return;
        }

        if (!input.classList.contains('input-tahfidz')) return;
        // Nilai otomatis menjadi isian manual begitu guru mengetik.
        input.classList.remove('auto-value');
        input.style.fontStyle = '';
        input.style.color = '';
        refreshRow(input.closest('tr'));
        triggerSave();
    });

    table.addEventListener('focusin', function (e) {
        var input = e.target;
        if (input.classList.contains('input-tahfidz') && input.classList.contains('auto-value')) {
            input.select();
        }
    });

    // ── Autosave (debounced) ──
    function doSave() {
        if (!form || saveInFlight) return;
        saveInFlight = true;
        setIndicator('bg-warning', 'Menyimpan…');
        if (statusEl) { statusEl.textContent = ''; statusEl.style.color = '#0d6efd'; }

        var formData = new FormData(form);
        formData.append('type', 'tahfidz');

        fetch(@json($autosaveUrl), {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData,
        })
        .then(function (res) {
            saveInFlight = false;
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (data) {
            if (!data.saved) {
                showError(data.message);
                return;
            }
            if (data.saved_rows) {
                data.saved_rows.forEach(function (row) {
                    var sts = document.getElementById('rsts-' + row.student_id);
                    if (sts) sts.textContent = (row.rapor_sts !== null && row.rapor_sts !== undefined)
                        ? Number(row.rapor_sts).toFixed(2) : '-';

                    var sas = document.getElementById('rsas-' + row.student_id);
                    if (sas) sas.textContent = (row.rapor_sas !== null && row.rapor_sas !== undefined)
                        ? Number(row.rapor_sas).toFixed(2) : '-';

                    var kkm = document.getElementById('kkm-' + row.student_id);
                    if (kkm) {
                        if (!row.status_lulus) {
                            kkm.textContent = '—';
                            kkm.className = 'badge bg-secondary-subtle text-secondary';
                        } else {
                            var lulus = row.status_lulus === 'lulus';
                            kkm.textContent = lulus ? 'Lulus' : 'Tidak Lulus';
                            kkm.className = 'badge ' + (lulus ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger');
                        }
                    }
                });
            }
            showSuccess();
        })
        .catch(function () {
            saveInFlight = false;
            showError();
        });
    }

    function triggerSave() {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(doSave, DEBOUNCE_MS);
    }

    refreshAll();

    // ── Auto publish toggle ──
    var autoPublishToggle = document.getElementById('autoPublishToggle');
    if (autoPublishToggle) {
        autoPublishToggle.addEventListener('change', function () {
            var target = this.checked;
            this.disabled = true;
            fetch(@json(route('user.schools.guru-mapel.w3.publish-mode', ['userId' => $userId, 'adminBookId' => $ab->id])), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ auto_publish: target ? 1 : 0 }),
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data.success) throw new Error(data.message || 'Gagal mengubah mode publikasi.');
                window.location.reload();
            })
            .catch(function (error) {
                autoPublishToggle.checked = !target;
                autoPublishToggle.disabled = false;
                alert(error.message || 'Gagal mengubah mode publikasi.');
            });
        });
    }
})();
</script>
@endpush

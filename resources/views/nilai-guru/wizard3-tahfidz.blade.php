@extends('layouts.master')
@section('title') Nilai Tahfidz @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Nilai Tahfidz @endslot
        @slot('title') Nilai Tahfidz @endslot
    @endcomponent

    @if($isArsip ?? false)
        <div class="alert alert-secondary d-flex align-items-center gap-2 mb-3">
            <i class="ri-archive-line fs-5"></i>
            <div class="small">
                <strong>Buku arsip (tahun ajaran {{ $book['adminBook']->academicYear->name ?? 'lalu' }}).</strong>
                Nilai hanya dapat dilihat. Perubahan sudah tidak dapat disimpan karena tahun ajarannya
                telah berakhir.
            </div>
        </div>
    @endif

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
                        @include('nilai-guru.partials.identitas-halaqah', ['adminBook' => $ab])
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($ab->semester) }}</span>
                        <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $ab->academicYear->name ?? '-' }}</span>
                        @if($canEditScores)
                            <span id="autosave-indicator" class="badge bg-light text-primary border d-flex align-items-center gap-1" style="font-size:.75rem;">
                                <span id="autosave-dot" class="rounded-circle bg-secondary" style="width:8px;height:8px;display:inline-block;"></span>
                                <span id="autosave-text">Menunggu perubahan…</span>
                            </span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary">Hanya lihat</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    <a class="btn btn-sm btn-light border" href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId]) }}">
                        <i class="ri-book-open-line me-1"></i>Semua buku
                    </a>
                    @if($canEditScores && ! ($book['departmentBook'] ?? false))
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
                    @endif
                    <a class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" href="#collapseBobotTahfidz" role="button" aria-expanded="false" aria-controls="collapseBobotTahfidz">
                        <i class="ri-settings-3-line me-1"></i> Pengaturan NR Final
                    </a>
                    @unless($book['departmentBook'] ?? false)
                        <a href="{{ route('user.schools.guru-mapel.export', ['userId' => $userId, 'adminBookId' => $ab->id, 'group_id' => $group?->id]) }}"
                           class="btn btn-outline-secondary btn-sm"
                           title="Unduh seluruh tab Buku Nilai sebagai sheet Excel">
                            <i class="ri-file-excel-2-line me-1"></i> Export Excel
                        </a>
                        @if(! $group && $books->count() > 1)
                            <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                                @foreach($books as $b)
                                    <option value="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $ab->id ? 'selected' : '' }}>
                                        {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                    @endunless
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

    @php
        // Satu kartu untuk semua nilai tahfidz: tabel isian (Rekap Nilai) dan
        // tujuh tabel rekap adalah tab dari kartu yang sama, sehingga halaman
        // tidak memanjang ke bawah.
        $rekapTabAktif = (string) request('tab', 'rekap') ?: 'rekap';
    @endphp

    <div class="card mt-3">
        <div class="card-header border-bottom-dashed py-2 d-flex flex-wrap align-items-center gap-2">
            <div class="d-flex gap-1 flex-wrap">
                <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $ab->id, 'group_id' => $group?->id, 'guru' => $guruKoordinator]) }}" class="btn btn-outline-secondary">{{ $isRosterMode ? 'Presensi Rombel' : 'Presensi Halaqah' }}</a>
                @unless($book['departmentBook'] ?? false)
                    <a href="{{ route('user.schools.guru-mapel.w2', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
                @endunless
                <a href="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $ab->id, 'group_id' => $group?->id, 'guru' => $guruKoordinator]) }}" class="btn btn-primary">Nilai Tahfidz</a>
                @unless($book['departmentBook'] ?? false)
                    <a href="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Penghargaan Akademik</a>
                    <a href="{{ route('user.schools.guru-mapel.w6', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary">Catatan Guru</a>
                    <a href="{{ route('user.schools.guru-mapel.cadangan', ['userId' => $userId, 'adminBookId' => $ab->id]) }}" class="btn btn-outline-secondary" title="Cadangan isi buku nilai">
                        <i class="ri-database-2-line me-1"></i> Cadangan Nilai
                    </a>
                @endunless
            </div>
            @include('partials.urutan-santri', [
                'urutanStudyGroupId' => $ab->study_group_id,
                'urutanUserId' => $userId,
                'urutanAktif' => $studentOrder ?? null,
                'urutanBolehSimpan' => $canManageStudentOrder ?? false,
                'urutanCatatan' => \App\Support\StudentOrder::label($studentOrder ?? \App\Support\StudentOrder::NIS),
            ])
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
                        <div class="fw-semibold">Belum ada halaqah yang dapat dibuka.</div>
                        <div class="small">
                            Periksa penugasan Anda bersama koordinator Tahfidz.
                        </div>
                    </div>
                </div>
            </div>
        @else
            @if($groups->count() > 1)
                <div class="mx-3 mt-3">
                    <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
                        <label class="form-label small mb-0"><i class="ri-filter-3-line me-1"></i>Halaqah</label>
                        @if($guruKoordinator)
                            <input type="hidden" name="guru" value="{{ $guruKoordinator }}">
                        @endif
                        <input type="hidden" name="tab" value="{{ $rekapTabAktif }}">
                        <select name="group_id" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            @foreach($groups as $row)
                                <option value="{{ $row['group']->id }}" {{ $group && $group->id === $row['group']->id ? 'selected' : '' }}>
                                    {{ $row['group']->name }} ({{ $row['member_count'] }} santri)
                                </option>
                            @endforeach
                        </select>
                        <span class="text-muted small">Nilai mengikuti anggota aktif halaqah terpilih.</span>
                    </form>
                </div>
            @endif

            @include('nilai-guru.partials.rekap-tahfidz', [
                'rekap' => $rekap,
                'legerWeights' => $legerWeights,
                'legerKkm' => $legerKkm,
                'tabAktif' => $rekapTabAktif,
            ])
        @endif
    </div>

    <div class="card mt-3">
        <div class="card-header"><h6 class="mb-0"><i class="ri-help-line me-1 text-secondary"></i> Petunjuk Pengisian</h6></div>
        <div class="card-body" style="font-size:.75rem;">
            <ol class="mb-0 ps-3">
                <li class="mb-2">Isi <strong>NPT, Ziyadah, Rabt, Tikrar,</strong> lalu <strong>STS</strong> dan <strong>SAS</strong> untuk setiap santri (0–100).</li>
                <li class="mb-2"><strong>NPT</strong> dan <strong>Tikrar</strong> otomatis terisi dari target hafalan dan setoran halaqah (tampil miring), tetapi tetap boleh diubah manual.</li>
                <li class="mb-2">Ziyadah, Rabt, dan Tikrar sudah bisa diisi sejak pekan pertama; <strong>STS</strong> dan <strong>SAS</strong> boleh dikosongkan sampai ujiannya berlangsung — nilai berjalan tetap dihitung dari komponen yang sudah terisi.</li>
                <li class="mb-2"><strong>Nilai Rapor STS</strong> = rata-rata berbobot NPT, Ziyadah, Rabt, Tikrar, dan STS (tanpa SAS). <strong>Nilai Rapor SAS</strong> = rata-rata berbobot seluruh komponen termasuk SAS.</li>
                <li class="mb-2"><strong>Total Hafalan</strong> = halaman ziyadah yang lulus; hafalan berlanjut dari semester sebelumnya, tidak mulai dari nol tiap semester.</li>
                <li class="mb-2"><strong>KKM</strong> menampilkan <strong>Lulus</strong> bila Nilai Rapor STS &ge; KKM mapel, dan <strong>Tidak Lulus</strong> bila di bawahnya. KKM diatur di KKTP mapel, bukan di halaman ini.</li>
                <li class="mb-2">Tempel (<kbd>Ctrl</kbd>+<kbd>V</kbd>) satu kolom atau matriks dari Excel mulai dari sel yang dipilih — sel terisi ke bawah/ke samping sesuai posisinya.</li>
                <li class="mb-2"><kbd>Ctrl</kbd>+<kbd>Z</kbd> membatalkan perubahan terakhir, <kbd>Ctrl</kbd>+<kbd>Shift</kbd>+<kbd>Z</kbd> mengulanginya. Klik judul kolom untuk mengurutkan, kotak cari untuk menyaring santri.</li>
                @if($canEditScores)
                    <li>Klik <strong>Simpan Nilai</strong> atau biarkan tersimpan otomatis saat berpindah sel.</li>
                @endif
            </ol>
        </div>
    </div>

    <style>
    .nilai-scroll { max-height: 72vh; overflow: auto; }
    </style>

    @include('nilai-guru.partials.table-tools')
    {{-- Partial peringatan "nilai belum tersimpan" dimiliki pekerjaan lain dan
     belum di-commit; jangan di-include agar halaman tidak gagal render. --}}
@if (view()->exists('partials.unsaved-changes-guard'))
    @include('partials.unsaved-changes-guard')
@endif
@endsection

@if($canEditScores)
@push('scripts')
<script>
    var NILAI_ROUNDING = @json($nilaiRounding ?? 'nearest');

    // Tampilan angka: mengikuti pembulatan sekolah; nol desimal berlebih dibuang.
    function fmtBuku(value, empty) {
        if (value === null || value === undefined || value === '' || isNaN(Number(value))) {
            return empty || '—';
        }
        var n = Number(value);
        // Terdekat = setengah ke atas (88,5 → 89), sama dengan server.
        if (NILAI_ROUNDING === 'nearest') return String(Math.floor(n + 0.5));
        if (NILAI_ROUNDING === 'up') return String(Math.ceil(n));
        let text = n.toFixed(2);
        if (text.indexOf('.') !== -1) {
            text = text.replace(/0+$/, '').replace(/\.$/, '');
        }
        return text;
    }
(function () {
    var weights = @json($weights);
    var table = document.getElementById('tahfidz-table');
    if (!table) return;

    var statusEl = document.getElementById('save-status');
    var dotEl = document.getElementById('autosave-dot');
    var textEl = document.getElementById('autosave-text');
    var form = document.getElementById('form-nilai');
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    var guard = window.UnsavedChangesGuard || null;
    var debounceTimer = null;
    var saveInFlight = false;
    var savePromise = null;
    var saveChain = Promise.resolve(true);
    var revision = 0;
    var savedRevision = 0;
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
        // Tetap merah sampai simpan berikutnya berhasil.
        setIndicator('bg-danger', 'Belum tersimpan');
        if (statusEl) {
            statusEl.textContent = msg || 'Gagal menyimpan';
            statusEl.style.color = '#dc3545';
        }
    }

    function markDirty() {
        revision++;
        if (guard) guard.markDirty('tahfidz');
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
        if (stsEl) stsEl.textContent = rapor.sts !== null ? fmtBuku(rapor.sts) : '-';

        var sasEl = document.getElementById('rsas-' + sid);
        if (sasEl) sasEl.textContent = rapor.sas !== null ? fmtBuku(rapor.sas) : '-';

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
            markDirty();
            triggerSave();
            return;
        }

        if (!input.classList.contains('input-tahfidz')) return;
        // Nilai otomatis menjadi isian manual begitu guru mengetik.
        input.classList.remove('auto-value');
        input.style.fontStyle = '';
        input.style.color = '';
        refreshRow(input.closest('tr'));
        markDirty();
        triggerSave();
    });

    table.addEventListener('focusin', function (e) {
        var input = e.target;
        if (input.classList.contains('input-tahfidz') && input.classList.contains('auto-value')) {
            input.select();
        }
    });

    // ── Autosave (debounced) ──
    function performSave() {
        saveInFlight = true;
        var sentRevision = revision;

        setIndicator('bg-warning', 'Menyimpan…');
        if (statusEl) { statusEl.textContent = ''; statusEl.style.color = '#0d6efd'; }

        var formData = new FormData(form);
        formData.append('type', 'tahfidz');

        savePromise = fetch(@json($autosaveUrl), {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData,
        })
        .then(function (res) {
            if (!res.ok) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    throw new Error((data && data.message) || ('HTTP ' + res.status));
                });
            }
            return res.json();
        })
        .then(function (data) {
            if (!data || data.saved !== true) {
                throw new Error((data && data.message) || 'Gagal menyimpan');
            }

            if (data.saved_rows) {
                data.saved_rows.forEach(function (row) {
                    var sts = document.getElementById('rsts-' + row.student_id);
                    if (sts) sts.textContent = (row.rapor_sts !== null && row.rapor_sts !== undefined)
                        ? fmtBuku(row.rapor_sts) : '-';

                    var sas = document.getElementById('rsas-' + row.student_id);
                    if (sas) sas.textContent = (row.rapor_sas !== null && row.rapor_sas !== undefined)
                        ? fmtBuku(row.rapor_sas) : '-';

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

            savedRevision = sentRevision;
            showSuccess();
            return true;
        })
        .catch(function (error) {
            showError(error && error.message ? error.message : 'Gagal menyimpan');
            return false;
        })
        .finally(function () {
            saveInFlight = false;
            savePromise = null;
        });

        saveChain = savePromise.then(function (ok) {
            if (!ok) {
                if (guard) guard.markDirty('tahfidz');
                return false;
            }

            if (revision === savedRevision) {
                if (guard) guard.markSaved('tahfidz');
                return true;
            }

            if (guard) guard.markDirty('tahfidz');
            return doSave();
        });

        return saveChain;
    }

    function doSave() {
        if (!form) return Promise.resolve(true);
        if (saveInFlight) return saveChain;
        return performSave();
    }

    function triggerSave() {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(doSave, DEBOUNCE_MS);
    }

    if (form) {
        // Tombol "Simpan Nilai" adalah simpan penuh, bukan navigasi.
        form.dataset.unsavedGuardAllow = '1';

        form.addEventListener('submit', function () {
            if (guard) guard.allowNavigation();
        });
    }

    if (guard) guard.register('tahfidz', doSave);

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
@endif

@extends('layouts.master')
@section('title') Penghargaan Akademik @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Penghargaan Akademik @endslot
        @slot('title') Penghargaan Akademik @endslot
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

    {{-- Info Buku (gaya kartu Jurnal) --}}
    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Penghargaan Akademik</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $book['adminBook']->subject->name ?? '-' }}</span>
                        <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas - {{ $book['adminBook']->studyGroup->name }}</span>
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($book['adminBook']->semester) }}</span>
                        <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $book['adminBook']->academicYear->name ?? '-' }}</span>
                        <span id="autosave-indicator" class="badge bg-light text-primary border d-flex align-items-center gap-1" style="font-size:.75rem;">
                            <span id="autosave-dot" class="rounded-circle bg-secondary" style="width:8px;height:8px;display:inline-block;"></span>
                            <span id="autosave-text">Menunggu perubahan…</span>
                        </span>
                    </div>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    <a href="{{ route('user.kurikulum.realisasi.index', ['userId' => $userId, 'academic_year_id' => $book['adminBook']->academic_year_id, 'semester' => $book['adminBook']->semester]) }}" class="btn btn-soft-primary btn-sm">
                        <i class="ri-line-chart-line me-1"></i> Realisasi
                    </a>
                    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $book['adminBook']->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <div class="card">
                <div class="card-header border-bottom-dashed py-2 d-flex flex-wrap align-items-center gap-2">
                    <div class="d-flex gap-1 flex-wrap">
                        <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Presensi Siswa</a>
                        <a href="{{ route('user.schools.guru-mapel.w2', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
                        <a href="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Nilai Sumatif</a>
                        <a href="{{ route('user.schools.guru-mapel.w4', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Asesmen Formatif</a>
                        <a href="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-primary">Penghargaan Akademik</a>
                        <a href="{{ route('user.schools.guru-mapel.w6', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Catatan Guru</a>
                    </div>
                    @include('partials.urutan-santri', [
                        'urutanStudyGroupId' => $book['adminBook']->study_group_id,
                        'urutanUserId' => $userId,
                        'urutanAktif' => $studentOrder ?? null,
                        'urutanBolehSimpan' => $canManageStudentOrder ?? false,
                        'urutanCatatan' => \App\Support\StudentOrder::label($studentOrder ?? \App\Support\StudentOrder::NIS),
                    ])
                </div>

                <form id="form-nilai" method="POST" action="{{ route('user.schools.guru-mapel.w5.store', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}">
                    @csrf
                    @php $autosaveUrl = route('user.schools.guru-mapel.autosave', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]); @endphp
                    <div class="table-responsive mx-3 my-3">
                        <table class="table table-bordered table-hover align-middle mb-0 js-tools-table" style="min-width:900px;">
                            <thead class="table-light">
                                <tr style="font-size:.80rem;">
                                    <th style="vertical-align:middle;width:40px;min-width:40px;text-align:center;">#</th>
                                    <th style="vertical-align:middle;width:70px;min-width:70px;text-align:center;">NIS</th>
                                    <th style="vertical-align:middle;min-width:160px;">Nama Siswa</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">Jujur</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">Disiplin</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">Peduli</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">Adab</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">Kehadiran</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">Keaktifan</th>
                                    <th style="vertical-align:middle;width:90px;min-width:90px;text-align:center;">NR Final</th>
                                    {{-- <th style="vertical-align:middle;min-width:150px;text-align:center;">Ket.</th> --}}
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($students as $i => $s)
                                @php $p = $penghargaanMap->get($s->student_id); @endphp
                                @php
                                    // NR Final otomatis mengikuti pembulatan sekolah;
                                    // angka tersimpan tetap apa adanya.
                                    $pOtomatis = $p?->nr_final_manual ? null : $p?->nr_final;
                                    $pTeks = $p?->nr_final_manual
                                        ? (float) $p->nr_final
                                        : ($pOtomatis !== null
                                            ? \App\Support\NilaiRounding::formatTrimmed((float) $pOtomatis, $nilaiRounding ?? \App\Support\NilaiRounding::NEAREST, 2, '')
                                            : '');
                                @endphp
                                <tr>
                                    <td class="text-center fw-bold text-muted" style="vertical-align:middle;">{{ $i + 1 }}</td>
                                    <td class="text-muted text-center"><code>{{ $s->student->nis ?? '-' }}</code></td>
<td><span class="">{{ mb_strtoupper($s->student->name) }}</span>                                    </td>
                                    <td><input type="number" name="penghargaan[{{ $s->student_id }}][jujur]" value="{{ $p->jujur ?? '' }}" min="0" max="100" placeholder="---" style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td><input type="number" name="penghargaan[{{ $s->student_id }}][disiplin]" value="{{ $p->disiplin ?? '' }}" min="0" max="100" placeholder="---" style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td><input type="number" name="penghargaan[{{ $s->student_id }}][peduli]" value="{{ $p->peduli ?? '' }}" min="0" max="100" placeholder="---" style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td><input type="number" name="penghargaan[{{ $s->student_id }}][adab]" value="{{ $p->adab ?? '' }}" min="0" max="100" placeholder="---" style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td><input type="number" name="penghargaan[{{ $s->student_id }}][kehadiran]" value="{{ $p->kehadiran ?? '' }}" min="0" max="100" placeholder="---" style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td><input type="number" name="penghargaan[{{ $s->student_id }}][keaktifan]" value="{{ $p->keaktifan ?? '' }}" min="0" max="100" placeholder="---" style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td class="bg-light text-center fw-bold" style="vertical-align:middle;font-style:italic;color:#0d6efd;">
                                        {{-- NR Final bisa ditimpa manual; kosong = otomatis. --}}
                                        <input type="number" id="nrf-{{ $s->student_id }}" data-student="{{ $s->student_id }}"
                                               name="penghargaan[{{ $s->student_id }}][nr_final]"
                                               value="{{ $pTeks }}"
                                               placeholder="—"
                                               data-otomatis="{{ $p?->nr_final_manual ? '' : $pTeks }}"                                               min="0" max="100" step="0.01"
                                               @class(['nr-final-input', 'nrf-copyable', 'nrf-otomatis' => ! $p?->nr_final_manual && $p?->nr_final !== null])
                                               title="NR Final manual — kosongkan untuk kembali otomatis (rata-rata komponen). Bisa ditempel dari Excel: klik sel lalu tekan Ctrl+V."
                                               style="width:100%;min-width:70px;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;font-style:italic;font-weight:700;color:#0d6efd;">
                                    </td>
                                    {{-- <td><input class="form-control form-control-sm" type="text" name="penghargaan[{{ $s->student_id }}][ket]" value="{{ $p->ket ?? '' }}" placeholder="---"></td> --}}
                                </tr>
                                @empty
                                <tr><td colspan="11" class="text-center text-muted py-3">Belum ada siswa.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer border-top-dashed bg-light">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted" style="font-size:.75rem;">NR Final = rata-rata komponen yang terisi; isian manual dipakai apa adanya &bull; Kosong = belum dinilai &bull; Salin satu kolom dari Excel, klik sel NR Final santri pertama, lalu Ctrl+V</span>
                            <div id="infoTempelNrf" class="small"></div>
                            <div class="d-flex align-items-center gap-2">
                                <span id="save-status" class="text-muted" style="font-size:.8rem;"></span>
                                <button type="submit" class="btn btn-primary">
                                    <i class="ri-save-line me-1"></i> Simpan Penghargaan
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header"><h6 class="mb-0"><i class="ri-help-line me-1 text-secondary"></i> Petunjuk Pengisian</h6></div>
                <div class="card-body" style="font-size:.75rem;">
                    <ol class="mb-0 ps-3">
                        <li class="mb-2">Isi skor <strong>Jujur</strong>, <strong>Disiplin</strong>, <strong>Peduli</strong>, <strong>Adab</strong>, <strong>Kehadiran</strong>, dan <strong>Keaktifan</strong> untuk setiap siswa (0–100).</li>
                        <li class="mb-2">Kolom <strong>NR Final</strong> dihitung otomatis; isi manual bila perlu dikoreksi. Bisa juga disalin dari Excel: salin satu kolom nilai, klik sel NR Final santri pertama, lalu <kbd>Ctrl</kbd>+<kbd>V</kbd>. <strong>Ket.</strong> bisa diisi manual.</li>
                        <li class="mb-2">Nilai kosong berarti <strong>belum dinilai</strong>.</li>
                        <li>Klik <strong>Simpan Penghargaan</strong> untuk menyimpan data.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
    @include('nilai-guru.partials.table-tools')
    {{-- Partial peringatan "nilai belum tersimpan" dimiliki pekerjaan lain dan
     belum di-commit; jangan di-include agar halaman tidak gagal render. --}}
@if (view()->exists('partials.unsaved-changes-guard'))
    @include('partials.unsaved-changes-guard')
@endif
@endsection

@push('scripts')
<style>
    /* NR Final otomatis tampil sebagai value (bisa disalin) dengan latar
       abu tipis, dibedakan dari koreksi manual guru. */
    .nrf-otomatis {
        background-color: #eef1f5 !important;
        color: #5a5f6e !important;
        cursor: text;
    }
</style>
<script>
(function() {
    const statusEl = document.getElementById('save-status');
    const dotEl = document.getElementById('autosave-dot');
    const textEl = document.getElementById('autosave-text');
    const form = document.getElementById('form-nilai');

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const guard = window.UnsavedChangesGuard || null;

    let debounceTimer = null;
    let saveInFlight = false;
    let savePromise = null;
    let saveChain = Promise.resolve(true);
    let revision = 0;
    let savedRevision = 0;
    const DEBOUNCE_MS = 1500;

    function setIndicator(dotColor, text) {
        dotEl.className = 'rounded-circle ' + dotColor;
        textEl.textContent = text;
    }

    function showSuccess() {
        const time = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        setIndicator('bg-success', 'Tersimpan otomatis ' + time);
        statusEl.textContent = '';
        setTimeout(() => setIndicator('bg-secondary', 'Menunggu perubahan…'), 3000);
    }

    function showError(msg) {
        // Tetap merah sampai simpan berikutnya berhasil.
        setIndicator('bg-danger', 'Belum tersimpan');
        statusEl.textContent = msg || 'Gagal menyimpan';
        statusEl.style.color = '#dc3545';
    }

    function markDirty() {
        revision++;
        if (guard) guard.markDirty('penghargaan');
    }

    // Update NR Final cell by student_id
    function updateNrFinalCell(studentId, value) {
        const el = document.getElementById('nrf-' + studentId);
        if (!el) return;
        const text = (value !== null && value !== undefined) ? String(value) : '';
        if (el.tagName === 'INPUT') {
            // NR Final otomatis tampil sebagai value; koreksi manual tidak
            // ditimpa, angka otomatis lama diganti hasil hitung terbaru.
            const lama = el.dataset.otomatis || '';
            const sekarang = String(el.value).trim();
            if (sekarang !== '' && sekarang !== lama) return;
            if (text === '') {
                el.value = '';
                el.dataset.otomatis = '';
                el.classList.remove('nrf-otomatis');
                return;
            }
            el.value = text;
            el.dataset.otomatis = text;
            el.classList.add('nrf-otomatis');
        } else {
            el.textContent = text;
        }
    }

    function performSave() {
        saveInFlight = true;
        const sentRevision = revision;

        setIndicator('bg-warning', 'Menyimpan…');
        statusEl.textContent = '';
        statusEl.style.color = '#0d6efd';

        const formData = new FormData(form);
        formData.append('type', 'penghargaan');

        savePromise = fetch('{{ $autosaveUrl }}', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData,
        })
        .then(res => {
            if (!res.ok) {
                return res.json().catch(() => ({})).then(data => {
                    throw new Error((data && data.message) || ('HTTP ' + res.status));
                });
            }
            return res.json();
        })
        .then(data => {
            if (!data || data.saved !== true) {
                throw new Error((data && data.message) || 'Gagal menyimpan');
            }

            if (!data.skipped && Array.isArray(data.saved_rows)) {
                data.saved_rows.forEach(function(row) {
                    if (row.nr_final !== undefined) {
                        updateNrFinalCell(row.student_id, row.nr_final);
                    }
                });
            }

            savedRevision = sentRevision;
            showSuccess();
            return true;
        })
        .catch(error => {
            showError(error && error.message ? error.message : 'Gagal menyimpan');
            return false;
        })
        .finally(() => {
            saveInFlight = false;
            savePromise = null;
        });

        saveChain = savePromise.then(ok => {
            if (!ok) {
                if (guard) guard.markDirty('penghargaan');
                return false;
            }

            if (revision === savedRevision) {
                if (guard) guard.markSaved('penghargaan');
                return true;
            }

            if (guard) guard.markDirty('penghargaan');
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
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(doSave, DEBOUNCE_MS);
    }

    if (form) {
        // Tombol "Simpan" adalah simpan penuh, bukan navigasi.
        form.dataset.unsavedGuardAllow = '1';

        form.querySelectorAll('input, select').forEach(function(el) {
            el.addEventListener('input', function () { markDirty(); triggerSave(); });
            el.addEventListener('change', function () { markDirty(); triggerSave(); });
        });

        form.addEventListener('submit', function () {
            if (guard) guard.allowNavigation();
        });
    }

    if (guard) guard.register('penghargaan', doSave);

    // ─── NR Final otomatis: dipakai hanya bila belum dikoreksi ─────
    selNrf.forEach(function (el) {
        el.addEventListener('paste', function () {
            setTimeout(function () { lepasOtomatis(el); }, 0);
        });

        // Ketikan baru tidak boleh tersambung dengan angka otomatis.
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === 'Tab') return;
            if ((el.dataset.otomatis || '') !== '' && String(el.value).trim() === el.dataset.otomatis) {
                el.value = '';
                el.classList.remove('nrf-otomatis');
            }
        });
    });

    // ─── Tempel kolom NR Final dari Excel ──────────────────────────
    // Satu angka per baris, mengalir ke bawah dari sel yang diklik.
    const selNrf = Array.from(document.querySelectorAll('input.nrf-copyable'));
    const infoNrf = document.getElementById('infoTempelNrf');

    function lepasOtomatis(el) {
        const lama = el.dataset.otomatis || '';
        const nilai = String(el.value).trim();
        if (nilai !== '' && nilai !== lama) {
            el.classList.remove('nrf-otomatis');
        }
    }

    function beriInfo(pesan, peringatan) {
        if (!infoNrf) return;
        infoNrf.className = 'small ' + (peringatan ? 'text-warning' : 'text-success');
        infoNrf.textContent = pesan;
        clearTimeout(beriInfo.timer);
        beriInfo.timer = setTimeout(function () { infoNrf.textContent = ''; }, 8000);
    }

    document.addEventListener('paste', function (e) {
        const target = e.target;
        if (!target || !target.classList || !target.classList.contains('nrf-copyable')) return;

        const teks = (e.clipboardData || window.clipboardData).getData('text');
        if (!teks || teks.indexOf('\n') === -1) return; // satu sel: tempel biasa

        e.preventDefault();

        const mulai = selNrf.indexOf(target);
        if (mulai === -1) return;

        const isi = teks.replace(/\r\n/g, '\n').replace(/\r/g, '\n')
            .split('\n').map(function (b) { return b.trim(); })
            .filter(function (b) { return b !== ''; });

        let terisi = 0, dilewati = 0, lebih = 0, terakhir = null;

        isi.forEach(function (teksSel, i) {
            const tujuan = selNrf[mulai + i];
            if (!tujuan) { lebih++; return; }

            const angka = teksSel.replace(',', '.');
            if (!/^\d+(\.\d+)?$/.test(angka) || Number(angka) > 100) { dilewati++; return; }

            tujuan.value = angka;
            tujuan.dispatchEvent(new Event('input', { bubbles: true }));
            terisi++;
            terakhir = tujuan;
        });

        if (terakhir) { terakhir.focus(); terakhir.blur(); }

        let pesan = terisi + ' nilai ditempel ke NR Final.';
        if (dilewati) pesan += ' ' + dilewati + ' dilewati karena bukan angka 0–100.';
        if (lebih) pesan += ' ' + lebih + ' baris tidak muat (sudah di santri terakhir).';
        beriInfo(pesan, dilewati > 0 || lebih > 0);
    });

    // Klik sel langsung menyeleksi angkanya agar mudah disalin ke Excel.
    document.addEventListener('focusin', function (e) {
        if (e.target.classList && e.target.classList.contains('nrf-copyable')) {
            e.target.select();
        }
    });
})();
</script>
@endpush
@extends('waka.master')
@section('title') Detail Ekstrakurikuler @endsection

@section('css')
    <link href="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" />
    <style>
        .badge-soft-success { background: #d1fae5; color: #065f46; }
        .badge-soft-danger  { background: #fee2e2; color: #991b1b; }
        .badge-soft-info    { background: #e0f2fe; color: #075985; }
    </style>
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Ekstrakurikuler @endslot
        @slot('li_2') <a href="{{ route('waka.ekstrakurikuler.index', ['userId' => auth()->user()->id]) }}">Daftar</a> @endslot
        @slot('title') {{ $ekskul->nama }} @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row">
        <div class="col-xl-5 mb-3">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Informasi Kegiatan</h5>
                    <a href="{{ route('waka.ekstrakurikuler.edit', [auth()->user()->id, $ekskul->id]) }}" class="btn btn-sm btn-warning"><i class="ri-edit-line"></i> Edit</a>
                </div>
                <div class="card-body">
                    <table class="table table-borderless mb-0">
                        <tr><th style="width:160px">Nama</th><td>{{ $ekskul->nama }}</td></tr>
                        <tr><th>Pembimbing</th><td>{{ $ekskul->gtk?->name ?? $ekskul->pembimbing ?? '-' }}</td></tr>
                        <tr><th>Hari / Jam</th><td>{{ $ekskul->hari ?? '-' }} {{ $ekskul->jam_mulai ? ' / '.$ekskul->jam_mulai.'–'.$ekskul->jam_selesai : '' }}</td></tr>
                        <tr><th>Lokasi</th><td>{{ $ekskul->lokasi ?? '-' }}</td></tr>
                        <tr><th>Periode</th><td>{{ $ekskul->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $ekskul->tanggal_selesai?->format('d/m/Y') ?? '-' }}</td></tr>
                        <tr><th>Kuota</th><td>{{ $ekskul->kuota ?? '-' }}</td></tr>
                        <tr><th>Status</th>
                            <td>
                                @if($ekskul->status === 'aktif')
                                    <span class="badge badge-soft-success">Aktif</span>
                                @else
                                    <span class="badge badge-soft-danger">Berhenti</span>
                                @endif
                            </td>
                        </tr>
                        <tr><th>Deskripsi</th><td>{!! nl2br(e($ekskul->deskripsi)) ?: '<span class="text-muted">-</span>' !!}</td></tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Anggota ({{ $anggota->count() }})</h5>
                    <button type="button" class="btn btn-sm btn-primary" onclick="openTarikModal()">
                        <i class="ri-user-add-line"></i> Tambah Anggota
                    </button>
                </div>
                <div class="card-body">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Santri</th>
                                <th>NISN</th>
                                <th>Tgl. Gabung</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($anggota as $i => $a)
                                <tr>
                                    <td>{{ $i+1 }}</td>
                                    <td>{{ $a->student?->name ?? '-' }}</td>
                                    <td>{{ $a->student?->nisn ?? '-' }}</td>
                                    <td>{{ $a->tanggal_bergabung?->format('d/m/Y') ?? '-' }}</td>
                                    <td>
                                        @if($a->status === 'aktif')
                                            <span class="badge badge-soft-success">Aktif</span>
                                        @elseif($a->status === 'lulus')
                                            <span class="badge badge-soft-info">Lulus</span>
                                        @else
                                            <span class="badge badge-soft-danger">Keluar</span>
                                        @endif
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-warning"
                                                onclick="editAnggota({{ $a->id }}, '{{ $a->tanggal_bergabung?->format('Y-m-d') }}', '{{ $a->tanggal_keluar?->format('Y-m-d') }}', '{{ $a->status }}', `{{ $a->keterangan }}`)">
                                            <i class="ri-edit-line"></i>
                                        </button>
                                        <form action="{{ route('waka.ekstrakurikuler.anggota.destroy', [auth()->user()->id, $a->id]) }}" method="POST" class="d-inline form-delete-anggota">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger btn-delete-anggota"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada anggota.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Tarik Santri: cari lalu pilih beberapa santri sekaligus --}}
    <div class="modal fade" id="tarikAnggotaModal" tabindex="-1" aria-labelledby="tarikAnggotaLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="tarikAnggotaLabel">
                        <i class="ri-user-add-line me-1"></i> Tarik Santri ke {{ $ekskul->nama }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="px-3 pt-3 pb-2 border-bottom bg-light-subtle">
                        <div class="row align-items-center g-2">
                            <div class="col-md-6">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text"><i class="ri-search-line"></i></span>
                                    <input type="text" id="tarikSearchInput" class="form-control"
                                           placeholder="Cari nama atau NISN..." autocomplete="off">
                                </div>
                            </div>
                            <div class="col-md-6 text-end">
                                <div class="form-check form-check-inline mb-0">
                                    <input class="form-check-input" type="checkbox" id="tarikSelectAll" onchange="tarikToggleAll(this)">
                                    <label class="form-check-label fw-semibold" for="tarikSelectAll">Pilih Semua</label>
                                </div>
                                <span id="tarikCountBadge" class="badge bg-success ms-1" style="display:none"></span>
                            </div>
                        </div>
                        <div class="row g-2 mt-1">
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Tanggal Bergabung</label>
                                <input type="date" id="tarikTanggal" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small mb-1">Keterangan (opsional)</label>
                                <input type="text" id="tarikKeterangan" class="form-control form-control-sm" placeholder="Mis. seleksi awal">
                            </div>
                        </div>
                    </div>

                    <div id="tarikList" class="list-group list-group-flush" style="max-height:380px;overflow-y:auto;"></div>

                    <div class="text-center text-muted py-5" id="tarikLoading">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <div class="mt-2">Memuat data...</div>
                    </div>

                    <div id="tarikEmpty" class="text-center text-muted py-5" style="display:none">
                        <i class="ri-user-follow-line fs-1 d-block mb-2"></i>
                        <p id="tarikEmptyMessage" class="mb-0">Tidak ada santri yang bisa ditarik.</p>
                    </div>

                    <div id="tarikError" class="text-center py-4" style="display:none">
                        <i class="ri-error-warning-line fs-1 text-danger d-block mb-2"></i>
                        <p class="text-danger mb-2" id="tarikErrorMessage">Gagal memuat data.</p>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="tarikLoad()">
                            <i class="ri-refresh-line me-1"></i> Coba Lagi
                        </button>
                    </div>
                </div>
                <div class="modal-footer">
                    <span id="tarikInfo" class="me-auto text-muted small"></span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" id="tarikSubmitBtn" disabled onclick="tarikSubmit()">
                        <i class="ri-add-line me-1"></i> Tambahkan
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit anggota modal --}}
    <div class="modal fade" id="editAnggotaModal" tabindex="-1">
        <div class="modal-dialog">
            <form id="form-edit-anggota" method="POST" autocomplete="off">
                @csrf @method('PUT')
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Keanggotaan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Tanggal Bergabung</label>
                            <input type="date" name="tanggal_bergabung" id="edit_tgl_gabung" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tanggal Keluar</label>
                            <input type="date" name="tanggal_keluar" id="edit_tgl_keluar" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Status <span class="text-danger">*</span></label>
                            <select name="status" id="edit_status" class="form-select" required>
                                <option value="aktif">Aktif</option>
                                <option value="keluar">Keluar</option>
                                <option value="lulus">Lulus</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Keterangan</label>
                            <textarea name="keterangan" id="edit_keterangan" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary"><i class="ri-save-line"></i> Simpan Perubahan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('script')
    <script src="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.js') }}"></script>
    <script>
        document.querySelectorAll('.btn-delete-anggota').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const form = this.closest('form');
                Swal.fire({ title: 'Hapus anggota ini?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, hapus' })
                    .then((r) => { if (r.isConfirmed) form.submit(); });
            });
        });

        function editAnggota(id, tglGabung, tglKeluar, status, keterangan) {
            const base = "{{ route('waka.ekstrakurikuler.anggota.update', ['userId'=>auth()->user()->id, 'ekstrakurikuler'=>$ekskul->id, 'id'=>':id']) }}";
            document.getElementById('form-edit-anggota').action = base.replace(':id', id);
            document.getElementById('edit_tgl_gabung').value = tglGabung || '';
            document.getElementById('edit_tgl_keluar').value = tglKeluar || '';
            document.getElementById('edit_status').value = status;
            document.getElementById('edit_keterangan').value = keterangan || '';
            new bootstrap.Modal(document.getElementById('editAnggotaModal')).show();
        }

        /* ─── Tarik Santri ───────────────────────────────────────────
           Daftar dimuat sekali, pencarian dilakukan di browser sehingga
           memilih beberapa santri tidak memuat ulang tiap ketikan. */
        const TARIK_URL_LIST = "{{ route('waka.ekstrakurikuler.anggota.tersedia', [auth()->user()->id, $ekskul->id]) }}";
        const TARIK_URL_SAVE = "{{ route('waka.ekstrakurikuler.anggota.massal', [auth()->user()->id, $ekskul->id]) }}";
        const TARIK_CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

        let tarikAll = [];
        let tarikShown = [];
        let tarikSelected = new Set();
        let tarikTimer = null;

        function tarikEsc(v) {
            return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        }

        function openTarikModal() {
            tarikAll = [];
            tarikShown = [];
            tarikSelected = new Set();
            document.getElementById('tarikSearchInput').value = '';
            document.getElementById('tarikSelectAll').checked = false;
            document.getElementById('tarikKeterangan').value = '';
            document.getElementById('tarikTanggal').value = '{{ date('Y-m-d') }}';
            tarikState('loading');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('tarikAnggotaModal')).show();
            tarikLoad();
        }

        function tarikState(state) {
            document.getElementById('tarikList').style.display    = state === 'list'    ? '' : 'none';
            document.getElementById('tarikLoading').style.display = state === 'loading' ? '' : 'none';
            document.getElementById('tarikEmpty').style.display   = state === 'empty'   ? '' : 'none';
            document.getElementById('tarikError').style.display   = state === 'error'   ? '' : 'none';
        }

        async function tarikLoad() {
            tarikState('loading');
            try {
                const res = await fetch(TARIK_URL_LIST, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) throw new Error('Server error: ' + res.status);
                const json = await res.json();
                tarikAll = json.data || [];
                tarikShown = [...tarikAll];
                tarikRender();
            } catch (err) {
                document.getElementById('tarikErrorMessage').textContent = 'Gagal memuat data: ' + err.message;
                tarikState('error');
            }
        }

        function tarikRender() {
            if (!tarikShown.length) {
                document.getElementById('tarikEmptyMessage').textContent = tarikAll.length === 0
                    ? 'Semua santri satuan pendidikan ini sudah menjadi anggota aktif.'
                    : 'Tidak ada hasil pencarian.';
                tarikState('empty');
                tarikUpdateUi();
                return;
            }
            tarikState('list');

            document.getElementById('tarikList').innerHTML = tarikShown.map(r => {
                const g = (r.gender === 'P')
                    ? '<span class="badge bg-danger-subtle text-danger">P</span>'
                    : '<span class="badge bg-primary-subtle text-primary">L</span>';
                return `<div class="list-group-item d-flex align-items-center gap-2 py-2">
                    <input class="form-check-input tarik-cb flex-shrink-0" type="checkbox" value="${r.id}"
                           id="tarik-cb-${r.id}" ${tarikSelected.has(r.id) ? 'checked' : ''}
                           onchange="tarikToggle('${r.id}', this.checked)">
                    <label class="form-check-label flex-grow-1" for="tarik-cb-${r.id}" style="cursor:pointer">
                        <strong>${tarikEsc(r.student_name)}</strong>
                        <span class="text-muted ms-2">${tarikEsc(r.class_name)} · NISN: ${tarikEsc(r.nisn)}</span>
                    </label>
                    ${g}
                </div>`;
            }).join('');

            tarikUpdateUi();
        }

        function tarikToggle(id, checked) {
            if (checked) { tarikSelected.add(id); } else { tarikSelected.delete(id); }
            if (!checked) document.getElementById('tarikSelectAll').checked = false;
            tarikUpdateUi();
        }

        function tarikToggleAll(el) {
            // Hanya baris yang sedang tampil (hasil pencarian) yang diikutkan.
            tarikShown.forEach(r => el.checked ? tarikSelected.add(r.id) : tarikSelected.delete(r.id));
            document.querySelectorAll('.tarik-cb').forEach(cb => { cb.checked = el.checked; });
            tarikUpdateUi();
        }

        function tarikUpdateUi() {
            const n = tarikSelected.size;
            const btn = document.getElementById('tarikSubmitBtn');
            const badge = document.getElementById('tarikCountBadge');
            const info = document.getElementById('tarikInfo');

            btn.disabled = n === 0;
            btn.innerHTML = n > 0
                ? `<i class="ri-add-line me-1"></i> Tambahkan ${n} Santri`
                : '<i class="ri-add-line me-1"></i> Tambahkan';
            badge.style.display = n > 0 ? '' : 'none';
            badge.textContent = n > 0 ? n : '';
            info.textContent = n > 0
                ? `${n} santri dipilih dari ${tarikShown.length} yang ditampilkan`
                : '';
        }

        async function tarikSubmit() {
            if (tarikSelected.size === 0) return;
            const btn = document.getElementById('tarikSubmitBtn');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

            try {
                const res = await fetch(TARIK_URL_SAVE, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': TARIK_CSRF,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        student_ids: Array.from(tarikSelected),
                        tanggal_bergabung: document.getElementById('tarikTanggal').value || null,
                        keterangan: document.getElementById('tarikKeterangan').value || null,
                    }),
                });
                const json = await res.json();

                if (res.ok && json.success) {
                    bootstrap.Modal.getInstance(document.getElementById('tarikAnggotaModal'))?.hide();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'success', title: 'Berhasil', text: json.message, timer: 1800, showConfirmButton: false });
                    }
                    setTimeout(() => location.reload(), 900);
                } else {
                    const msg = json.message || Object.values(json.errors || {}).flat().join(' ') || 'Gagal menambahkan anggota.';
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
                    } else {
                        alert(msg);
                    }
                    btn.disabled = false;
                    tarikUpdateUi();
                }
            } catch (err) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Terjadi kesalahan: ' + err.message });
                } else {
                    alert('Terjadi kesalahan: ' + err.message);
                }
                btn.disabled = false;
                tarikUpdateUi();
            }
        }

        document.getElementById('tarikSearchInput')?.addEventListener('input', function () {
            clearTimeout(tarikTimer);
            const q = this.value.trim().toLowerCase();
            tarikTimer = setTimeout(() => {
                tarikShown = q === ''
                    ? [...tarikAll]
                    : tarikAll.filter(r =>
                        String(r.student_name || '').toLowerCase().includes(q) ||
                        String(r.nisn || '').toLowerCase().includes(q) ||
                        String(r.nis || '').toLowerCase().includes(q) ||
                        String(r.class_name || '').toLowerCase().includes(q));
                tarikRender();
            }, 180);
        });
    </script>
@endsection
@extends('waka.master')
@section('title') Detail Ekstrakurikuler @endsection

@section('css')
    <link href="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" />
    <style>
        .ekskul-page { --navy: #00416c; --navy-2: #005981; --line: #e6ecf2; }

        /* ── Header ─────────────────────────────────────────── */
        .ekskul-hero {
            background: linear-gradient(120deg, #00416c 0%, #005981 62%, #0a6f96 100%);
            border-radius: 14px; color: #fff; padding: 22px 24px;
            position: relative; overflow: hidden;
        }
        .ekskul-hero::after {
            content: ""; position: absolute; right: -60px; top: -70px;
            width: 240px; height: 240px; border-radius: 50%;
            background: rgba(255, 255, 255, .07);
        }
        .ekskul-hero .hero-title { font-size: 1.35rem; font-weight: 600; margin: 0; color: #fff !important; }
        .ekskul-hero .hero-meta { font-size: .82rem; opacity: .82; color: #fff; }
        .ekskul-hero .hero-chip {
            display: inline-flex; align-items: center; gap: 6px;
            background: rgba(255, 255, 255, .14); border-radius: 999px;
            padding: 4px 11px; font-size: .76rem; font-weight: 500;
        }
        .ekskul-hero .btn-hero {
            background: #ffae01; border: 0; color: #3a2a00; font-weight: 600;
        }
        .ekskul-hero .btn-hero:hover { background: #f0a200; color: #3a2a00; }
        .ekskul-hero .btn-hero-ghost {
            background: rgba(255, 255, 255, .12); border: 1px solid rgba(255, 255, 255, .35);
            color: #fff;
        }
        .ekskul-hero .btn-hero-ghost:hover { background: rgba(255, 255, 255, .22); color: #fff; }

        /* ── Stat tiles ─────────────────────────────────────── */
        .stat-tile {
            background: #fff; border: 1px solid var(--line); border-radius: 12px;
            padding: 14px 16px; height: 100%;
        }
        .stat-tile .stat-label { font-size: .74rem; color: #6b7a89; margin-bottom: 2px; }
        .stat-tile .stat-value {
            font-size: 1.5rem; font-weight: 600; color: var(--navy);
            line-height: 1.2; font-variant-numeric: tabular-nums;
        }
        .stat-tile .stat-icon {
            width: 38px; height: 38px; border-radius: 10px; display: grid;
            place-items: center; font-size: 1.05rem; background: #eef4f9; color: var(--navy);
        }

        /* ── Cards ──────────────────────────────────────────── */
        .ekskul-page .card { border: 1px solid var(--line); border-radius: 12px; box-shadow: none; }
        .ekskul-page .card-header { border-bottom: 1px solid var(--line); background: #fff; border-radius: 12px 12px 0 0; }
        .info-row { display: flex; gap: 10px; padding: 9px 0; border-bottom: 1px dashed #eef1f5; }
        .info-row:last-child { border-bottom: 0; }
        .info-row .info-k { flex: 0 0 118px; color: #6b7a89; font-size: .82rem; }
        .info-row .info-v { flex: 1; font-size: .87rem; color: #1f2d3a; font-weight: 500; }

        /* ── Member list ────────────────────────────────────── */
        .member-toolbar {
            display: flex; flex-wrap: wrap; gap: 8px; align-items: center;
            padding: 12px 16px; border-bottom: 1px solid var(--line); background: #fafcfd;
        }
        .member-search { position: relative; flex: 1 1 220px; min-width: 180px; }
        .member-search .ri-search-line {
            position: absolute; left: 11px; top: 50%; transform: translateY(-50%);
            color: #8a98a6; font-size: .95rem; pointer-events: none;
        }
        .member-search input { padding-left: 32px; }
        .member-row {
            display: flex; align-items: center; gap: 12px;
            padding: 11px 16px; border-bottom: 1px solid #f2f5f8;
        }
        .member-row:last-child { border-bottom: 0; }
        .member-row:hover { background: #f8fbfd; }
        .member-avatar {
            width: 36px; height: 36px; border-radius: 50%; flex: 0 0 36px;
            display: grid; place-items: center; font-weight: 600; font-size: .82rem;
            background: #eef4f9; color: var(--navy);
        }
        .member-name { font-weight: 600; font-size: .875rem; color: #1f2d3a; line-height: 1.25; }
        .member-sub { font-size: .74rem; color: #7d8b99; }
        .member-actions .btn { --bs-btn-padding-y: .18rem; --bs-btn-padding-x: .45rem; }
        .member-empty { padding: 44px 16px; text-align: center; color: #8a98a6; }
        .member-empty i { font-size: 2rem; display: block; margin-bottom: 8px; opacity: .55; }

        .badge-soft-success { background: #d1fae5; color: #065f46; }
        .badge-soft-danger  { background: #fee2e2; color: #991b1b; }
        .badge-soft-info    { background: #e0f2fe; color: #075985; }
        .badge-soft-muted   { background: #eef1f5; color: #52606d; }

        @media (max-width: 575.98px) {
            .ekskul-hero { padding: 18px; }
            .info-row { flex-direction: column; gap: 2px; }
            .info-row .info-k { flex: none; }
        }
    </style>
@endsection

@section('content')
    @php
        $total   = $anggota->count();
        $aktifN  = $anggota->where('status', 'aktif')->count();
        $lulusN  = $anggota->where('status', 'lulus')->count();
        $keluarN = $anggota->where('status', 'keluar')->count();
        $kuota   = $ekskul->kuota ? (int) $ekskul->kuota : null;
        $sisa    = $kuota ? max(0, $kuota - $aktifN) : null;
        $persen  = $kuota && $kuota > 0 ? min(100, (int) round($aktifN / $kuota * 100)) : null;
    @endphp

    <div class="ekskul-page">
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

        {{-- Header --}}
        <div class="ekskul-hero mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 position-relative">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="hero-chip">
                            <i class="ri-flag-2-line"></i> Ekstrakurikuler
                        </span>
                        @if($ekskul->status === 'aktif')
                            <span class="hero-chip" style="background: rgba(16,185,129,.28)"><i class="ri-checkbox-circle-line"></i> Aktif</span>
                        @else
                            <span class="hero-chip" style="background: rgba(239,68,68,.28)"><i class="ri-close-circle-line"></i> Berhenti</span>
                        @endif
                    </div>
                    <h4 class="hero-title">{{ $ekskul->nama }}</h4>
                    <div class="hero-meta mt-2 d-flex flex-wrap gap-3">
                        <span><i class="ri-user-star-line me-1"></i>{{ $ekskul->gtk?->name ?? $ekskul->pembimbing ?? 'Belum ada pembimbing' }}</span>
                        <span><i class="ri-calendar-line me-1"></i>{{ $ekskul->hari ?? '-' }}{{ $ekskul->jam_mulai ? ' · '.$ekskul->jam_mulai.'–'.$ekskul->jam_selesai : '' }}</span>
                        <span><i class="ri-map-pin-line me-1"></i>{{ $ekskul->lokasi ?? '-' }}</span>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('waka.ekstrakurikuler.edit', [auth()->user()->id, $ekskul->id]) }}" class="btn btn-sm btn-hero-ghost">
                        <i class="ri-edit-line me-1"></i> Edit
                    </a>
                    <button type="button" class="btn btn-sm btn-hero" onclick="openTarikModal()">
                        <i class="ri-user-add-line me-1"></i> Tambah Anggota
                    </button>
                </div>
            </div>
        </div>

        {{-- Stat tiles --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="stat-tile d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Total anggota</div>
                        <div class="stat-value">{{ $total }}</div>
                    </div>
                    <div class="stat-icon"><i class="ri-group-line"></i></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-tile d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Aktif</div>
                        <div class="stat-value">{{ $aktifN }}</div>
                    </div>
                    <div class="stat-icon" style="background:#e7f8f1;color:#0f9d76"><i class="ri-user-follow-line"></i></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-tile d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Lulus / keluar</div>
                        <div class="stat-value">{{ $lulusN + $keluarN }}</div>
                    </div>
                    <div class="stat-icon" style="background:#f0f1f4;color:#52606d"><i class="ri-graduation-cap-line"></i></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-tile">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-label">Kuota terpakai</div>
                            <div class="stat-value">
                                {{ $aktifN }}<span class="fs-6 text-muted fw-normal"> / {{ $kuota ?? '∞' }}</span>
                            </div>
                        </div>
                        <div class="stat-icon"><i class="ri-pie-chart-line"></i></div>
                    </div>
                    @if($persen !== null)
                        <div class="progress mt-2" style="height:5px">
                            <div class="progress-bar" style="width: {{ $persen }}%; background: var(--navy)"></div>
                        </div>
                        <div class="member-sub mt-1">{{ $sisa }} slot tersisa</div>
                    @else
                        <div class="member-sub mt-2">Kuota belum ditentukan</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="row g-3">
            {{-- Informasi kegiatan --}}
            <div class="col-xl-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h6 class="card-title mb-0"><i class="ri-information-line me-1 text-muted"></i>Informasi kegiatan</h6>
                    </div>
                    <div class="card-body pt-2">
                        <div class="info-row"><div class="info-k">Pembimbing</div><div class="info-v">{{ $ekskul->gtk?->name ?? $ekskul->pembimbing ?? '-' }}</div></div>
                        <div class="info-row"><div class="info-k">Jadwal</div><div class="info-v">{{ $ekskul->hari ?? '-' }}{{ $ekskul->jam_mulai ? ', '.$ekskul->jam_mulai.'–'.$ekskul->jam_selesai : '' }}</div></div>
                        <div class="info-row"><div class="info-k">Lokasi</div><div class="info-v">{{ $ekskul->lokasi ?? '-' }}</div></div>
                        <div class="info-row">
                            <div class="info-k">Periode</div>
                            <div class="info-v">
                                {{ $ekskul->tanggal_mulai?->format('d/m/Y') ?? '-' }}
                                <span class="text-muted fw-normal">s/d</span>
                                {{ $ekskul->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                            </div>
                        </div>
                        <div class="info-row"><div class="info-k">Kuota</div><div class="info-v">{{ $kuota ?? 'Tidak dibatasi' }}</div></div>
                        <div class="info-row">
                            <div class="info-k">Deskripsi</div>
                            <div class="info-v fw-normal">
                                {!! $ekskul->deskripsi ? nl2br(e($ekskul->deskripsi)) : '<span class="text-muted">-</span>' !!}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Daftar anggota --}}
            <div class="col-xl-8">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="card-title mb-0"><i class="ri-team-line me-1 text-muted"></i>Anggota</h6>
                        <button type="button" class="btn btn-sm btn-primary" onclick="openTarikModal()">
                            <i class="ri-user-add-line me-1"></i> Tambah
                        </button>
                    </div>

                    <div class="member-toolbar">
                        <div class="member-search">
                            <i class="ri-search-line"></i>
                            <input type="text" id="memberSearch" class="form-control form-control-sm"
                                   placeholder="Cari nama atau NISN..." autocomplete="off">
                        </div>
                        <select id="memberStatusFilter" class="form-select form-select-sm" style="width:auto">
                            <option value="">Semua status</option>
                            <option value="aktif">Aktif ({{ $aktifN }})</option>
                            <option value="lulus">Lulus ({{ $lulusN }})</option>
                            <option value="keluar">Keluar ({{ $keluarN }})</option>
                        </select>
                        <span class="member-sub ms-auto" id="memberCounter">{{ $total }} anggota</span>
                    </div>

                    <div id="memberList">
                        @forelse($anggota as $a)
                            @php
                                $nm = $a->student?->name ?? '-';
                                $inisial = collect(preg_split('/\s+/', trim($nm)))->take(2)->map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                            @endphp
                            <div class="member-row"
                                 data-name="{{ mb_strtolower($nm) }}"
                                 data-nisn="{{ mb_strtolower((string) ($a->student?->nisn ?? '')) }}"
                                 data-status="{{ $a->status }}">
                                <div class="member-avatar">{{ $inisial }}</div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="member-name">{{ $nm }}</div>
                                    <div class="member-sub">
                                        NISN: {{ $a->student?->nisn ?? '-' }}
                                        <span class="mx-1">·</span> Gabung {{ $a->tanggal_bergabung?->format('d/m/Y') ?? '-' }}
                                        @if($a->keterangan)
                                            <span class="mx-1">·</span> {{ $a->keterangan }}
                                        @endif
                                    </div>
                                </div>
                                <div class="flex-shrink-0">
                                    @if($a->status === 'aktif')
                                        <span class="badge badge-soft-success">Aktif</span>
                                    @elseif($a->status === 'lulus')
                                        <span class="badge badge-soft-info">Lulus</span>
                                    @else
                                        <span class="badge badge-soft-danger">Keluar</span>
                                    @endif
                                </div>
                                <div class="member-actions flex-shrink-0 d-flex gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" title="Edit keanggotaan"
                                            onclick="editAnggota({{ $a->id }}, '{{ $a->tanggal_bergabung?->format('Y-m-d') }}', '{{ $a->tanggal_keluar?->format('Y-m-d') }}', '{{ $a->status }}', `{{ $a->keterangan }}`)">
                                        <i class="ri-edit-line"></i>
                                    </button>
                                    <form action="{{ route('waka.ekstrakurikuler.anggota.destroy', ['userId' => auth()->user()->id, 'ekstrakurikuler' => $ekskul->id, 'id' => $a->id]) }}" method="POST" class="d-inline form-delete-anggota">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-delete-anggota" title="Hapus anggota"><i class="ri-delete-bin-line"></i></button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <div class="member-empty" id="memberEmpty">
                                <i class="ri-team-line"></i>
                                Belum ada anggota. Klik <strong>Tambah</strong> untuk menarik santri.
                            </div>
                        @endforelse
                    </div>

                    <div class="member-empty" id="memberNoResult" style="display:none">
                        <i class="ri-search-line"></i>
                        Tidak ada anggota yang cocok dengan pencarian.
                    </div>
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

        /* ─── Filter daftar anggota ───────────────────────────────── */
        (function () {
            const search = document.getElementById('memberSearch');
            const status = document.getElementById('memberStatusFilter');
            const rows   = Array.from(document.querySelectorAll('#memberList .member-row'));
            const noRes  = document.getElementById('memberNoResult');
            const counter = document.getElementById('memberCounter');
            if (!search || !rows.length) return;

            function apply() {
                const q = search.value.trim().toLowerCase();
                const s = status.value;
                let shown = 0;

                rows.forEach(row => {
                    const cocokTeks = q === ''
                        || row.dataset.name.includes(q)
                        || row.dataset.nisn.includes(q);
                    const cocokStatus = s === '' || row.dataset.status === s;
                    const tampil = cocokTeks && cocokStatus;
                    row.style.display = tampil ? '' : 'none';
                    if (tampil) shown++;
                });

                noRes.style.display = shown === 0 ? '' : 'none';
                counter.textContent = shown === rows.length
                    ? rows.length + ' anggota'
                    : shown + ' dari ' + rows.length + ' anggota';
            }

            let timer = null;
            search.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(apply, 120);
            });
            status.addEventListener('change', apply);
        })();
    </script>
@endsection
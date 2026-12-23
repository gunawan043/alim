@extends('layouts.master')
@section('title', 'Slider Beranda')

@php
    $userId = $userId ?? request()->route('userId') ?? auth()->id();
    $routeParams = ['userId' => $userId];
    $templateUrl = $templateUrl ?? 'https://canva.link/pbusyfnftse0c6v';
    $positions = $positions ?? [];
    $visibleIds = $visibleIds ?? [];
    $canReorder = $canReorder ?? true;
@endphp

@include('personalia._gtk-ui')

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Humas @endslot
        @slot('li_2') Publikasi @endslot
        @slot('title') Slider Beranda @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-check-line me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i> Terjadi kesalahan:
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    {{-- STATS --}}
    <div class="row">
        <div class="col-xl-4 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-primary-subtle rounded fs-2">
                                <i class="ri-gallery-view-2-line text-primary"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Total</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['total']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label small"><i class="ri-information-line me-1"></i>Seluruh slider</p>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-success-subtle rounded fs-2">
                                <i class="ri-send-plane-line text-success"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Terbit</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['published']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label small"><i class="ri-smartphone-line me-1"></i>Tampil di Beranda</p>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-secondary-subtle rounded fs-2">
                                <i class="ri-draft-line text-secondary"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Draft</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['draft']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label small"><i class="ri-information-line me-1"></i>Belum terbit</p>
                </div>
            </div>
        </div>
    </div>

    {{-- CARD UTAMA --}}
    <div class="row">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-3 align-items-center">
                        <div class="col-md">
                            <h5 class="card-title mb-0">Slider Beranda</h5>
                            <p class="text-muted mb-0 small">
                                Gambar berjalan di Beranda aplikasi ALIM Mobile (rasio 150:61).
                                Lingkup Anda: <span class="badge bg-primary-subtle text-primary">{{ $scopeLabel }}</span>
                            </p>
                        </div>
                        <div class="col-sm-auto">
                            <div class="toolbar-actions">
                                <button type="button" class="btn btn-primary btn-md" data-bs-toggle="modal" data-bs-target="#sliderModal" onclick="openSliderCreate()">
                                    <i class="ri-add-line me-1"></i> Tambah Slider
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <div class="alert alert-info d-flex align-items-start gap-2 py-2">
                        <i class="ri-information-line fs-16 mt-1"></i>
                        <div class="small mb-0">
                            <strong>Rasio wajib 150:61</strong> (contoh 1200×488 px, minimal 600×244 px). Beranda mobile
                            menampilkan maksimal {{ $maxSlides }} slider teratas. @if($isGlobalManager) Slider global tampil untuk semua wali santri. @else Slider Anda hanya tampil untuk wali santri di satuan kerja ini. @endif
                            <a href="{{ $templateUrl }}" target="_blank" rel="noopener" class="fw-semibold ms-1">
                                <i class="ri-external-link-line"></i> Template desain Canva
                            </a>
                        </div>
                    </div>

                    @unless($canReorder)
                        <p class="small text-muted mb-2"><i class="ri-information-line"></i> Hapus saringan status untuk mengubah urutan.</p>
                    @endunless
                    <form method="GET" class="mb-3">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-3">
                                <label class="form-label fs-12 text-muted mb-1">Status</label>
                                <select name="status" class="form-select form-select-md">
                                    <option value="">Semua status</option>
                                    <option value="published" @selected(request('status') === 'published')>Terbit</option>
                                    <option value="draft" @selected(request('status') === 'draft')>Draft</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-auto d-flex gap-2">
                                <button type="submit" class="btn btn-primary btn-md flex-shrink-0">
                                    <i class="ri-filter-3-line me-1"></i> Filter
                                </button>
                                <a href="{{ url()->current() }}" class="btn btn-light btn-md flex-shrink-0" title="Reset filter">
                                    <i class="ri-refresh-line"></i>
                                </a>
                            </div>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width:70px;">Urut</th>
                                    <th style="width:200px;">Pratinjau</th>
                                    <th>Judul &amp; Lingkup</th>
                                    <th>Jadwal</th>
                                    <th class="text-center">Status</th>
                                    <th>Dibuat Oleh</th>
                                    <th class="text-center" style="width:190px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($sliders as $slider)
                                    <tr>
                                        <td class="text-center">
                                            <div class="d-flex flex-column gap-1 align-items-center">
                                                @php($position = $positions[(string) $slider->id] ?? null)
                                                @if($canReorder)
                                                    <form method="POST" action="{{ route('user.humas.sliders.reorder', $routeParams + ['id' => $slider->id]) }}" class="js-once">
                                                        @csrf
                                                        <input type="hidden" name="direction" value="up">
                                                        <button type="submit" class="btn btn-sm btn-light py-0 px-1" title="Naikkan" aria-label="Naikkan urutan {{ $slider->title ?: 'slider' }}" @disabled((string) $slider->id === (string) ($firstId ?? ''))>
                                                            <i class="ri-arrow-up-s-line"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                                <span class="fw-semibold small" title="Urutan tampil">{{ $position ?? '—' }}</span>
                                                @if($canReorder)
                                                    <form method="POST" action="{{ route('user.humas.sliders.reorder', $routeParams + ['id' => $slider->id]) }}" class="js-once">
                                                        @csrf
                                                        <input type="hidden" name="direction" value="down">
                                                        <button type="submit" class="btn btn-sm btn-light py-0 px-1" title="Turunkan" aria-label="Turunkan urutan {{ $slider->title ?: 'slider' }}" @disabled((string) $slider->id === (string) ($lastId ?? ''))>
                                                            <i class="ri-arrow-down-s-line"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div style="aspect-ratio:150/61;overflow:hidden;border-radius:.5rem;background:#f3f4f6;">
                                                <img src="{{ $slider->image_url }}" alt="{{ $slider->title ?: 'Slider' }}" loading="lazy" width="200" height="81"
                                                     style="width:100%;height:100%;object-fit:cover;">
                                            </div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold">{{ $slider->title ?: 'Tanpa judul' }}</div>
                                            <div class="text-muted small">
                                                <i class="ri-focus-3-line me-1"></i>{{ $slider->scope_label }}
                                            </div>
                                            @if($slider->link_url)
                                                <div class="text-muted small text-truncate" style="max-width:260px;">
                                                    <i class="ri-link me-1"></i>{{ $slider->link_url }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            @if($slider->starts_at || $slider->ends_at)
                                                <div>Mulai: {{ $slider->starts_at?->format('d/m/Y H:i') ?? '—' }}</div>
                                                <div>Selesai: {{ $slider->ends_at?->format('d/m/Y H:i') ?? '—' }}</div>
                                            @else
                                                <span class="text-muted">Selalu tampil</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($slider->is_scheduled && in_array((string) $slider->id, $visibleIds, true))
                                                <span class="badge bg-success-subtle text-success">Tampil</span>
                                            @elseif($slider->is_scheduled)
                                                <span class="badge bg-warning-subtle text-warning" title="Aplikasi hanya menampilkan {{ $maxSlides }} slide teratas">Di luar {{ $maxSlides }} teratas</span>
                                            @elseif($slider->status === 'published')
                                                <span class="badge bg-warning-subtle text-warning">Di luar jadwal</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary">Draft</span>
                                            @endif
                                        </td>
                                        <td>{{ $slider->creator?->name ?? '—' }}</td>
                                        <td class="text-center">
                                            <div class="d-flex gap-1 justify-content-center">
                                                <button type="button" class="btn btn-sm btn-outline-warning"
                                                        data-slider="{{ json_encode([
                                                            'id' => $slider->id,
                                                            'title' => $slider->title,
                                                            'link_url' => $slider->link_url,
                                                            'adapt_theme' => (bool) $slider->adapt_theme,
                                                            'starts_at' => $slider->starts_at?->format('Y-m-d\TH:i'),
                                                            'ends_at' => $slider->ends_at?->format('Y-m-d\TH:i'),
                                                            'image_url' => $slider->image_url,
                                                        ], JSON_HEX_APOS|JSON_HEX_QUOT) }}"
                                                        onclick="openSliderEdit(this)" title="Edit">
                                                    <i class="ri-pencil-line"></i>
                                                </button>

                                                @if($slider->status === 'published')
                                                    <form method="POST" action="{{ route('user.humas.sliders.unpublish', $routeParams + ['id' => $slider->id]) }}"
                                                          data-confirm="Tarik slider ini dari Beranda mobile?" class="d-inline js-once">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Tarik dari Beranda">
                                                            <i class="ri-eye-off-line"></i>
                                                        </button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('user.humas.sliders.publish', $routeParams + ['id' => $slider->id]) }}"
                                                          data-confirm="Terbitkan slider ini ke Beranda mobile?" class="d-inline js-once">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Terbitkan">
                                                            <i class="ri-send-plane-line"></i>
                                                        </button>
                                                    </form>
                                                @endif

                                                <form method="POST" action="{{ route('user.humas.sliders.destroy', $routeParams + ['id' => $slider->id]) }}"
                                                      data-confirm="Hapus slider ini?" class="d-inline js-once">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                                        <i class="ri-delete-bin-line"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <x-empty-state colspan="7" title="Belum ada slider"
                                        message="Tambahkan gambar slider untuk Beranda aplikasi mobile." />
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if($sliders->hasPages())
                        @include('shared._pagination', ['paginator' => $sliders->withQueryString()])
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL: Tambah / Edit Slider --}}
    <div class="modal fade" id="sliderModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" enctype="multipart/form-data" id="sliderForm" class="js-once" action="{{ route('user.humas.sliders.store', $routeParams) }}">
                    @csrf
                    <input type="hidden" name="_method" id="sliderMethod" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="sliderModalTitle"><i class="ri-gallery-view-2-line me-2 text-primary"></i>Tambah Slider</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fs-12 text-muted mb-1">Lingkup</label>
                                <div class="form-control bg-light">{{ $scopeLabel }}</div>
                                <div class="form-text">Lingkup ditentukan otomatis dari satuan kerja Anda dan tidak dapat diubah.</div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fs-12 text-muted mb-1">
                                    Gambar slider <span class="text-danger" id="sliderImageRequired">*</span>
                                </label>
                                <input type="file" name="image" id="sliderImageInput" class="form-control" accept="image/jpeg,image/png,image/webp">
                                <div class="form-text">
                                    Rasio wajib 150:61. Ukuran ideal 1200×488 px, minimal 600×244 px. Maks 6 MB.
                                    <a href="{{ $templateUrl }}" target="_blank" rel="noopener" class="fw-semibold">
                                        <i class="ri-external-link-line"></i> Buka template desain Canva
                                    </a>
                                </div>
                                <div id="sliderPreviewWrap" class="mt-2 d-none">
                                    <div style="aspect-ratio:150/61;max-width:420px;overflow:hidden;border-radius:.5rem;border:1px solid #e5e7eb;background:#f3f4f6;">
                                        <img id="sliderPreview" src="" alt="Pratinjau" style="width:100%;height:100%;object-fit:cover;">
                                    </div>
                                    <div class="small text-muted mt-1" id="sliderRatioNote"></div>
                                </div>
                            </div>

                            <div class="col-md-8">
                                <label class="form-label fs-12 text-muted mb-1">Judul / teks alternatif</label>
                                <input name="title" id="sliderTitleInput" class="form-control" maxlength="150"
                                       placeholder="Contoh: Pendaftaran Santri Baru 2027">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fs-12 text-muted mb-1">Tautan (opsional)</label>
                                <input name="link_url" id="sliderLinkInput" class="form-control" placeholder="https://...">
                            </div>

                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input type="hidden" name="adapt_theme" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" name="adapt_theme" value="1" id="sliderAdaptTheme">
                                    <label class="form-check-label" for="sliderAdaptTheme">Sesuaikan warna dengan tema putra/putri</label>
                                </div>
                                <div class="form-text">Aplikasi mewarnai ulang gambar: biru untuk wali santri putra, ungu-merah muda untuk santri putri. Cocok untuk poster/grafis; matikan untuk foto asli.</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fs-12 text-muted mb-1">Mulai tampil</label>
                                <input type="datetime-local" name="starts_at" id="sliderStartsAt" class="form-control">
                                <div class="form-text">Kosongkan untuk tampil segera.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fs-12 text-muted mb-1">Berhenti tampil</label>
                                <input type="datetime-local" name="ends_at" id="sliderEndsAt" class="form-control">
                                <div class="form-text">Kosongkan untuk tampil tanpa batas waktu.</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="ri-save-line me-1"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
<script>
    // Konfirmasi + kunci tombol: klik ganda tidak menjalankan aksi dua kali.
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form.classList || !form.classList.contains('js-once')) return;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        form.querySelectorAll('button[type=submit]').forEach(function (button) { button.disabled = true; });
    });

    const sliderStoreUrl = @json(route('user.humas.sliders.store', $routeParams));
    const sliderUpdateUrlTemplate = @json(route('user.humas.sliders.update', $routeParams + ['id' => '__ID__']));

    function resetSliderPreview() {
        document.getElementById('sliderPreviewWrap').classList.add('d-none');
        document.getElementById('sliderPreview').src = '';
        document.getElementById('sliderRatioNote').textContent = '';
    }

    function openSliderCreate() {
        const form = document.getElementById('sliderForm');
        form.action = sliderStoreUrl;
        document.getElementById('sliderMethod').value = 'POST';
        document.getElementById('sliderModalTitle').innerHTML = '<i class="ri-gallery-view-2-line me-2 text-primary"></i>Tambah Slider';
        document.getElementById('sliderTitleInput').value = '';
        document.getElementById('sliderLinkInput').value = '';
        document.getElementById('sliderAdaptTheme').checked = false;
        document.getElementById('sliderStartsAt').value = '';
        document.getElementById('sliderEndsAt').value = '';
        document.getElementById('sliderImageInput').value = '';
        document.getElementById('sliderImageRequired').classList.remove('d-none');
        resetSliderPreview();
    }

    function openSliderEdit(button) {
        const data = JSON.parse(button.dataset.slider);
        const form = document.getElementById('sliderForm');
        form.action = sliderUpdateUrlTemplate.replace('__ID__', data.id);
        document.getElementById('sliderMethod').value = 'PUT';
        document.getElementById('sliderModalTitle').innerHTML = '<i class="ri-pencil-line me-2 text-primary"></i>Edit Slider';
        document.getElementById('sliderTitleInput').value = data.title || '';
        document.getElementById('sliderLinkInput').value = data.link_url || '';
        document.getElementById('sliderAdaptTheme').checked = !!data.adapt_theme;
        document.getElementById('sliderStartsAt').value = data.starts_at || '';
        document.getElementById('sliderEndsAt').value = data.ends_at || '';
        document.getElementById('sliderImageInput').value = '';
        document.getElementById('sliderImageRequired').classList.add('d-none');

        if (data.image_url) {
            document.getElementById('sliderPreview').src = data.image_url;
            document.getElementById('sliderPreviewWrap').classList.remove('d-none');
            document.getElementById('sliderRatioNote').textContent = 'Biarkan kosong jika gambar tidak diganti.';
        } else {
            resetSliderPreview();
        }

        new bootstrap.Modal(document.getElementById('sliderModal')).show();
    }

    document.getElementById('sliderImageInput').addEventListener('change', function (event) {
        const file = event.target.files && event.target.files[0];

        if (! file) {
            resetSliderPreview();
            return;
        }

        const url = URL.createObjectURL(file);
        const image = document.getElementById('sliderPreview');
        const wrap = document.getElementById('sliderPreviewWrap');
        const note = document.getElementById('sliderRatioNote');

        image.onload = function () {
            const ratio = image.naturalWidth / image.naturalHeight;
            const target = 150 / 61;
            const off = Math.abs(ratio - target) > 0.01;
            note.className = 'small mt-1 ' + (off ? 'text-danger' : 'text-success');
            note.textContent = off
                ? 'Rasio gambar ' + ratio.toFixed(2) + ':1 — wajib 150:61 (2.46:1). Server akan menolak gambar ini.'
                : 'Rasio sesuai (' + image.naturalWidth + '×' + image.naturalHeight + ' px).';
        };

        image.src = url;
        wrap.classList.remove('d-none');
    });
</script>
@endpush

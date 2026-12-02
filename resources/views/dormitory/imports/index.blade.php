@extends('layouts.master')
@section('title', 'Import Data Asrama')
@php $userId = $userId ?? request()->route('userId') ?? (function_exists('auth') && auth()->check() ? auth()->id() : null); @endphp

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Asrama @endslot
        @slot('li_2') <a href="{{ route('user.asrama.show', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">{{ $dormitory->name ?? 'Asrama' }}</a> @endslot
        @slot('title') Import Data @endslot
    @endcomponent

    <style>
        .import-hero {
            background: linear-gradient(120deg, #00416c 0%, #005981 100%);
            border-radius: 14px;
            color: #fff;
            padding: 1.5rem 1.6rem;
            position: relative;
            overflow: hidden;
        }
        .import-hero::after {
            content: '';
            position: absolute;
            inset: auto -60px -90px auto;
            width: 260px;
            height: 260px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .06);
        }
        .import-hero h4 { color: #fff; margin-bottom: .35rem; }
        .import-hero p { color: rgba(255, 255, 255, .82); margin-bottom: 0; }
        .import-hero .hero-fact {
            display: inline-flex;
            align-items: baseline;
            gap: .4rem;
            background: rgba(255, 255, 255, .12);
            border: 1px solid rgba(255, 255, 255, .18);
            border-radius: 10px;
            padding: .45rem .75rem;
            font-size: .8rem;
        }
        .import-hero .hero-fact strong { font-size: 1.15rem; font-variant-numeric: tabular-nums; }

        .import-primary { border: 1px solid var(--bs-primary-border-subtle); border-radius: 14px; }
        .import-primary .card-header { background: transparent; }

        .step-flow {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .75rem;
            margin-bottom: 1.25rem;
        }
        .step-flow .step {
            display: flex;
            gap: .7rem;
            padding: .85rem .9rem;
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            background: var(--bs-body-bg);
        }
        .step-flow .step-num {
            flex: 0 0 26px;
            height: 26px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: .78rem;
            font-weight: 700;
            background: var(--bs-primary-bg-subtle);
            color: var(--bs-primary-text-emphasis);
        }
        .step-flow .step-title { font-weight: 600; font-size: .86rem; margin-bottom: .15rem; }
        .step-flow .step-desc { font-size: .78rem; color: var(--bs-secondary-color); line-height: 1.45; }

        .dropzone {
            border: 1.5px dashed var(--bs-border-color);
            border-radius: 12px;
            padding: 1.1rem .9rem;
            text-align: center;
            background: var(--bs-tertiary-bg);
            cursor: pointer;
            transition: border-color .15s ease, background .15s ease;
        }
        .dropzone:hover, .dropzone.is-dragover {
            border-color: var(--bs-primary);
            background: var(--bs-primary-bg-subtle);
        }
        .dropzone i { font-size: 1.8rem; color: var(--bs-primary); }
        .dropzone .dz-title { font-weight: 600; font-size: .88rem; margin: .35rem 0 .15rem; }
        .dropzone .dz-hint { font-size: .78rem; color: var(--bs-secondary-color); }
        .dropzone.has-file { border-style: solid; border-color: var(--bs-success); background: var(--bs-success-bg-subtle); }
        .dropzone input[type="file"] { display: none; }

        .sheet-list .sheet-row {
            display: flex;
            gap: .75rem;
            padding: .7rem 0;
            border-bottom: 1px dashed var(--bs-border-color);
        }
        .sheet-list .sheet-row:last-child { border-bottom: 0; }
        .sheet-list .sheet-name {
            flex: 0 0 auto;
            min-width: 128px;
            font-family: var(--bs-font-monospace);
            font-size: .74rem;
            font-weight: 600;
            color: var(--bs-primary-text-emphasis);
            background: var(--bs-primary-bg-subtle);
            border-radius: 6px;
            padding: .18rem .45rem;
            height: fit-content;
            text-align: center;
        }
        .sheet-list .sheet-desc { font-size: .8rem; color: var(--bs-secondary-color); line-height: 1.5; }

        .import-secondary .card-header { cursor: pointer; }
        .import-secondary .card-body { padding-top: 0; }

        @media (max-width: 767.98px) {
            .step-flow { grid-template-columns: 1fr; }
            .sheet-list .sheet-row { flex-direction: column; gap: .35rem; }
        }
    </style>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-check-line me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="ri-alert-line me-1"></i> {{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('import_errors') && count(session('import_errors')))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="ri-alert-line me-1"></i> <strong>Catatan baris yang dilewati:</strong>
            <ul class="mb-0 mt-2 small">
                @foreach(session('import_errors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    {{-- ============================================================
         HERO: konteks asrama + ringkasan data
    ============================================================ --}}
    <div class="import-hero mb-3">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 position-relative">
            <div>
                <h4 class="fs-20 mb-1">Import Data {{ $dormitory->name ?? 'Asrama' }}</h4>
                <p class="small mb-0">
                    Penempatan santri ke kamar, serta data gedung dan kamar asrama.
                    Data santri tetap berasal dari Satuan Pendidikan &mdash; di sini hanya penempatannya.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <span class="hero-fact"><i class="ri-user-3-line"></i> <strong>{{ number_format($studentCount ?? 0) }}</strong> santri</span>
                <span class="hero-fact"><i class="ri-user-location-line"></i> <strong>{{ number_format($unplacedCount ?? 0) }}</strong> belum berkamar</span>
                <span class="hero-fact"><i class="ri-building-line"></i> <strong>{{ number_format($wingCount) }}</strong> gedung</span>
                <span class="hero-fact"><i class="ri-door-open-line"></i> <strong>{{ number_format($roomCount) }}</strong> kamar</span>
            </div>
        </div>
    </div>

    {{-- ============================================================
         KARTU UTAMA: IMPORT PENEMPATAN SANTRI
    ============================================================ --}}
    <div class="card import-primary mb-3">
        <div class="card-header border-bottom-dashed">
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div>
                    <h5 class="card-title mb-1">Penempatan Santri</h5>
                    <p class="text-muted mb-0 small">
                        Template sudah terisi seluruh santri aktif dan kamar yang mereka tempati sekarang.
                        Anda hanya melengkapi santri yang belum mendapat kamar.
                    </p>
                </div>
                <span class="badge bg-primary-subtle text-primary-emphasis flex-shrink-0">Utama</span>
            </div>
        </div>

        <div class="card-body">
            <div class="step-flow">
                <div class="step">
                    <span class="step-num">1</span>
                    <div>
                        <div class="step-title">Unduh template</div>
                        <div class="step-desc">Santri yang belum berkamar ada di baris paling atas.</div>
                    </div>
                </div>
                <div class="step">
                    <span class="step-num">2</span>
                    <div>
                        <div class="step-title">Isi kolom KM</div>
                        <div class="step-desc">Pilih kode kamar dari dropdown. Gedung, lantai, blok, dan wali kamar terisi otomatis.</div>
                    </div>
                </div>
                <div class="step">
                    <span class="step-num">3</span>
                    <div>
                        <div class="step-title">Pratinjau lalu terapkan</div>
                        <div class="step-desc">Periksa rencana per santri. Data baru berubah setelah Anda menekan Terapkan.</div>
                    </div>
                </div>
            </div>

            <div class="row g-3 align-items-stretch">
                <div class="col-lg-7">
                    <form method="POST"
                          action="{{ route('user.asrama.imports.placement.preview', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                          enctype="multipart/form-data"
                          id="placementForm"
                          class="h-100 d-flex flex-column">
                        @csrf

                        <label for="placementFile" class="dropzone d-block w-100 @error('file') border-danger @enderror" id="placementDropzone">
                            <i class="ri-upload-cloud-2-line"></i>
                            <div class="dz-title" id="placementFileName">Klik atau seret berkas template yang sudah diisi</div>
                            <div class="dz-hint">XLSX, XLS, atau CSV &middot; maksimal 10 MB</div>
                            <input type="file" name="file" id="placementFile" accept=".xlsx,.xls,.csv" required>
                        </label>
                        @error('file')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror

                        <div class="d-flex flex-wrap gap-2 mt-auto pt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="ri-eye-line me-1"></i> Pratinjau Penempatan
                            </button>
                            <a href="{{ route('user.asrama.imports.placement.template', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                               class="btn btn-outline-success">
                                <i class="ri-file-excel-2-line me-1"></i> Unduh Template
                            </a>
                        </div>
                    </form>
                </div>

                <div class="col-lg-5">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="fw-semibold small">Isi template</span>
                            <span class="badge bg-secondary-subtle text-secondary">4 lembar</span>
                        </div>
                        <div class="sheet-list">
                            <div class="sheet-row">
                                <span class="sheet-name">PENEMPATAN</span>
                                <span class="sheet-desc">Lembar kerja: satu baris per santri. Hanya kolom <strong>KM</strong> yang diisi.</span>
                            </div>
                            <div class="sheet-row">
                                <span class="sheet-name">PILIHAN_KAMAR</span>
                                <span class="sheet-desc">Seluruh kamar: kode, gedung, lantai, blok, wali kamar, kapasitas, dan terisi. Sumber dropdown KM.</span>
                            </div>
                            <div class="sheet-row">
                                <span class="sheet-name">GEDUNG &amp; STAF</span>
                                <span class="sheet-desc">Gedung terdaftar beserta sisa ranjang, ditambah daftar staf asrama.</span>
                            </div>
                            <div class="sheet-row">
                                <span class="sheet-name">STAF ASRAMA</span>
                                <span class="sheet-desc">Seluruh GTK satuan kerja dan wali kamar, lengkap dengan peran dan kamarnya.</span>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <a href="{{ route('user.asrama.rooms.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                               class="btn btn-light btn-sm">
                                <i class="ri-door-open-line me-1"></i> Lihat Kamar
                            </a>
                            <a href="{{ route('user.asrama.room-supervisors.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                               class="btn btn-light btn-sm">
                                <i class="ri-team-line me-1"></i> Wali Kamar
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ============================================================
         KARTU SEKUNDER: GEDUNG & KAMAR (dilipat agar halaman ringkas)
    ============================================================ --}}
    <div class="card import-secondary">
        <div class="card-header border-bottom-dashed" data-bs-toggle="collapse" data-bs-target="#roomImportPanel" aria-expanded="false" aria-controls="roomImportPanel">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h6 class="card-title mb-1">Import Gedung &amp; Kamar</h6>
                    <p class="text-muted mb-0 small">Hanya bila ada gedung atau kamar baru. Untuk memindahkan santri, gunakan Penempatan Santri di atas.</p>
                </div>
                <i class="ri-arrow-down-s-line fs-18 text-muted" id="roomImportChevron"></i>
            </div>
        </div>

        <div class="collapse" id="roomImportPanel">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <form method="POST"
                              action="{{ route('user.asrama.imports.rooms.store', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                              enctype="multipart/form-data">
                            @csrf
                            <label for="roomFile" class="form-label small text-muted mb-1">Berkas gedung &amp; kamar</label>
                            <input type="file" name="file" id="roomFile"
                                   class="form-control @error('file') is-invalid @enderror"
                                   accept=".xlsx,.xls,.csv" required>
                            <div class="form-text">Format XLSX, XLS, atau CSV. Maksimal 5 MB.</div>
                            @error('file')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror

                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="ri-upload-2-line me-1"></i> Proses Import
                                </button>
                                <a href="{{ route('user.asrama.imports.rooms.template', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                                   class="btn btn-outline-success btn-sm">
                                    <i class="ri-file-excel-2-line me-1"></i> Unduh Template
                                </a>
                            </div>
                        </form>
                    </div>

                    <div class="col-lg-6">
                        <div class="table-container">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead>
                                    <tr>
                                        <th>Kolom</th>
                                        <th class="text-center">Wajib</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><code class="text-dark">kode_gedung</code></td>
                                        <td class="text-center"><span class="badge bg-danger-subtle text-danger">Ya*</span></td>
                                        <td>Kode atau nama gedung</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">kode_kamar</code></td>
                                        <td class="text-center"><span class="badge bg-danger-subtle text-danger">Ya</span></td>
                                        <td>Unik per asrama</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">nama_kamar</code></td>
                                        <td class="text-center"><span class="badge bg-danger-subtle text-danger">Ya</span></td>
                                        <td>Nama tampil kamar</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">kapasitas</code></td>
                                        <td class="text-center"><span class="badge bg-danger-subtle text-danger">Ya</span></td>
                                        <td>Jumlah ranjang</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">lantai</code></td>
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">Opsional</span></td>
                                        <td>Angka lantai</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">tipe_kamar</code></td>
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">Opsional</span></td>
                                        <td>Reguler / Tahfidz / dll</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">gender</code></td>
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">Opsional</span></td>
                                        <td>putra / putri</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">aktif</code></td>
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">Opsional</span></td>
                                        <td>ya / tidak (default ya)</td>
                                    </tr>
                                    <tr>
                                        <td><code class="text-dark">catatan</code></td>
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">Opsional</span></td>
                                        <td>Catatan fasilitas</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mt-2 mb-0">
                            *Isi salah satu: <code>kode_gedung</code> atau <code>nama_gedung</code>. Gedung baru dibuat otomatis bila belum ada.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var input = document.getElementById('placementFile');
            var dropzone = document.getElementById('placementDropzone');
            var label = document.getElementById('placementFileName');
            if (!input || !dropzone) return;

            var defaultText = label.textContent;

            function showFile() {
                if (input.files && input.files.length) {
                    label.textContent = input.files[0].name;
                    dropzone.classList.add('has-file');
                } else {
                    label.textContent = defaultText;
                    dropzone.classList.remove('has-file');
                }
            }

            input.addEventListener('change', showFile);

            ['dragenter', 'dragover'].forEach(function (evt) {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    dropzone.classList.add('is-dragover');
                });
            });

            ['dragleave', 'drop'].forEach(function (evt) {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    dropzone.classList.remove('is-dragover');
                });
            });

            dropzone.addEventListener('drop', function (e) {
                if (e.dataTransfer && e.dataTransfer.files.length) {
                    input.files = e.dataTransfer.files;
                    showFile();
                }
            });

            // Panah kartu sekunder ikut berputar saat dilipat/dibuka.
            var chevron = document.getElementById('roomImportChevron');
            var panel = document.getElementById('roomImportPanel');
            if (chevron && panel) {
                panel.addEventListener('show.bs.collapse', function () { chevron.classList.add('ri-arrow-up-s-line'); });
                panel.addEventListener('hide.bs.collapse', function () { chevron.classList.remove('ri-arrow-up-s-line'); });
            }
        })();
    </script>
@endpush

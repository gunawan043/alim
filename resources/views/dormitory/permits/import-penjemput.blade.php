@extends('layouts.master')
@section('title', 'Import Penjemput Masal — '.($dormitory->name ?? 'Asrama'))

@section('content')
    @php $userId = $userId ?? request()->route('userId') ?? (is_object($userId ?? null) ? $userId->id : null); @endphp
    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">Daftar Perizinan</a> @endslot
        @slot('title') Import Penjemput Masal @endslot
    @endcomponent

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-checkbox-circle-line me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @php $isPreview = isset($plan) && is_array($plan); $lastImport = $lastImport ?? null; @endphp

    @if(! empty($lastImport['permit_ids']))
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="small">
                <i class="ri-history-line me-1"></i>
                Impor terakhir ({{ $lastImport['at'] ?? '—' }}) memperbarui
                <strong>{{ count($lastImport['permit_ids']) }}</strong> izin massal.
                Penjemput yang sudah discan tidak ikut diubah.
            </div>
            <form method="POST" class="d-inline"
                  action="{{ route('user.asrama.permits.import-penjemput.cancel', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                  onsubmit="return confirm('Batalkan impor terakhir dan kembalikan penjemput ke data sebelumnya?');">
                @csrf
                <input type="hidden" name="scope" value="all">
                <button type="submit" class="btn btn-outline-danger btn-sm">
                    <i class="ri-close-circle-line me-1"></i> Batalkan Import
                </button>
            </form>
        </div>
    @endif

    @if(! $isPreview)
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header border-bottom-dashed d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <h5 class="card-title mb-0"><i class="ri-user-add-line me-1 text-primary"></i>Upload Data Penjemput</h5>
                            <p class="text-muted small mb-0">{{ $dormitory->name }} · {{ $massalCount }} izin massal aktif</p>
                        </div>
                        <a href="{{ route('user.asrama.permits.import-penjemput.template', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                           class="btn btn-outline-success btn-sm">
                            <i class="ri-file-excel-2-line me-1"></i>Unduh Template
                        </a>
                    </div>
                    <form method="POST" enctype="multipart/form-data"
                          action="{{ route('user.asrama.permits.import-penjemput.preview', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
                        @csrf
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="import_file" class="form-label">Berkas Excel / CSV <span class="text-danger">*</span></label>
                                <input type="file" name="file" id="import_file" class="form-control" accept=".xlsx,.xls,.csv" required>
                                <div class="form-text">Maksimal 10 MB. Format .xlsx, .xls, atau .csv.</div>
                            </div>
                            <div class="alert alert-info small mb-0">
                                <i class="ri-download-2-line me-1"></i>
                                Belum disimpan saat unggah — Anda akan melihat <strong>pratinjau</strong> terlebih dahulu.
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-end gap-2">
                            <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary"><i class="ri-eye-line me-1"></i> Pratinjau</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-header border-bottom-dashed">
                        <h5 class="card-title mb-0"><i class="ri-file-list-3-line me-1 text-primary"></i>Format Kolom</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning small">
                            Pastikan nama yang tercantum merupakan mahram dari ananda, dan yang menjemput ananda saat kepulangan.
                        </div>
                        <table class="table table-sm table-bordered small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Nama Santri</th>
                                    <th>Kelas / Kamar</th>
                                    <th>Nama Wali / Penjemput</th>
                                    <th>No Hp</th>
                                    <th>Hubungan Kerabat</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Ahmad Fauzi</td>
                                    <td>10/22</td>
                                    <td>Ahmad Subarjo</td>
                                    <td>0812xxxx</td>
                                    <td>Ayah</td>
                                </tr>
                            </tbody>
                        </table>
                        <ul class="text-muted small mt-3 mb-0 ps-3">
                            <li>Pencocokan <strong>berdasarkan nama santri</strong> — harus sama persis dengan data santri.</li>
                            <li>Baris dengan nama persis → langsung siap disimpan, terverifikasi otomatis.</li>
                            <li>Baris yang namanya tidak sama persis akan dilaporkan sebagai <em>Dilewati</em>.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    @else
        @php
            $summary = $plan['summary'] ?? ['total' => 0, 'ok' => 0, 'uncertain' => 0, 'error' => 0, 'rejected' => 0];
            $rows = $plan['rows'] ?? [];
        @endphp
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Total Baris</p>
                    <h4 class="mb-0 fw-bold">{{ $summary['total'] ?? 0 }}</h4>
                </div></div>
            </div>
            <div class="col-md-4">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Siap Disimpan</p>
                    <h4 class="mb-0 fw-bold text-success">{{ $summary['ok'] ?? 0 }}</h4>
                </div></div>
            </div>
            <div class="col-md-4">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Dilewati</p>
                    <h4 class="mb-0 fw-bold text-danger">{{ ($summary['error'] ?? 0) + ($summary['rejected'] ?? 0) }}</h4>
                </div></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header border-bottom-dashed d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h5 class="card-title mb-0"><i class="ri-table-line me-1 text-primary"></i>Pratinjau Import Penjemput</h5>
                <div class="d-flex gap-2">
                    <a href="{{ route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="btn btn-light btn-sm">
                        <i class="ri-upload-2-line me-1"></i> Unggah Ulang
                    </a>
                    <form method="POST" class="d-inline"
                          action="{{ route('user.asrama.permits.import-penjemput.cancel', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
                        @csrf
                        <input type="hidden" name="scope" value="preview">
                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="Buang pratinjau ini tanpa menyimpan">
                            <i class="ri-close-circle-line me-1"></i> Batalkan Import
                        </button>
                    </form>
                    <form method="POST" action="{{ route('user.asrama.permits.import-penjemput.store', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm" @disabled($summary['ok'] === 0)>
                            <i class="ri-save-line me-1"></i> Simpan {{ $summary['ok'] }} Penjemput
                        </button>
                    </form>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th style="width:50px;">Baris</th>
                                <th>Nama Santri (dari import)</th>
                                <th>Kelas / Kamar</th>
                                <th>Penjemput</th>
                                <th>No Hp</th>
                                <th>Hubungan</th>
                                <th style="min-width:320px;">Cocokkan Santri &amp; Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                @php $rowStatus = $row['status'] ?? 'error'; $candidates = $row['candidates'] ?? []; @endphp
                                <tr>
                                    <td class="text-muted small">{{ $row['row'] }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $row['nama_santri'] }}</div>
                                        @if($row['kelas'] || $row['kamar'])
                                            <small class="text-muted">{{ $row['kelas'] ?: '—' }} · {{ $row['kamar'] ?: '—' }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $row['kelas_kamar'] ?: '—' }}</td>
                                    <td>{{ $row['nama_penjemput'] ?: '—' }}</td>
                                    <td>{{ $row['no_hp'] ?: '—' }}</td>
                                    <td>{{ $row['hubungan'] ?: '—' }}</td>
                                    <td>
                                        @if($rowStatus === 'ok')
                                            <span class="badge bg-success-subtle text-success"><i class="ri-check-line me-1"></i>Siap</span>
                                            @if(! empty($candidates[0]))
                                                <div class="small fw-semibold mt-1">{{ $candidates[0]['name'] }}
                                                    <span class="text-muted fw-normal">· {{ $candidates[0]['kelas'] ?: '—' }} · {{ $candidates[0]['kamar'] ?: '—' }}</span>
                                                </div>
                                            @endif
                                            <small class="text-muted d-block">{{ $row['message'] }}</small>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger"><i class="ri-close-line me-1"></i>Dilewati</span>
                                            <small class="text-danger d-block">{{ $row['message'] }}</small>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada baris data.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
@endsection

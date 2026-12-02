@extends('layouts.master')
@section('title') Import Santri via Excel @endsection
@php $userId = request()->route('userId') ?? Auth::id(); @endphp

@section('css')
    @include('kurikulum._styles')
<style>
.import-hero {
    background: linear-gradient(135deg, rgba(13,110,253,.03) 0%, rgba(25,135,84,.03) 100%);
    border: 2px dashed var(--bs-border-color);
    border-radius: 16px;
    transition: all 0.25s ease;
    cursor: pointer;
}
.import-hero:hover,
.import-hero.dragover {
    border-color: var(--bs-primary);
    background: linear-gradient(135deg, rgba(13,110,253,.08) 0%, rgba(25,135,84,.08) 100%);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(13,110,253,0.12);
}
.import-hero .upload-icon {
    width: 80px; height: 80px;
    background: linear-gradient(135deg, rgba(13,110,253,.13), rgba(25,135,84,.13));
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1rem;
    font-size: 2rem; color: var(--bs-primary);
}
.step-card {
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    padding: 1.25rem;
    transition: box-shadow 0.2s;
}
.step-card:hover { box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
.step-number {
    width: 36px; height: 36px;
    background: var(--bs-primary); color: #fff;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 15px; flex-shrink: 0;
}
.rombel-badge {
    display: inline-flex; align-items: center; gap: 4px;
    background: rgba(13,110,253,.10); border: 1px solid rgba(13,110,253,.35);
    color: var(--bs-primary); padding: 2px 10px; border-radius: 20px;
    font-size: 11px; font-weight: 600;
}
.duplicate-table { font-size: 12px; }
.duplicate-table thead th { background: var(--bs-tertiary-bg); white-space: nowrap; }
.dup-highlight { background: rgba(255,193,7,.16); }
.info-box {
    background: var(--bs-tertiary-bg);
    border-left: 4px solid var(--bs-primary);
    border-radius: 8px;
    padding: 1rem 1.25rem;
}
.info-box strong { color: var(--bs-primary); }

/* Mode gelap: hilangkan outline terang pada kartu langkah. */
[data-bs-theme="dark"] .step-card {
    border-color: transparent;
    background: var(--bs-tertiary-bg);
}
[data-bs-theme="dark"] .step-card:hover { box-shadow: 0 4px 15px rgba(0,0,0,.45); }
</style>
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Peserta Didik @endslot
        @slot('li_2') <a href="{{ route('user.students.index', ['userId' => $userId]) }}">Data Santri</a> @endslot
        @slot('title') Import Santri @endslot
    @endcomponent

    {{-- ══════════════════════════════════════════════════════
         FEEDBACK AREA — Hasil Import Session
    ══════════════════════════════════════════════════════ --}}
    @if($importResult ?? session('import_result'))
        @php
            $result    = $importResult ?? session('import_result');
            $totalDup  = $result['duplicate_count'] ?? count($result['duplicates'] ?? []);
            $totalErr  = $result['error_count'] ?? count($result['errors'] ?? []);
            $created   = $result['created'] ?? 0;
            $updated   = $result['updated'] ?? 0;
            $mahrom    = $result['mahrom_created'] ?? 0;
            $totalRows = $result['total'] ?? ($created + $updated + $totalErr + $totalDup);
            $allErrors = $result['errors']    ?? [];
        @endphp

        {{-- Ringkasan dalam cards --}}
        <div class="row g-3 mb-4" id="importResultDetails">
            <div class="col-md-3">
                <div class="card border-success shadow-sm">
                    <div class="card-body py-2 text-center">
                        <div class="text-success fw-bold fs-1">{{ $created }}</div>
                        <div class="text-muted small">Santri Baru</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-primary shadow-sm">
                    <div class="card-body py-2 text-center">
                        <div class="text-primary fw-bold fs-1">{{ $updated }}</div>
                        <div class="text-muted small">Data Diperbarui</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-warning shadow-sm">
                    <div class="card-body py-2 text-center">
                        <div class="text-warning fw-bold fs-1">{{ $totalDup }}</div>
                        <div class="text-muted small">Tidak Ada Perubahan</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-danger shadow-sm">
                    <div class="card-body py-2 text-center">
                        <div class="text-danger fw-bold fs-1">{{ $totalErr }}</div>
                        <div class="text-muted small">Error</div>
                    </div>
                </div>
            </div>
        </div>

        @if($updated > 0)
            <div class="card border-primary mb-4">
                <div class="card-header bg-primary text-white py-2">
                    <h6 class="mb-0"><i class="ri-refresh-line me-1"></i> {{ $updated }} Santri Diperbarui dari File</h6>
                </div>
                <div class="card-body p-0" style="max-height:300px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px">#</th>
                                <th>Nama</th>
                                <th>NISN</th>
                                <th>NIK</th>
                                <th>NIS</th>
                                <th>Dicocokkan via</th>
                                <th class="text-center">Kolom</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['updated_rows'] ?? [] as $row)
                                <tr>
                                    <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                    <td class="fw-semibold">{{ $row['nama'] }}</td>
                                    <td>
                                        @php $nL = $row['nisn_lama'] ?? ''; $nB = $row['nisn_baru'] ?? ''; @endphp
                                        @if($nL !== $nB)
                                            <code class="text-muted text-decoration-line-through">{{ $nL ?: '-' }}</code>
                                            <i class="ri-arrow-right-line text-muted small"></i>
                                            <code class="text-success fw-bold">{{ $nB ?: '-' }}</code>
                                        @else
                                            <code>{{ $nB ?: '-' }}</code>
                                        @endif
                                    </td>
                                    <td>
                                        @php $kL = $row['nik_lama'] ?? ''; $kB = $row['nik_baru'] ?? ''; @endphp
                                        @if($kL !== $kB)
                                            <code class="text-muted text-decoration-line-through">{{ $kL ?: '-' }}</code>
                                            <i class="ri-arrow-right-line text-muted small"></i>
                                            <code class="text-success fw-bold">{{ $kB ?: '-' }}</code>
                                        @else
                                            <code>{{ str_repeat('•', max(0, min(16, strlen($kB)))) ?: '-' }}</code>
                                        @endif
                                    </td>
                                    <td>
                                        @php $sL = $row['nis_lama'] ?? ''; $sB = $row['nis_baru'] ?? ''; @endphp
                                        @if($sL !== $sB)
                                            <code class="text-muted text-decoration-line-through">{{ $sL ?: '-' }}</code>
                                            <i class="ri-arrow-right-line text-muted small"></i>
                                            <code class="text-success fw-bold">{{ $sB ?: '-' }}</code>
                                        @else
                                            <code>{{ $sB ?: '-' }}</code>
                                        @endif
                                    </td>
                                    <td>
                                        @if(($row['dicocokkan'] ?? '-') === 'nama+tanggal lahir')
                                            <span class="badge bg-warning text-dark">nama + tgl lahir</span>
                                        @else
                                            <span class="badge bg-light text-dark">{{ strtoupper($row['dicocokkan'] ?? '-') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center"><span class="badge bg-light text-dark">{{ $row['kolom'] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if(($result['mahrom_created'] ?? 0) > 0)
            <div class="alert alert-info d-flex align-items-start gap-2 mb-4">
                <i class="ri-parent-line fs-5"></i>
                <div>
                    <strong>{{ $result['mahrom_created'] }} data mahrom/orang tua</strong> ikut tersimpan
                    (Ayah/Ibu/Wali). Data yang sudah ada tidak ditimpa — hanya peran yang belum tercatat yang dilengkapi.
                </div>
            </div>
        @endif

        {{-- Error list — diperluas agar mudah dibaca --}}
        @if($totalErr)
            <div class="card border-danger mb-4">
                <div class="card-header bg-danger text-white py-2">
                    <h6 class="mb-0"><i class="ri-error-line me-1"></i> {{ $totalErr }} Error — Perbaiki lalu import ulang</h6>
                </div>
                <div class="card-body p-0" style="max-height:300px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px">#</th>
                                <th>Pesan Error</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($allErrors as $i => $err)
                                <tr>
                                    <td class="text-center text-muted">{{ $i + 1 }}</td>
                                    <td class="text-danger small">{{ $err }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($totalErr > count($allErrors))
                    <div class="card-footer small text-muted">Menampilkan {{ count($allErrors) }} dari {{ $totalErr }} error.</div>
                @endif
            </div>
        @endif

        {{-- Duplikat list --}}
        @if($totalDup)
            <div class="card border-warning mb-4">
                <div class="card-header bg-warning text-dark py-2">
                    <h6 class="mb-0"><i class="ri-alert-line me-1"></i> {{ $totalDup }} Data Tidak Berubah — sudah ada dan isinya sama</h6>
                </div>
                <div class="card-body p-0" style="max-height:300px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px">#</th>
                                <th>NISN</th>
                                <th>NIK</th>
                                <th>Nama</th>
                                <th>Sekolah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['duplicates'] as $dup)
                                <tr>
                                    <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                    <td><code>{{ $dup['nisn'] }}</code></td>
                                    <td><code>{{ $dup['nik'] }}</code></td>
                                    <td class="fw-semibold">{{ $dup['nama'] }}</td>
                                    <td class="text-muted small">{{ $dup['sekolah'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="modal fade zoomIn" id="importResultModal" tabindex="-1" aria-labelledby="importResultModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="importResultModalLabel">
                                <i class="ri-file-check-line me-1 text-primary"></i>Hasil Import Santri
                            </h5>
                            <small class="text-muted">{{ $totalRows }} baris diproses</small>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3 text-center mb-3">
                            <div class="col-6 col-md-3">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fs-2 fw-bold text-success">{{ $created }}</div>
                                    <div class="small text-muted">Santri baru</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fs-2 fw-bold text-primary">{{ $updated }}</div>
                                    <div class="small text-muted">Diperbarui</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fs-2 fw-bold text-warning">{{ $totalDup }}</div>
                                    <div class="small text-muted">Tidak berubah</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fs-2 fw-bold text-danger">{{ $totalErr }}</div>
                                    <div class="small text-muted">Gagal</div>
                                </div>
                            </div>
                        </div>
                        @if($mahrom > 0)
                            <div class="small text-muted text-center mb-3">{{ $mahrom }} data mahrom/orang tua ikut tersimpan.</div>
                        @endif

                        @if($totalErr > 0)
                            <div class="alert alert-danger mb-2">
                                <div class="fw-semibold mb-1">Sebagian baris gagal diproses:</div>
                                <ul class="mb-0 ps-3 small">
                                    @foreach(array_slice($allErrors, 0, 5) as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                                @if($totalErr > 5)
                                    <div class="small mt-1">Dan {{ $totalErr - 5 }} error lainnya — lihat daftar lengkap di bawah.</div>
                                @endif
                            </div>
                        @else
                            <div class="alert alert-success mb-0">
                                <i class="ri-checkbox-circle-line me-1"></i>
                                Import selesai tanpa error. Semua baris valid berhasil disimpan.
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <a href="#importResultDetails" class="btn btn-outline-primary" data-bs-dismiss="modal">
                            <i class="ri-list-check me-1"></i>Lihat Detail
                        </a>
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Dev Error Banner — dari exception catch --}}
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-line me-1"></i>
            <strong>Error:</strong> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Validation errors dari Laravel --}}
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-line me-1"></i>
            <strong>Validasi gagal:</strong>
            <ul class="mb-0 mt-1">
                @foreach($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-4">

        {{-- ══════════════════════════════════════════════════
             KOLOM KIRI: Info Sekolah + Rombel + Panduan
        ══════════════════════════════════════════════════ --}}
        <div class="col-lg-5">

            {{-- Langkah-langkah --}}
            <div class="card mb-4">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0">
                        <i class="ri-guide-line me-1 text-primary"></i>Cara Import
                    </h5>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-column gap-3">
                        <div class="step-card">
                            <div class="d-flex align-items-start gap-3">
                                <div class="step-number">1</div>
                                <div>
                                    <div class="fw-semibold mb-1">Unduh Template</div>
                                    <p class="text-muted small mb-2">Download template Excel berisi 65 kolom sesuai format Dapodik/EMIS.</p>
                                    <a href="{{ route('user.students.template', ['userId' => $userId]) }}"
                                       class="btn btn-sm btn-outline-success">
                                        <i class="ri-download-2-line me-1"></i> Download Template
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div class="step-card">
                            <div class="d-flex align-items-start gap-3">
                                <div class="step-number">2</div>
                                <div>
                                    <div class="fw-semibold mb-1">Isi Data</div>
                                    <p class="text-muted small mb-0">
                                        Baris 1-3 = info sekolah.<br>
                                        Baris 4-5 = header kolom.<br>
                                        Baris 6+ = data santrimu.<br>
                                        <strong>Nama</strong> dan <strong>JK (L/P)</strong> wajib.
                                        Data <strong>Ayah/Ibu/Wali</strong> otomatis tersimpan sebagai mahrom.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="step-card">
                            <div class="d-flex align-items-start gap-3">
                                <div class="step-number">3</div>
                                <div>
                                    <div class="fw-semibold mb-1">Rombel Tujuan</div>
                                    <p class="text-muted small mb-0">
                                        Biarkan <strong>Otomatis dari file</strong> agar setiap santri mengikuti kolom Rombel Saat Ini.<br>
                                        Pilih rombel tertentu jika semua baris harus dipaksa masuk ke rombel itu.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="step-card">
                            <div class="d-flex align-items-start gap-3">
                                <div class="step-number">4</div>
                                <div>
                                    <div class="fw-semibold mb-1">Upload</div>
                                    <p class="text-muted small mb-0">
                                        Drag file atau klik area upload.<br>
                                        NISN/NIK/NIS yang sudah terdaftar akan diperbarui otomatis, termasuk bila NISN/NIK-nya berubah.<br>
                                        Bila NISN & NIK sama-sama berubah, santri dicocokkan lewat <strong>nama + tanggal lahir</strong>. Kolom kosong di file tidak mengosongkan data lama.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════
             KOLOM KANAN: Form Upload
        ══════════════════════════════════════════════════ --}}
        <div class="col-lg-7">


            {{-- Info Sekolah --}}
            @if($schools->count() === 1)
                <div class="info-box mb-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="ri-school-line fs-4 text-primary"></i>
                        <div>
                            <strong>{{ $schools->first()->name }}</strong>
                            <div class="text-muted small">{{ $schools->first()->npsn ?? '' }}</div>
                        </div>
                    </div>
                    <div class="text-muted small">
                        Semua data import akan masuk ke sekolah ini.
                    </div>
                </div>
            @endif
            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0">
                        <i class="ri-upload-2-line me-1 text-primary"></i>Unggah File Excel
                    </h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('user.students.import-process', ['userId' => $userId]) }}"
                          method="POST" enctype="multipart/form-data" id="importForm">
                        @csrf

                        {{-- Dropzone --}}
                        <div class="import-hero p-4 text-center mb-4" id="dropZone"
                             onclick="document.getElementById('excelFile').click()">
                            <input type="file" id="excelFile" name="file" accept=".xlsx,.xls"
                                   class="d-none" onchange="handleFileSelect(this)">
                            <div class="upload-icon">
                                <i class="ri-file-upload-line"></i>
                            </div>
                            <p class="mb-1 fw-semibold">Klik atau seret file Excel ke sini</p>
                            <p class="text-muted small mb-0">Format: .xlsx / .xls — Maksimal 10 MB</p>
                            <p id="fileNameDisplay" class="mt-2 fw-semibold mb-0" style="display:none"></p>
                        </div>

                        @error('file')
                            <div class="text-danger small mb-3">{{ $message }}</div>
                        @enderror

                        {{-- Hidden school if single --}}
                        @if($schools->count() === 1)
                            <input type="hidden" name="school_id" value="{{ $schools->first()->id }}">
                        @elseif($schools->count() > 1)
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Sekolah Tujuan</label>
                                <select name="school_id" class="form-select @error('school_id') is-invalid @enderror" required>
                                    <option value="">-- Pilih Sekolah --</option>
                                    @foreach($schools as $s)
                                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        {{-- Rombel Tujuan --}}
                        @if($studyGroups->isNotEmpty())
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Rombel Tujuan <span class="text-muted">(opsional)</span></label>
                                <select name="study_group_id" class="form-select @error('study_group_id') is-invalid @enderror">
                                    <option value="">Otomatis — cocokkan dari kolom Rombel Saat Ini</option>
                                    @foreach($studyGroups as $sg)
                                        <option value="{{ $sg->id }}"
                                            {{ $studyGroupId == $sg->id ? 'selected' : '' }}>
                                            {{ $sg->gradeLevel?->name ?? '' }} — {{ $sg->name }}
                                            ({{ $sg->capacity - ($sg->studentCount ?? 0) }} slot tersisa)
                                        </option>
                                    @endforeach
                                </select>
                                <div class="form-text">
                                    <strong>Otomatis:</strong> rombel dibaca dari kolom <em>Rombel Saat Ini</em> di file.<br>
                                    <strong>Pilih rombel:</strong> semua santri masuk ke rombel tersebut dan kolom rombel di file diabaikan — berguna saat file memakai nama lama seperti 9A tetapi target saat ini XI A.
                                </div>

                                {{-- Warning: kapasitas rombel --}}
                                <div class="alert alert-warning py-2 px-3 small mt-2 mb-0" id="rombelCapacityWarning" style="display:none">
                                    <i class="ri-error-warning-line me-1"></i>
                                    <span id="capacityWarningText"></span>
                                </div>
                            </div>
                        @endif

                        {{-- Tombol aksi --}}
                        <div class="d-flex gap-2 align-items-center">
                            <a href="{{ route('user.students.index', ['userId' => $userId]) }}"
                               class="btn btn-light">
                                <i class="ri-arrow-left-line me-1"></i> Kembali
                            </a>
                            <button type="submit" class="btn btn-primary" id="submitBtn" disabled>
                                <i class="ri-upload-2-line me-1"></i> Import Sekarang
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            
            {{-- Info Penting --}}
            <div class="alert alert-warning py-2 px-3 small mb-2">
                <i class="ri-error-warning-line me-1"></i>
                <strong>Catatan:</strong> Baris yang NISN/NIK/NIS-nya sudah terdaftar akan <strong>diperbarui otomatis</strong>; bila ketiganya berubah dipakai pencocokan nama + tanggal lahir. NISN &amp; NIK harus unik, NIS unik per sekolah — nilai yang bentrok dengan santri lain tidak diubah dan dilaporkan. Semua kolom selain Nama &amp; JK boleh kosong.
            </div>
        </div>
    </div>
@endsection

@section('script')
<script>
function handleFileSelect(input) {
    var file = input.files[0];
    if (!file) return;

    var maxSize = 10 * 1024 * 1024;
    if (file.size > maxSize) {
        alert('Ukuran file maksimal 10MB.');
        input.value = '';
        return;
    }

    if (!file.name.match(/\.xlsx?$/i)) {
        alert('Format file harus .xlsx atau .xls');
        input.value = '';
        return;
    }

    var display = document.getElementById('fileNameDisplay');
    var dropZone = document.getElementById('dropZone');
    var submitBtn = document.getElementById('submitBtn');

    display.textContent = '✓ ' + file.name + ' (' + (file.size / 1024).toFixed(0) + ' KB)';
    display.style.color = '#198754';
    display.style.display = '';
    dropZone.style.borderColor = '#198754';
    submitBtn.disabled = false;
}

// Rombel capacity warning
(function() {
    var select = document.querySelector('select[name="study_group_id"]');
    var warnBox = document.getElementById('rombelCapacityWarning');
    var warnText = document.getElementById('capacityWarningText');
    var submitBtn = document.getElementById('submitBtn');

    if (!select || !warnBox || !submitBtn) return;

    function checkCapacity() {
        var opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) {
            warnBox.style.display = 'none';
            return;
        }
        // Format: "X — Name (Y slot tersisa)"
        var match = opt.textContent.match(/\((\d+) slot/);
        if (!match) {
            warnBox.style.display = 'none';
            return;
        }
        var remaining = parseInt(match[1], 10);
        var text = opt.textContent.split('(')[0].trim();
        if (remaining === 0) {
            warnText.textContent = '⚠️ Kapasitas penuh — pilih rombel lain.';
            warnBox.style.display = '';
            warnBox.className = 'alert alert-danger py-2 px-3 small mt-2 mb-0';
            submitBtn.disabled = true;
        } else if (remaining <= 5) {
            warnText.textContent = '⚠️ Hanya ' + remaining + ' slot tersisa untuk rombel ini.';
            warnBox.style.display = '';
            warnBox.className = 'alert alert-warning py-2 px-3 small mt-2 mb-0';
        } else {
            warnBox.style.display = 'none';
        }
    }

    select.addEventListener('change', checkCapacity);
    checkCapacity();
})();

// Drag & drop
var dropZone = document.getElementById('dropZone');
['dragenter', 'dragover'].forEach(function(evt) {
    dropZone.addEventListener(evt, function(e) {
        e.preventDefault();
        dropZone.classList.add('dragover');
    });
});
['dragleave', 'drop'].forEach(function(evt) {
    dropZone.addEventListener(evt, function(e) {
        e.preventDefault();
        dropZone.classList.remove('dragover');
    });
});
dropZone.addEventListener('drop', function(e) {
    var file = e.dataTransfer.files[0];
    if (file) {
        var input = document.getElementById('excelFile');
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        handleFileSelect(input);
    }
});
</script>

@if($importResult ?? session('import_result'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('importResultModal');
    if (el && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(el).show();
    }
});
</script>
@endif
@endsection
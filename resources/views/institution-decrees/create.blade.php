@extends('layouts.master')
@php $isEdit = isset($decree) && $decree; @endphp
@section('title') {{ $isEdit ? 'Edit SK & Matriks' : 'Tambah Surat Keputusan' }} @endsection

@section('css')
<style>
    #matrixBody td .subject-select { min-width: 140px; }
    #matrixBody td .d-flex > .btn-icon {
        width: 32px; height: 32px; padding: 0;
        display: inline-flex; align-items: center; justify-content: center;
    }
    #matrixBody td .badge.bg-warning-subtle,
    #matrixBody td .badge.bg-info-subtle {
        font-size: 0.75rem; font-weight: 500; padding: 0.4rem 0.6rem;
    }
    #matrixBody tr[id^="teacher-row-"] > td {
        vertical-align: top; padding-top: 0.75rem; padding-bottom: 0.75rem;
    }

    /* ── Kolom rombel: beri ruang kiri-kanan agar kode kelas tidak rapat ── */
    .matrix-table th.rombel-col,
    .matrix-table td.rombel-col {
        padding-left: 0.75rem;
        padding-right: 0.75rem;
        min-width: 62px;
    }

    /* ── Grid pemisah: garis tipis antar sel + garis tegas antar tingkat ── */
    .matrix-table {
        border-collapse: separate;
        border-spacing: 0;
    }
    .matrix-table th,
    .matrix-table td {
        border-right: 1px solid var(--bs-border-color);
        border-bottom: 1px solid var(--bs-border-color);
    }
    .matrix-table thead th {
        border-bottom: 1px solid var(--bs-border-color-translucent);
    }
    /* Garis tegas di awal kelompok kelas (1A, 2A, 3A, ...). */
    .matrix-table .grade-start {
        border-left: 2px solid var(--bs-secondary-border-subtle, var(--bs-border-color));
    }
    /* Selang-seling per tingkat kelas agar mudah dibedakan saat menggeser. */
    .matrix-table .grade-odd {
        background: var(--bs-tertiary-bg);
    }
    .matrix-table tbody tr:hover > td {
        background: var(--bs-table-hover-bg);
    }

    /* ── Header tabel tetap terlihat saat menggulir ── */
    .matrix-scroll {
        max-height: calc(100vh - 220px);
        overflow: auto;
        position: relative;
    }
    .matrix-scroll thead th {
        position: sticky;
        z-index: 3;
        background: var(--bs-tertiary-bg);
        box-shadow: inset 0 -1px 0 var(--bs-border-color);
    }
    /* Dua baris header: baris 1 menempel paling atas, baris 2 di bawahnya. */
    .matrix-scroll thead tr:nth-child(1) th { top: 0; }
    .matrix-scroll thead tr:nth-child(2) th { top: var(--matrix-head-row2, 38px); }

    /* Kolom identitas dibekukan agar nama tetap terlihat saat menggeser.
       Lebar dipatok supaya posisi kiri kolom berikutnya bisa dihitung pasti.
       Ditandai lewat class, bukan :nth-child, karena baris kedua header
       punya kolom yang urutannya berbeda (tanpa No/Nama/Jabatan). */
    .matrix-scroll thead th.freeze-col,
    .matrix-scroll tbody td.freeze-col {
        position: sticky;
        z-index: 2;
        background: var(--bs-body-bg);
        box-shadow: 1px 0 0 var(--bs-border-color);
    }
    .matrix-scroll thead th.freeze-col { z-index: 4; background: var(--bs-tertiary-bg); }

    .matrix-scroll .freeze-no {
        left: 0;
        min-width: 52px; max-width: 52px; width: 52px;
    }
    .matrix-scroll .freeze-nama {
        left: 52px;
        /* Lebar mengikuti nama terpanjang, dihitung saat render. */
        min-width: var(--name-col-width, 180px);
        max-width: var(--name-col-width, 180px);
        width: var(--name-col-width, 180px);
        white-space: normal;
        word-break: break-word;
        box-shadow: 2px 0 4px -2px rgba(0,0,0,.18);
    }

    /* ── Toolbar matriks: pencarian dan tombol sejajar satu baris ── */
    .toolbar-actions {
        display: flex;
        flex-wrap: nowrap;
        align-items: center;
        gap: .5rem;
    }
    .toolbar-actions > .btn {
        flex: 0 0 auto;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        white-space: nowrap;
    }
    .toolbar-actions > .btn-icon {
        width: 32px;
        padding: 0;
    }
    .toolbar-actions .toolbar-search {
        flex: 1 1 auto;
        min-width: 180px;
        max-width: 320px;
        /* Samakan tinggi input-group dengan tombol (32px) agar satu garis. */
        display: flex;
        flex-wrap: nowrap;
        height: 32px;
        align-self: center;
    }
    .toolbar-actions .toolbar-search > .input-group-text,
    .toolbar-actions .toolbar-search > .form-control {
        height: 32px;
        padding-top: 0;
        padding-bottom: 0;
    }
    .toolbar-actions .toolbar-search > .input-group-text {
        display: flex;
        align-items: center;
    }
    @media (max-width: 991.98px) {
        .toolbar-actions { flex-wrap: wrap; }
        .toolbar-actions .toolbar-search { flex: 1 1 100%; max-width: none; order: -1; }
    }
</style>
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Administrasi @endslot
        @slot('li_2') <a href="{{ route('user.institution-decrees.index', ['userId' => $userId]) }}">Surat Keputusan</a> @endslot
        @slot('title') {{ $isEdit ? 'Edit SK & Matriks Pembagian Tugas' : 'Buat SK & Matriks Pembagian Tugas' }} @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-check-line me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    <div id="draftRestoredAlert" class="alert alert-info alert-dismissible fade show d-none" role="alert">
        <i class="ri-draft-line me-1"></i> Draft tersimpan berhasil dipulihkan. Silakan lanjutkan pengeditan.
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>

    @if($isEdit)
        <div class="alert alert-light border d-flex flex-wrap gap-2 align-items-center py-2" role="alert">
            <i class="ri-archive-stack-line text-primary"></i>
            <span class="small">Isian halaman ini dicadangkan otomatis sebelum dikirim. Cadangan tersimpan di server setiap simpan berhasil.</span>
            <button type="button" class="btn btn-sm btn-light border ms-auto" id="restoreLocalBackupBtn">
                <i class="ri-history-line me-1"></i> Muat cadangan peramban
            </button>
            <a href="{{ route('user.institution-decrees.backups', ['userId' => $userId, 'id' => $decree->id]) }}"
               class="btn btn-sm btn-light border">
                <i class="ri-database-2-line me-1"></i> Riwayat cadangan SK
            </a>
        </div>
    @endif

    <div id="autosaveIndicator" class="position-fixed bottom-0 end-0 m-3 badge bg-success-subtle text-success d-none" style="z-index:1055;">
        <i class="ri-checkbox-circle-line me-1"></i><span id="autosaveText">Tersimpan otomatis</span>
    </div>

    <form method="POST" id="decreeForm"
          action="{{ $isEdit ? route('user.institution-decrees.update', ['userId' => $userId, 'id' => $decree->id]) : route('user.institution-decrees.store', ['userId' => $userId]) }}">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        {{-- Section 1: Info SK --}}
        <div class="card mb-3">
            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center" style="cursor:pointer"
                 onclick="document.getElementById('skInfoBody').classList.toggle('d-none')">
                <div>
                    <h5 class="card-title mb-0"><i class="ri-file-text-line me-2 text-primary"></i>Informasi Surat Keputusan</h5>
                    <p class="text-muted mb-0 small">Nomor, jenis, tahun ajaran, dan detail dasar SK.</p>
                </div>
                <i class="ri-arrow-down-s-line fs-4" id="skInfoArrow"></i>
            </div>
            <div class="card-body" id="skInfoBody">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Nomor SK <span class="text-danger">*</span></label>
                        <input type="text" name="decree_number" class="form-control" value="{{ old('decree_number', $isEdit ? $decree->decree_number : '066/PAH/SMPIT-Pi/E/VII/'.date('Y')) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Jenis SK <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" value="{{ $isEdit ? $decree->decree_type : 'SK Pembagian Tugas' }}" readonly>
                        <input type="hidden" name="decree_type" value="{{ $isEdit ? $decree->decree_type : 'SK Pembagian Tugas' }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Tahun Ajaran <span class="text-danger">*</span></label>
                        @php $ayValue = old('academic_year_id', $isEdit ? $decree->academic_year_id : ($selectedAyId ?? $activeYear?->id)); @endphp
                        <select name="academic_year_id" class="form-select" required id="aySelect">
                            <option value="">— Pilih —</option>
                            @foreach($academicYears as $ay)
                                <option value="{{ $ay->id }}" {{ (string) $ayValue === (string) $ay->id ? 'selected' : '' }}>
                                    {{ $ay->name }}@if($ay->semester_text) ({{ $ay->semester_text }})@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Sekolah <span class="text-danger">*</span></label>
                        @if($isEdit || (!$canSelectSchool && $selectedSchool))
                            <input type="text" class="form-control" value="{{ $selectedSchool?->name ?? $decree?->school?->name }}" readonly>
                            <input type="hidden" name="school_id" value="{{ $selectedSchoolId ?? $decree?->school_id }}">
                        @else
                            <select name="school_id" class="form-select" required id="schoolSelect">
                                <option value="">— Pilih Sekolah —</option>
                                @foreach($schools as $s)
                                    <option value="{{ $s->id }}" {{ (string)($selectedSchoolId ?? '') === (string)$s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-1">Judul SK <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" value="{{ old('title', $isEdit ? $decree->title : '') }}" required
                               placeholder="cth: PEMBAGIAN TUGAS MENGAJAR GURU SEMESTER GANJIL TAHUN AJARAN 2025/2026">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Tanggal Dikeluarkan <span class="text-danger">*</span></label>
                        <input type="date" name="issued_date" class="form-control" value="{{ old('issued_date', $isEdit ? $decree->issued_date?->format('Y-m-d') : date('Y-m-d')) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Tanggal Efektif <span class="text-danger">*</span></label>
                        <input type="date" name="effective_date" class="form-control" value="{{ old('effective_date', $isEdit ? $decree->effective_date?->format('Y-m-d') : date('Y-m-d')) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Tanggal Berakhir</label>
                        <input type="date" name="end_date" class="form-control" value="{{ old('end_date', $isEdit ? $decree->end_date?->format('Y-m-d') : '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Penandatangan</label>
                        <select name="signed_by" class="form-select">
                            <option value="">— Pilih —</option>
                            @php
                                // Default: kepala sekolah satuan pendidikan yang dipilih.
                                $defaultSignerId = $isEdit
                                    ? $decree->signed_by
                                    : app(\App\Services\Documents\SchoolLeaderService::class)->signerForSchool($selectedSchool ?? null)?->id;
                            @endphp
                            @foreach($signers as $s)
                                <option value="{{ $s->id }}" {{ (string) old('signed_by', $defaultSignerId) === (string) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Jabatan Penandatangan</label>
                        <input type="text" name="signed_position" class="form-control" value="{{ old('signed_position', $isEdit ? $decree->signed_position : 'Kepala Sekolah') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Status</label>
                        @if($isEdit)
                            <div class="pt-1">
                                @if($decree->status === 'active')
                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                @elseif($decree->status === 'archived')
                                    <span class="badge bg-secondary-subtle text-secondary">Arsip</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning">Draft</span>
                                @endif
                                <div class="small text-muted mt-1">Ubah lewat tombol Aktifkan / Nonaktifkan di daftar SK.</div>
                            </div>
                        @else
                            <select name="status" class="form-select">
                                @foreach(['draft' => 'Draft', 'active' => 'Aktif', 'archived' => 'Arsip'] as $statusValue => $statusLabel)
                                    <option value="{{ $statusValue }}" {{ old('status', 'draft') === $statusValue ? 'selected' : '' }}>{{ $statusLabel }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="col-12">
                        <label class="form-label small mb-1">Deskripsi</label>
                        <textarea name="description" class="form-control" rows="2">{{ old('description', $isEdit ? $decree->description : '') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 2: Matriks GTK --}}
        <div id="matrixSection">
            @php $byGrade = $studyGroups->groupBy(fn($sg) => $sg->gradeLevel->level ?? 0)->sortKeys(); @endphp

            @if($teachers->isEmpty())
                <x-empty-state colspan="1" title="Pilih sekolah terlebih dahulu"
                    message="Pilih sekolah di atas, lalu tabel GTK akan muncul di bawah.">
                    <i class="ri-government-line fs-1 d-block mb-2 text-muted"></i>
                </x-empty-state>
            @else
                <div class="alert alert-info mb-3 py-2 px-3 border">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted text-uppercase fw-bold mb-1" style="font-size:11px;">
                                Lampiran I. Surat Keputusan Kepala
                            </div>
                            <div class="fw-bold" id="infoSchool">
                                {{ $selectedSchool?->name ?? '— Seleksi Sekolah —' }}
                            </div>
                            <div class="mt-1" style="font-size:11px;">
                                <span id="infoNomor">NOMOR&nbsp;&nbsp;: <strong>—</strong></span> &nbsp;|&nbsp;
                                <span id="infoTanggal">TANGGAL : <strong>—</strong></span> &nbsp;|&nbsp;
                                <span id="infoTA">TA <strong>—</strong></span>
                            </div>
                            <div class="mt-1" style="font-size:11px;" id="infoTitle">
                                TENTANG : <strong>—</strong>
                            </div>
                        </div>
                        <div class="text-end text-muted" style="font-size:10px;">
                            Matriks Pembagian Tugas Mengajar
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed">
                        <div class="row g-3 align-items-center">
                            <div class="col-sm">
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <h5 class="card-title mb-0">Matriks Pembagian Tugas</h5>
                                    <span class="badge bg-primary-subtle text-primary">
                                        <i class="ri-group-line me-1"></i><span id="teacherCount">0</span> GTK
                                    </span>
                                    <span class="badge bg-info-subtle text-info">
                                        <i class="ri-stack-line me-1"></i>{{ $studyGroups->count() }} Rombel
                                    </span>
                                </div>
                                <p class="text-muted mb-0 small mt-1">Atur jabatan, mapel, dan tugas tambahan tiap GTK.</p>
                            </div>
                            <div class="col-sm-auto">
                                <div class="toolbar-actions">
                                    @if($isEdit)
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap flex-shrink-0"
                                                data-bs-toggle="modal" data-bs-target="#printSettingsModal" title="Pengaturan Cetak PDF">
                                            <i class="ri-printer-settings-line me-1"></i><span class="d-none d-lg-inline">Pengaturan Cetak</span>
                                        </button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-secondary flex-shrink-0" id="undoBtn" onclick="undoTable()" disabled title="Undo (Ctrl+Z)">
                                        <i class="ri-arrow-go-back-line"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-secondary flex-shrink-0" id="redoBtn" onclick="redoTable()" disabled title="Redo (Ctrl+Shift+Z)">
                                        <i class="ri-arrow-go-forward-line"></i>
                                    </button>

                                    <div class="input-group input-group-sm toolbar-search">
                                        <span class="input-group-text bg-white"><i class="ri-search-line text-muted"></i></span>
                                        <input type="search" id="rosterSearch" class="form-control" placeholder="Cari nama, jabatan, mapel..." oninput="filterRoster()">
                                    </div>

                                    @if($selectedSchool?->work_unit_id)
                                        <a href="{{ route('user.schools.satuan-kerja.task-hours', ['userId' => $userId, 'workUnitId' => $selectedSchool->work_unit_id]) }}"
                                           class="btn btn-sm btn-outline-info text-nowrap flex-shrink-0" target="_blank" title="Atur JP tugas tambahan">
                                            <i class="ri-settings-3-line me-1"></i><span class="d-none d-lg-inline">JP Tugas</span>
                                        </a>
                                    @endif

                                    <button type="button" class="btn btn-sm btn-outline-primary text-nowrap flex-shrink-0" onclick="showAddTask()" title="Tugas Tambahan">
                                        <i class="ri-user-settings-line me-1"></i><span class="d-none d-lg-inline">Tugas Tambahan</span>
                                    </button>

                                    <button type="button" class="btn btn-sm btn-outline-warning text-nowrap flex-shrink-0" onclick="resetTableData()" title="Kosongkan isian mapel & tugas pada formulir (tidak menghapus data SK di database)">
                                        <i class="ri-refresh-line me-1"></i><span class="d-none d-lg-inline">Kosongkan Isian</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info border-0 border-bottom rounded-0 py-2 mb-0">
                        <i class="ri-information-line me-1"></i>
                        Nama, jabatan, mapel, dan tugas tambahan berada pada baris yang sama. Jika GTK mengajar lebih dari satu mapel atau memiliki lebih dari satu tugas, baris ditambah mengikuti jumlah terbanyak. Total jam dihitung otomatis.
                    </div>
                    <div class="table-container matrix-scroll">
                        <table class="table table-hover table-sm align-middle table-freeze matrix-table mb-0">
                            <thead class="table-light text-center align-middle">
                                <tr>
                                    <th rowspan="2" class="text-nowrap freeze-col freeze-no">No</th>
                                    <th rowspan="2" class="text-nowrap freeze-col freeze-nama">Nama</th>
                                    <th rowspan="2" class="text-wrap">Jabatan</th>
                                    <th rowspan="2" class="text-wrap">Mapel</th>
                                    <th rowspan="2" class="text-wrap">Tugas Tambahan</th>
                                    @foreach($byGrade as $level => $groups)
                                        <th colspan="{{ $groups->count() }}" class="text-nowrap grade-start grade-{{ $loop->index % 2 === 0 ? 'odd' : 'even' }}">
                                            {{ $groups->first()->gradeLevel->name ?? "Kelas $level" }}
                                        </th>
                                    @endforeach                                    <th rowspan="2" class="text-nowrap">JP</th>
                                    <th rowspan="2" class="text-nowrap">Total Jam</th>
                                </tr>
                                <tr>
                                    @foreach($byGrade as $level => $groups)
                                        @foreach($groups as $sg)
                                            <th class="text-nowrap rombel-col {{ $loop->first ? 'grade-start' : '' }} grade-{{ $loop->parent->index % 2 === 0 ? 'odd' : 'even' }}">{{ $sg->name }}</th>
                                        @endforeach
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody id="matrixBody">
                                <tr>
                                    <td colspan="30" class="text-center text-muted py-4">
                                        <i class="ri-team-line fs-3 d-block mb-2"></i>
                                        Belum ada GTK pada satuan kerja ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        {{-- Submit --}}
        <div class="d-flex justify-content-start gap-2 sticky-bottom bg-body border-top z-3 py-2 mt-3">
            <a href="{{ route('user.institution-decrees.index', ['userId' => $userId]) }}" class="btn btn-light">Batal</a>
            <button type="button" class="btn btn-outline-primary" onclick="saveDraft(true)">
                <i class="ri-draft-line me-1"></i> Simpan Draft
            </button>
            <button type="submit" class="btn btn-primary">
                <i class="ri-save-line me-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan SK' }}
            </button>
        </div>

        <input type="hidden" name="assignments_json" id="assignmentsJson" value="">
        <input type="hidden" name="other_tasks_json" id="otherTasksJson" value="">
        <input type="hidden" name="positions_json" id="positionsJson" value="">
        <input type="hidden" name="allow_empty" id="allowEmptyInput" value="0">
    </form>

    {{-- Modal: Add Task --}}
    <div class="modal fade" id="addTaskModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-user-settings-line me-2 text-primary"></i>Tambah Tugas Tambahan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small mb-1">Guru</label>
                        <select id="taskTeacherSelect" class="form-select">
                            <option value="">— Pilih Guru —</option>
                            @foreach($teachers as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small mb-1">Jenis Tugas</label>
                        <select id="taskTypeSelect" class="form-select" onchange="toggleTaskFields()">
                            <option value="">— Pilih Jenis Tugas —</option>
                            <option value="koordinator">Koordinator Mata Pelajaran (pilih mapel)</option>
                            @foreach($taskTypeOptions as $type)
                                <option value="{{ $type['kode'] }}"
                                        data-code="{{ $type['kode'] }}"
                                        data-name="{{ $type['nama'] }}"
                                        data-type-id="{{ $type['id'] }}"
                                        data-pendamping="{{ ! empty($type['pendamping']) ? '1' : '0' }}"
                                        data-hours="{{ $type['hours'] ?? '' }}"
                                        data-settings-url="{{ $type['settings_url'] ?? '' }}">{{ $type['nama'] }}</option>
                            @endforeach
                            <option value="kesiswaan">Kesiswaan / PD / PO</option>
                            <option value="custom">Tugas Lain (Custom)</option>
                        </select>
                    </div>

                    <div class="mb-3" id="rombelSelectWrap">
                        <label class="form-label small mb-1">Rombel</label>
                        <select id="taskRombelSelect" class="form-select">
                            <option value="">— Pilih Rombel —</option>
                            @foreach($studyGroups as $sg)
                                <option value="{{ $sg->id }}">{{ $sg->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- JP tugas tambahan berasal dari pengaturan satuan kerja;
                         tidak diketik di sini agar tidak menyimpang. --}}
                    <div id="taskHoursOnlyWrap" style="display:none;">
                        <div class="mb-3">
                            <label class="form-label small mb-1">Jam per Minggu</label>
                            <input type="number" id="taskHoursOnly" class="form-control" value="" min="0" max="40" readonly>
                            <div id="taskHoursSource" class="form-text"></div>
                        </div>
                    </div>

                    {{-- Guru Pendamping: cukup pilih mapel, sama seperti memilih
                         mapel pada tugas mengajar. Kelasnya dicentang pada kolom
                         rombel di matriks. JP dihitung dari Peta Kurikulum. --}}
                    <div id="pendampingTaskWrap" class="mb-3" style="display:none;">
                        <label class="form-label small mb-1">Mapel yang didampingi</label>
                        <p class="text-muted small mb-2">
                            Pilih mapel yang didampingi. Kelasnya centang pada kolom rombel
                            di matriks. JP dihitung otomatis dari Peta Kurikulum.
                        </p>

                        <div id="pendampingTaskRows" class="d-flex flex-column gap-2"></div>

                        <button type="button" class="btn btn-sm btn-soft-primary mt-2"
                                onclick="addPendampingSlot()">
                            <i class="ri-add-line me-1"></i> Tambah Mapel
                        </button>
                    </div>

                    <div id="customTaskWrap" style="display:none;">
                        <div class="mb-3">
                            <label class="form-label small mb-1">Nama Tugas</label>
                            <input type="text" id="taskName" class="form-control" placeholder="cth: Wali Kelas 7A, Koordinator Bahasa">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small mb-1">Jam per Minggu</label>
                            <input type="number" id="taskHours" class="form-control" value="" min="0" max="40">
                        </div>
                    </div>

                    <div class="mb-3" id="koordinatorMapelWrap" style="display:none;">
                        <label class="form-label small mb-1">Mata Pelajaran</label>
                        <select id="koordinatorMapelSelect" class="form-select">
                            <option value="">— Pilih Mapel —</option>
                            @foreach($subjects as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="addTaskFromModal()">
                        <i class="ri-add-line me-1"></i> Tambah
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: pilih rombel untuk Wali Kelas --}}
    <div class="modal fade" id="taskRombelPickerModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-door-open-line me-2 text-primary"></i>Pilih Rombel Wali Kelas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small mb-1">Rombel</label>
                    <select id="taskRombelPickerSelect" class="form-select">
                        <option value="">— Pilih Rombel —</option>
                        @foreach($studyGroups as $sg)
                            <option value="{{ $sg->id }}">{{ $sg->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="confirmTaskRombel()">
                        <i class="ri-check-line me-1"></i> Tambahkan
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if($isEdit)
        @include('institution-decrees._print_settings_modal')
    @endif
@endsection

@section('script')
<script>
/* =====================================================================
   KONFIGURASI & STATE
   ===================================================================== */
const teachers        = {!! json_encode($teachers->map(function ($t) use ($crossUnitByTeacher, $currentPositions) {
    $cross = $crossUnitByTeacher->get($t->id);
    return [
        'id' => $t->id,
        'name' => $t->name,
        'role' => $t->getRoleNames()->first(),
        'position' => $currentPositions[$t->id] ?? 'GTK',
        'external' => (bool) $cross,
        'home_work_unit' => $cross?->homeWorkUnit?->name,
        'recommended_subject' => $cross?->subject?->name,
        'cross_unit_assignment_id' => $cross?->id,
    ];
})->values()->toArray()) !!};
// `multi` = boleh diampu lebih dari satu guru pada rombel yang sama
// (Tahfidz/Hadits). Dihitung di server agar sama dengan aturan simpan.
const subjects        = {!! json_encode($subjects->map(fn($s) => [
    'id' => $s->id,
    'name' => $s->name,
    'multi' => $s->allowsMultipleTeachers(),
])->values()->toArray()) !!};
const studyGroups     = {!! json_encode($studyGroups->map(fn($sg) => ['id' => $sg->id, 'name' => $sg->name, 'level' => $sg->gradeLevel->level ?? 0, 'gradeLevelId' => $sg->grade_level_id, 'track' => strtolower((string) ($sg->peminatan ?? ''))])->toArray()) !!};
const currentAssignments = {!! json_encode($currentAssignments) !!};
const currentTasks       = {!! json_encode($currentTasks) !!};
const currentPositions   = {!! json_encode($currentPositions) !!};
const currentPositionIds = {!! json_encode($currentPositionIds) !!};
const positionOptions    = {!! json_encode($positionOptions) !!};
const jpDefaults         = {!! json_encode($jpDefaults) !!};
const taskTypeOptions    = {!! json_encode($taskTypeOptions) !!};
// Guru Pendamping: mapel yang boleh didampingi + JP per tingkat dari
// Peta Kurikulum. Kunci "grade_level_id|subject_id|jurusan" — mapel bisa
// punya JP berbeda untuk tiap jurusan (3 JP di IPA, 2 JP di Bahasa).
const pendampingSubjectIds     = {!! json_encode(array_values($pendampingSubjects ?? [])) !!};
const pendampingHoursByGrade   = {!! json_encode($pendampingHoursByGrade ?? []) !!};
// SD IT kelas 1–3: aturan mapel Wali Kelas otomatis. Kosong untuk jenjang lain.
const autoWaliSubjects   = {!! json_encode($autoWaliSubjects ?? []) !!};
const draftStorageKey    = {!! json_encode('institution-decree-draft:v3:'.$userId.':'.($selectedSchoolId ?? 'none').':'.($selectedAyId ?? 'none').':'.($isEdit ? $decree->id : 'new')) !!};
const AUTOSAVE_DELAY     = 2500;

// Field yang tidak boleh ikut draft: token CSRF & method hanya berlaku untuk
// sesi/halaman saat draft dibuat. Memulihkannya membuat form mengirim token
// kedaluwarsa → HTTP 419 saat menyimpan.
const DRAFT_IGNORED_FIELDS = ['_token', '_method'];
// Nilai yang diisi saat submit; jangan ikut dipulihkan dari draft.
const DRAFT_SUBMIT_FIELDS = ['assignments_json', 'other_tasks_json', 'positions_json', 'allow_empty'];

const gradeCols = studyGroups.map(sg => ({ id: sg.id, name: sg.name, level: sg.level }));

/**
 * Selang-seling warna per tingkat kelas. Peringkat level dipakai (bukan
 * nilainya) supaya 1, 2, 3 … tetap bergantian walau ada level yang kosong.
 */
const gradeBands = [...new Set(gradeCols.map(sg => String(sg.level)))].sort((a, b) => Number(a) - Number(b));
function gradeBand(level) {
    const idx = gradeBands.indexOf(String(level));
    return idx % 2 === 0 ? 'odd' : 'even';
}

let activeSubjects = {};
let activeTasks    = {};
let teacherCounter = 0;
let matrixTeacherOrder = [];
let undoStack = [];
let redoStack = [];
let autosaveTimer = null;
let isSubmitting = false;
// Diisi tombol Kosongkan: menandai bahwa matriks memang dikosongkan pengguna,
// sehingga server boleh menyimpan payload kosong.
let allowEmptySubmit = false;

/* =====================================================================
   UTILITAS
   ===================================================================== */
function showWarning(message, title = 'Perhatian') {
    if (window.Swal) {
        Swal.fire({ icon: 'warning', title, text: message, confirmButtonText: 'Mengerti' });
    } else { alert(message); }
}

/**
 * Notifikasi ringan tanpa tombol: cukup memberi tahu apa yang baru dipindah.
 * Memakai toast SweetAlert agar tidak menghalangi pengisian matriks.
 */
function showSuccess(message) {
    if (window.Swal && Swal.mixin) {
        Swal.mixin({
            toast: true,
            position: 'top-end',
            icon: 'success',
            timer: 2600,
            showConfirmButton: false,
            timerProgressBar: true,
        }).fire({ title: message });
        return;
    }

    showWarning(message, 'Berhasil');
}

function confirmRemoval(title, text, onConfirm) {
    if (window.Swal) {
        Swal.fire({ icon: 'warning', title, text, showCancelButton: true, confirmButtonText: 'Ya, hapus', cancelButtonText: 'Batal' })
            .then(result => { if (result.isConfirmed) onConfirm(); });
        return;
    }
    if (confirm(text)) onConfirm();
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[ch]));
}

function positionOptionsHtml(tid) {
    const current = currentPositionIds[tid] || '';
    const currentName = currentPositions[tid] || '';
    const hasCurrent = positionOptions.some(p => String(p.id) === String(current));
    const keep = (!hasCurrent && currentName && currentName !== 'GTK')
        ? `<option value="__keep__" selected>${escapeHtml(currentName)}</option>` : '';
    return '<option value="">GTK</option>' + keep + positionOptions.map(p =>
        `<option value="${p.id}" ${String(current) === String(p.id) ? 'selected' : ''}>${escapeHtml(p.name)}</option>`
    ).join('');
}

function subjectOptionsHtml(sid, tid) {
    const used = (activeSubjects[tid] || []).map(s => String(s.id || '')).filter(id => id && id !== String(sid));
    return '<option value="">— Pilih Mapel —</option>' + subjects.map(s => {
        const disabled = used.includes(String(s.id)) ? 'disabled' : '';
        return `<option value="${s.id}" ${String(s.id) === String(sid) ? 'selected' : ''} ${disabled}>${escapeHtml(s.name)}</option>`;
    }).join('');
}

function subjectJp(tid, sid) {
    if (!sid) return 0;
    const row = document.getElementById(`sub-row-${tid}-${sid}`);
    if (!row) return 0;
    let total = 0;
    row.querySelectorAll('.rombel-toggle:checked').forEach(t => { total += parseFloat(t.dataset.hours) || 0; });
    return total;
}

/* ---------------------------------------------------------------------
   MAPEL REPEATER — format identik dengan Tugas Tambahan:
   - mapel terpilih ditampilkan sebagai badge + tombol + / trash
   - slot kosong (select) hanya muncul saat user klik tombol +
   - jika belum ada mapel & tidak ada slot kosong → tampilkan tombol + saja
   --------------------------------------------------------------------- */
/* =====================================================================
   RENDER MATRIKS: satu baris = satu pasangan mapel/tugas.
   Jumlah baris per GTK = max(jumlah mapel, jumlah tugas), minimal 1.
   ===================================================================== */
function subjectTotalHours(sub) {
    if (!sub || !sub.hours) return 0;
    return Object.values(sub.hours).reduce((sum, h) => sum + (parseFloat(h) || 0), 0);
}

// JP dari Peta Kurikulum untuk satu mapel × rombel, mengikuti jurusan rombel.
// Mapel berjurusan punya JP sendiri (3 JP di IPA, 2 JP di Bahasa), jadi
// rombel jurusan IPA tidak boleh membaca JP jurusan Bahasa dan sebaliknya.
function petaHoursFor(subjectId, sgId) {
    const sg = studyGroups.find(s => String(s.id) === String(sgId));
    if (!sg) return null;
    const base = `${sg.gradeLevelId}|${subjectId}`;
    const track = sg.track || '';
    const umum = pendampingHoursByGrade[`${base}|`];

    if (track) {
        return pendampingHoursByGrade[`${base}|${track}`] ?? umum ?? null;
    }

    const semua = Object.keys(pendampingHoursByGrade)
        .filter(k => k.startsWith(base + '|'))
        .map(k => parseFloat(pendampingHoursByGrade[k]) || 0);

    return semua.length ? Math.max(...semua) : null;
}

/**
 * JP rombel yang berbeda dari Peta Kurikulum jurusannya. Tujuan: angka
 * mencurigakan terlihat saat menyimpan SK, sebelum menjadi beban guru.
 *
 * @returns {Array<{subject: string, group: string, sk: number, peta: number}>}
 */
function jpMismatches() {
    const hasil = [];
    const namaMapel = id => subjectNameOf(id) || id;

    Object.entries(activeSubjects).forEach(([tid, subs]) => {
        (subs || []).forEach(sub => {
            if (!sub || !sub.id || !sub.hours) return;
            Object.entries(sub.hours).forEach(([sgId, h]) => {
                const sk = parseFloat(h) || 0;
                if (sk <= 0) return;
                const peta = petaHoursFor(sub.id, sgId);
                if (peta === null) return;
                if (Number(sk) !== Number(peta)) {
                    const sg = studyGroups.find(s => String(s.id) === String(sgId));
                    hasil.push({ subject: namaMapel(sub.id), group: sg ? sg.name : sgId, sk, peta });
                }
            });
        });
    });

    return hasil;
}

function jpMismatchHtml(item) {
    return `${escapeHtml(item.subject)} ${escapeHtml(item.group)}: ${item.sk} JP (peta ${item.peta} JP)`;
}

function teacherTotalHours(tid) {
    const subjectHours = (activeSubjects[tid] || []).reduce((sum, sub) => sum + (sub.id ? subjectTotalHours(sub) : 0), 0);
    const taskHours = (activeTasks[tid] || []).reduce((sum, task) => sum + (parseFloat(task.hours) || 0), 0);
    return subjectHours + taskHours;
}

function positionControlHtml(teacher, tid) {
    if (teacher.external) {
        return `<span class="badge bg-info-subtle text-info">${escapeHtml(teacher.position || 'GTK')}</span>`;
    }

    return `<select class="form-select form-select-sm position-select" data-teacher-id="${tid}" onchange="changePosition(this)" style="min-width:180px">
        ${positionOptionsHtml(tid)}
    </select>`;
}

function mapelCellHtml(tid, sub, index, subjectCount) {
    if (sub && sub.id) {
        return `<div class="d-flex align-items-center gap-1">
            <span class="badge bg-warning-subtle text-warning text-nowrap flex-grow-1 text-start">${escapeHtml(sub.name || '')}</span>
            <button type="button" class="btn btn-sm btn-icon btn-soft-primary flex-shrink-0"
                    onclick="addSubjectSlot('${tid}')" title="Tambah Mapel">
                <i class="ri-add-line"></i>
            </button>
            <button type="button" class="btn btn-sm btn-icon btn-soft-danger flex-shrink-0"
                    onclick="removeSubjectItem('${tid}', '${escapeHtml(sub.id)}')" title="Hapus Mapel">
                <i class="ri-delete-bin-6-line"></i>
            </button>
        </div>`;
    }

    if (sub && !sub.id) {
        return `<div class="d-flex align-items-center gap-1">
            <select class="form-select form-select-sm subject-select flex-grow-1"
                    data-teacher-id="${tid}" data-sub-index="${index}"
                    data-searchable data-placeholder="Cari mapel..."
                    onchange="changeSubject(this)">
                ${subjectOptionsHtml('', tid)}
            </select>
            <button type="button" class="btn btn-sm btn-icon btn-soft-danger flex-shrink-0"
                    onclick="removeSubjectItem('${tid}', '')" title="Batal">
                <i class="ri-delete-bin-6-line"></i>
            </button>
        </div>`;
    }

    if (index === subjectCount) {
        return `<button type="button" class="btn btn-sm btn-icon btn-soft-primary"
                        onclick="addSubjectSlot('${tid}')" title="Tambah Mapel">
            <i class="ri-add-line"></i>
        </button>`;
    }

    return '';
}

function taskCellHtml(tid, task, index, taskCount, taskPair) {
    if (task) {
        // Index asli pada activeTasks (baris bisa dipecah per mapel).
        const removeIndex = activeTasks[tid] ? activeTasks[tid].indexOf(task) : index;
        // Guru Pendamping ditulis "Guru Pendamping | Matematika" pada baris
        // mapelnya, sejajar dengan rombel yang dicentang.
        const subjectsLabel = taskPair
            ? (taskPair.subject || subjectNameOf(taskPair.subject_id))
            : '';
        // Baris Guru Pendamping memakai JP mapelnya sendiri, bukan total tugas.
        const hours = taskPair ? pendampingPairHours(taskPair, tid) : task.hours;
        const label = subjectsLabel
            ? `${escapeHtml(task.name || '')} | ${escapeHtml(subjectsLabel)}`
            : escapeHtml(task.name || '');

        return `<div class="d-flex align-items-center gap-1">
            <span class="badge bg-info-subtle text-info flex-grow-1 text-start">
                ${label}${hours ? ` · ${hours} JP` : ''}
            </span>
            <button type="button" class="btn btn-sm btn-icon btn-soft-primary flex-shrink-0"
                    onclick="showAddTask('${tid}')" title="Tambah Tugas Tambahan">
                <i class="ri-add-line"></i>
            </button>
            <button type="button" class="btn btn-sm btn-icon btn-soft-danger flex-shrink-0"
                    onclick="removeActiveTask('${tid}', ${removeIndex})" title="Hapus tugas">
                <i class="ri-delete-bin-6-line"></i>
            </button>
        </div>`;
    }

    if (index === taskCount) {
        return `<button type="button" class="btn btn-sm btn-icon btn-soft-info"
                        onclick="showAddTask('${tid}')" title="Tambah Tugas Tambahan">
            <i class="ri-add-line"></i>
        </button>`;
    }

    return '';
}

function rombelCellHtml(tid, sub, sg) {
    if (!sub || !sub.id) return '';

    const stored = sub.hours ? sub.hours[sg.id] : null;
    const checked = stored !== null && stored !== undefined && Number(stored) > 0;
    const defaultHours = jpDefaults[`${sub.id}|${sg.id}`] ?? '';
    const hours = checked ? stored : defaultHours;

    return `<label class="form-check d-inline-flex flex-column align-items-center gap-1 m-0">
        <input type="checkbox" class="form-check-input rounded-circle rombel-toggle m-0"
               data-tid="${tid}" data-sid="${sub.id}" data-sgid="${sg.id}"
               data-hours="${hours}" data-default="${defaultHours}"
               onchange="toggleRombel(this)" title="Pilih rombel" ${checked ? 'checked data-active="1"' : 'data-active="0"'}>
        <span class="jp-badge small fw-semibold text-success ${checked ? '' : 'd-none'}">${hours || 0} JP</span>
    </label>`;
}

/**
 * Baris mapel milik tugas Guru Pendamping. Mapel tidak punya jam sendiri di
 * activeSubjects — JP dihitung dari Peta Kurikulum setelah kelas dicentang
 * pada kolom rombel, persis seperti tugas mengajar.
 */
function isPendampingTask(task) {
    return !!task && Array.isArray(task.pendamping) && task.pendamping.length > 0;
}

/**
 * Ubah daftar tugas menjadi baris: tugas biasa memakai satu baris, tugas Guru
 * Pendamping dipecah per mapel sehingga rombel-nya sejajar dengan mapel itu.
 */
function pendampingTaskRows(tasks) {
    return tasks.flatMap(task => {
        if (!isPendampingTask(task)) return [{ task, pair: null }];
        return task.pendamping.map(pair => ({ task, pair }));
    });
}

/**
 * Susun baris tugas agar tiap pasangan Guru Pendamping duduk pada baris mapel
 * yang sama (mapel | Guru Pendamping | Mapel | rombel). Tugas biasa ditaruh
 * lebih dulu, lalu pasangan pendamping ditempatkan ke indeks mapelnya; sisa
 * baris tanpa pasangan dibiarkan kosong agar jumlah baris tetap cukup.
 */
/**
 * Susun baris tugas. Pasangan Guru Pendamping WAJIB duduk pada baris mapelnya
 * (indeks mapel di kolom Mapel), supaya label "Guru Pendamping | Mapel" dan
 * centang rombelnya sejajar dengan mapel itu. Tugas biasa (Wali Kelas, dll.)
 * memakai baris kosong yang tersisa lebih dulu, lalu baris baru.
 */
function alignedTaskRows(tasks, subjects) {
    const rows = [];
    const ensure = index => { while (rows.length <= index) rows.push(null); };
    const subjectIndex = pair => subjects.findIndex(s => s && String(s.id) === String(pair.subject_id));

    // 1) Pasangan pendamping dikunci ke baris mapelnya.
    tasks.forEach(task => {
        if (!isPendampingTask(task)) return;
        task.pendamping.forEach(pair => {
            let at = subjectIndex(pair);
            if (at === -1) {
                at = 0;
                while (rows[at]) at++;
            }
            ensure(at);
            if (!rows[at]) rows[at] = { task, pair };
        });
    });

    // 2) Tugas biasa memakai baris kosong lebih dulu agar tidak menambah baris.
    tasks.forEach(task => {
        if (isPendampingTask(task)) return;
        ensure(0);
        let at = rows.findIndex(r => !r);
        if (at === -1) at = rows.length;
        ensure(at);
        rows[at] = { task, pair: null };
    });

    // 3) Pasangan yang tidak dapat baris mapel (mapelnya tidak terdaftar)
    //    tetap harus tampil: taruh pada baris baru di akhir.
    tasks.forEach(task => {
        if (!isPendampingTask(task)) return;
        task.pendamping.forEach(pair => {
            const placed = rows.some(r => r && r.pair === pair);
            if (placed) return;
            rows.push({ task, pair });
        });
    });

    return rows;
}

function pendampingRombelCellHtml(tid, task, pair, sg) {
    const subjectId = pair.subject_id;
    if (!subjectId) return '';

    // Kelas yang sudah dipilih tersimpan sebagai group_ids pada pasangan.
    const chosen = Array.isArray(pair.group_ids) ? pair.group_ids.map(String) : [];
    const checked = chosen.includes(String(sg.id));
    const hours = pendampingHoursFor(subjectId, sg.id);

    return `<label class="form-check d-inline-flex flex-column align-items-center gap-1 m-0">
        <input type="checkbox" class="form-check-input rounded-circle pendamping-rombel-toggle m-0"
               data-tid="${tid}" data-sid="${subjectId}" data-sgid="${sg.id}"
               onchange="togglePendampingRombel(this)" title="Pilih rombel"
               ${checked ? 'checked' : ''}>
        <span class="jp-badge small fw-semibold text-success ${checked ? '' : 'd-none'}">${hours || 0} JP</span>
    </label>`;
}

function togglePendampingRombel(toggle) {
    const tid = toggle.dataset.tid;
    const subjectId = String(toggle.dataset.sid);
    const sgId = String(toggle.dataset.sgid);
    const tasks = activeTasks[tid] || [];

    // Semua baris Guru Pendamping dengan mapel ini pada GTK tersebut ikut
    // berubah, karena kelas berlaku untuk mapel, bukan untuk satu baris.
    tasks.forEach(task => {
        if (!Array.isArray(task.pendamping)) return;
        task.pendamping.forEach(pair => {
            if (String(pair.subject_id) !== subjectId) return;
            pair.group_ids = Array.isArray(pair.group_ids) ? pair.group_ids.map(String) : [];
            const at = pair.group_ids.indexOf(sgId);
            if (toggle.checked && at === -1) pair.group_ids.push(sgId);
            if (!toggle.checked && at !== -1) pair.group_ids.splice(at, 1);
            pair.rombel = pair.group_ids
                .map(id => studyGroups.find(sg => String(sg.id) === id)?.name)
                .filter(Boolean);
        });
    });

    recalcPendampingHours(tid);
    renderMatrix();
    scheduleAutosave();
}

/** Hitung ulang JP tugas Guru Pendamping dari pasangan mapel-kelas. */
function recalcPendampingHours(tid) {
    (activeTasks[tid] || []).forEach(task => {
        if (!Array.isArray(task.pendamping) || !task.pendamping.length) return;
        // Kelas yang sudah dihitung sebagai mapel ajar tidak dihitung lagi di
        // sini, sama seperti JP barisnya — agar Total Jam tidak dobel.
        task.hours = task.pendamping.reduce((sum, pair) => sum + pendampingPairHours(pair, tid), 0);
    });
}

function renderTeacherRows(tbody, teacher, tid, number) {
    const subjects = activeSubjects[tid] || [];
    const tasks = activeTasks[tid] || [];
    // Tugas Guru Pendamping dipecah menjadi satu baris per mapel agar rombel
    // yang dicentang sejajar dengan mapelnya, tanpa baris tambahan terpisah.
    const taskRows = alignedTaskRows(tasks, subjects);
    const rowCount = Math.max(subjects.length, taskRows.length, 1);

    for (let index = 0; index < rowCount; index++) {
        const sub = subjects[index] || null;
        const rowEntry = taskRows[index] || null;
        const task = rowEntry ? rowEntry.task : null;
        const taskPair = rowEntry ? rowEntry.pair : null;
        const tr = document.createElement('tr');
        tr.dataset.teacher = tid;
        tr.dataset.rowIndex = index;
        if (index === 0) tr.id = `teacher-row-${tid}`;

        let cells = '';

        if (index === 0) {
            cells += `<td rowspan="${rowCount}" class="text-center fw-semibold freeze-col freeze-no">${number}</td>`;
            cells += `<td rowspan="${rowCount}" class="fw-semibold freeze-col freeze-nama">
                ${escapeHtml(teacher.name)}
                ${teacher.external ? `<div class="small text-info"><i class="ri-building-2-line me-1"></i>GTK Penugasan Pondok${teacher.home_work_unit ? ` · ${escapeHtml(teacher.home_work_unit)}` : ''}</div>` : ''}
            </td>`;
            cells += `<td rowspan="${rowCount}" class="text-wrap">${positionControlHtml(teacher, tid)}</td>`;
        }

        cells += `<td class="text-wrap">${mapelCellHtml(tid, sub, index, subjects.length)}</td>`;
        cells += `<td class="text-wrap">${taskCellHtml(tid, task, index, taskRows.length, taskPair)}</td>`;
        // Tugas Guru Pendamping memakai barisnya sendiri: kolom rombel menampilkan
        // centang kelas untuk mapelnya, sejajar dengan label tugas — tanpa baris
        // tambahan di bawahnya.
        cells += gradeCols.map((sg, gi) => {
            const cls = `text-center rombel-col ${gi > 0 && sg.level !== gradeCols[gi - 1].level ? 'grade-start' : ''} grade-${gradeBand(sg.level)}`;
            if (taskPair) {
                return `<td class="${cls}">${pendampingRombelCellHtml(tid, task, taskPair, sg)}</td>`;
            }
            return `<td class="${cls}">${rombelCellHtml(tid, sub, sg)}</td>`;
        }).join('');
        // JP baris = total semua yang tercantum di baris itu: mapel (kalau ada)
        // + tugas (pendamping memakai JP mapel-kelasnya).
        const rowMapelHours = sub && sub.id ? subjectTotalHours(sub) : 0;
        const rowTaskHours = task
            ? (taskPair ? pendampingPairHours(taskPair, tid) : (parseFloat(task.hours) || 0))
            : 0;
        cells += `<td class="text-center fw-semibold row-jp">${rowMapelHours + rowTaskHours}</td>`;

        if (index === 0) {
            cells += `<td rowspan="${rowCount}" class="text-center fw-bold" id="teacher-total-${tid}">${teacherTotalHours(tid)}</td>`;
        }

        tr.innerHTML = cells;
        tbody.appendChild(tr);
    }

}

/**
 * Peringkat jabatan, cermin dari App\Services\DecreePositionOrdering agar
 * urutan baris di layar sama dengan urutan matriks saat dicetak.
 * 1 KSP, 2 Wakil, 3 Kepala unit, 4 Koordinator, 5 Guru, 6 Staf, 7 Tata Usaha.
 */
function jabatanRank(position) {
    const name = String(position || '').toLowerCase().trim().replace(/\s+/g, ' ');
    if (!name) return 8;

    const starts = prefix => name.startsWith(prefix);
    const has = needle => name.includes(needle);
    const isTu = has('tata usaha') || /\btu\b/.test(name);

    if (starts('wakil') || starts('wadir') || starts('wakasek')) return 2;

    const isKepala = starts('kepala') || starts('ketua');
    if (isKepala && !isTu && (has('satuan pendidikan') || has('sekolah') || has('madrasah')
        || starts('mudir') || starts('direktur') || starts('pengasuh'))) {
        return 1;
    }
    if (starts('mudir') || starts('direktur')) return 1;

    if (isTu && !isKepala && !starts('koordinator')) return 7;
    if (isKepala) return 3;
    if (starts('koordinator')) return 4;
    if (starts('guru') || has(' guru')) return 5;
    if (starts('staf') || starts('staff') || starts('tenaga') || isTu) return 6;

    return 8;
}

function teacherSortKey(t) {
    const position = currentPositions[t.id] || t.position || '';
    return String(jabatanRank(position)).padStart(2, '0') + '|' + String(t.name || '').toLowerCase();
}

function renderMatrix() {
    const tbody = document.getElementById('matrixBody');
    if (!tbody) return;

    tbody.innerHTML = '';

    if (!matrixTeacherOrder.length) {
        tbody.innerHTML = `<tr><td colspan="30" class="text-center text-muted py-4">
            <i class="ri-team-line fs-3 d-block mb-2"></i>Belum ada GTK pada satuan kerja ini.
        </td></tr>`;
        return;
    }

    // Baris selalu diurutkan berdasarkan jabatan (tertinggi lebih dulu), bukan
    // urutan penambahan atau urutan draft. Nama hanya penentu bila jabatan sama.
    // GTK yang tidak ditemukan pada daftar tetap dihitung agar Nomor tidak bolong.
    const ordered = matrixTeacherOrder
        .map(tid => ({ tid, teacher: teachers.find(t => String(t.id) === String(tid)) }))
        .sort((a, b) => {
            if (!a.teacher) return 1;
            if (!b.teacher) return -1;
            return teacherSortKey(a.teacher).localeCompare(teacherSortKey(b.teacher));
        });

    let number = 0;
    ordered.forEach(entry => {
        if (!entry.teacher) return;
        number += 1;
        renderTeacherRows(tbody, entry.teacher, entry.tid, number);
    });

    if (typeof window.initSearchableSelects === 'function') {
        window.initSearchableSelects(tbody);
    }

    fitNameColumn();
    syncStickyHeaderOffset();

    document.getElementById('teacherCount').textContent = matrixTeacherOrder.length;
    refreshTotal();
    filterRoster();
}

/**
 * Lebar kolom Nama mengikuti nama GTK terpanjang (termasuk keterangan
 * "GTK Penugasan Pondok"), supaya nama tidak terpotong dan tidak menyisakan
 * ruang kosong. Diukur dari teks dengan kanvas agar tidak memicu reflow
 * berulang, lalu dipatok lewat variabel CSS.
 */
function fitNameColumn() {
    const table = document.querySelector('.matrix-table');
    if (!table) return;

    const names = teachers.map(t => t.name || '').filter(Boolean);
    if (!names.length) return;

    // Ukur memakai font sel Nama agar hasilnya sama dengan tampilan.
    const cell = table.querySelector('tbody td.freeze-nama');
    const style = cell ? window.getComputedStyle(cell) : null;
    const font = style ? `${style.fontWeight} ${style.fontSize} ${style.fontFamily}` : '600 14px sans-serif';

    const canvas = fitNameColumn._canvas || (fitNameColumn._canvas = document.createElement('canvas'));
    const ctx = canvas.getContext('2d');
    ctx.font = font;

    const PADDING = 46;   // padding sel + jarak aman
    const MIN = 160;
    const MAX = 340;      // batas agar tabel tidak melebar berlebihan

    const widest = names.reduce((max, name) => Math.max(max, ctx.measureText(name).width), 0);
    const width = Math.min(MAX, Math.max(MIN, Math.ceil(widest) + PADDING));

    document.querySelector('.matrix-scroll')?.style.setProperty('--name-col-width', width + 'px');
}

function refreshTotal(tid) {
    const tids = tid ? [tid] : matrixTeacherOrder;

    tids.forEach(t => {
        const subjects = activeSubjects[t] || [];
        const taskRows = alignedTaskRows(activeTasks[t] || [], subjects);

        // JP baris = mapel + tugas yang berada pada baris yang sama. Dihitung
        // dari baris yang sudah disusun agar hasilnya sama dengan render.
        document.querySelectorAll(`tr[data-teacher="${t}"][data-row-index]`).forEach(row => {
            const index = parseInt(row.dataset.rowIndex, 10);
            const sub = subjects[index] || null;
            const entry = taskRows[index] || null;
            const mapelHours = sub && sub.id ? subjectTotalHours(sub) : 0;
            const taskHours = entry
                ? (entry.pair ? pendampingPairHours(entry.pair, t) : (parseFloat(entry.task.hours) || 0))
                : 0;

            const cell = row.querySelector('.row-jp');
            if (cell) cell.textContent = mapelHours + taskHours;
        });

        const totalEl = document.getElementById(`teacher-total-${t}`);
        if (totalEl) totalEl.textContent = teacherTotalHours(t);
    });
}

/** Pasangan mapel-kelas milik GTK untuk satu mapel pendamping. */
function pendampingPairOf(tid, subjectId) {    for (const task of (activeTasks[tid] || [])) {
        if (!Array.isArray(task.pendamping)) continue;
        const pair = task.pendamping.find(p => String(p.subject_id) === String(subjectId));
        if (pair) return pair;
    }
    return null;
}

/**
 * JP pasangan mapel–kelas. Kelas yang sudah dihitung sebagai mapel ajar milik
 * GTK yang sama tidak dihitung lagi, agar JP wali kelas di kelasnya sendiri
 * tidak dobel dengan baris pendamping (centangnya tetap tampil).
 */
function pendampingPairHours(pair, tid) {
    const taughtHours = tid
        ? ((activeSubjects[tid] || []).find(s => String(s.id) === String(pair.subject_id))?.hours || {})
        : {};

    return (pair.group_ids || []).reduce((acc, gid) => {
        if (parseFloat(taughtHours[gid]) > 0) return acc;
        return acc + pendampingHoursFor(pair.subject_id, gid);
    }, 0);
}

function refreshSubjectRepeater() {
    renderMatrix();
}

/* =====================================================================
   AKSI MATRIKS
   ===================================================================== */
function addTeacherToMatrix(teacherId) {
    const sel = document.getElementById('newTeacherSelect');
    const tid = teacherId || (sel ? sel.value : null);
    if (!tid) { showWarning('Pilih guru terlebih dahulu.'); return; }
    if (matrixTeacherOrder.some(id => String(id) === String(tid))) { showWarning('Guru sudah ada di tabel.'); return; }

    const teacher = teachers.find(t => String(t.id) === String(tid));
    if (!teacher) return;

    matrixTeacherOrder.push(tid);
    activeSubjects[tid] = activeSubjects[tid] || [];
    activeTasks[tid] = activeTasks[tid] || (currentTasks[tid] ? currentTasks[tid].slice() : []);
    teacherCounter = matrixTeacherOrder.length;

    if (sel) {
        sel.querySelector(`option[value="${tid}"]`)?.remove();
        sel.value = '';
    }

    renderMatrix();
}

function addSubjectSlot(tid) {
    activeSubjects[tid] = activeSubjects[tid] || [];

    if (activeSubjects[tid].some(item => !item.id)) {
        const empty = document.querySelector(`#matrixBody select[data-teacher-id="${tid}"][data-sub-index]`);
        if (empty) { if (window.jQuery && jQuery(empty).data('select2')) jQuery(empty).select2('open'); else empty.focus(); }
        return;
    }

    activeSubjects[tid].push({ id: '', name: '', hours: {} });
    renderMatrix();

    const select = document.querySelector(`#matrixBody select[data-teacher-id="${tid}"][data-sub-index]`);
    if (select) { if (window.jQuery && jQuery(select).data('select2')) jQuery(select).select2('open'); else select.focus(); }
}

function changeSubject(select) {
    const tid = select.dataset.teacherId;
    const index = parseInt(select.dataset.subIndex);
    const newSid = select.value;
    if (!tid || !newSid || Number.isNaN(index)) return;

    const subject = subjects.find(s => String(s.id) === String(newSid));
    if (!subject) return;

    const entries = activeSubjects[tid] || [];
    if (entries.some((s, i) => i !== index && String(s.id) === String(newSid))) {
        showWarning('Mapel tersebut sudah ada untuk GTK ini.');
        select.value = '';
        return;
    }

    const current = entries[index] || { id: '', name: '', hours: {} };
    current.id = newSid;
    current.name = subject.name;
    current.hours = current.hours || {};
    entries[index] = current;
    activeSubjects[tid] = entries;

    renderMatrix();
    scheduleAutosave();
}

function removeSubjectItem(tid, sid) {
    if (!sid) {
        activeSubjects[tid] = (activeSubjects[tid] || []).filter(item => item.id);
    } else {
        activeSubjects[tid] = (activeSubjects[tid] || []).filter(item => String(item.id) !== String(sid));
    }

    renderMatrix();
    scheduleAutosave();
}

function removeSubjectRow(tid, sid) {
    removeSubjectItem(tid, sid);
}

function subjectIsTahfidz(sid) {
    // Server sudah menandai mapel yang boleh diampu lebih dari satu guru.
    // Cadangan nama hanya untuk data lama yang belum punya tanda tersebut.
    const subject = subjects.find(s => String(s.id) === String(sid));
    if (typeof subject?.multi === 'boolean') return subject.multi;
    return (subject?.name || '').toLowerCase().includes('tahfidz');
}

/**
 * Cari toggle lain yang memegang mapel + rombel yang sama (GTK lain).
 * Tahfidz dikecualikan karena boleh diampu lebih dari satu guru.
 */
function findRombelHolder(toggle, sid, sgid) {
    if (subjectIsTahfidz(sid)) return null;

    return Array.from(document.querySelectorAll('.rombel-toggle:checked')).find(other =>
        other !== toggle
        && String(other.dataset.sid) === String(sid)
        && String(other.dataset.sgid) === String(sgid)
    ) || null;
}

/**
 * Pindahkan mapel + rombel dari GTK lain ke GTK yang baru dicentang.
 * Nilai JP ikut dipindah agar guru baru tidak kehilangan jam yang sudah diisi.
 */
function moveSubjectToTeacher(holder, target, sid, sgid) {
    const fromTid = holder.dataset.tid;
    const toTid = target.dataset.tid;
    if (String(fromTid) === String(toTid)) return;

    const fromSub = (activeSubjects[fromTid] || []).find(s => String(s.id) === String(sid));
    const hours = parseFloat(holder.dataset.hours) || parseFloat(holder.dataset.default) || 0;

    const toSub = (activeSubjects[toTid] || []).find(s => String(s.id) === String(sid));
    if (!toSub) {
        const subject = subjects.find(s => String(s.id) === String(sid));
        activeSubjects[toTid] = activeSubjects[toTid] || [];
        activeSubjects[toTid].push({
            id: sid,
            name: subject?.name || fromSub?.name || '',
            hours: { [sgid]: hours },
        });
    } else {
        toSub.hours = toSub.hours || {};
        toSub.hours[sgid] = hours;
    }

    // Lepas dari guru lama; baris mapelnya dibuang bila rombelnya sudah kosong.
    if (fromSub?.hours) {
        delete fromSub.hours[sgid];
        if (!Object.keys(fromSub.hours).length) {
            activeSubjects[fromTid] = (activeSubjects[fromTid] || []).filter(
                s => String(s.id) !== String(sid)
            );
        }
    }

    const fromLabel = teachers.find(t => String(t.id) === String(fromTid))?.name || 'GTK lain';
    const toLabel = teachers.find(t => String(t.id) === String(toTid))?.name || 'GTK ini';
    showSuccess(`${subjectLabel(sid)} ${rombelLabel(sgid)} dipindahkan dari ${fromLabel} ke ${toLabel}.`);
}

function subjectLabel(sid) {
    return subjects.find(s => String(s.id) === String(sid))?.name || 'Mapel';
}

function rombelLabel(sgid) {
    const name = studyGroups.find(sg => String(sg.id) === String(sgid))?.name || '';
    return name ? `(${name})` : '';
}

function toggleRombel(toggle) {
    const tid = toggle.dataset.tid;
    const sid = toggle.dataset.sid;
    const sgid = toggle.dataset.sgid;

    const holder = toggle.checked ? findRombelHolder(toggle, sid, sgid) : null;

    // Mapel + rombel pindah ke GTK ini bila sudah dipegang GTK lain. Langkah ini
    // juga membuat baris mapel pada GTK penerima bila belum ada.
    if (holder) moveSubjectToTeacher(holder, toggle, sid, sgid);

    const sub = (activeSubjects[tid] || []).find(s => String(s.id) === String(sid));
    if (!sub) return;

    sub.hours = sub.hours || {};
    const badge = toggle.closest('td')?.querySelector('.jp-badge');

    if (toggle.checked) {
        const hours = parseFloat(toggle.dataset.hours) || parseFloat(toggle.dataset.default) || 0;
        sub.hours[sgid] = hours;
        toggle.dataset.hours = hours;
        toggle.dataset.active = '1';
        if (badge) { badge.textContent = `${hours} JP`; badge.classList.remove('d-none'); }
    } else {
        delete sub.hours[sgid];
        toggle.dataset.active = '0';
        if (badge) badge.classList.add('d-none');
    }

    if (holder) {
        // Baris guru lama dan guru baru berubah, jadi tabel digambar ulang.
        renderMatrix();
    } else {
        refreshTotal(tid);
    }

    scheduleAutosave();
}

function changePosition(select) {
    const tid = select.dataset.teacherId;
    if (!tid) return;
    currentPositions[tid] = select.options[select.selectedIndex]?.text || 'GTK';
    currentPositionIds[tid] = select.value;
    scheduleAutosave();
}
function removeActiveTask(tid, index) {
    if (!activeTasks[tid] || !activeTasks[tid][index]) return;
    const removed = activeTasks[tid][index];
    pushHistory();
    // Wali Kelas otomatis (SD IT kelas 1–3) meninggalkan jejak di tugas
    // mengajar & Guru Pendamping: bersihkan hanya jejak yang dibuat otomatis.
    if ((removed.code || '') === 'wali-kelas') removeAutoWali(tid, removed);
    const at = activeTasks[tid].indexOf(removed);
    if (at !== -1) activeTasks[tid].splice(at, 1);
    renderMatrix();
    scheduleAutosave();
}

/* =====================================================================
   WALI KELAS OTOMATIS — SD IT KELAS 1–3
   Wali Kelas 2B otomatis mengajar MTK/SBdP/B.Indo/PJOK di 2B, lalu menjadi
   Guru Pendamping mapel yang sama di rombel lain tingkat 2 (kecuali 2B).
   Hanya logika; tampilan matriks tidak berubah.
   ===================================================================== */
const AUTO_TEACHER_HEADER = 'autoTeacher';

/** Aturan mapel untuk satu tingkat (kosong bila jenjang/tingkat tidak diatur). */
function autoWaliSubjectsFor(level) {
    const rule = autoWaliSubjects.find(r => Number(r.level) === Number(level));
    return rule ? (rule.subjects || []) : [];
}

/** Normalisasi nama/kode mapel agar "B. Indo", "BINDO", "Bahasa Indonesia" sama. */
function autoSubjectKey(value) {
    return String(value ?? '').toLowerCase()
        .replace(/[^a-z0-9]+/g, ' ')
        .replace(/\b(mata pelajaran|mapel)\b/g, ' ')
        .trim();
}

const AUTO_SUBJECT_ALIASES = {
    'matematika': ['matematika', 'mtk', 'mat'],
    'bahasa indonesia': ['bahasa indonesia', 'b indonesia', 'bindo', 'b indo', 'bin', 'indonesia'],
    'seni budaya': ['seni budaya', 'sbdp', 'sbdb', 'sb', 'senbud', 'kesenian'],
    'pjok': ['pjok', 'penjas', 'penjaskes', 'penjasorkes', 'olahraga'],
    'ipas': ['ipas', 'ipa terpadu', 'ips terpadu'],
};

/** Cari mapel master sekolah yang cocok dengan nama aturan. */
function autoSubjectFor(name) {
    const target = autoSubjectKey(name);
    if (!target) return null;

    // Nama aturan bisa berupa singkatan ("B. Indo") atau nama panjang. Ambil
    // semua padanan dari kamus alias, lalu cocokkan dengan nama/kode master.
    let targets = [target];
    Object.entries(AUTO_SUBJECT_ALIASES).forEach(([canonical, aliases]) => {
        if (aliases.includes(target)) targets = aliases.concat(canonical);
    });

    return subjects.find(sub => {
        const key = autoSubjectKey(sub.name);
        const code = autoSubjectKey(sub.code);
        return targets.includes(key) || (code && targets.includes(code));
    }) || null;
}

/** JP mapel di satu rombel: pakai jpDefaults (Peta Kurikulum), cadangan per tingkat. */
function autoHoursFor(subjectId, sgid) {
    const direct = parseFloat(jpDefaults[`${subjectId}|${sgid}`]);
    if (direct > 0) return direct;
    const sg = studyGroups.find(g => String(g.id) === String(sgid));
    return sg ? (pendampingHoursFor(subjectId, sg.id) || 0) : 0;
}

/**
 * Seluruh rombel pada satu tingkat — termasuk rombel wali kelas itu sendiri.
 * Mapel yang diajar wali kelas di kelasnya juga dihitung sebagai pendamping
 * pada rombel itu, sehingga centang 1A ikut terisi seperti 1B–1D.
 */
function siblingGroupsFor(gradeLevelId) {
    return studyGroups.filter(sg => String(sg.gradeLevelId) === String(gradeLevelId));
}

/**
 * Tambahkan pasangan mapel–kelas ke SATU entri Guru Pendamping milik GTK.
 * Unique index menyimpan satu baris pendamping per guru per SK, jadi mapel
 * digabung ke baris yang sudah ada — pendamping manual tidak ditimpa.
 */
function ensureAutoPendamping(tid, subjectIds, groupIds, rombelNames, waliRombelId) {
    if (!subjectIds.length || !groupIds.length) return;

    activeTasks[tid] = activeTasks[tid] || [];
    let task = activeTasks[tid].find(isPendampingTask);

    if (!task) {
        const type = taskTypeOptions.find(t => t.pendamping);
        if (!type) return;
        task = {
            name: type.nama, code: type.kode, hours: 0,
            studyGroupId: null, rombel: null, pendamping: [], autoTeacher: waliRombelId,
        };
        activeTasks[tid].push(task);
    } else if (task.autoTeacher && String(task.autoTeacher) !== String(waliRombelId)) {
        // Wali kelas lama sudah diganti: jejak otomatis lama tidak berlaku.
        removeAutoWali(tid, { studyGroupId: task.autoTeacher });
        task = activeTasks[tid].find(isPendampingTask) || null;
        if (!task) return ensureAutoPendamping(tid, subjectIds, groupIds, rombelNames, waliRombelId);
    }

    task.pendamping = Array.isArray(task.pendamping) ? task.pendamping : [];

    subjectIds.forEach(subjectId => {
        let pair = task.pendamping.find(p => String(p.subject_id) === String(subjectId));
        if (!pair) {
            pair = {
                subject_id: subjectId,
                subject: subjectNameOf(subjectId),
                group_ids: [],
                rombel: [],
                [AUTO_TEACHER_HEADER]: waliRombelId,
            };
            task.pendamping.push(pair);
        }
        pair[AUTO_TEACHER_HEADER] = waliRombelId;
        pair.group_ids = Array.isArray(pair.group_ids) ? pair.group_ids.map(String) : [];

        groupIds.forEach(gid => {
            if (!pair.group_ids.includes(String(gid))) pair.group_ids.push(String(gid));
        });
        pair.rombel = pair.group_ids.map(id => studyGroupName(id)).filter(Boolean);
    });

    recalcPendampingHours(tid);
}

function studyGroupName(id) {
    return studyGroups.find(sg => String(sg.id) === String(id))?.name || '';
}

/**
 * Bersihkan jejak otomatis milik satu Wali Kelas: centang mapelnya di rombel
 * wali kelas, lalu pasangan pendamping yang dibuat otomasi. Jejak manual
 * (tanpa penanda) dibiarkan.
 */
function removeAutoWali(tid, task) {
    const sgid = task?.studyGroupId;
    if (!sgid) return;

    activeSubjects[tid] = (activeSubjects[tid] || []).filter(sub => {
        if (!sub.id || !sub.auto || String(sub.auto) !== String(sgid)) return true;
        delete (sub.hours || {})[sgid];
        // Baris mapel tanpa jam tersisa tidak perlu dipertahankan.
        return Object.keys(sub.hours || {}).length > 0;
    });

    (activeTasks[tid] || []).forEach(t => {
        if (!Array.isArray(t.pendamping)) return;
        t.pendamping = t.pendamping.filter(
            pair => !pair[AUTO_TEACHER_HEADER] || String(pair[AUTO_TEACHER_HEADER]) !== String(sgid)
        );
    });

    // Baris Guru Pendamping yang seluruh isinya hasil otomasi ikut dibuang.
    activeTasks[tid] = (activeTasks[tid] || []).filter(t =>
        !(Array.isArray(t.pendamping) && t.pendamping.length === 0 && t.autoTeacher)
    );

    recalcPendampingHours(tid);
}

/**
 * Isi otomatis saat Wali Kelas SD IT kelas 1–3 ditambahkan: mapel diajarkan
 * di rombelnya, lalu menjadi Guru Pendamping di rombel lain tingkat itu.
 */
function applyAutoWali(tid, rombel) {
    const names = autoWaliSubjectsFor(rombel.level);
    if (!names.length) return;

    const missing = [];
    const matched = names.map(name => {
        const subject = autoSubjectFor(name);
        if (!subject) missing.push(name);
        return subject;
    }).filter(Boolean);

    if (!matched.length) {
        if (missing.length) showWarning(`Mapel ${missing.join(', ')} tidak ditemukan di daftar mapel sekolah.`);
        return;
    }

    activeSubjects[tid] = activeSubjects[tid] || [];
    matched.forEach(subject => {
        let sub = activeSubjects[tid].find(s => String(s.id) === String(subject.id));
        if (!sub) {
            sub = { id: String(subject.id), name: subject.name, hours: {} };
            activeSubjects[tid].push(sub);
        }
        sub.hours = sub.hours || {};
        // Jangan timpa JP yang sudah ada (mis. dipegang di rombel lain).
        if (!(parseFloat(sub.hours[rombel.id]) > 0)) {
            const hours = autoHoursFor(subject.id, rombel.id);
            if (hours > 0) sub.hours[rombel.id] = hours;
        }
        sub.auto = rombel.id;
    });

    const siblings = siblingGroupsFor(rombel.gradeLevelId);
    ensureAutoPendamping(
        tid,
        matched.map(s => String(s.id)),
        siblings.map(sg => sg.id),
        siblings.map(sg => sg.name),
        rombel.id
    );

    renderMatrix();
    scheduleAutosave();

    if (missing.length) {
        showWarning(`Wali Kelas ${rombel.name}: mapel ${missing.join(', ')} tidak ditemukan di daftar mapel sekolah, jadi dilewati.`);
    }
}

/**
 * Tandai pasangan pendamping yang berasal dari otomasi Wali Kelas, agar saat
 * Wali Kelas itu dihapus hanya jejak otomatis yang ikut terbersihkan.
 * Petunjuk: mapelnya termasuk aturan tingkat wali kelas dan kelasnya rombel
 * lain pada tingkat yang sama. Bila tidak meyakinkan, jangan ditandai.
 */
function markAutoPendamping(pairs, tid) {
    const waliTask = (currentTasks[tid] || []).find(t => t.code === 'wali-kelas');
    const waliId = waliTask?.studyGroupId ?? waliTask?.study_group_id ?? null;
    if (!waliId) return pairs;

    const waliGroup = studyGroups.find(sg => String(sg.id) === String(waliId));
    if (!waliGroup) return pairs;

    const ruleIds = autoWaliSubjectsFor(waliGroup.level)
        .map(name => autoSubjectFor(name)?.id)
        .filter(Boolean)
        .map(String);
    if (!ruleIds.length) return pairs;

    return pairs.map(pair => {
        if (!ruleIds.includes(String(pair.subject_id))) return pair;
        const groupIds = (pair.group_ids || []).map(String);
        // Semua kelas pada tingkat wali kelas ikut dihitung, termasuk kelasnya.
        const allSiblings = groupIds.length > 0 && groupIds.every(gid => {
            const group = studyGroups.find(sg => String(sg.id) === String(gid));
            return group && String(group.gradeLevelId) === String(waliGroup.gradeLevelId);
        });
        return allSiblings ? { ...pair, [AUTO_TEACHER_HEADER]: waliId } : pair;
    });
}

/* =====================================================================
   TAMBAH TUGAS
   ===================================================================== */
function confirmTaskRombel() {
    const select = document.getElementById('taskRombelPickerSelect');
    const rombel = studyGroups.find(sg => String(sg.id) === String(select.value));
    const pending = window._pendingTask;
    if (!pending || !rombel) { showWarning('Pilih rombel terlebih dahulu.'); return; }

    const hours = taskHoursForType('wali-kelas');
    if (hours === null) {
        showWarning('JP Wali Kelas belum diatur pada pengaturan JP Tugas Tambahan satuan kerja. '
            + 'Atur di halaman Satuan Kerja → JP Tugas Tambahan, lalu muat ulang halaman ini.');
        return;
    }

    addActiveTask(pending.tid, pending.type, {
        name: `Wali Kelas ${rombel.name}`, code: 'wali-kelas',
        hours, studyGroupId: rombel.id, rombel: rombel.name,
    });
    window._pendingTask = null;
    bootstrap.Modal.getInstance(document.getElementById('taskRombelPickerModal')).hide();
}

function addActiveTask(tid, type, extra = {}) {
    const code = extra.code || type.kode || type.id;
    const studyGroupId = extra.studyGroupId || null;
    activeTasks[tid] = activeTasks[tid] || [];
    const duplicate = activeTasks[tid].some(t => {
        if ((t.code || t.name) !== code) return false;
        if (!studyGroupId) return true;
        return t.studyGroupId && String(t.studyGroupId) === String(studyGroupId);
    });
    if (duplicate) { showWarning('Tugas tersebut sudah ada untuk GTK ini.'); return false; }
    activeTasks[tid].push({
        name: extra.name || type.nama, code,
        hours: extra.hours ?? type.hours ?? 3, studyGroupId, rombel: extra.rombel || null,
    });
    // SD IT kelas 1–3: wali kelas langsung mengajar & mendampingi mapel wajib.
    if (code === 'wali-kelas' && studyGroupId) {
        const waliGroup = studyGroups.find(sg => String(sg.id) === String(studyGroupId));
        if (waliGroup) applyAutoWali(tid, waliGroup);
        return true; // applyAutoWali sudah menggambar ulang tabel.
    }
    renderMatrix();
    scheduleAutosave();
    return true;
}

/* =====================================================================
   MODAL TAMBAH TUGAS
   ===================================================================== */
function showAddTask(tid = null) {
    if (tid) {
        const teacherSelect = document.getElementById('taskTeacherSelect');
        if (teacherSelect) teacherSelect.value = tid;
    }
    toggleTaskFields();
    new bootstrap.Modal(document.getElementById('addTaskModal')).show();
}

function toggleTaskFields() {
    const select = document.getElementById('taskTypeSelect');
    const type = select.value;
    const option = select.selectedOptions[0];
    const code = (option?.dataset.code || type || '').toLowerCase();
    const isWali = type === 'wali_kelas' || code === 'wali-kelas' || /wali kelas/i.test(option?.dataset.name || '');
    const isKoordinator = type === 'koordinator';
    const isCustom = type === 'custom' || type === 'kesiswaan';
    // Guru Pendamping memilih mapel & kelas; JP berasal dari Peta Kurikulum,
    // jadi isian Jam per Minggu tidak ditampilkan.
    const isPendamping = option?.dataset.pendamping === '1';
    const isMaster = !!option?.dataset.code && !isWali && !isKoordinator && !isPendamping;

    document.getElementById('rombelSelectWrap').style.display = isWali ? '' : 'none';
    document.getElementById('koordinatorMapelWrap').style.display = isKoordinator ? '' : 'none';
    document.getElementById('customTaskWrap').style.display = isCustom ? '' : 'none';
    document.getElementById('taskHoursOnlyWrap').style.display = isMaster ? '' : 'none';
    document.getElementById('pendampingTaskWrap').style.display = isPendamping ? '' : 'none';
    if (isMaster) { setTaskHoursFromSetting(option); }

    if (isPendamping) {
        resetPendampingPicker();
        if (!window.pendampingPicks.length) addPendampingSlot();
    }
}

/**
 * JP tugas tambahan dibaca dari pengaturan satuan kerja (JP Tugas Tambahan).
 * Bila belum diatur, isian dibiarkan kosong dan pengguna diberi jalan keluar
 * ke halaman pengaturan — bukan ditebak dengan angka bawaan.
 */
// JP per kode jenis tugas dari pengaturan satuan kerja (lihat blade data-*).
function taskHoursForType(code) {
    const found = taskTypeOptions.find(t => String(t.kode).toLowerCase() === String(code).toLowerCase());
    const raw = found?.hours;
    return (raw === undefined || raw === null || raw === '') ? null : parseFloat(raw);
}

function setTaskHoursFromSetting(option) {
    const input = document.getElementById('taskHoursOnly');
    const note = document.getElementById('taskHoursSource');
    const raw = option?.dataset.hours;
    const nama = option?.dataset.name || 'jenis tugas ini';

    if (raw === undefined || raw === null || raw === '') {
        input.value = '';
        if (note) {
            note.innerHTML = 'JP ' + nama + ' belum diatur pada pengaturan satuan kerja. '
                + '<a href="' + (option?.dataset.settingsUrl || '#') + '" target="_blank">Atur JP Tugas Tambahan</a> '
                + 'lalu muat ulang halaman ini.';
        }
        return;
    }

    input.value = raw;
    if (note) note.textContent = 'Dari pengaturan JP Tugas Tambahan satuan kerja: ' + raw + ' JP.';
}

/* ---------------------------------------------------------------------
   GURU PENDAMPING: mapel -> kelas
   --------------------------------------------------------------------- */
// subjectId -> { label, groups: {groupId: name} }
// Mapel yang didampingi. Kelasnya TIDAK dipilih di sini: diketikkan pada
// kolom rombel di matriks, sama seperti tugas mengajar.
// Sengaja properti window: handler onchange inline butuh akses global.
window.pendampingPicks = [];

function pendampingHoursFor(subjectId, sgId) {
    const sg = studyGroups.find(s => String(s.id) === String(sgId));
    if (!sg) return 0;
    // JP dibaca dari Peta Kurikulum: baris jurusan rombel menang atas baris
    // umum. Tingkat yang belum berjurusan memakai JP terbesar (semua baris
    // mapel itu diterima rombelnya), sama seperti aturan pengaturan rombel.
    const base = `${sg.gradeLevelId}|${subjectId}`;
    const track = sg.track || '';
    const umum = pendampingHoursByGrade[`${base}|`];

    if (track) {
        const khusus = pendampingHoursByGrade[`${base}|${track}`];
        return parseFloat(khusus ?? umum) || 0;
    }

    const semua = Object.keys(pendampingHoursByGrade)
        .filter(k => k.startsWith(base + '|'))
        .map(k => parseFloat(pendampingHoursByGrade[k]) || 0);

    return semua.length ? Math.max(...semua) : 0;
}

function subjectNameOf(id) {
    const sub = subjects.find(s => String(s.id) === String(id));
    return sub ? sub.name : '';
}

function addPendampingSlot() {
    const box = document.getElementById('pendampingTaskRows');
    if (!box) return;

    const index = window.pendampingPicks.length;
    window.pendampingPicks.push({ subjectId: '' });

    // Hanya TAMBAH baris baru: baris lama beserta pilihan dan select2-nya
    // tidak disentuh, agar pilihan sebelumnya tidak hilang.
    const empty = box.querySelector('.text-muted');
    if (empty && !box.querySelector('.pendamping-task-subject')) empty.remove();

    const wrap = document.createElement('div');
    wrap.className = 'd-flex align-items-center gap-2';
    wrap.innerHTML = `
        <select class="form-select form-select-sm pendamping-task-subject flex-grow-1"
                data-index="${index}" data-searchable data-placeholder="Cari mapel...">
            ${pendampingSubjectOptions('', index)}
        </select>
        <button type="button" class="btn btn-sm btn-icon btn-soft-danger flex-shrink-0"
                onclick="removePendampingSlot(${index})" title="Hapus Mapel">
            <i class="ri-delete-bin-6-line"></i>
        </button>`;
    box.appendChild(wrap);

    if (typeof window.initSearchableSelects === 'function') {
        window.initSearchableSelects(wrap);
    }
    bindPendampingSelect(wrap.querySelector('.pendamping-task-subject'));
    refreshPendampingOptions();
}

function removePendampingSlot(index) {
    window.pendampingPicks.splice(index, 1);
    lockPendampingRows();
}

function resetPendampingPicker() {
    window.pendampingPicks = [];
    lockPendampingRows();
}

/**
 * Bangun ulang daftar baris mapel. Setiap dropdown dibuat "dikunci" pada
 * index-nya sendiri (data-locked) dan hanya memuat pilihannya, sehingga
 * select2 tidak perlu digambar ulang — dan pilihan tidak pernah hilang.
 */
function lockPendampingRows() {
    const box = document.getElementById('pendampingTaskRows');
    if (!box) return;

    if (!window.pendampingPicks.length) {
        box.innerHTML = '<div class="text-muted small">Belum ada mapel. Klik "Tambah Mapel".</div>';
        return;
    }

    box.innerHTML = window.pendampingPicks.map((pick, index) => `
        <div class="d-flex align-items-center gap-2">
            <select class="form-select form-select-sm pendamping-task-subject flex-grow-1"
                    data-index="${index}" data-searchable data-placeholder="Cari mapel...">
                ${pendampingSubjectOptions(pick.subjectId, index)}
            </select>
            <button type="button" class="btn btn-sm btn-icon btn-soft-danger flex-shrink-0"
                    onclick="removePendampingSlot(${index})" title="Hapus Mapel">
                <i class="ri-delete-bin-6-line"></i>
            </button>
        </div>`).join('');

    if (typeof window.initSearchableSelects === 'function') {
        window.initSearchableSelects(box);
    }
    box.querySelectorAll('.pendamping-task-subject').forEach(bindPendampingSelect);
}

function pendampingSubjectOptions(selectedId, index) {
    const taken = window.pendampingPicks
        .filter((_, i) => i !== index)
        .map(p => String(p.subjectId));

    return '<option value="">— Pilih Mapel —</option>'
        + subjects
            .filter(sub => !taken.includes(String(sub.id)))
            .map(sub => `<option value="${sub.id}" ${String(sub.id) === String(selectedId) ? 'selected' : ''}>${escapeHtml(sub.name)}</option>`)
            .join('');
}

function changePendampingSubject(select) {
    const index = parseInt(select.dataset.index, 10) || 0;
    if (!window.pendampingPicks[index]) return;
    window.pendampingPicks[index].subjectId = select.value;

    // Jangan gambar ulang seluruh baris: select2 yang sedang dipakai akan
    // terhapus di tengah event dan pilihannya hilang. Cukup perbarui opsi
    // dropdown lain agar mapel yang sama tidak bisa dipilih dua kali.
    refreshPendampingOptions();
}

/** Perbarui daftar opsi tiap dropdown tanpa mengganti elemen select2-nya. */
function refreshPendampingOptions() {
    const selects = [...document.querySelectorAll('.pendamping-task-subject')];

    selects.forEach(select => {
        const index = parseInt(select.dataset.index, 10) || 0;
        // Pilihan dibaca dari DOM: window.pendampingPicks bisa tertinggal bila
        // event change tidak sempat mengganti nilainya.
        const current = select.value || '';
        if (window.pendampingPicks[index]) window.pendampingPicks[index].subjectId = current;

        const html = pendampingSubjectOptions(current, index);

        if (select.innerHTML !== html) {
            select.innerHTML = html;
            // select2 memantau perubahan isi lewat event ini.
            select.dataset.pendampingSyncing = '1';
            select.dispatchEvent(new Event('change', { bubbles: true }));
            delete select.dataset.pendampingSyncing;
        }
        select.value = current;
        if (window.jQuery && window.jQuery(select).data('select2')) {
            window.jQuery(select).trigger('change.select2');
        }
    });
}

// Select2 memicu 'change' native pada elemen aslinya, jadi delegation aman.
/**
 * Pasang pendengar pada satu dropdown mapel. select2 memancarkan 'change'
 * hanya pada elemen aslinya, jadi delegation di document tidak cukup.
 */
function bindPendampingSelect(select) {
    if (!select || select.dataset.pendampingBound === '1') return;
    select.dataset.pendampingBound = '1';
    select.addEventListener('change', function () {
        // Abaikan perubahan dari penyegaran opsi agar tidak rekursi.
        if (select.dataset.pendampingSyncing === '1') return;
        changePendampingSubject(select);
    });
}


function addTaskFromModal() {
    const tid = document.getElementById('taskTeacherSelect').value;
    const type = document.getElementById('taskTypeSelect').value;
    if (!tid) { showWarning('Pilih guru terlebih dahulu.'); return; }
    if (!type) { showWarning('Pilih jenis tugas terlebih dahulu.'); return; }

    const teacher = teachers.find(t => String(t.id) === String(tid));
    if (!teacher) { showWarning('Guru tidak ditemukan.'); return; }

    let taskCode = '', taskName = '', hours = 0, rombelId = null, pendamping = null, id = null, pendampingReplace = false;
    const selectedOption = document.getElementById('taskTypeSelect').selectedOptions[0];
    const selectedCode = selectedOption?.dataset.code || '';
    const selectedName = selectedOption?.dataset.name || selectedOption?.text || '';

    if (selectedOption?.dataset.pendamping === '1') {
        // Guru Pendamping: cukup mapel. Kelasnya dicentang pada kolom rombel
        // di matriks (sama seperti tugas mengajar), dan JP dihitung server
        // dari Peta Kurikulum.
        // Dibaca langsung dari DOM: nilai dropdown adalah sumber kebenaran,
        // sehingga tidak bergantung pada event yang mungkin tidak merambat.
        const subjectIds = [...document.querySelectorAll('.pendamping-task-subject')]
            .map(select => select.value)
            .filter(Boolean);

        if (!subjectIds.length) {
            showWarning('Pilih minimal satu mapel untuk Guru Pendamping.');
            return;
        }

        taskCode = selectedCode;
        taskName = selectedName || selectedCode;
        pendamping = subjectIds.map(id => ({
            subject_id: id,
            subject: subjectNameOf(id),
            group_ids: [],
            rombel: [],
        }));

        // Guru ini sudah punya Guru Pendamping: mapel yang dipilih DIGABUNG ke
        // tugas itu (satu guru hanya boleh punya satu Guru Pendamping per SK).
        // Pasangan mapel–kelas yang sudah ada dikirim apa adanya agar tidak
        // hilang, dan hanya mapel ini yang boleh diganti server.
        const existingTask = (activeTasks[tid] || []).find(isPendampingTask);
        if (existingTask) {
            id = existingTask.id || null;
            taskCode = existingTask.code || taskCode;
            taskName = existingTask.name || taskName;
            hours = existingTask.hours || 0;
            const kept = (existingTask.pendamping || []).map(row => ({
                subject_id: row.subject_id,
                subject: row.subject,
                group_ids: (row.group_ids || []).slice(),
                rombel: (row.rombel || []).slice(),
            }));
            const merged = [];
            subjectIds.forEach(sid => {
                const found = kept.find(row => String(row.subject_id) === String(sid));
                merged.push(found || pendamping.find(row => String(row.subject_id) === String(sid)));
            });
            kept.forEach(row => {
                if (!merged.some(m => String(m.subject_id) === String(row.subject_id))) merged.push(row);
            });
            activeTasks[tid] = activeTasks[tid].filter(t => t !== existingTask);
            activeTasks[tid].push({
                ...existingTask, id, name: taskName, code: taskCode, hours, pendamping: merged,
            });
            document.getElementById('taskTypeSelect').value = '';
            toggleTaskFields();
            renderMatrix();
            scheduleAutosave();
            document.getElementById('taskName').value = '';
            bootstrap.Modal.getInstance(document.getElementById('addTaskModal'))?.hide();
            return;
        }

        hours = 0; // Menunggu kelas dicentang di matriks.
        // Mapel yang baru dipilih menggantikan pilihan sebelumnya.
        pendampingReplace = true;
    } else if (type === 'wali_kelas' || selectedCode === 'wali-kelas') {
        const sgId = document.getElementById('taskRombelSelect').value;
        if (!sgId) { showWarning('Pilih rombel untuk Wali Kelas.'); return; }
        const sgName = document.querySelector(`#taskRombelSelect option[value="${sgId}"]`)?.text || '';
        taskCode = selectedCode || 'wali-kelas';
        taskName = `Wali Kelas ${sgName}`;
        // JP dari pengaturan satuan kerja; tanpa angka bawaan di sini.
        hours = taskHoursForType('wali-kelas');
        if (hours === null) {
            showWarning('JP Wali Kelas belum diatur pada pengaturan JP Tugas Tambahan satuan kerja. Atur di halaman Satuan Kerja → JP Tugas Tambahan, lalu muat ulang halaman ini.');
            return;
        }
        rombelId = sgId;
    } else if (type === 'koordinator') {
        const mapelId = document.getElementById('koordinatorMapelSelect').value;
        if (!mapelId) { showWarning('Pilih mata pelajaran.'); return; }
        const mapelName = document.querySelector(`#koordinatorMapelSelect option[value="${mapelId}"]`)?.text || '';
        taskCode = 'koordinator';
        taskName = `Koordinator ${mapelName}`;
        hours = parseInt(document.getElementById('taskHours')?.value);
        if (isNaN(hours)) {
            showWarning('JP Koordinator belum diatur pada pengaturan JP Tugas Tambahan satuan kerja. Atur di halaman Satuan Kerja → JP Tugas Tambahan.');
            return;
        }
    } else if (type === 'kesiswaan') {
        taskCode = 'kesiswaan';
        taskName = document.getElementById('taskName')?.value?.trim() || 'Kesiswaan / PD / PO';
        hours = parseInt(document.getElementById('taskHours')?.value);
        if (isNaN(hours)) {
            showWarning(`JP ${taskName} belum diatur pada pengaturan JP Tugas Tambahan satuan kerja. Atur di halaman Satuan Kerja → JP Tugas Tambahan.`);
            return;
        }
    } else if (selectedCode) {
        taskCode = selectedCode;
        taskName = selectedName || selectedCode;
        hours = parseInt(document.getElementById('taskHoursOnly')?.value);
        if (isNaN(hours)) {
            showWarning(`JP ${selectedName || 'tugas ini'} belum diatur pada pengaturan JP Tugas Tambahan satuan kerja. `
                + 'Atur di halaman Satuan Kerja → JP Tugas Tambahan, lalu muat ulang halaman ini.');
            return;
        }
    } else {
        taskCode = 'custom';
        taskName = document.getElementById('taskName')?.value?.trim();
        // Tugas yang tidak ada di master tidak punya pengaturan JP satuan
        // kerja, jadi angkanya diketik langsung saat menambah tugas.
        hours = parseInt(document.getElementById('taskHours')?.value);
        if (!taskName) { showWarning('Isi nama tugas.'); return; }
        if (isNaN(hours)) { showWarning('Isi jumlah Jam per Minggu untuk tugas ini.'); return; }
    }

    if (!document.getElementById(`teacher-row-${tid}`)) { addTeacherToMatrix(tid); }

    if (!activeTasks[tid]) activeTasks[tid] = [];
    const duplicate = activeTasks[tid].some(t => t.code === taskCode && (!rombelId || String(t.studyGroupId) === String(rombelId)));
    if (duplicate) { showWarning('Tugas tersebut sudah ada untuk GTK ini.'); return; }

    activeTasks[tid].push({ id, name: taskName, code: taskCode, hours, studyGroupId: rombelId, pendamping, pendampingReplace });

    // SD IT kelas 1–3: wali kelas langsung mengajar & mendampingi mapel wajib.
    if (selectedCode === 'wali-kelas' && rombelId) {
        const waliGroup = studyGroups.find(sg => String(sg.id) === String(rombelId));
        if (waliGroup) applyAutoWali(tid, waliGroup);
    }

    document.getElementById('taskTypeSelect').value = '';
    toggleTaskFields();
    renderMatrix();
    scheduleAutosave();

    document.getElementById('taskName').value = '';
    document.getElementById('taskHours').value = '3';
    bootstrap.Modal.getInstance(document.getElementById('addTaskModal')).hide();
}

/* =====================================================================
   UNDO / REDO
   ===================================================================== */
function captureTableState() {
    const body = document.getElementById('matrixBody');
    if (!body) return null;
    return {
        subjects: JSON.parse(JSON.stringify(activeSubjects)),
        tasks: JSON.parse(JSON.stringify(activeTasks)),
        order: matrixTeacherOrder.slice(),
        positions: { ...currentPositionIds },
        positionNames: { ...currentPositions },
    };
}

function restoreTableState(state) {
    if (!state) return;
    // Tabel SELALU digambar ulang dari data, bukan dari HTML snapshot:
    // HTML lama bisa berasal dari roster yang berbeda (mis. sebelum GTK
    // ditemukan) sehingga baris GTK baru tidak pernah muncul.
    const body = document.getElementById('matrixBody');
    if (body) body.innerHTML = '';
    activeSubjects = state.subjects || {};
    activeTasks = state.tasks || {};

    // GTK dari server menjadi dasar urutan; GTK tambahan pada snapshot
    // disisipkan agar isian yang belum disimpan tidak hilang.
    const knownIds = teachers.map(t => String(t.id));
    const extraIds = (state.order || []).map(String).filter(id => !knownIds.includes(id));

    matrixTeacherOrder = [
        ...teachers.map(t => String(t.id)),
        ...extraIds.filter(id => activeSubjects[id] || activeTasks[id]),
    ];

    // Setiap GTK pada daftar harus punya entri, walau kosong, supaya
    // barisnya tetap tergambar saat draft belum memuatnya.
    matrixTeacherOrder.forEach(id => {
        if (!activeSubjects[id]) activeSubjects[id] = [];
        if (!activeTasks[id]) activeTasks[id] = [];
    });

    Object.keys(currentPositionIds).forEach(key => delete currentPositionIds[key]);
    Object.assign(currentPositionIds, state.positions || {});
    Object.keys(currentPositions).forEach(key => delete currentPositions[key]);
    Object.assign(currentPositions, state.positionNames || {});
    teacherCounter = matrixTeacherOrder.length;

    renderMatrix();
    updateHistoryButtons();
    scheduleAutosave();
}

function updateHistoryButtons() {
    const undo = document.getElementById('undoBtn');
    const redo = document.getElementById('redoBtn');
    if (undo) undo.disabled = undoStack.length === 0;
    if (redo) redo.disabled = redoStack.length === 0;
}

function pushHistory() {
    if (!document.getElementById('matrixBody')) return;
    const state = captureTableState();
    if (!state) return;
    undoStack.push(state);
    if (undoStack.length > 25) undoStack.shift();
    redoStack = [];
    updateHistoryButtons();
}

function undoTable() {
    if (!undoStack.length) return;
    redoStack.push(captureTableState());
    restoreTableState(undoStack.pop());
}

function redoTable() {
    if (!redoStack.length) return;
    undoStack.push(captureTableState());
    restoreTableState(redoStack.pop());
}

document.addEventListener('keydown', function (event) {
    if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'z') return;
    if (event.target.closest('input, select, textarea')) return;
    event.preventDefault();
    event.shiftKey ? redoTable() : undoTable();
});

/* =====================================================================
   AUTOSAVE
   ===================================================================== */
function scheduleAutosave() {
    clearTimeout(autosaveTimer);
    autosaveTimer = setTimeout(() => saveDraft(false), AUTOSAVE_DELAY);
}

function collectDraftFields() {
    const fields = {};
    document.querySelectorAll('#decreeForm [name]').forEach(field => {
        if (DRAFT_IGNORED_FIELDS.includes(field.name)) return;
        if (DRAFT_SUBMIT_FIELDS.includes(field.name)) return;
        if (field.type === 'checkbox' || field.type === 'radio') { fields[field.name] = field.checked; }
        else { fields[field.name] = field.value; }
    });
    return fields;
}

function saveDraft(showToast = true) {
    try {
        const payload = { form: collectDraftFields(), table: captureTableState(), savedAt: new Date().toISOString() };
        localStorage.setItem(draftStorageKey, JSON.stringify(payload));
        flashAutosaveIndicator();
        if (showToast && window.Swal) {
            Swal.fire({ icon: 'success', title: 'Draft tersimpan', text: 'Data akan dipulihkan saat halaman dibuka kembali.', timer: 1500, showConfirmButton: false });
        }
    } catch (e) { console.warn('Autosave failed', e); }
}

function flashAutosaveIndicator() {
    const el = document.getElementById('autosaveIndicator');
    if (!el) return;
    const txt = document.getElementById('autosaveText');
    const now = new Date();
    const hh = String(now.getHours()).padStart(2, '0');
    const mm = String(now.getMinutes()).padStart(2, '0');
    if (txt) txt.textContent = `Tersimpan ${hh}:${mm}`;
    el.classList.remove('d-none');
    clearTimeout(flashAutosaveIndicator._t);
    flashAutosaveIndicator._t = setTimeout(() => el.classList.add('d-none'), 2500);
}

function loadDraft() {
    try {
        const raw = localStorage.getItem(draftStorageKey);
        if (!raw) return;
        const draft = JSON.parse(raw);
        if (!draft?.table) return;

        // Draft yang lebih tua dari data server tidak boleh dipulihkan: draft
        // itu bisa berasal dari percobaan yang gagal dan akan mengosongkan
        // isian yang sudah tersimpan.
        if (!draftLebihBaruDariServer(draft)) {
            localStorage.removeItem(draftStorageKey);
            return;
        }

        // Draft kosong tidak boleh menimpa matriks server yang berisi.
        if (!matriksTerisi(draft.table) && matriksTerisi(captureTableState())) {
            return;
        }

        Object.entries(draft.form || {}).forEach(([name, value]) => {
            if (DRAFT_IGNORED_FIELDS.includes(name)) return;
            if (DRAFT_SUBMIT_FIELDS.includes(name)) return;
            const field = document.querySelector(`#decreeForm [name="${name}"]`);
            if (!field) return;
            if (field.type === 'checkbox' || field.type === 'radio') { field.checked = !!value; }
            else { field.value = value; }
        });
        restoreTableState(draft.table);
        document.getElementById('draftRestoredAlert')?.classList.remove('d-none');
        updateInfoPreview();
    } catch (e) { console.warn('Draft restore failed', e); }
}

/* =====================================================================
   RESET DATA
   ===================================================================== */
function resetTableData() {
    const confirmFn = () => doResetTableData();
    if (window.Swal) {
        Swal.fire({
            icon: 'warning', title: 'Kosongkan isian matriks?',
            html: 'Isian <b>mapel, rombel, dan tugas tambahan</b> pada formulir akan dikosongkan.<br><b>Data SK yang sudah tersimpan di database tidak dihapus.</b><br>Nama GTK dan <b>jabatan</b> tetap dipertahankan.',
            showCancelButton: true, confirmButtonText: 'Ya, kosongkan', cancelButtonText: 'Batal', confirmButtonColor: '#d33',
        }).then(r => { if (r.isConfirmed) confirmFn(); });
    } else {
        if (confirm('Kosongkan isian mapel, rombel, dan tugas pada formulir? Data SK di database tidak dihapus.')) confirmFn();
    }
}

function doResetTableData() {
    pushHistory();

    // Pengosongan disengaja: beri tahu server lewat allow_empty agar penjaga
    // anti-kosong tidak menolak penyimpanan.
    allowEmptySubmit = true;
    const allowInput = document.getElementById('allowEmptyInput');
    if (allowInput) allowInput.value = '1';

    const activeTeacherIds = matrixTeacherOrder.slice();
    activeSubjects = {};
    activeTasks = {};
    teacherCounter = 0;

    activeTeacherIds.forEach(tid => {
        activeSubjects[tid] = [];
        activeTasks[tid] = [];
    });

    matrixTeacherOrder = activeTeacherIds;
    teacherCounter = activeTeacherIds.length;
    renderMatrix();

    const sel = document.getElementById('newTeacherSelect');
    if (sel) {
        sel.innerHTML = '<option value="">-- Pilih Guru --</option>' +
            teachers.filter(t => !activeTeacherIds.includes(String(t.id))).map(t => `<option value="${t.id}">${escapeHtml(t.name)}</option>`).join('');
    }

    scheduleAutosave();
}

/* =====================================================================
   SEARCH / FILTER
   ===================================================================== */
function filterRoster() {
    const query = (document.getElementById('rosterSearch')?.value || '').trim().toLowerCase();
    document.querySelectorAll('tr[id^="teacher-row-"]').forEach(teacherRow => {
        const tid = teacherRow.id.replace('teacher-row-', '');
        const rows = [teacherRow, ...document.querySelectorAll(`tr[data-teacher="${tid}"]`)];
        const text = rows.map(r => r.textContent).join(' ').toLowerCase();
        rows.forEach(r => r.classList.toggle('d-none', !!query && !text.includes(query)));
    });
}

/* =====================================================================
   INFO PREVIEW
   ===================================================================== */
function updateInfoPreview() {
    if (!document.getElementById('infoSchool')) return;
    const schoolEl = document.getElementById('schoolSelect');
    const school = schoolEl ? schoolEl.selectedOptions[0]?.text || '-' : (document.querySelector('[name="school_id"]')?.closest('.col-md-3')?.querySelector('input[readonly]')?.value || '-');
    const ayEl = document.getElementById('aySelect');
    const ay = ayEl ? ayEl.selectedOptions[0]?.text || '-' : '-';
    const num = document.querySelector('[name="decree_number"]')?.value || '-';
    const title = document.querySelector('[name="title"]')?.value || '-';
    const date = document.querySelector('[name="issued_date"]')?.value || '-';

    document.getElementById('infoSchool').textContent = school;
    document.getElementById('infoNomor').innerHTML = `NOMOR&nbsp;&nbsp;: <strong>${escapeHtml(num)}</strong>`;
    document.getElementById('infoTA').innerHTML = `TA <strong>${escapeHtml(ay)}</strong>`;
    document.getElementById('infoTitle').innerHTML = `TENTANG : <strong>${escapeHtml(title)}</strong>`;
    if (date) {
        const d = new Date(date);
        const months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        document.getElementById('infoTanggal').innerHTML = `TANGGAL : <strong>${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}</strong>`;
    }
}

/* =====================================================================
   SUBMIT
   ===================================================================== */
document.getElementById('decreeForm').addEventListener('submit', function () {
    const form = this;

    // Isi matriks harus tersusun dulu. Bila data server tidak termuat
    // (skrip berhenti di tengah), payload akan kosong dan SK bisa terhapus —
    // simpan dibatalkan dengan pesan yang jelas.
    if (!matrixSiapDisimpan()) {
        return false;
    }

    // JP yang berbeda dari Peta Kurikulum jurusannya hampir selalu salah
    // ketik dan langsung menjadi beban guru di SK. Peringatkan dulu dengan
    // daftar yang menyebut mapel + rombel agar mudah diperbaiki.
    const beda = jpMismatches();
    if (beda.length && !form.dataset.jpConfirmed) {
        const daftar = beda.slice(0, 12).map(jpMismatchHtml).join('<br>')
            + (beda.length > 12 ? `<br>… dan ${beda.length - 12} lainnya` : '');

        const lanjut = () => {
            form.dataset.jpConfirmed = '1';
            form.requestSubmit();
        };

        if (window.Swal) {
            Swal.fire({
                icon: 'warning',
                title: `JP berbeda dari Peta Kurikulum (${beda.length})`,
                html: `${daftar}<br><br>Simpan tetap?`,
                showCancelButton: true,
                confirmButtonText: 'Simpan tetap',
                cancelButtonText: 'Perbaiki dulu',
            }).then(result => {
                if (result.isConfirmed) lanjut();
            });
        } else if (confirm(`JP berbeda dari Peta Kurikulum:\n` + beda.map(b => `${b.subject} ${b.group}: ${b.sk} JP (peta ${b.peta})`).join('\n') + '\n\nSimpan tetap?')) {
            lanjut();
        }

        return false;
    }

    // Hentikan autosave; draft TIDAK dihapus di sini. Simpan bisa gagal
    // (mis. database terkunci) dan halaman kembali dengan pesan error —
    // draft adalah satu-satunya salinan isian yang tersisa. Draft dibuang
    // hanya setelah simpan benar-benar berhasil (lihat halaman tujuan).
    isSubmitting = true;
    clearTimeout(autosaveTimer);
    // Isian lengkap dicadangkan ke peramban sebelum dikirim ke server.
    stashLocalBackup();

    const assignments = {};

    Object.entries(activeSubjects).forEach(([tid, subjectEntries]) => {
        (subjectEntries || []).forEach(sub => {
            if (!sub.id) return;
            const groupHours = {};
            Object.entries(sub.hours || {}).forEach(([sgid, hours]) => {
                const value = parseFloat(hours) || 0;
                if (value > 0) groupHours[sgid] = value;
            });
            if (Object.keys(groupHours).length) {
                if (!assignments[tid]) assignments[tid] = {};
                assignments[tid][sub.id] = groupHours;
            }
        });
    });
    document.getElementById('assignmentsJson').value = JSON.stringify(assignments);

    const positions = {};
    document.querySelectorAll('.position-select').forEach(sel => {
        if (sel.dataset.teacherId && sel.value !== '__keep__') { positions[sel.dataset.teacherId] = sel.value; }
    });
    document.getElementById('positionsJson').value = JSON.stringify(positions);

    const tasksArr = [];
    Object.entries(activeTasks).forEach(([tid, tasks]) => {
        tasks.forEach(t => {
            const pendamping = Array.isArray(t.pendamping) ? t.pendamping : [];
            tasksArr.push({
                id: t.id || null,
                teacher_id: tid, task_name: t.name, task_code: t.code,
                weekly_hours: t.hours, study_group_id: t.studyGroupId || null,
                pendamping: pendamping.map(row => ({
                    subject_id: row.subject_id,
                    group_ids: row.group_ids,
                })),
                pendamping_replace: !!t.pendampingReplace,
                // Kunci mapel–kelas yang BENAR-BENAR tampil di editor ini.
                // Server hanya mengganti pasangan di kunci ini; pasangan milik
                // tugas lain pada SK yang sama tidak ikut terhapus.
                pendamping_shown: pendamping.flatMap(row => (row.group_ids || [])
                    .map(gid => `${row.subject_id}|${gid}`)),
            });
        });
    });
    document.getElementById('otherTasksJson').value = JSON.stringify(tasksArr);
});

/**
 * Boleh disimpan bila editor benar-benar memegang data matriks:
 *  - tabel matriks sudah tergambar, dan
 *  - ada GTK pada roster (isi SK tidak mungkin tanpa GTK), atau
 *  - pengguna memang mengosongkan matriks lewat tombol Kosongkan.
 */
function matrixSiapDisimpan() {
    const body = document.getElementById('matrixBody');
    if (!body) {
        showWarning('Tabel matriks belum termuat. Muat ulang halaman lalu coba lagi.', 'Tidak dapat menyimpan');
        return false;
    }

    if (matrixTeacherOrder.length === 0 && !allowEmptySubmit) {
        showWarning('Daftar GTK belum termuat, jadi isi SK tidak bisa disusun. Muat ulang halaman lalu simpan kembali.', 'Tidak dapat menyimpan');
        return false;
    }

    return true;
}

/* =====================================================================
   KEEP-ALIVE SESI
   Form SK bisa terbuka lama; tanpa aktivitas server sesi kedaluwarsa dan
   token CSRF lama → simpan gagal 419. Ping ringan tiap 2 menit.
   ===================================================================== */
const SESSION_PING_INTERVAL = 2 * 60 * 1000;
let lastSessionPing = Date.now();

function refreshCsrfToken() {
    if (isSubmitting) return;
    lastSessionPing = Date.now();

    fetch('{{ route('csrf-token', [], false) }}', {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    })
        .then(res => (res.ok ? res.json() : null))
        .then(data => {
            if (! data || ! data.token) return;
            document.querySelectorAll('#decreeForm input[name="_token"]').forEach(el => { el.value = data.token; });
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) meta.setAttribute('content', data.token);
        })
        .catch(() => {});
}

setInterval(function () {
    if (isSubmitting || document.visibilityState === 'hidden') return;
    if (Date.now() - lastSessionPing >= SESSION_PING_INTERVAL) refreshCsrfToken();
}, 60 * 1000);

/* =====================================================================
   INIT
   ===================================================================== */

/**
 * Baris kedua header (kode rombel) harus menempel tepat di bawah baris
 * pertama. Tingginya berbeda menurut font/pembesaran pengguna, jadi diukur
 * saat halaman dimuat dan setiap kali ukuran jendela berubah.
 */
function syncStickyHeaderOffset() {
    const table = document.querySelector('.matrix-table');
    if (!table) return;
    const firstRow = table.querySelector('thead tr:nth-child(1)');
    if (!firstRow) return;
    const height = Math.ceil(firstRow.getBoundingClientRect().height);
    if (height > 0) {
        document.querySelector('.matrix-scroll')?.style.setProperty('--matrix-head-row2', height + 'px');
    }
}

document.addEventListener('DOMContentLoaded', function () {
    matrixTeacherOrder = teachers.map(t => String(t.id));
    teacherCounter = matrixTeacherOrder.length;

    syncStickyHeaderOffset();
    window.addEventListener('resize', syncStickyHeaderOffset);

    teachers.forEach(teacher => {
        const subjectEntries = [];

        (currentAssignments[teacher.id] || []).forEach(assignment => {
            let entry = subjectEntries.find(s => String(s.id) === String(assignment.subject_id));
            if (!entry) {
                entry = { id: assignment.subject_id, name: assignment.subject, hours: {} };
                subjectEntries.push(entry);
            }
            if (assignment.hours) {
                entry.hours[assignment.study_group_id] = assignment.hours;
            }
        });

        activeSubjects[teacher.id] = subjectEntries;
        activeTasks[teacher.id] = (currentTasks[teacher.id] || []).map(task => ({
            id: task.id || null,
            name: task.name,
            code: task.code,
            hours: task.hours,
            studyGroupId: task.studyGroupId ?? task.study_group_id ?? null,
            rombel: task.rombel || null,
            pendamping: markAutoPendamping(task.pendamping || [], teacher.id),
        }));
    });

    renderMatrix();

    updateHistoryButtons();
    loadDraft();

    document.querySelectorAll('#decreeForm input, #decreeForm select, #decreeForm textarea').forEach(el => {
        el.addEventListener('change', () => { updateInfoPreview(); scheduleAutosave(); });
        if (el.type === 'text' || el.type === 'number' || el.tagName === 'TEXTAREA') {
            el.addEventListener('input', scheduleAutosave);
        }
    });

    updateInfoPreview();

    window.addEventListener('beforeunload', function () {
        if (isSubmitting) return;
        try { saveDraft(false); } catch (_) {}
    });
});

/* =====================================================================
   SIMPAN: backup lokal sebelum server, cadangan sesudah berhasil
   ===================================================================== */
// Hasil simpan dari server: waktu simpan terakhir dan pesan (bila ada).
const SERVER_SAVED_AT = {!! json_encode($savedAt ?? null) !!};
const SERVER_FLASH = {!! json_encode([
    'success' => session('success'),
    'error' => session('error'),
]) !!};
// Kunci draft cadangan terpisah dari draft isian. Draft cadangan TIDAK
// pernah dipulihkan otomatis; hanya dipakai bila pengguna memintanya.
const backupStorageKey = {!! json_encode('institution-decree-backup:v1:'.$userId.':'.($isEdit ? $decree->id : 'new')) !!};

/**
 * Cadangkan isian halaman ke peramban sebelum dikirim ke server.
 *
 * Bila server menolak (419 sesi habis, koneksi putus, data ditolak), isian
 * lengkap tetap ada di peramban dan bisa dimuat ulang — bukan hanya di layar
 * yang mungkin sudah tertutup.
 */
function stashLocalBackup() {
    try {
        localStorage.setItem(backupStorageKey, JSON.stringify({
            form: collectDraftFields(),
            table: captureTableState(),
            savedAt: new Date().toISOString(),
        }));
    } catch (e) { console.warn('Cadangan lokal gagal', e); }
}

function readLocalBackup() {
    try {
        const raw = localStorage.getItem(backupStorageKey);
        return raw ? JSON.parse(raw) : null;
    } catch (e) { return null; }
}

function backupIsNewerThanServer(backup) {
    if (!backup?.savedAt) return false;
    if (!SERVER_SAVED_AT) return true;
    return new Date(backup.savedAt).getTime() > new Date(SERVER_SAVED_AT).getTime() + 1000;
}

/**
 * Draft isian hanya boleh menimpa data server bila memang lebih baru.
 * Draft lama yang tertinggal (mis. dari percobaan gagal sebelum data
 * diisi ulang) tidak boleh mengosongkan form.
 */
function draftLebihBaruDariServer(draft) {
    if (!draft?.savedAt) return false;
    if (!SERVER_SAVED_AT) return true;
    return new Date(draft.savedAt).getTime() > new Date(SERVER_SAVED_AT).getTime() + 1000;
}

function matriksTerisi(table) {
    if (!table) return false;
    const adaMapel = Object.values(table.subjects || {}).some(list => (list || []).some(s => s && s.id && Object.values(s.hours || {}).some(h => parseFloat(h) > 0)));
    const adaTugas = Object.values(table.tasks || {}).some(list => (list || []).length > 0);
    return adaMapel || adaTugas;
}

document.getElementById('decreeForm')?.addEventListener('submit', function () {
    // Penanda pengosongan tidak boleh ikut tersimpan di draft, dan hanya
    // berlaku untuk kiriman ini.
    const allowInput = document.getElementById('allowEmptyInput');
    if (allowInput) allowInput.value = allowEmptySubmit ? '1' : '0';
});

// Setelah simpan berhasil, draft isian tidak lagi diperlukan: server sudah
// memegang datanya dan membuat cadangan di server.
if (SERVER_FLASH.success && !SERVER_FLASH.error) {
    try {
        localStorage.removeItem(draftStorageKey);
        const backup = readLocalBackup();
        if (backup && !backupIsNewerThanServer(backup)) {
            localStorage.removeItem(backupStorageKey);
        }
    } catch (e) {}
}

document.getElementById('restoreLocalBackupBtn')?.addEventListener('click', function () {
    const backup = readLocalBackup();
    if (!backup) {
        showWarning('Belum ada cadangan tersimpan di peramban ini.');
        return;
    }

    const pulihkan = () => {
        Object.entries(backup.form || {}).forEach(([name, value]) => {
            if (DRAFT_IGNORED_FIELDS.includes(name)) return;
            if (DRAFT_SUBMIT_FIELDS.includes(name)) return;
            const field = document.querySelector(`#decreeForm [name="${name}"]`);
            if (!field) return;
            if (field.type === 'checkbox' || field.type === 'radio') { field.checked = !!value; }
            else { field.value = value; }
        });
        if (backup.table) restoreTableState(backup.table);
        updateInfoPreview();
    };

    if (window.Swal) {
        Swal.fire({
            icon: 'question',
            title: 'Muat cadangan peramban?',
            html: `Isian pada halaman akan diganti dengan cadangan <b>${new Date(backup.savedAt).toLocaleString('id-ID')}</b>.<br>Data yang tersimpan di server tidak berubah sampai Anda menekan Simpan.`,
            showCancelButton: true,
            confirmButtonText: 'Muat cadangan',
            cancelButtonText: 'Batal',
        }).then(r => { if (r.isConfirmed) pulihkan(); });
    } else if (confirm('Muat cadangan peramban? Isian halaman akan diganti.')) {
        pulihkan();
    }
});
</script>
@endsection

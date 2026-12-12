@extends('layouts.master')
@section('title') Cetak Rapor — {{ $studyGroup->name ?? '' }} @endsection

@section('css')
    @include('kurikulum._styles')
    <style>
        /* Pastikan modal pengaturan rapor selalu bisa di-scroll sampai tombol simpan. */
        #layoutSettingsModal .modal-content,
        #signatureSettingsModal .modal-content {
            max-height: calc(100vh - 2rem);
        }
        #layoutSettingsModal .modal-body,
        #signatureSettingsModal .modal-body {
            overflow-y: auto;
            overscroll-behavior: contain;
        }
        #layoutSettingsModal form {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
            overflow: hidden;
        }
        #layoutSettingsModal form > .modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
        }
        /* Modal pengaturan dipecah per tab agar tidak memanjang ke bawah. */
        .rapor-settings-tabs {
            gap: .25rem;
            flex-wrap: nowrap;
            overflow-x: auto;
            border-bottom: 1px solid var(--vz-border-color, #e9ebec);
        }
        .rapor-settings-tabs .nav-link {
            padding: .35rem .6rem;
            font-size: .8125rem;
            white-space: nowrap;
        }
        #layoutSettingsModal .tab-pane > h6:first-child {
            margin-top: .25rem;
        }
    </style>
@endsection

@section('content')
    @php
        $userId = request()->route('userId') ?? Auth::id();
        $previewBaseUrl = route('user.schools.nilai-kelas.rapor.cetak', [
            'userId' => $userId,
            'studyGroupId' => $studyGroup->id,
            'studentId' => '__STUDENT__',
        ]);
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') <a href="{{ route('user.schools.nilai-kelas.sts', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">Nilai Kelas</a> @endslot
        @slot('title') Cetak Rapor @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-check-line me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error') && ! str_contains((string) session('error'), 'Publikasi dibatalkan'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="ri-alert-line me-2"></i>{{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @php
        $stats = $stats ?? ['total_santri' => 0, 'catatan_terisi' => 0, 'nilai_final' => 0];
    @endphp

    {{-- STATISTIK --}}
    <div class="row">
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-primary-subtle rounded fs-2"><i class="ri-group-line text-primary"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Total Santri</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['total_santri']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Santri aktif di {{ $studyGroup->name }}</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-success-subtle rounded fs-2"><i class="ri-chat-1-line text-success"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Catatan Wali Terisi</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['catatan_terisi']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-check-double-line me-1"></i>Dari {{ number_format($stats['total_santri']) }} santri</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-info-subtle rounded fs-2"><i class="ri-save-3-line text-info"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Nilai Final Tersimpan</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['nilai_final']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Tersimpan saat cetak rapor SAS</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-warning-subtle rounded fs-2"><i class="ri-calendar-check-line text-warning"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Periode</p>
                            <h3 class="fw-bold ff-secondary mb-0" style="font-size:18px;">{{ ucfirst($selectedSem) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-calendar-2-line me-1"></i>{{ $selectedAy?->name ?? 'Belum ada TA' }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Publikasi Rapor ke Wali Santri --}}
    <div class="card mb-3">
        <div class="card-header border-bottom-dashed d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="card-title mb-0"><i class="ri-send-plane-line text-success me-1"></i>Publikasi Rapor</h5>
                <p class="text-muted mb-0 small">Hanya rapor yang dipublikasikan yang dapat dilihat oleh wali santri.</p>
            </div>
            @php
                $pipeline = [
                    'draft' => $registrations->where('status', 'draft')->where('is_published', false)->count(),
                    'in_progress' => $registrations->where('status', 'in_progress')->where('is_published', false)->count(),
                    'finalized' => $registrations->where('status', 'finalized')->where('is_published', false)->count(),
                    'published' => $stats['published'] ?? 0,
                ];
            @endphp
            <div class="d-flex flex-wrap gap-2">
                <span class="badge bg-secondary-subtle text-secondary">Draft {{ $pipeline['draft'] }}</span>
                <span class="badge bg-warning-subtle text-warning">Proses {{ $pipeline['in_progress'] }}</span>
                <span class="badge bg-info-subtle text-info">Final {{ $pipeline['finalized'] }}</span>
                <span class="badge bg-success-subtle text-success">Published {{ $pipeline['published'] }}</span>
            </div>
        </div>
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="small text-muted">
                <i class="ri-information-line me-1"></i>
                Pipeline: <strong>Draft → In Progress → Finalized → Published</strong>.
                Publikasi mencakup seluruh santri aktif di {{ $studyGroup->name }} untuk
                {{ $selectedAy?->name ?? 'TA aktif' }} — {{ ucfirst($selectedSem) }}.
            </div>
            @if($canPublish ?? false)
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('user.schools.nilai-kelas.rapor.finalize', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}"
                          onsubmit="return confirm('Finalisasi rapor rombel ini? Status berubah menjadi Finalized.')">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                        <input type="hidden" name="semester" value="{{ $selectedSem }}">
                        <button type="submit" class="btn btn-outline-info btn-sm">
                            <i class="ri-check-double-line me-1"></i>Finalisasi Rapor
                        </button>
                    </form>
                    <form method="POST" action="{{ route('user.schools.nilai-kelas.rapor.unpublish', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}"
                          onsubmit="return confirm('Batalkan publikasi rapor? Wali tidak akan dapat melihat rapor ini.')">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                        <input type="hidden" name="semester" value="{{ $selectedSem }}">
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="ri-eye-off-line me-1"></i>Batalkan Publikasi
                        </button>
                    </form>
                    <form method="POST" action="{{ route('user.schools.nilai-kelas.rapor.publish', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}"
                          onsubmit="return confirm('Publikasikan rapor STS ke wali santri?')">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                        <input type="hidden" name="semester" value="{{ $selectedSem }}">
                        <input type="hidden" name="jenis" value="sts">
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="ri-send-plane-line me-1"></i>Publikasikan STS
                        </button>
                    </form>
                    <form method="POST" action="{{ route('user.schools.nilai-kelas.rapor.publish', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}"
                          onsubmit="return confirm('Publikasikan rapor SAS ke wali santri?')">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                        <input type="hidden" name="semester" value="{{ $selectedSem }}">
                        <input type="hidden" name="jenis" value="sas">
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="ri-send-plane-line me-1"></i>Publikasikan SAS
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>

    {{-- Pengaturan Tanggal Pembagian Rapor --}}
    <div class="card">
        <div class="card-header border-bottom-dashed">
            <h5 class="card-title mb-0"><i class="ri-calendar-event-line text-success me-1"></i>Tanggal Pembagian Rapor</h5>
            <p class="text-muted mb-0 small">Dipakai pada dokumen rapor (cetak &amp; arsip) untuk TA/semester ini — menggantikan tanggal cetak otomatis.</p>
        </div>
        <div class="card-body">
            <form method="POST"
                  action="{{ route('user.schools.nilai-kelas.rapor.pengaturan', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}"
                  class="row g-2 align-items-end">
                @csrf
                <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                <input type="hidden" name="semester" value="{{ $selectedSem }}">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Tanggal Pembagian</label>
                    <input type="date" name="distribution_date" class="form-control"
                           value="{{ $distributionSetting?->distribution_date?->format('Y-m-d') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Kota</label>
                    <input type="text" name="city" class="form-control" maxlength="100"
                           value="{{ $distributionSetting?->city ?? $studyGroup->school?->city }}"
                           placeholder="Mataram">
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-success">
                        <i class="ri-save-line me-1"></i>Simpan
                    </button>
                </div>
                @if($distributionSetting?->distribution_date)
                    <div class="col-12">
                        <span class="badge bg-info-subtle text-info">
                            Aktif: {{ $distributionSetting->distribution_date->format('d M Y') }}
                            @if($distributionSetting->city) — {{ $distributionSetting->city }} @endif
                        </span>
                    </div>
                @endif
            </form>
        </div>
    </div>

    <div class="row g-3 mb-5">
        {{-- Cetak Rapor Santri: lebar penuh di bawah pengaturan --}}
        <div class="col-12 order-2">
            <div class="card h-100">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-3 align-items-center">
                        <div class="col-sm">
                            <h5 class="card-title mb-0">
                                <i class="ri-file-paper-2-line text-primary me-1"></i>
                                Cetak Rapor Santri
                            </h5>
                            <p class="text-muted mb-0" style="font-size:12px;">
                                <span class="badge bg-primary-subtle text-primary">{{ $stats['total_santri'] }} santri</span>
                                {{ $studyGroup->school?->name ?? '' }} — {{ $studyGroup->name }} — TA {{ $selectedAy?->name ?? '' }} Semester {{ ucfirst($selectedSem) }}
                            </p>
                        </div>
                        <div class="col-sm-auto">
                            @if(($stats['total_santri'] ?? 0) > 0)
                                <div class="btn-group me-1">
                                    <button type="button" class="btn btn-success btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="ri-printer-line me-1"></i> Cetak Rapor Massal (1 PDF)
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><h6 class="dropdown-header">SAS — Nilai Akhir</h6></li>
                                        <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak-massal', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'academic_year_id' => $selectedAy?->id, 'semester' => $selectedSem, 'jenis' => 'sas', 'bahasa' => 'id']) }}">Indonesia (LTR)</a></li>
                                        <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak-massal', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'academic_year_id' => $selectedAy?->id, 'semester' => $selectedSem, 'jenis' => 'sas', 'bahasa' => 'ar']) }}">Arab (RTL)</a></li>
                                        <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak-massal', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'academic_year_id' => $selectedAy?->id, 'semester' => $selectedSem, 'jenis' => 'sas', 'bahasa' => 'id-ar']) }}">Bilingual (ID + AR)</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><h6 class="dropdown-header">STS — Tengah Semester</h6></li>
                                        <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak-massal', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'academic_year_id' => $selectedAy?->id, 'semester' => $selectedSem, 'jenis' => 'sts', 'bahasa' => 'id']) }}">Indonesia (LTR)</a></li>
                                        <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak-massal', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'academic_year_id' => $selectedAy?->id, 'semester' => $selectedSem, 'jenis' => 'sts', 'bahasa' => 'ar']) }}">Arab (RTL)</a></li>
                                        <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak-massal', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'academic_year_id' => $selectedAy?->id, 'semester' => $selectedSem, 'jenis' => 'sts', 'bahasa' => 'id-ar']) }}">Bilingual (ID + AR)</a></li>
                                    </ul>
                                </div>
                            @else
                                <span class="badge bg-warning-subtle text-warning me-1">
                                    <i class="ri-information-line me-1"></i>Belum ada santri pada TA/semester ini
                                </span>
                            @endif
                            <a href="{{ route('user.schools.nilai-kelas.sts', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}"
                               class="btn btn-outline-secondary btn-sm">
                                <i class="ri-arrow-left-line me-1"></i> Kembali
                            </a>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    {{-- Filter --}}
                    <form method="GET" class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label" style="font-size:12px;">Tahun Ajaran</label>
                            <select name="academic_year_id" class="form-select form-select-sm" onchange="this.form.submit()">
                                @foreach($academicYears as $ay)
                                    <option value="{{ $ay->id }}" {{ $selectedAyId == $ay->id ? 'selected' : '' }}>{{ $ay->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" style="font-size:12px;">Semester</label>
                            <select name="semester" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="ganjil" {{ $selectedSem == 'ganjil' ? 'selected' : '' }}>Ganjil</option>
                                <option value="genap" {{ $selectedSem == 'genap' ? 'selected' : '' }}>Genap</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" style="font-size:12px;">Cari Nama</label>
                            <input type="text" name="search" class="form-control form-control-sm"
                                   placeholder="Nama Santri..." value="{{ request('search') }}">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary btn-sm w-100">
                                <i class="ri-search-line me-1"></i> Filter
                            </button>
                        </div>
                    </form>

                    {{-- Student List --}}
                    <div class="table-responsive">
                        <table class="table table-hover align-middle table-freeze mb-0" style="font-size:13px;">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:40px;">No</th>
                                    <th>NIS</th>
                                    <th>Nama Santri</th>
                                    <th style="width:75px;text-align:center;">Nilai</th>
                                    <th style="width:90px;text-align:center;">Predikat</th>
                                    <th style="width:70px;text-align:center;">Peringkat</th>
                                    <th style="min-width:220px;">Catatan Wali Kelas</th>
                                    <th style="width:120px;text-align:center;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $rowNum = 0; @endphp
                                @forelse($students as $history)
                                    @php
                                        $student = $history->student;
                                        if (request('search') && stripos($student->name, request('search')) === false)
                                            continue;
                                    @endphp
                                    @php
                                        $rowNum++;
                                        $summary = $summaries[$student->id] ?? ['nilai' => null, 'predikat' => '—', 'rank' => null];
                                        $predicateClass = match ($summary['predikat']) {
                                            'Mumtaz Murtafi\'', 'Mumtaz' => 'success',
                                            'Jayyid Jiddan' => 'info',
                                            'Jayyid' => 'warning',
                                            'Maqbul' => 'secondary',
                                            'Roosib' => 'danger',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="text-center text-muted">{{ $rowNum }}</td>
                                        <td class="text-center">{{ $student->nis ?? '-' }}</td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="avatar-xs">
                                                    <span class="avatar-title rounded-circle bg-primary text-white" style="font-size:10px;">
                                                        {{ strtoupper(mb_substr(($__w = preg_split('/\s+/', trim((string) $student->name)))[0] ?? '', 0, 1) . (count($__w) > 1 ? mb_substr($__w[count($__w) - 1], 0, 1) : mb_substr($__w[0] ?? '', 1, 1))) }}
                                                    </span>
                                                </div>
                                                <span class="fw-semibold">{{ $student->name }}</span>
                                            </div>
                                        </td>
                                        <td class="text-center fw-semibold">
                                            {{ $summary['nilai'] !== null ? number_format((float) $summary['nilai'], 1) : '—' }}
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-{{ $predicateClass }}-subtle text-{{ $predicateClass }}">
                                                {{ $summary['predikat'] ?: '—' }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            @if($summary['rank'])
                                                <span class="badge bg-primary-subtle text-primary">#{{ $summary['rank'] }}</span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>
                                            @php
                                                $noteAction = route('user.schools.nilai-kelas.rapor.note', [
                                                    'userId' => $userId,
                                                    'studyGroupId' => $studyGroup->id,
                                                    'studentId' => $student->id,
                                                    'academic_year_id' => $selectedAyId,
                                                    'semester' => $selectedSem,
                                                ]);
                                                $noteValue = $registrations[$student->id]->homeroom_note ?? '';
                                                $noteValueAr = $registrations[$student->id]->homeroom_note_ar ?? '';
                                            @endphp
                                            <div class="input-group input-group-sm">
                                                <input type="text" class="form-control js-note-inline"
                                                       value="{{ $noteValue }}"
                                                       maxlength="500"
                                                       placeholder="Catatan wali kelas…"
                                                       data-action="{{ $noteAction }}"
                                                       aria-label="Catatan {{ $student->name }}">
                                                <button type="button" class="btn btn-outline-secondary js-note"
                                                        title="Buka editor catatan (Indonesia &amp; Arab)"
                                                        data-name="{{ $student->name }}"
                                                        data-note="{{ $noteValue }}"
                                                        data-note-ar="{{ $noteValueAr }}"
                                                        data-action="{{ $noteAction }}">
                                                    <i class="ri-expand-diagonal-line"></i>
                                                </button>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group">
                                                <button type="button" class="btn btn-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                                    <i class="ri-printer-line me-1"></i> Rapor
                                                </button>
                                                <ul class="dropdown-menu">
                                                    <li><h6 class="dropdown-header">STS — Tengah Semester</h6></li>
                                                    <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'studentId' => $student->id, 'academic_year_id' => $selectedAyId, 'semester' => $selectedSem, 'jenis' => 'sts', 'bahasa' => 'id']) }}">Indonesia (LTR)</a></li>
                                                    <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'studentId' => $student->id, 'academic_year_id' => $selectedAyId, 'semester' => $selectedSem, 'jenis' => 'sts', 'bahasa' => 'ar']) }}">Arab (RTL)</a></li>
                                                    <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'studentId' => $student->id, 'academic_year_id' => $selectedAyId, 'semester' => $selectedSem, 'jenis' => 'sts', 'bahasa' => 'id-ar']) }}">Bilingual (ID + AR)</a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><h6 class="dropdown-header">SAS — Nilai Akhir</h6></li>
                                                    <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'studentId' => $student->id, 'academic_year_id' => $selectedAyId, 'semester' => $selectedSem, 'jenis' => 'sas', 'bahasa' => 'id']) }}">Indonesia (LTR)</a></li>
                                                    <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'studentId' => $student->id, 'academic_year_id' => $selectedAyId, 'semester' => $selectedSem, 'jenis' => 'sas', 'bahasa' => 'ar']) }}">Arab (RTL)</a></li>
                                                    <li><a class="dropdown-item" target="_blank" href="{{ route('user.schools.nilai-kelas.rapor.cetak', ['userId' => $userId, 'studyGroupId' => $studyGroup->id, 'studentId' => $student->id, 'academic_year_id' => $selectedAyId, 'semester' => $selectedSem, 'jenis' => 'sas', 'bahasa' => 'id-ar']) }}">Bilingual (ID + AR)</a></li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">
                                            <i class="ri-group-line me-1"></i>Tidak ada Santri.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-6 order-1">
            @php
                $previewStudent = $students->first()?->student;
                $previewUrl = $previewStudent
                    ? route('user.schools.nilai-kelas.rapor.cetak', [
                        'userId' => $userId,
                        'studyGroupId' => $studyGroup->id,
                        'studentId' => $previewStudent->id,
                        'academic_year_id' => $selectedAyId,
                        'semester' => $selectedSem,
                        'jenis' => $docJenis,
                        'bahasa' => $docBahasa,
                    ])
                    : null;
            @endphp
            <div class="card h-100">
                <div class="card-header border-bottom-dashed">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <h5 class="card-title mb-0"><i class="ri-settings-3-line text-success me-1"></i>Pengaturan &amp; Preview PDF</h5>
                            <p class="text-muted mb-0 small">Pengaturan disimpan per varian dokumen: STS/SAS dan Indonesia/Arab/Bilingual, serta bisa diterapkan untuk <strong>kelas ini</strong> atau <strong>semua kelas</strong>.</p>
                            <div class="mt-1">
                                <span class="badge bg-{{ ($layoutScope ?? 'all') === 'class' ? 'primary' : 'secondary' }}-subtle text-{{ ($layoutScope ?? 'all') === 'class' ? 'primary' : 'secondary' }}">
                                    <i class="ri-focus-3-line me-1"></i>
                                    {{ ($layoutScope ?? 'all') === 'class' ? 'Berlaku: '.($gradeLevelName ?? $studyGroup->name) : 'Berlaku: semua kelas' }}
                                </span>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach([
                                    ['sts', 'id', 'STS — Indonesia'],
                                    ['sts', 'ar', 'STS — Arab'],
                                    ['sts', 'id-ar', 'STS — Bilingual'],
                                    ['sas', 'id', 'SAS — Indonesia'],
                                    ['sas', 'ar', 'SAS — Arab'],
                                    ['sas', 'id-ar', 'SAS — Bilingual'],
                                ] as [$variantJenis, $variantBahasa, $variantLabel])
                                    <button type="button"
                                            class="btn btn-sm js-variant-settings {{ $docJenis === $variantJenis && $docBahasa === $variantBahasa ? 'btn-primary' : 'btn-outline-secondary' }}"
                                            data-variant-jenis="{{ $variantJenis }}"
                                            data-variant-bahasa="{{ $variantBahasa }}"
                                            data-variant-label="{{ $variantLabel }}">
                                        {{ $variantLabel }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#layoutSettingsModal">
                                <i class="ri-layout-line me-1"></i>Margin, Font &amp; Kertas
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#signatureSettingsModal">
                                <i class="ri-image-line me-1"></i>Kop, TTD &amp; Stempel
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    @if($errors->any())
                        <div class="alert alert-danger py-2 small">
                            <i class="ri-error-warning-line me-1"></i> Periksa kembali pengaturan tata letak.
                        </div>
                    @endif

                    <div class="alert alert-light border py-2 mb-3 small">
                        <div class="d-flex flex-wrap gap-3">
                            <span><i class="ri-layout-line me-1 text-primary"></i>Margin:
                                {{ $layout['margin_top'] }}/{{ $layout['margin_right'] }}/{{ $layout['margin_bottom'] }}/{{ $layout['margin_left'] }} mm
                            </span>
                            <span><i class="ri-font-size-2 me-1 text-primary"></i>Font isi:
                                {{ $layout['font_size'] }} pt
                            </span>
                            <span><i class="ri-file-paper-2-line me-1 text-primary"></i>Kertas:
                                {{ strtoupper($layout['paper_size']) }}
                            </span>
                            <span class="text-muted" id="activeVariantLabel">Varian: {{ strtoupper($docJenis) }} — {{ strtoupper($docBahasa) }}</span>
                        </div>
                    </div>

                    <hr class="my-3">

                    {{-- Catatan umum: tercetak pada rapor semua santri --}}
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <h6 class="mb-0 small fw-semibold"><i class="ri-chat-quote-line me-1"></i>Catatan Umum Rapor</h6>
                        <span class="badge bg-secondary-subtle text-secondary">Tercetak di semua rapor</span>
                    </div>
                    <form method="POST"
                          action="{{ route('user.schools.nilai-kelas.rapor.pengaturan', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                        <input type="hidden" name="semester" value="{{ $selectedSem }}">
                        <input type="hidden" name="distribution_date" value="{{ $distributionSetting?->distribution_date?->format('Y-m-d') }}">
                        <input type="hidden" name="city" value="{{ $distributionSetting?->city ?? $studyGroup->school?->city }}">
                        <textarea name="notes" rows="2" maxlength="500" class="form-control form-control-sm"
                                  placeholder="Mis. Rapor dibagikan bersama rapat wali santri. Kosongkan bila tidak perlu.">{{ old('notes', $distributionSetting?->notes) }}</textarea>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                            <small class="text-muted">Tampil pada baris catatan di bawah tabel nilai.</small>
                            <button type="submit" class="btn btn-outline-success btn-sm">
                                <i class="ri-save-3-line me-1"></i>Simpan Catatan
                            </button>
                        </div>
                    </form>

                    <hr class="my-3">

                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <h6 class="mb-0 small fw-semibold"><i class="ri-eye-line me-1"></i>Preview PDF</h6>
                        <span class="badge bg-info-subtle text-info">STS / SAS</span>
                    </div>

                    @if($students->isNotEmpty() && $previewStudent)
                        <div class="d-flex gap-2 mb-2">
                            <select id="previewStudent" class="form-select form-select-sm">
                                @foreach($students as $history)
                                    @if($history->student)
                                        <option value="{{ $history->student->id }}">{{ $history->student->name }} — {{ $history->student->nis ?? $history->student->nisn ?? '-' }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <button type="button" id="previewRefresh" class="btn btn-outline-primary btn-sm flex-shrink-0" title="Muat ulang preview">
                                <i class="ri-refresh-line"></i>
                            </button>
                        </div>
                        <div class="border rounded overflow-hidden bg-light" style="height:620px;">
                            <iframe id="raporPreview"
                                    src="{{ $previewUrl }}"
                                    title="Preview PDF rapor"
                                    style="width:100%;height:100%;border:0;background:#fff;"
                                    loading="lazy"></iframe>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <small class="text-muted">Preview memakai pengaturan yang sudah disimpan.</small>
                            <a href="{{ $previewUrl }}" target="_blank" id="previewOpen" class="btn btn-outline-success btn-sm">
                                <i class="ri-external-link-line me-1"></i>Buka PDF
                            </a>
                        </div>
                    @else
                        <div class="alert alert-warning py-2 mb-0 small">
                            <i class="ri-information-line me-1"></i>Belum ada santri pada TA/semester ini, preview belum tersedia.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Mapel yang masuk rapor: berdampingan dengan pengaturan --}}
        <div class="col-xl-6 order-1">
            <div class="card h-100">
                <div class="card-header border-bottom-dashed">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <h5 class="card-title mb-0"><i class="ri-book-open-line text-success me-1"></i>Mapel Rapor, Nama &amp; Bobot</h5>
                            <p class="text-muted mb-0 small">
                                @if($subjectSelectionPerGroup ?? false)
                                    Rombel <strong>{{ $studyGroup->name }}</strong> punya penjurusan, jadi daftar mapel rapor
                                    diatur <strong>khusus untuk rombel ini</strong> dan tidak memengaruhi rombel lain.
                                @else
                                    Daftar mapel rapor ditetapkan per <strong>tingkat</strong>, sehingga rombel lain di
                                    tingkat yang sama ikut memakai pilihan yang sama.
                                @endif
                                Urutan bisa diatur langsung di sini; Pondok/Dinas dan KKTP tetap di Peta Kurikulum.
                            </p>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-primary-subtle text-primary">{{ count($selectedSubjectIds) }} mapel dicetak</span>
                            @if($raporSettingUrl ?? null)
                                <a href="{{ $raporSettingUrl }}" class="btn btn-outline-primary btn-sm">
                                    <i class="ri-list-ordered me-1"></i>Pondok/Dinas &amp; KKTP di Peta
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    @if($availableSubjects->isEmpty())
                        <div class="alert alert-warning py-2 mb-0 small">
                            <i class="ri-information-line me-1"></i>Belum ada buku/mapel aktif untuk rombel dan semester ini.
                        </div>
                    @else
                        <form id="raporSubjectForm" method="POST"
                              action="{{ route('user.schools.nilai-kelas.rapor.subjects', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">
                            @csrf
                            <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                            <input type="hidden" name="semester" value="{{ $selectedSem }}">

                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-3">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:46px;" class="text-center" title="Centang = mapel dicetak di rapor">
                                                <input type="checkbox" class="form-check-input" id="raporCheckAll"
                                                       aria-label="Pilih semua mapel">
                                            </th>
                                            <th style="width:120px;" class="text-center">Urut</th>
                                            <th style="min-width:340px;">Mata Pelajaran <span class="text-muted fw-normal">(Latin &amp; Arab)</span></th>
                                            <th style="width:100px;" class="text-center" title="Diatur di Peta Kurikulum untuk seluruh rombel tingkat ini">KKTP</th>
                                            <th style="width:110px;" class="text-center">Bobot <span class="text-muted fw-normal">(SAS)</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($availableSubjects as $subject)
                                            @php
                                                $kktpRow = ($subjectKktpMap ?? [])[$subject->id] ?? ['kktp_id' => null, 'score' => null];
                                                $kktpVal = $kktpRow['score'] !== null
                                                    ? rtrim(rtrim(number_format((float) $kktpRow['score'], 2, '.', ''), '0'), '.')
                                                    : '';
                                            @endphp
                                            @php
                                                $isChecked = $raporSubjectIds === null || in_array($subject->id, $raporSubjectIds, true);
                                            @endphp
                                            <tr class="subject-row" data-subject-id="{{ $subject->id }}">
                                                <td class="text-center">
                                                    <input type="checkbox" class="form-check-input rapor-check"
                                                           name="rapor_subjects[]" value="{{ $subject->id }}"
                                                           @checked($isChecked)
                                                           aria-label="Cetak {{ $subject->name }} di rapor">
                                                </td>
                                                <td class="text-center" title="Urutan cetak rapor — bisa diketik atau digeser dengan panah">
                                                    @if($canManageNilaiSettings ?? false)
                                                        <div class="d-inline-flex align-items-center gap-1">
                                                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 js-order-move"
                                                                    data-direction="up" title="Naikkan urutan" aria-label="Naikkan urutan {{ $subject->name }}">
                                                                <i class="ri-arrow-left-s-line"></i>
                                                            </button>
                                                            <input type="number"
                                                                   name="subject_order[{{ $subject->id }}]"
                                                                   value="{{ old('subject_order.'.$subject->id, $loop->iteration) }}"
                                                                   min="1" max="999" step="1"
                                                                   class="form-control form-control-sm text-center subject-order-input"
                                                                   style="width:58px;"
                                                                   aria-label="Urutan {{ $subject->name }}">
                                                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 js-order-move"
                                                                    data-direction="down" title="Turunkan urutan" aria-label="Turunkan urutan {{ $subject->name }}">
                                                                <i class="ri-arrow-right-s-line"></i>
                                                            </button>
                                                        </div>
                                                    @else
                                                        <span class="badge bg-light text-dark"
                                                              title="Nomor urut hanya dapat diubah oleh TU, KSP, atau Waka">
                                                            {{ $loop->iteration }}
                                                        </span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-start gap-1">
                                                        <div class="input-group input-group-sm" style="min-width:0;flex:1 1 0;">
                                                            <span class="input-group-text px-1" style="width:34px;justify-content:center;">ID</span>
                                                            <input type="text" class="form-control"
                                                                   name="subject_name[{{ $subject->id }}]"
                                                                   value="{{ old('subject_name.'.$subject->id, $subject->name) }}"
                                                                   maxlength="255" aria-label="Nama mapel Latin">
                                                        </div>
                                                        <div class="input-group input-group-sm" style="min-width:0;flex:1 1 0;">
                                                            <span class="input-group-text px-1" style="width:34px;justify-content:center;">AR</span>
                                                            <input type="text" class="form-control" dir="rtl"
                                                                   name="subject_name_ar[{{ $subject->id }}]"
                                                                   value="{{ old('subject_name_ar.'.$subject->id, $subjectArabicMap[$subject->id] ?? $subject->name_ar) }}"
                                                                   maxlength="255" placeholder="Nama Arab" aria-label="Nama mapel Arab">
                                                        </div>
                                                    </div>
                                                    <!-- @if($subject->category)
                                                        <small class="text-muted d-block mt-1">{{ $subject->category }}</small>
                                                    @endif -->
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge {{ $kktpVal !== '' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                                        {{ $kktpVal !== '' ? $kktpVal : '—' }}
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    @php
                                                        $bobotRow = ($subjectBobotMap ?? [])[$subject->id] ?? ['bobot' => null, 'jp' => null, 'default' => null, 'efektif' => null];
                                                        $bobotVal = $bobotRow['bobot'] !== null
                                                            ? rtrim(rtrim(number_format((float) $bobotRow['bobot'], 2, '.', ''), '0'), '.')
                                                            : '';
                                                        // `default` hanya ada pada controller versi baru;
                                                        // jatuh ke `jp` agar tetap aman di versi lama.
                                                        $bobotDefault = $bobotRow['default'] ?? $bobotRow['jp'] ?? null;
                                                    @endphp
                                                    @if($canManageNilaiSettings ?? false)
                                                        <input type="text" inputmode="decimal"
                                                               name="subject_bobot[{{ $subject->id }}]"
                                                               value="{{ old('subject_bobot.'.$subject->id, $bobotVal) }}"
                                                               placeholder="{{ $bobotDefault !== null ? rtrim(rtrim(number_format((float) $bobotDefault, 2, '.', ''), '0'), '.') : '0' }}"
                                                               class="form-control form-control-sm text-center mx-auto"
                                                               style="max-width:90px;"
                                                               aria-label="Bobot {{ $subject->name }}">
                                                    @else
                                                        <span class="badge bg-light text-dark"
                                                              title="Bobot hanya dapat diubah oleh TU, KSP, atau Waka">
                                                            {{ $bobotVal !== '' ? $bobotVal : ($bobotDefault !== null ? rtrim(rtrim(number_format((float) $bobotDefault, 2, '.', ''), '0'), '.') : '—') }}
                                                        </span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <small class="text-muted"><i class="ri-information-line me-1"></i>Yang diatur di sini: urutan cetak, mapel yang dicetak (centang), nama Latin/Arab, dan bobot. Nomor urut dan bobot hanya dapat diubah oleh <strong>TU, KSP, dan Waka</strong>. Urutan dan bobot berlaku untuk seluruh rombel di tingkat ini; bobot kosong = JP ÷ 2 (JP 1 tetap 1), boleh desimal (mis. 2,5). Pondok/Dinas dan KKTP tetap diatur di Peta Kurikulum.</small>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="ri-save-3-line me-1"></i>Simpan Pengaturan Mapel
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: Pengaturan Margin, Font & Kertas --}}
    <div class="modal fade" id="layoutSettingsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="layoutSettingsForm" method="POST"
                      action="{{ route('user.schools.nilai-kelas.rapor.layout', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">
                    @csrf
                    <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                    <input type="hidden" name="semester" value="{{ $selectedSem }}">
                    <input type="hidden" name="doc_jenis" value="{{ $docJenis }}">
                    <input type="hidden" name="doc_bahasa" value="{{ $docBahasa }}">

                    <div class="modal-header">
                        <h5 class="modal-title"><i class="ri-layout-line me-2 text-primary"></i>Margin, Font &amp; Kertas <span id="layoutVariantLabel" class="text-muted fw-normal small"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body p-0">
                        <div class="px-3 pt-3">
                            <label class="form-label small fw-semibold mb-1" for="layoutApplyScope">
                                <i class="ri-focus-3-line me-1"></i>Terapkan pengaturan ke
                            </label>
                            <select name="apply_scope" id="layoutApplyScope" class="form-select form-select-sm">
                                <option value="class" @selected(old('apply_scope', $layoutScope ?? 'all') === 'class')>
                                    Kelas ini — {{ $gradeLevelName ?? $studyGroup->name }} (semua rombel di tingkat ini)
                                </option>
                                <option value="all" @selected(old('apply_scope', $layoutScope ?? 'all') === 'all')>
                                    Semua kelas (seluruh tingkat)
                                </option>
                            </select>
                            <div class="form-text">
                                Pilih <strong>Kelas ini</strong> agar pengaturan hanya dipakai rombel-rombel di tingkat
                                {{ $gradeLevelName ?? $studyGroup->name }}. Pilih <strong>Semua kelas</strong> agar seluruh
                                kelas memakai pengaturan ini; pengaturan khusus kelas yang pernah dibuat akan dihapus.
                            </div>
                        </div>
                        <ul class="nav nav-pills rapor-settings-tabs px-3 pt-3" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" type="button" data-bs-toggle="pill" data-bs-target="#layoutTabPage" role="tab" aria-selected="true">
                                    <i class="ri-file-paper-2-line me-1"></i>Halaman
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" type="button" data-bs-toggle="pill" data-bs-target="#layoutTabFont" role="tab" aria-selected="false">
                                    <i class="ri-font-size-2 me-1"></i>Font &amp; Baris
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" type="button" data-bs-toggle="pill" data-bs-target="#layoutTabTitle" role="tab" aria-selected="false">
                                    <i class="ri-heading me-1"></i>Judul &amp; Identitas
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" type="button" data-bs-toggle="pill" data-bs-target="#layoutTabTable" role="tab" aria-selected="false">
                                    <i class="ri-table-line me-1"></i>Tabel &amp; Footer
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content px-3 pb-3 pt-3">
                            {{-- Tab 1: halaman, margin, kertas --}}
                            <div class="tab-pane fade show active" id="layoutTabPage" role="tabpanel">
                                <p class="text-muted small mb-3">
                                    Pengaturan untuk varian <strong>{{ strtoupper($docJenis) }} — {{ strtoupper($docBahasa) }}</strong>.
                                </p>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-layout-line me-1"></i>Margin (mm)</h6>
                                <div class="row g-2 mb-3">
                                    @foreach(['margin_top' => 'Atas', 'margin_right' => 'Kanan', 'margin_bottom' => 'Bawah', 'margin_left' => 'Kiri'] as $field => $label)
                                        <div class="col-6 col-md-3">
                                            <label class="form-label small mb-1">{{ $label }}</label>
                                            <input type="number" name="{{ $field }}" class="form-control form-control-sm"
                                                   min="0" max="50" step="0.5" required
                                                   value="{{ old($field, $layout[$field]) }}">
                                        </div>
                                    @endforeach
                                </div>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-file-paper-2-line me-1"></i>Ukuran Kertas</h6>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <select name="paper_size" class="form-select form-select-sm" required>
                                            <option value="a4" {{ old('paper_size', $layout['paper_size']) === 'a4' ? 'selected' : '' }}>A4</option>
                                            <option value="folio" {{ old('paper_size', $layout['paper_size']) === 'folio' ? 'selected' : '' }}>F4 / Folio</option>
                                            <option value="letter" {{ old('paper_size', $layout['paper_size']) === 'letter' ? 'selected' : '' }}>Letter</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            {{-- Tab 2: ukuran font & tinggi baris --}}
                            <div class="tab-pane fade" id="layoutTabFont" role="tabpanel">
                                <h6 class="mb-2 small fw-semibold"><i class="ri-font-family me-1"></i>Jenis Font Arab</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Font naskah rapor berbahasa Arab</label>
                                        <select name="arabic_font" class="form-select form-select-sm">
                                            @foreach(\App\Models\RaporDistributionSetting::arabicFontOptions() as $fontValue => $fontLabel)
                                                <option value="{{ $fontValue }}" {{ \App\Models\RaporDistributionSetting::normalizeArabicFont(old('arabic_font', $layout['arabic_font'] ?? null)) === $fontValue ? 'selected' : '' }}>
                                                    {{ $fontLabel }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <div class="form-text">
                                            Berlaku untuk seluruh rapor berbahasa Arab sekolah ini. Teks rapor Indonesia tidak terpengaruh.
                                        </div>
                                        <div class="form-text text-warning">
                                            <i class="ri-information-line me-1"></i>
                                            Lateef belum memuat glyph presentasi Arab yang dibutuhkan mesin PDF.
                                            Bila dipilih, rapor memakai <strong>Noto Naskh Arabic</strong> sebagai pengganti.
                                        </div>
                                    </div>
                                    <div class="col-md-6 d-flex align-items-start">
                                        <div class="form-check mt-4">
                                            <input type="hidden" name="arabic_leader_with_degrees" value="0">
                                            <input class="form-check-input" type="checkbox" name="arabic_leader_with_degrees" value="1"
                                                   id="arabicLeaderWithDegrees" @checked(old('arabic_leader_with_degrees', $layout['arabic_leader_with_degrees'] ?? false))>
                                            <label class="form-check-label small" for="arabicLeaderWithDegrees">
                                                Tampilkan gelar pada nama wali kelas &amp; kepala sekolah di rapor Arab
                                            </label>
                                            <div class="form-text">Default: tanpa gelar.</div>
                                        </div>
                                    </div>
                                </div>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-font-size-2 me-1"></i>Ukuran Font (pt)</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Isi Tabel</label>
                                        <input type="number" name="font_size" class="form-control form-control-sm" min="6" max="24" step="0.5" required value="{{ old('font_size', $layout['font_size']) }}">
                                        <div class="form-text">Teks baris nilai, jumlah nilai, dan catatan.</div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Judul</label>
                                        <input type="number" name="title_font_size" class="form-control form-control-sm" min="8" max="30" step="0.5" required value="{{ old('title_font_size', $layout['title_font_size']) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Info Santri</label>
                                        <input type="number" name="info_font_size" class="form-control form-control-sm" min="6" max="20" step="0.5" required value="{{ old('info_font_size', $layout['info_font_size']) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Footer/TTD</label>
                                        <input type="number" name="footer_font_size" class="form-control form-control-sm" min="5" max="16" step="0.5" required value="{{ old('footer_font_size', $layout['footer_font_size']) }}">
                                    </div>
                                </div>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-line-height me-1"></i>Tinggi Baris</h6>
                                <div class="row g-2">
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Tinggi Baris Teks</label>
                                        <input type="number" name="line_height" class="form-control form-control-sm" min="0.2" max="2.5" step="0.05" required value="{{ old('line_height', $layout['line_height']) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Line Height Tabel</label>
                                        <input type="number" name="table_line_height" class="form-control form-control-sm" min="0.2" max="2.5" step="0.05" required value="{{ old('table_line_height', $layout['table_line_height'] ?? 1.05) }}">
                                        <div class="form-text">Jarak antarbaris teks di dalam tabel nilai.</div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Jarak Baris Santri (mm)</label>
                                        <input type="number" name="table_row_padding" class="form-control form-control-sm" min="0" max="3" step="0.05" required value="{{ old('table_row_padding', $layout['table_row_padding'] ?? 0.5) }}">
                                        <div class="form-text">Padding atas-bawah tiap baris data santri.</div>
                                    </div>
                                </div>
                            </div>

                            {{-- Tab 3: judul & identitas santri --}}
                            <div class="tab-pane fade" id="layoutTabTitle" role="tabpanel">
                                <h6 class="mb-2 small fw-semibold"><i class="ri-user-3-line me-1"></i>Format Nama Santri</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Tampilan nama pada rapor</label>
                                        <select name="student_name_case" class="form-select form-select-sm" id="studentNameCaseSelect">
                                            @foreach(\App\Support\StudentNameFormatter::options() as $value => $text)
                                                <option value="{{ $value }}" {{ \App\Support\StudentNameFormatter::normalize(old('student_name_case', $layout['student_name_case'] ?? 'as_is')) === $value ? 'selected' : '' }}>
                                                    {{ $text }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <div class="form-text">
                                            Contoh: <span class="fw-semibold" id="studentNamePreview">Muhammad Abdul Aziz</span>
                                            <br>
                                            Berlaku untuk seluruh jenis dan bahasa rapor sekolah ini.
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Nama rombel pada rapor Arab</label>
                                        <select name="class_name_arabic" class="form-select form-select-sm" id="classNameArabicSelect">
                                            <option value="0" @selected(! old('class_name_arabic', $layout['class_name_arabic'] ?? false))>Latin — 10A</option>
                                            <option value="1" @selected(old('class_name_arabic', $layout['class_name_arabic'] ?? false))>Arab — الصف العاشر أ</option>
                                        </select>
                                        <div class="form-text">
                                            Berlaku untuk seluruh rapor berbahasa Arab sekolah ini. Rapor Indonesia tetap memakai nama rombel Latin.
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Angka rata-rata pada rapor</label>
                                        <select name="rata_decimals" class="form-select form-select-sm">
                                            <option value="0" @selected((int) old('rata_decimals', $layout['rata_decimals'] ?? 0) === 0)>Bulatkan — 88</option>
                                            <option value="2" @selected((int) old('rata_decimals', $layout['rata_decimals'] ?? 0) === 2)>Dua desimal — 88.40</option>
                                        </select>
                                        <div class="form-text">
                                            Berlaku untuk seluruh jenis rapor sekolah ini. Nilai per mapel tidak berubah.
                                        </div>
                                    </div>
                                </div>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-heading me-1"></i>Judul Rapor</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Judul Arab</label>
                                        <input type="text" name="title_ar_text" class="form-control form-control-sm" maxlength="255" dir="rtl"
                                               value="{{ old('title_ar_text', $layout['title_ar_text'] ?? '') }}"
                                               placeholder="كشف درجات أعمال السنة">
                                        <div class="form-text">Kosongkan untuk memakai judul bawaan.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Judul Indonesia</label>
                                        <input type="text" name="title_id_text" class="form-control form-control-sm" maxlength="255"
                                               value="{{ old('title_id_text', $layout['title_id_text'] ?? '') }}"
                                               placeholder="LAPORAN HASIL BELAJAR AKHIR SEMESTER">
                                        <div class="form-text">Rapor bilingual memakai keduanya.</div>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label small mb-1">Jarak Antar Judul (mm)</label>
                                        <input type="number" name="title_gap" class="form-control form-control-sm" min="0" max="20" step="0.1"
                                               value="{{ old('title_gap', $layout['title_gap'] ?? 0.5) }}">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label small mb-1">Line Height Judul</label>
                                        <input type="number" name="title_line_height" class="form-control form-control-sm" min="0.8" max="3" step="0.05"
                                               value="{{ old('title_line_height', $layout['title_line_height'] ?? 1.2) }}">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label small mb-1">Jarak Atas (mm)</label>
                                        <input type="number" name="title_margin_top" class="form-control form-control-sm" min="0" max="30" step="0.1"
                                               value="{{ old('title_margin_top', $layout['title_margin_top'] ?? 0.8) }}">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label small mb-1">Jarak Bawah (mm)</label>
                                        <input type="number" name="title_margin_bottom" class="form-control form-control-sm" min="0" max="30" step="0.1"
                                               value="{{ old('title_margin_bottom', $layout['title_margin_bottom'] ?? 1.2) }}">
                                    </div>
                                </div>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-user-3-line me-1"></i>Identitas Santri</h6>
                                <div class="row g-2">
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Line Height Identitas</label>
                                        <input type="number" name="ident_line_height" class="form-control form-control-sm" min="0.8" max="3" step="0.05"
                                               value="{{ old('ident_line_height', $layout['ident_line_height'] ?? 1.05) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Jarak Antar Baris (mm)</label>
                                        <input type="number" name="ident_row_padding" class="form-control form-control-sm" min="0" max="5" step="0.05"
                                               value="{{ old('ident_row_padding', $layout['ident_row_padding'] ?? 0.15) }}">
                                        <div class="form-text">Jarak baris Nama, Kelas, NIS, Semester.</div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Lebar Kolom Nama (%)</label>
                                        <input type="number" name="ident_name_width" class="form-control form-control-sm" min="20" max="80" step="1"
                                               value="{{ old('ident_name_width', $layout['ident_name_width'] ?? 52) }}">
                                        <div class="form-text">Untuk nama santri yang panjang (rapor Arab).</div>
                                    </div>
                                </div>

                                <h6 class="mb-2 mt-3 small fw-semibold"><i class="ri-layout-row-line me-1"></i>Jarak Antar Tabel</h6>
                                <div class="row g-2">
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Identitas → Tabel Nilai (mm)</label>
                                        <input type="number" name="ident_to_table_gap" class="form-control form-control-sm" min="0" max="30" step="0.1"
                                               value="{{ old('ident_to_table_gap', $layout['ident_to_table_gap'] ?? 3) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Jarak Antar Tabel (mm)</label>
                                        <input type="number" name="table_gap" class="form-control form-control-sm" min="0" max="30" step="0.1"
                                               value="{{ old('table_gap', $layout['table_gap'] ?? $layout['table_to_attendance_gap'] ?? 4) }}">
                                        <div class="form-text">Dipakai ringkasan, kehadiran, catatan, dan tanda tangan.</div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Jarak Antar Bagian Tabel (mm)</label>
                                        <input type="number" name="section_gap" class="form-control form-control-sm" min="0" max="20" step="0.5"
                                               value="{{ old('section_gap', $layout['section_gap'] ?? 2) }}">
                                        <div class="form-text">Celah antara tabel nilai, tabel jumlah nilai, dan tabel catatan. 0 = menempel.</div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Baris Tanggal Hijriah–Masehi (mm)</label>
                                        <input type="number" name="date_line_gap" class="form-control form-control-sm" min="-5" max="10" step="0.1"
                                               value="{{ old('date_line_gap', $layout['date_line_gap'] ?? -2) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Tanggal → Jabatan (mm)</label>
                                        <input type="number" name="date_to_title_gap" class="form-control form-control-sm" min="0" max="20" step="0.1"
                                               value="{{ old('date_to_title_gap', $layout['date_to_title_gap'] ?? 1) }}">
                                    </div>
                                </div>
                            </div>

                            {{-- Tab 4: gaya tabel & footer --}}
                            <div class="tab-pane fade" id="layoutTabTable" role="tabpanel">
                                <h6 class="mb-2 small fw-semibold"><i class="ri-table-line me-1"></i>Gaya Tabel</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Tebal Garis (mm)</label>
                                        <input type="number" name="table_border_width" class="form-control form-control-sm"
                                               min="0" max="2" step="0.05" required
                                               value="{{ old('table_border_width', $layout['table_border_width'] ?? 0.3) }}">
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1 d-block">Teks</label>
                                        <div class="form-check form-check-inline">
                                            <input type="hidden" name="bold_table_header" value="0">
                                            <input class="form-check-input" type="checkbox" name="bold_table_header" value="1"
                                                   id="boldTableHeader" @checked(old('bold_table_header', $layout['bold_table_header'] ?? true))>
                                            <label class="form-check-label small" for="boldTableHeader">Judul tebal</label>
                                        </div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1 d-block">&nbsp;</label>
                                        <div class="form-check form-check-inline">
                                            <input type="hidden" name="bold_subject" value="0">
                                            <input class="form-check-input" type="checkbox" name="bold_subject" value="1"
                                                   id="boldSubject" @checked(old('bold_subject', $layout['bold_subject'] ?? true))>
                                            <label class="form-check-label small" for="boldSubject">Nama mapel tebal</label>
                                        </div>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1">Ukuran Font Predikat (pt)</label>
                                        <input type="number" name="predikat_font_size" class="form-control form-control-sm"
                                               min="5" max="30" step="0.5"
                                               value="{{ old('predikat_font_size', $layout['predikat_font_size'] ?? '') }}"
                                               placeholder="{{ ($layout['font_size'] ?? 10) + 2 }}">
                                        <div class="form-text">Kosongkan = ukuran tabel + 2pt.</div>
                                    </div>
                                </div>

                                <h6 class="mb-2 mt-3 small fw-semibold"><i class="ri-layout-column-line me-1"></i>Lebar Kolom Tabel Nilai (%)</h6>
                                @php
                                    $kolomLebarDefault = \App\Models\RaporDistributionSetting::defaultLayout();
                                    $kolomLebar = [
                                        'no' => 'No',
                                        'mapel' => 'Mata Pelajaran',
                                        'kktp' => 'KKTP',
                                        'bobot' => 'Bobot',
                                        'nilai' => 'Nilai',
                                        'jumlah' => 'Jumlah',
                                        'ket' => 'Keterangan',
                                    ];
                                    $totalLebar = 0.0;
                                    foreach ($kolomLebar as $kunci => $judulKolom) {
                                        $totalLebar += (float) old('col_'.$kunci.'_width', $layout['col_'.$kunci.'_width'] ?? $kolomLebarDefault['col_'.$kunci.'_width']);
                                    }
                                @endphp
                                <div class="row g-2 mb-3">
                                    @foreach ($kolomLebar as $kunci => $judulKolom)
                                        <div class="col-4 col-md-2">
                                            <label class="form-label small mb-1">{{ $judulKolom }}</label>
                                            <input type="number" name="col_{{ $kunci }}_width"
                                                   class="form-control form-control-sm col-width-input"
                                                   min="1" max="70" step="0.1"
                                                   value="{{ old('col_'.$kunci.'_width', $layout['col_'.$kunci.'_width'] ?? $kolomLebarDefault['col_'.$kunci.'_width']) }}">
                                        </div>
                                    @endforeach
                                    <div class="col-4 col-md-2">
                                        <label class="form-label small mb-1 d-block">Total</label>
                                        <div class="form-control form-control-sm bg-light" id="colWidthTotal">{{ number_format($totalLebar, 1) }}%</div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-text">
                                            Sebaiknya total 100% agar garis tabel, ringkasan, dan catatan tetap sejajar.
                                        </div>
                                    </div>
                                </div>

                                <h6 class="mb-2 small fw-semibold"><i class="ri-layout-bottom-2-line me-1"></i>Footer</h6>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1">Footer Kiri</label>
                                        <input type="text" name="footer_left" class="form-control form-control-sm" maxlength="120"
                                               value="{{ old('footer_left', $layout['footer_left']) }}"
                                               placeholder="{{ $docBahasa === 'id-ar' ? 'PAH-KSP-FORM-14-04' : 'PAH-KSP-FORM-14-02' }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1">Footer Tengah</label>
                                        <input type="text" name="footer_center" class="form-control form-control-sm" maxlength="120"
                                               value="{{ old('footer_center', $layout['footer_center']) }}"
                                               placeholder="REV.01 / 10 September 2025">
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label class="form-label small mb-1">Padding Footer (mm)</label>
                                        <input type="number" name="footer_padding" class="form-control form-control-sm" min="0" max="20" step="0.5"
                                               value="{{ old('footer_padding', $layout['footer_padding'] ?? 2) }}">
                                    </div>
                                    <div class="col-6 col-md-2 d-flex align-items-end">
                                        <div class="form-check mb-2">
                                            <input type="hidden" name="show_footer" value="0">
                                            <input class="form-check-input" type="checkbox" name="show_footer" value="1"
                                                   id="showFooter" @checked(old('show_footer', $layout['show_footer'] ?? true))>
                                            <label class="form-check-label small" for="showFooter">Tampilkan footer</label>
                                        </div>
                                    </div>
                                    <div class="col-6 col-md-2 d-flex align-items-end">
                                        <div class="form-check mb-2">
                                            <input type="hidden" name="footer_border" value="0">
                                            <input class="form-check-input" type="checkbox" name="footer_border" value="1"
                                                   id="footerBorder" @checked(old('footer_border', $layout['footer_border'] ?? false))>
                                            <label class="form-check-label small" for="footerBorder">Garis atas footer</label>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-text">Nomor halaman di kanan footer tetap otomatis. Kosongkan untuk memakai teks bawaan.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success"><i class="ri-save-3-line me-1"></i>Simpan Tata Letak</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal: Pengaturan Kop, TTD & Stempel --}}
    <div class="modal fade" id="signatureSettingsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-image-line me-2 text-primary"></i>Pengaturan Kop, TTD &amp; Stempel <span id="mediaVariantLabel" class="text-muted fw-normal small"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h6 class="mb-1">Tampilan &amp; Ukuran Gambar (mm)</h6>
                            <p class="text-muted mb-0 small">Atur gambar yang tampil pada PDF rapor. Upload TTD KSP dan stempel tetap di menu Sekolah.</p>
                        </div>
                        <a href="{{ route('user.schools.edit', ['userId' => $userId, 'schoolId' => $studyGroup->school_id]) }}"
                           target="_blank" class="btn btn-outline-secondary btn-sm">
                            <i class="ri-settings-4-line me-1"></i>Kelola TTD KSP &amp; Stempel
                        </a>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="badge bg-{{ $studyGroup->school?->ttd_ksp_path ? 'success' : 'secondary' }}-subtle text-{{ $studyGroup->school?->ttd_ksp_path ? 'success' : 'secondary' }}">
                            TTD KSP: {{ $studyGroup->school?->ttd_ksp_path ? 'tersedia' : 'belum ada' }}
                        </span>
                        <span class="badge bg-{{ $studyGroup->school?->stamp_path ? 'success' : 'secondary' }}-subtle text-{{ $studyGroup->school?->stamp_path ? 'success' : 'secondary' }}">
                            Stempel: {{ $studyGroup->school?->stamp_path ? 'tersedia' : 'belum ada' }}
                        </span>
                        <span class="badge bg-{{ $studyGroup->homeroomTeacher?->ttd_path ? 'success' : 'secondary' }}-subtle text-{{ $studyGroup->homeroomTeacher?->ttd_path ? 'success' : 'secondary' }}">
                            TTD wali: {{ $studyGroup->homeroomTeacher?->ttd_path ? 'tersedia' : 'belum ada' }}
                        </span>
                    </div>

                    <form id="raporMediaForm" method="POST"
                          action="{{ route('user.schools.nilai-kelas.rapor.media', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                        <input type="hidden" name="semester" value="{{ $selectedSem }}">
                        <input type="hidden" name="doc_jenis" value="{{ $docJenis }}">
                        <input type="hidden" name="doc_bahasa" value="{{ $docBahasa }}">

                        <div class="mb-3 p-2 border rounded bg-light">
                            <label class="form-label small fw-semibold mb-1" for="mediaApplyScope">
                                <i class="ri-focus-3-line me-1"></i>Terapkan pengaturan ke
                            </label>
                            <select name="apply_scope" id="mediaApplyScope" class="form-select form-select-sm">
                                <option value="class" @selected(old('apply_scope', $layoutScope ?? 'all') === 'class')>
                                    Kelas ini — {{ $gradeLevelName ?? $studyGroup->name }} (semua rombel di tingkat ini)
                                </option>
                                <option value="all" @selected(old('apply_scope', $layoutScope ?? 'all') === 'all')>
                                    Semua kelas (seluruh tingkat)
                                </option>
                            </select>
                            <div class="form-text">
                                Pilih <strong>Kelas ini</strong> untuk kop/TTD/stempel khusus tingkat
                                {{ $gradeLevelName ?? $studyGroup->name }}, atau <strong>Semua kelas</strong> untuk
                                seluruh kelas. Nama &amp; NUPY kepala sekolah tetap berlaku untuk sekolah.
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            @foreach([
                                'show_kop' => 'Tampilkan kop',
                                'show_ttd_ksp' => 'Tampilkan TTD KSP',
                                'show_ttd_wali' => 'Tampilkan TTD wali',
                                'show_stamp' => 'Tampilkan stempel',
                                'show_qr' => 'Tampilkan QR verifikasi',
                            ] as $field => $label)
                                <div class="col-6 col-md-3">
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="{{ $field }}" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               id="modal_{{ $field }}" name="{{ $field }}" value="1"
                                               {{ old($field, $layout[$field] ?? ($field === 'show_kop')) ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="modal_{{ $field }}">{{ $label }}</label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="form-text mb-3">
                            QR verifikasi hanya tercetak bila dokumen memiliki verifikasi digital (mode QR/PAdES)
                            dan switch ini aktif. Jika dimatikan, TTD &amp; stempel dicetak sebagai tanda tangan visual.
                        </div>

                        @php
                            // Rapor mencetak identitas sekolah induk (owner).
                            $ownerSchool = app(\App\Services\SchoolUnitService::class)
                                ->dataOwnerSchool($studyGroup->school_id) ?? $studyGroup->school;
                            $leaderOverride = is_array($ownerSchool?->document_visual_settings['leader'] ?? null)
                                ? $ownerSchool->document_visual_settings['leader']
                                : [];
                            $autoLeader = app(\App\Services\Documents\SchoolLeaderService::class)->forSchool($ownerSchool);
                        @endphp
                        <div class="row g-2 mb-2">
                            <div class="col-md-7">
                                <label class="form-label small mb-1">Nama &amp; gelar kepala sekolah (khusus dokumen)</label>
                                <input type="text" name="document_leader_name" class="form-control form-control-sm"
                                       value="{{ old('document_leader_name', $leaderOverride['name'] ?? $autoLeader['display_name']) }}"
                                       placeholder="Kosongkan untuk otomatis dari data GTK">
                                <div class="form-text">Terisi otomatis dari data GTK. Hapus isi untuk kembali otomatis.</div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small mb-1">NUPY (khusus dokumen)</label>
                                <input type="text" name="document_leader_nupy" class="form-control form-control-sm"
                                       value="{{ old('document_leader_nupy', $leaderOverride['nupy'] ?? $autoLeader['nupy']) }}"
                                       placeholder="Kosongkan untuk otomatis">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-7">
                                <label class="form-label small mb-1">Nama kepala sekolah — Arab (khusus rapor Arab)</label>
                                <input type="text" name="document_leader_name_ar" class="form-control form-control-sm text-end" dir="rtl"
                                       value="{{ old('document_leader_name_ar', $ownerSchool?->document_visual_settings['leader_ar'] ?? '') }}"
                                       placeholder="Kosongkan untuk otomatis">
                                <div class="form-text">Dipakai pada rapor berbahasa Arab. Kosong = transliterasi otomatis dari nama di atas.</div>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Tinggi Kop (mm)</label>
                                <input type="number" name="kop_height" class="form-control form-control-sm" min="5" max="80" step="0.5" required value="{{ old('kop_height', $layout['kop_height']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">TTD KSP — Lebar</label>
                                <input type="number" name="ttd_ksp_width" class="form-control form-control-sm" min="5" max="100" step="0.5" required value="{{ old('ttd_ksp_width', $layout['ttd_ksp_width']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">TTD KSP — Tinggi</label>
                                <input type="number" name="ttd_ksp_height" class="form-control form-control-sm" min="5" max="60" step="0.5" required value="{{ old('ttd_ksp_height', $layout['ttd_ksp_height']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">TTD KSP — Margin (mm)</label>
                                <input type="number" name="ttd_ksp_margin" class="form-control form-control-sm" min="0" max="30" step="0.5" required value="{{ old('ttd_ksp_margin', $layout['ttd_ksp_margin']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">TTD Wali — Lebar</label>
                                <input type="number" name="ttd_wali_width" class="form-control form-control-sm" min="5" max="100" step="0.5" required value="{{ old('ttd_wali_width', $layout['ttd_wali_width']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">TTD Wali — Tinggi</label>
                                <input type="number" name="ttd_wali_height" class="form-control form-control-sm" min="5" max="60" step="0.5" required value="{{ old('ttd_wali_height', $layout['ttd_wali_height']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">TTD Wali — Margin (mm)</label>
                                <input type="number" name="ttd_wali_margin" class="form-control form-control-sm" min="0" max="30" step="0.5" required value="{{ old('ttd_wali_margin', $layout['ttd_wali_margin']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Stempel — Lebar</label>
                                <input type="number" name="stamp_width" class="form-control form-control-sm" min="5" max="100" step="0.5" required value="{{ old('stamp_width', $layout['stamp_width']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Stempel — Tinggi</label>
                                <input type="number" name="stamp_height" class="form-control form-control-sm" min="5" max="100" step="0.5" required value="{{ old('stamp_height', $layout['stamp_height']) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Stempel — Margin (mm)</label>
                                <input type="number" name="stamp_margin" class="form-control form-control-sm" min="0" max="30" step="0.5" required value="{{ old('stamp_margin', $layout['stamp_margin']) }}">
                            </div>
                        </div>
                    </form>

                    <hr class="my-4">

                    <h6 class="mb-2"><i class="ri-pen-nib-line me-1"></i>TTD Wali Kelas</h6>

                    {{-- Nama wali untuk rapor rombel ini (boleh dengan gelar). --}}
                    <form id="waliNameForm" method="POST" class="mb-3"
                          action="{{ route('user.schools.nilai-kelas.rapor.wali-ttd', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">
                        @csrf
                        <label class="form-label small mb-1" for="homeroomName">Nama wali kelas + gelar (khusus rapor rombel ini)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="homeroom_name" id="homeroomName" class="form-control" maxlength="150"
                                   value="{{ $studyGroup->homeroom_name }}"
                                   placeholder="{{ $studyGroup->homeroomDisplayName() ?? 'Nama wali kelas' }}">
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="ri-save-3-line me-1"></i>Simpan Nama
                            </button>
                        </div>
                        <div class="form-text">
                            Kosongkan untuk memakai nama GTK otomatis (kapital di awal kata). Nama ini hanya dipakai pada rapor rombel ini dan tidak mengubah data pribadi wali.
                        </div>
                        <label class="form-label small mb-1 mt-2" for="homeroomNameAr">Nama wali kelas — Arab (khusus rapor Arab)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="homeroom_name_ar" id="homeroomNameAr" class="form-control text-end" dir="rtl" maxlength="150"
                                   value="{{ $studyGroup->homeroom_name_ar }}"
                                   placeholder="{{ $studyGroup->homeroomDisplayNameAr() ?? 'Nama wali kelas (Arab)' }}">
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="ri-save-3-line me-1"></i>Simpan Nama
                            </button>
                        </div>
                        <div class="form-text">
                            Dipakai pada rapor berbahasa Arab. Kosongkan untuk transliterasi otomatis dari nama wali di atas.
                        </div>
                    </form>

                    @if($studyGroup->homeroomTeacher)
                        @if($studyGroup->homeroomTeacher->ttd_path)
                            <div class="mb-2 p-2 border rounded bg-light d-flex align-items-center gap-2">
                                <img src="{{ asset('storage/'.$studyGroup->homeroomTeacher->ttd_path) }}"
                                     alt="TTD wali kelas" style="max-height:70px;max-width:160px;object-fit:contain;">
                                <small class="text-muted">{{ $studyGroup->homeroomDisplayName() }}</small>
                            </div>
                        @endif
                        <form id="waliTtdForm" method="POST" enctype="multipart/form-data"
                              action="{{ route('user.schools.nilai-kelas.rapor.wali-ttd', ['userId' => $userId, 'studyGroupId' => $studyGroup->id]) }}">
                            @csrf
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-8">
                                    <label class="form-label small mb-1">Upload / ganti TTD wali kelas</label>
                                    <input type="file" name="ttd_wali_file" class="form-control form-control-sm" accept="image/png,image/jpeg">
                                    <div class="form-text">PNG/JPG, maks. 1 MB. TTD ini dipakai pada rapor kelas ini.</div>
                                </div>
                                @if($studyGroup->homeroomTeacher->ttd_path)
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="remove_ttd_wali" value="1" id="remove_ttd_wali">
                                            <label class="form-check-label small text-danger" for="remove_ttd_wali">Hapus TTD wali yang tersimpan</label>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </form>
                    @else
                        <div class="alert alert-warning py-2 mb-0 small">
                            <i class="ri-information-line me-1"></i>Rombel ini belum memiliki wali kelas. TTD tidak dapat diunggah.
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    @if($studyGroup->homeroomTeacher)
                        <button type="submit" form="waliTtdForm" class="btn btn-outline-primary">
                            <i class="ri-upload-2-line me-1"></i>Upload TTD Wali
                        </button>
                    @endif
                    <button type="submit" form="raporMediaForm" class="btn btn-success">
                        <i class="ri-save-3-line me-1"></i>Simpan Pengaturan
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: Catatan Wali Kelas --}}
    <div class="modal fade" id="noteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="noteForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="ri-chat-1-line me-1"></i> Catatan Wali Kelas</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-2">Santri: <strong id="noteStudent">—</strong></p>
                        <div class="mb-3">
                            <label class="form-label small mb-1" for="noteText">Catatan Indonesia</label>
                            <textarea name="homeroom_note" id="noteText" class="form-control" rows="3" maxlength="500"
                                      placeholder="Catatan untuk rapor (maks. 500 karakter)"></textarea>
                        </div>
                        <div>
                            <label class="form-label small mb-1" for="noteTextAr">Catatan Arab (RTL)</label>
                            <textarea name="homeroom_note_ar" id="noteTextAr" class="form-control" rows="3" maxlength="500" dir="rtl"
                                      placeholder="ملاحظات باللغة العربية (اختياري)"></textarea>
                        </div>
                        <div class="form-text mt-2">
                            Gunakan <code>{nama}</code> untuk menempatkan nama santri. Pada catatan Arab, nama yang dipakai adalah nama Arab santri.
                            Catatan Arab dipakai pada rapor bahasa Arab dan kolom Arab rapor bilingual; bila kosong dipakai catatan Indonesia.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary"><i class="ri-save-line me-1"></i>Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
// Urutan mapel: panah menggeser baris lalu menomori ulang input secara rapat.
(function () {
    const form = document.getElementById('raporSubjectForm');
    if (!form) return;

    const tbody = form.querySelector('tbody');
    if (!tbody) return;

    const rows = () => Array.from(tbody.querySelectorAll('tr.subject-row'));

    function renumber() {
        rows().forEach(function (row, index) {
            const input = row.querySelector('.subject-order-input');
            if (input) input.value = index + 1;
        });
    }

    form.addEventListener('click', function (event) {
        const button = event.target.closest('.js-order-move');
        if (!button) return;

        const row = button.closest('tr.subject-row');
        if (!row) return;

        if (button.dataset.direction === 'up' && row.previousElementSibling) {
            tbody.insertBefore(row, row.previousElementSibling);
            renumber();
        } else if (button.dataset.direction === 'down' && row.nextElementSibling) {
            tbody.insertBefore(row.nextElementSibling, row);
            renumber();
        }
    });
})();

(function () {
    const variantLayouts = @json($variantLayouts);
    const layoutForm = document.getElementById('layoutSettingsForm');
    const mediaForm = document.getElementById('raporMediaForm');
    const layoutVariantLabel = document.getElementById('layoutVariantLabel');
    const mediaVariantLabel = document.getElementById('mediaVariantLabel');
    const labels = {
        'sts:id': 'STS — Indonesia',
        'sts:ar': 'STS — Arab',
        'sts:id-ar': 'STS — Bilingual',
        'sas:id': 'SAS — Indonesia',
        'sas:ar': 'SAS — Arab',
        'sas:id-ar': 'SAS — Bilingual',
    };

    function setFormValue(form, key, value) {
        if (!form) return;
        const checkbox = form.querySelector('input[type="checkbox"][name="' + key + '"]');
        const field = checkbox || form.querySelector('[name="' + key + '"]');
        if (!field) return;
        if (field.type === 'checkbox') {
            field.checked = Boolean(value);
        } else {
            field.value = value ?? '';
        }
    }

    function applyVariant(jenis, bahasa) {
        const key = jenis + ':' + bahasa;
        const layout = variantLayouts[key] || {};

        [layoutForm, mediaForm].forEach(function (form) {
            if (!form) return;
            setFormValue(form, 'doc_jenis', jenis);
            setFormValue(form, 'doc_bahasa', bahasa);
        });

        [
            'margin_top', 'margin_right', 'margin_bottom', 'margin_left',
            'font_size', 'title_font_size', 'info_font_size',
            'footer_font_size', 'line_height', 'table_line_height', 'table_row_padding', 'paper_size',
            'title_ar_text', 'title_id_text', 'title_gap', 'title_line_height',
            'title_margin_top', 'title_margin_bottom', 'ident_line_height', 'ident_row_padding',
            'ident_name_width', 'ident_to_table_gap', 'table_gap', 'section_gap', 'table_to_attendance_gap',
            'attendance_to_bottom_gap', 'date_line_gap', 'date_to_title_gap',
            'col_no_width', 'col_mapel_width', 'col_kktp_width', 'col_bobot_width',
            'col_nilai_width', 'col_jumlah_width', 'col_ket_width', 'predikat_font_size',
            'show_footer', 'arabic_leader_with_degrees', 'footer_border', 'footer_padding',
            'footer_left', 'footer_center', 'bold_table_header', 'bold_subject',
            'show_kop', 'show_ttd_ksp', 'show_ttd_wali', 'show_stamp', 'show_qr',
            'kop_height', 'ttd_ksp_width', 'ttd_ksp_height',
            'ttd_wali_width', 'ttd_wali_height', 'stamp_width', 'stamp_height',
            'ttd_ksp_margin', 'ttd_wali_margin', 'stamp_margin',
            // Format angka rata-rata berlaku lintas varian (kolom dasar), jadi
            // ikut dibaca dari data varian agar pilihan pengguna tidak kembali
            // ke nilai lama saat tombol varian diklik sebelum menyimpan.
            'rata_decimals',
        ].forEach(function (key) {
            if (layoutForm && layoutForm.querySelector('[name="' + key + '"]')) {
                setFormValue(layoutForm, key, layout[key]);
            }
            if (mediaForm && mediaForm.querySelector('[name="' + key + '"]')) {
                setFormValue(mediaForm, key, layout[key]);
            }
        });

        if (layoutVariantLabel) layoutVariantLabel.textContent = labels[key] || key;
        if (mediaVariantLabel) mediaVariantLabel.textContent = labels[key] || key;
    }

    // Tombol varian mengubah preview (lihat IIFE preview di bawah) dan
    // menyiapkan isi modal agar pengaturan tersimpan pada varian yang sama.
    window.applyRaporVariant = applyVariant;
})();

// Pratinjau format nama santri — pengaturan ini berlaku lintas varian,
// jadi nilainya tidak ikut direset saat varian diganti.
(function () {
    const select = document.getElementById('studentNameCaseSelect');
    const preview = document.getElementById('studentNamePreview');
    if (!select || !preview) return;

    const contoh = 'Muhammad Abdul Aziz';

    function render() {
        const mode = select.value;
        let teks = contoh;

        if (mode === 'upper') {
            teks = contoh.toUpperCase();
        } else if (mode === 'title') {
            teks = contoh.toLowerCase().replace(/(^|[^a-z])([a-z]+)/g, function (_, awal, kata) {
                return awal + kata.charAt(0).toUpperCase() + kata.slice(1);
            });
        }

        preview.textContent = teks;
    }

    select.addEventListener('change', render);
    render();
})();

// Total lebar kolom tabel nilai: berubah merah bila tidak 100%.
(function () {
    const total = document.getElementById('colWidthTotal');
    const inputs = Array.from(document.querySelectorAll('.col-width-input'));
    if (!total || !inputs.length) return;

    function renderTotal() {
        const sum = inputs.reduce(function (acc, input) {
            const value = parseFloat(input.value);
            return acc + (isNaN(value) ? 0 : value);
        }, 0);
        total.textContent = sum.toFixed(1).replace('.', ',') + '%';
        total.classList.toggle('text-danger', Math.abs(sum - 100) > 0.05);
        total.classList.toggle('fw-semibold', Math.abs(sum - 100) > 0.05);
    }

    inputs.forEach(function (input) {
        input.addEventListener('input', renderTotal);
    });
    renderTotal();
})();

// Modal pengaturan bertab: selalu mulai dari tab pertama, dan buka tab yang
// berisi field tidak valid agar pesan validasi tidak tersembunyi.
(function () {
    const modal = document.getElementById('layoutSettingsModal');
    const form = document.getElementById('layoutSettingsForm');
    if (!modal || !form) return;

    const firstTab = modal.querySelector('.rapor-settings-tabs .nav-link');

    modal.addEventListener('shown.bs.modal', function () {
        if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
    });

    form.addEventListener('invalid', function (event) {
        const pane = event.target.closest('.tab-pane');
        if (!pane) return;
        const trigger = modal.querySelector('[data-bs-target="#' + pane.id + '"]');
        if (trigger) bootstrap.Tab.getOrCreateInstance(trigger).show();
    }, true);
})();

@if($errors->any() && (old('kop_height') !== null || $errors->has('ttd_wali_file')))
    new bootstrap.Modal(document.getElementById('signatureSettingsModal')).show();
@endif

@if($errors->any() && old('margin_top') !== null)
    new bootstrap.Modal(document.getElementById('layoutSettingsModal')).show();
@endif

document.querySelectorAll('.js-note').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('noteForm').action = btn.dataset.action;
        document.getElementById('noteStudent').textContent = btn.dataset.name || '—';
        document.getElementById('noteText').value = btn.dataset.note || '';
        document.getElementById('noteTextAr').value = btn.dataset.noteAr || '';
        new bootstrap.Modal(document.getElementById('noteModal')).show();
    });
});

// Simpan catatan langsung dari tabel (tanpa membuka modal).
document.querySelectorAll('.js-note-inline').forEach(function (input) {
    var original = input.value;
    var saving = false;

    function simpan() {
        if (saving || input.value === original) return;

        saving = true;
        input.classList.add('border-warning');

        var body = new FormData();
        body.append('_token', '{{ csrf_token() }}');
        body.append('homeroom_note', input.value);

        fetch(input.dataset.action, {
            method: 'POST',
            body: body,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (res) {
            if (!res.ok) throw new Error('gagal');
            return res.json();
        }).then(function () {
            original = input.value;
            input.classList.remove('border-warning');
            input.classList.add('border-success');
            setTimeout(function () { input.classList.remove('border-success'); }, 1500);
        }).catch(function () {
            input.classList.remove('border-warning');
            input.classList.add('border-danger');
            input.title = 'Catatan gagal disimpan. Coba lagi.';
        }).finally(function () {
            saving = false;
        });
    }

    input.addEventListener('change', simpan);
    input.addEventListener('blur', simpan);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
    });
});

(function () {
    let iframe = document.getElementById('raporPreview');
    const student = document.getElementById('previewStudent');
    const open = document.getElementById('previewOpen');
    const refresh = document.getElementById('previewRefresh');
    const variantButtons = document.querySelectorAll('.js-variant-settings');
    const activeLabel = document.getElementById('activeVariantLabel');

    if (!iframe || !student) return;

    const baseUrl = @json($previewBaseUrl);
    const academicYearId = @json($selectedAyId);
    const semester = @json($selectedSem);
    const storageKeyJenis = 'rapor_preview_jenis:' + @json($studyGroup->id);
    const storageKeyBahasa = 'rapor_preview_bahasa:' + @json($studyGroup->id);

    let activeJenis = @json($docJenis);
    let activeBahasa = @json($docBahasa);

    // Bila URL tidak membawa varian (mis. setelah redirect simpan data),
    // pulihkan pilihan terakhir dari browser agar preview tidak berpindah.
    const initialUrl = new URL(window.location.href);
    if (!initialUrl.searchParams.has('doc_jenis')) {
        const storedJenis = localStorage.getItem(storageKeyJenis);
        const storedBahasa = localStorage.getItem(storageKeyBahasa);
        if (['sts', 'sas'].includes(storedJenis)) activeJenis = storedJenis;
        if (['id', 'ar', 'id-ar'].includes(storedBahasa)) activeBahasa = storedBahasa;
    }

    function buildPreviewUrl() {
        if (!student.value) return '';

        const url = new URL(baseUrl.replace('__STUDENT__', encodeURIComponent(student.value)));
        if (academicYearId) url.searchParams.set('academic_year_id', academicYearId);
        if (semester) url.searchParams.set('semester', semester);
        url.searchParams.set('jenis', activeJenis);
        url.searchParams.set('bahasa', activeBahasa);

        return url.toString();
    }

    function paintVariantButtons() {
        variantButtons.forEach(function (button) {
            const active = button.dataset.variantJenis === activeJenis
                && button.dataset.variantBahasa === activeBahasa;
            button.classList.toggle('btn-primary', active);
            button.classList.toggle('btn-outline-secondary', !active);
        });

        if (activeLabel) {
            activeLabel.textContent = 'Varian: ' + activeJenis.toUpperCase() + ' — ' + activeBahasa.toUpperCase();
        }
    }

    // Penanda varian aktif di address bar, mis. #SAS-Indonesia, agar
    // perubahan varian langsung terlihat pada link.
    const bahasaLabel = { id: 'Indonesia', ar: 'Arab', 'id-ar': 'Bilingual' };

    function variantHash() {
        return activeJenis.toUpperCase() + '-' + (bahasaLabel[activeBahasa] || activeBahasa);
    }

    function syncHash() {
        const pageUrl = new URL(window.location.href);
        pageUrl.hash = variantHash();
        window.history.replaceState({}, '', pageUrl.toString());
    }

    function syncUrl() {
        // Simpan varian di URL agar refresh (F5) dan redirect setelah simpan
        // tetap membuka preview yang sama.
        const pageUrl = new URL(window.location.href);
        pageUrl.searchParams.set('doc_jenis', activeJenis);
        pageUrl.searchParams.set('doc_bahasa', activeBahasa);
        pageUrl.hash = variantHash();
        window.history.replaceState({}, '', pageUrl.toString());

        try {
            localStorage.setItem(storageKeyJenis, activeJenis);
            localStorage.setItem(storageKeyBahasa, activeBahasa);
        } catch (e) {
            // localStorage bisa diblokir; URL tetap menjadi sumber utama.
        }
    }

    function refreshPreview() {
        const url = buildPreviewUrl();
        if (!url) return;
        if (open) open.href = url;

        // Viewer PDF di iframe kadang mempertahankan dokumen lama saat hanya
        // query berubah (STS → SAS, ID → AR). Ganti elemen iframe dengan
        // penanda waktu agar PDF benar-benar dibuat ulang tanpa perlu F5.
        const bust = url + (url.includes('?') ? '&' : '?') + '_t=' + Date.now();
        const next = iframe.cloneNode(false);
        next.src = bust;
        iframe.parentNode.replaceChild(next, iframe);
        iframe = next;
    }

    function selectVariant(jenis, bahasa) {
        activeJenis = jenis;
        activeBahasa = bahasa;

        // Isi modal pengaturan dengan nilai varian ini.
        if (typeof window.applyRaporVariant === 'function') {
            window.applyRaporVariant(jenis, bahasa);
        }

        paintVariantButtons();
        syncUrl();
        refreshPreview();
    }

    variantButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            selectVariant(this.dataset.variantJenis, this.dataset.variantBahasa);
        });
    });

    if (student) student.addEventListener('change', refreshPreview);
    if (refresh) refresh.addEventListener('click', refreshPreview);

    // Muat ulang PDF setiap kali modal pengaturan ditutup. Setelah "Simpan
    // Tata Letak" halaman di-redirect dengan varian yang sama, sehingga
    // iframe masih menampilkan PDF sebelum perubahan. Tanpa ini pengaturan
    // baru terlihat "tidak berpengaruh" sampai halaman di-refresh manual.
    document.querySelectorAll('.modal').forEach(function (modal) {
        modal.addEventListener('hidden.bs.modal', function () {
            const jenis = document.querySelector('input[name="doc_jenis"]');
            const bahasa = document.querySelector('input[name="doc_bahasa"]');
            if (jenis && ['sts', 'sas'].includes(jenis.value)) activeJenis = jenis.value;
            if (bahasa && ['id', 'ar', 'id-ar'].includes(bahasa.value)) activeBahasa = bahasa.value;
            paintVariantButtons();
            syncUrl();
            refreshPreview();
        });
    });

    paintVariantButtons();
    syncHash();

    // Selalu selaraskan isi modal dengan varian yang sedang dipratinjau.
    // Bila hanya dijalankan saat URL belum membawa varian, form tetap memakai
    // nilai hasil render server sementara preview memakai varian lain —
    // sehingga nilai yang disimpan jatuh ke varian yang salah dan perubahan
    // di modal tampak tidak berpengaruh.
    if (typeof window.applyRaporVariant === 'function') {
        window.applyRaporVariant(activeJenis, activeBahasa);
    }
    if (!initialUrl.searchParams.has('doc_jenis')) {
        refreshPreview();
        syncUrl();
    }
})();

/* Centang mapel rapor: "pilih semua" mengikuti status kotak di kepala tabel. */
(function () {
    var all = document.getElementById('raporCheckAll');
    if (!all) return;
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.rapor-check'));

    function syncAll() {
        all.checked = boxes.length > 0 && boxes.every(function (b) { return b.checked; });
        all.indeterminate = !all.checked && boxes.some(function (b) { return b.checked; });
    }

    all.addEventListener('change', function () {
        boxes.forEach(function (b) { b.checked = all.checked; });
        all.indeterminate = false;
    });
    boxes.forEach(function (b) { b.addEventListener('change', syncAll); });
    syncAll();
})();
</script>
@endpush

@extends('layouts.master')
@section('title', 'Kurikulum Pembelajaran')

@section('css')
    @include('kurikulum._styles')
@endsection

@section('content')
    @php
        $userId = $userId ?? auth()->id();
        $totalMapel = $rows->unique('subject_id')->count();
        $atpCount = $rows->whereNotNull('atp_id')->count();
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') Kurikulum @endslot
        @slot('title') Kurikulum Pembelajaran @endslot
    @endcomponent

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
        <a href="{{ route('user.subjects.index', ['userId' => $userId]) }}" class="btn btn-soft-secondary">
            <i class="ri-book-2-line me-1"></i>Master Mapel
        </a>
        <a href="{{ route('user.grade-levels.index', ['userId' => $userId]) }}" class="btn btn-soft-secondary">
            <i class="ri-stack-line me-1"></i>Struktur &amp; JP
        </a>
        <a href="{{ route('user.schools.nilai.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"
           class="btn btn-soft-primary">
            <i class="ri-table-line me-1"></i>Leger &amp; Rapor
        </a>
        <a href="{{ route('user.institution-decrees.index', ['userId' => $userId]) }}"
           class="btn btn-soft-info">
            <i class="ri-file-shield-2-line me-1"></i>SK Pembagian Tugas
        </a>
        <a href="{{ route('user.kurikulum.import.form', ['userId' => $userId]) }}" class="btn btn-success">
            <i class="ri-upload-cloud-2-line me-1"></i>Import Excel Kurikulum
        </a>
    </div>

    <div class="alert alert-info py-2 px-3 small d-flex align-items-start gap-2" role="alert">
        <i class="ri-information-line fs-5"></i>
        <div>
            Peta ini adalah sumber <strong>struktur mapel per tingkat</strong>, <strong>KKTP</strong>, dan
            <strong>susunan rapor</strong> (urutan, Pondok/Dinas, mapel yang dicetak).
            Rapor satu tingkat memakai template yang sama: <strong>KKTP dan susunan mapel tidak boleh berbeda antar rombel</strong> —
            yang boleh berbeda hanya antar tingkat.
            Struktur tersebut mengalir ke <strong>mapel rombel → buku nilai → rapor &amp; leger</strong>,
            sedangkan <strong>SK Pembagian Tugas</strong> mengisi guru pengampu dan buku nilainya.
            Filter tahun ajaran mengikuti <strong>TA aktif</strong>; pilih TA lain hanya untuk melihat arsip.
        </div>
    </div>

    @if($isArchive ?? false)
        <div class="alert alert-warning py-2 px-3 small d-flex align-items-center gap-2" role="alert">
            <i class="ri-archive-line fs-5"></i>
            <div>
                Menampilkan <strong>arsip Peta Kurikulum</strong> tahun ajaran
                <strong>{{ $academicYears->firstWhere('id', $academicYearId)?->name ?? '-' }}
                    ({{ $academicYears->firstWhere('id', $academicYearId)?->semester_text ?? '-' }})</strong>.
                Data periode lain tidak berubah oleh pengaturan di periode ini.
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-check-line me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- STATISTIK --}}
    <div class="row">
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-success-subtle rounded fs-2"><i class="ri-calendar-check-line text-success"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Minggu Efektif</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($mingguEfektif) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label">
                        <i class="ri-information-line me-1"></i>
                        {{ $ringkasan && ($ringkasan['is_persisted'] ?? false) ? 'Tersimpan dari Kalender' : 'Hitung langsung dari Kalender' }}
                    </p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-primary-subtle rounded fs-2"><i class="ri-calendar-2-line text-primary"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Hari Efektif</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($ringkasan['total_hari_efektif'] ?? 0) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Dari Pekan Efektif semester ini</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-info-subtle rounded fs-2"><i class="ri-book-2-line text-info"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Mapel Terdaftar</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($totalMapel) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-stack-line me-1"></i>{{ $rows->count() }} baris jenjang × mapel</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-warning-subtle rounded fs-2"><i class="ri-route-line text-warning"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">ATP Tersusun</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($atpCount) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Dari {{ $rows->count() }} kombinasi</p>
                </div>
            </div>
        </div>
    </div>

    {{-- INFO PEMBARUAN KURIKULUM + ALUR KE PERANGKAT --}}
    <!-- <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100 border-info-subtle">
                <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="card-title mb-1"><i class="ri-newspaper-line me-1 text-info"></i>Info Pembaruan Kurikulum</h5>
                        <p class="text-muted mb-0 small">Ringkasan dari publikasi resmi Kemendikdasmen dan Kemenag.</p>
                    </div>
                    <div class="text-md-end">
                        <span class="badge bg-info-subtle text-info">AI + sumber resmi</span>
                        <div class="small text-muted mt-1">Diperbarui {{ $curriculumUpdatesAt ? \Carbon\Carbon::parse($curriculumUpdatesAt)->format('d/m/Y') : '-' }}</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        @forelse($curriculumUpdates as $update)
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                        <span class="badge bg-primary-subtle text-primary">{{ $update['tag'] ?? 'Kurikulum' }}</span>
                                        <small class="text-muted">{{ $update['date'] ?? '' }}</small>
                                    </div>
                                    <div class="fw-semibold mt-2">{{ $update['title'] ?? '' }}</div>
                                    <p class="small text-muted mb-2 mt-1">{{ $update['summary'] ?? '' }}</p>
                                    @if(! empty($update['url']))
                                        <a href="{{ $update['url'] }}" target="_blank" rel="noopener noreferrer" class="small text-decoration-underline">
                                            Baca sumber: {{ $update['source'] ?? 'tautan resmi' }} <i class="ri-external-link-line ms-1"></i>
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="col-12"><div class="alert alert-light border mb-0">Belum ada info pembaruan kurikulum.</div></div>
                        @endforelse
                    </div>
                    <div class="alert alert-light border mt-3 mb-0 small">
                        <i class="ri-information-line me-1 text-info"></i>
                        Ringkasan ini dibantu AI dan dapat berubah bila regulasi diperbarui. Selalu cek tautan sumber resmi sebelum mengambil keputusan kurikulum.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100 border-primary-subtle">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-1"><i class="ri-route-line me-1 text-primary"></i>Alur ke Perangkat Pembelajaran</h5>
                    <p class="text-muted mb-0 small">Ikuti urutan ini agar perangkat tidak yatim dari CP/TP.</p>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        @if($canManageProfile ?? false)
                            <a href="{{ route('user.kurikulum.profil.index', ['userId' => $userId, 'academic_year_id' => $academicYearId]) }}" class="border rounded p-2 text-decoration-none text-body">
                                <div class="d-flex gap-2"><span class="badge bg-primary">1</span><div><strong>Profil Kurikulum</strong><div class="small text-muted">KSP/Waka/tim menetapkan label dan struktur.</div></div></div>
                            </a>
                        @else
                            <div class="border rounded p-2">
                                <div class="d-flex gap-2"><span class="badge bg-secondary">1</span><div><strong>Profil Kurikulum</strong><div class="small text-muted">Ditetapkan KSP, Waka, atau tim kurikulum.</div></div></div>
                            </div>
                        @endif

                        <a href="{{ route('user.kaldik.index', ['userId' => $userId]) }}" class="border rounded p-2 text-decoration-none text-body">
                            <div class="d-flex gap-2"><span class="badge bg-primary">2</span><div><strong>Kalender &amp; Pekan Efektif</strong><div class="small text-muted">Tentukan minggu efektif dan JP efektif.</div></div></div>
                        </a>

                        <a href="#kurikulumList" class="border rounded p-2 text-decoration-none text-body">
                            <div class="d-flex gap-2"><span class="badge bg-primary">3</span><div><strong>Peta Kurikulum &amp; KKTP</strong><div class="small text-muted">Cek mapel × tingkat, JP, dan N-KKTP.</div></div></div>
                        </a>

                        <div class="border rounded p-2">
                            <div class="d-flex gap-2"><span class="badge bg-primary">4</span><div><strong>CP &amp; TP</strong><div class="small text-muted">
                                <a href="{{ route('user.kurikulum.cp.index', ['userId' => $userId]) }}">Capaian Pembelajaran</a>
                                <span class="mx-1">·</span>
                                <a href="{{ route('user.kurikulum.tp.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}">Tujuan Pembelajaran</a>
                            </div></div></div>
                        </div>

                        <a href="{{ route('user.kurikulum.atp.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}" class="border rounded p-2 text-decoration-none text-body">
                            <div class="d-flex gap-2"><span class="badge bg-primary">5</span><div><strong>ATP</strong><div class="small text-muted">Urutkan TP dan alokasikan JP.</div></div></div>
                        </a>

                        <div class="border rounded p-2">
                            <div class="d-flex gap-2"><span class="badge bg-primary">6</span><div><strong>PROTA &amp; PROSEM</strong><div class="small text-muted">
                                <a href="{{ route('user.kurikulum.prota.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}">PROTA</a>
                                <span class="mx-1">·</span>
                                <a href="{{ route('user.kurikulum.prosem.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}">PROSEM</a>
                            </div></div></div>
                        </div>

                        <a href="{{ route('user.kurikulum.perangkat.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}" class="border border-success-subtle rounded p-2 text-decoration-none text-body bg-success-subtle">
                            <div class="d-flex gap-2"><span class="badge bg-success">7</span><div><strong>Perangkat Pembelajaran</strong><div class="small text-muted">RPM/Modul Ajar siap digunakan dan dicetak.</div></div></div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div> -->

    @if(($mapelTanpaPeta ?? collect())->isNotEmpty())
        <div class="alert alert-warning" role="alert">
            <strong>Mapel aktif belum ada di Peta Kurikulum</strong> sehingga tidak tercetak di
            rapor dan urutannya belum bisa diatur. Lengkapi barisnya di bawah ini.
            <ul class="mb-0 mt-2 small">
                @foreach($mapelTanpaPeta as $missing)
                    <li><strong>{{ $missing['grade'] }}:</strong> {{ implode(', ', $missing['subjects']) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-12">
            <div class="card" id="kurikulumList">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-3 align-items-center">
                        <div class="col-sm">
                            <h5 class="card-title mb-0">Peta Kurikulum per Jenjang &amp; Mapel</h5>
                            <p class="text-muted mb-0">
                                <span class="badge bg-primary-subtle text-primary">{{ $rows->count() }} baris</span>
                                @if($curriculumProfile ?? null)
                                    <span class="badge bg-success-subtle text-success ms-1">{{ $curriculumProfile->name }}</span>
                                @endif
                                <span class="text-muted small ms-2">Kalender → Pekan Efektif → JP Efektif → CP → TP → ATP.</span>
                            </p>
                        </div>
                        <div class="col-sm-auto">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <form method="GET" action="{{ route('user.kurikulum.index', ['userId' => $userId]) }}" class="d-flex flex-wrap gap-2">
                                    <input type="hidden" name="mapel" value="{{ ($mapelFilter ?? 'all') === 'diampu' ? 'diampu' : '' }}">
                                    <select name="academic_year_id" class="form-select" style="width:200px" onchange="this.form.submit()">
                                        @foreach($academicYears as $ay)
                                            <option value="{{ $ay->id }}" {{ $academicYearId == $ay->id ? 'selected' : '' }}>{{ $ay->name }} ({{ $ay->semester_text }})</option>
                                        @endforeach
                                    </select>
                                    <select name="semester" class="form-select" style="width:110px" onchange="this.form.submit()">
                                        <option value="ganjil" {{ $semester === 'ganjil' ? 'selected' : '' }}>Ganjil</option>
                                        <option value="genap" {{ $semester === 'genap' ? 'selected' : '' }}>Genap</option>
                                    </select>
                                    <a href="{{ route('user.kurikulum.index', ['userId' => $userId]) }}" class="btn btn-light" title="Reset"><i class="ri-refresh-line"></i></a>
                                </form>
                                @if(($canPrepare ?? false) && $academicYearId && $academicYears->count() > 1)
                                    <form id="siapkanPetaForm" method="POST"
                                          action="{{ route('user.kurikulum.siapkan', ['userId' => $userId]) }}"
                                          class="d-flex flex-wrap gap-2">
                                        @csrf
                                        <input type="hidden" name="academic_year_id" value="{{ $academicYearId }}">
                                        <select name="source_academic_year_id" class="form-select" style="width:210px" title="TA sumber salinan">
                                            @foreach($academicYears as $ay)
                                                @continue($ay->id == $academicYearId)
                                                <option value="{{ $ay->id }}" {{ (string) $activeAcademicYearId === (string) $ay->id ? 'selected' : '' }}>Salin dari {{ $ay->name }} ({{ $ay->semester_text }})</option>
                                            @endforeach
                                        </select>
                                        <button type="button" class="btn btn-outline-success"
                                                data-bs-toggle="modal" data-bs-target="#siapkanPetaModal"
                                                title="Siapkan Peta Kurikulum untuk TA terpilih">
                                            <i class="ri-archive-drawer-line align-bottom me-1"></i> Siapkan TA Ini
                                        </button>
                                    </form>
                                @endif
                                <div class="dropdown">
                                    <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="ri-apps-2-line align-bottom me-1"></i> Buka Modul
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.cp.index', ['userId' => $userId]) }}"><i class="ri-flag-2-line me-1"></i> CP</a></li>
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.tp.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"><i class="ri-list-check-2 me-1"></i> TP</a></li>
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.atp.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"><i class="ri-route-line me-1"></i> ATP</a></li>
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.prota.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"><i class="ri-calendar-schedule-line me-1"></i> PROTA</a></li>
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.prosem.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"><i class="ri-calendar-2-line me-1"></i> PROSEM</a></li>
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.realisasi.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"><i class="ri-line-chart-line me-1"></i> Realisasi</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="{{ route('user.kurikulum.perangkat.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"><i class="ri-booklet-line me-1"></i> Perangkat Pembelajaran</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-header py-2 bg-light border-bottom">
                    <div class="d-flex flex-wrap align-items-center">
                        <span class="text-muted small fw-semibold me-2"><i class="ri-filter-3-line me-1"></i>Tingkat:</span>
                        <a href="{{ request()->fullUrlWithQuery(['grade_level_id' => null]) }}" class="filter-badge {{ ! $gradeLevelId ? 'active' : '' }}">Semua</a>
                        @foreach(($gradeLevelOptions ?? collect()) as $g)
                            <a href="{{ request()->fullUrlWithQuery(['grade_level_id' => $g->id]) }}" class="filter-badge {{ (string) $gradeLevelId === (string) $g->id ? 'active' : '' }}">{{ $g->name }}</a>
                        @endforeach
                        <span class="text-muted small ms-2 me-2">·</span>
                        <span class="text-muted small fw-semibold me-2">Semester:</span>
                        <a href="{{ request()->fullUrlWithQuery(['semester' => 'ganjil']) }}" class="filter-badge {{ $semester === 'ganjil' ? 'active' : '' }}">Ganjil</a>
                        <a href="{{ request()->fullUrlWithQuery(['semester' => 'genap']) }}" class="filter-badge {{ $semester === 'genap' ? 'active' : '' }}">Genap</a>
                        @if(($taughtSubjectIds ?? collect())->isNotEmpty())
                            <span class="text-muted small ms-2 me-2">·</span>
                            <span class="text-muted small fw-semibold me-2">Mapel:</span>
                            <a href="{{ request()->fullUrlWithQuery(['mapel' => null]) }}" class="filter-badge {{ ($mapelFilter ?? 'all') !== 'diampu' ? 'active' : '' }}">Semua</a>
                            <a href="{{ request()->fullUrlWithQuery(['mapel' => 'diampu']) }}"
                               class="filter-badge {{ ($mapelFilter ?? 'all') === 'diampu' ? 'active' : '' }}"
                               title="Hanya mapel + tingkat yang Anda ampu">
                                <i class="ri-user-star-line me-1"></i>Mapel Saya
                                <span class="badge bg-primary-subtle text-primary ms-1">{{ ($taughtPairs ?? collect())->count() }}</span>
                            </a>
                        @endif
                        <span class="text-muted small ms-2 me-2">·</span>
                        <span class="text-muted small">{{ $totalMapel }} mapel · {{ $atpCount }} ATP tersusun</span>
                    </div>
                </div>

                <div class="card-header py-2 bg-light border-bottom">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="text-muted small fw-semibold"><i class="ri-stack-line me-1"></i>Total JP per Tingkat:</span>
                        @foreach(($jpSummary ?? collect()) as $sum)
                            <span class="badge bg-success-subtle text-success">{{ $sum['name'] }}: {{ rtrim(rtrim(number_format($sum['total'], 1, ',', '.'), '0'), ',') }} JP</span>
                        @endforeach
                    </div>
                    <p class="text-muted mb-0 mt-1" style="font-size:0.8rem">
                        Satu mapel bisa punya JP berbeda untuk tiap jurusan — ubah kotak JP pada baris jurusannya.
                        Saat kolom Jurusan diisi, mapel ikut dipecah menjadi satu baris per jurusan;
                        rombel <strong>tanpa jurusan</strong> menerima semua barisnya.
                    </p>
                </div>

                {{-- Satu form untuk semua pengaturan Peta: JP, urutan, Pondok/Dinas,
                     dan N-KKTP disimpan bersama lewat satu tombol. --}}
                @if(($canEditJp ?? false) || ($canEditKktp ?? false) || ($canEditRapor ?? false))
                    <form id="petaForm" method="POST" action="{{ route('user.kurikulum.peta.save', ['userId' => $userId]) }}">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $academicYearId }}">
                        <input type="hidden" name="semester" value="{{ $semester }}">
                    </form>
                @endif

                <div class="table-responsive">
                    <table class="table table-hover align-middle table-freeze mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Jenjang</th>
                                <th class="text-center">Fase</th>
                                <th>Mata Pelajaran</th>
                                <th class="text-center peta-col-jp" title="Jam pelajaran per minggu untuk mapel ini di tingkat tersebut">JP/Minggu</th>
                                <th class="text-center peta-col-jp-efektif" title="JP mingguan dikali pekan efektif">JP Efektif</th>
                                <th class="text-center" title="Asal mapel. Rapor mencetak blok Pondok lebih dulu, lalu Dinas.">Pondok/Dinas</th>
                                @if(($rows->contains('pakai_jurusan', true)) || ($gradeLevelOptions->contains(fn ($g) => (int) $g->level >= 11)))
                                    <th class="text-center" title="Jurusan yang menerima mapel ini. Kosong = semua rombel tingkat ini (mapel umum).">Jurusan</th>
                                @endif
                                <th class="text-center" title="Nomor urut mapel di rapor. Semua rombel pada tingkat yang sama memakai urutan ini.">Urutan</th>
                                <th class="text-center" title="Kriteria Ketercapaian Tujuan Pembelajaran (0-100) — satu nilai untuk seluruh rombel di tingkat ini">N-KKTP</th>
                                <th class="text-center">CP</th>
                                <th class="text-center">TP</th>
                                <th>ATP</th>
                                <th class="text-center">Rombel</th>
                                <th class="text-center" title="Jumlah guru pengampu mapel ini pada TA terpilih di satuan pendidikan ini (tidak menghitung lintas lembaga)">Guru</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                <tr data-peta-row
                                    data-grade="{{ $row['grade_level_id'] }}"
                                    data-subject="{{ $row['subject_id'] }}"
                                    data-structure="{{ $row['structure_id'] }}">
                                    <td class="fw-medium">{{ $row['grade'] }}</td>
                                    <td class="text-center">
                                        @if($row['fase'])
                                            <span class="badge bg-info-subtle text-info">{{ $row['fase'] }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ $row['subject'] }}</td>
                                    <td class="text-center peta-col-jp">
                                        @if($canEditJp ?? false)
                                            {{-- Satu kotak JP per BARIS Peta. Mapel yang dipecah per
                                                 jurusan punya baris sendiri, jadi JP IPA dan JP
                                                 Bahasa tidak saling menimpa. --}}
                                            <input type="number"
                                                   form="petaForm"
                                                   name="jp_struktur[{{ $row['structure_id'] }}]"
                                                   value="{{ $row['weekly_hours'] }}"
                                                   min="0" max="40" step="1"
                                                   class="form-control form-control-sm text-center jp-input"
                                                   data-order-field="jp"
                                                   data-grade="{{ $row['grade_level_id'] }}"
                                                   data-subject="{{ $row['subject_id'] }}"
                                                   style="width:80px;margin:0 auto"
                                                   title="JP per minggu untuk {{ $row['subject'] }}@if(filled($row['track'] ?? null)) · jurusan {{ strtoupper((string) $row['track']) }}@endif di tingkat {{ $row['grade'] }}">
                                        @else
                                            <span class="fw-semibold">{{ $row['weekly_hours'] }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center fw-semibold peta-col-jp-efektif">{{ $row['jp_efektif'] }}</td>
                                    <td class="text-center">
                                        @if($canEditRapor ?? false)
                                            <select form="petaForm"
                                                    name="struktur[{{ $row['grade_level_id'] }}][{{ $row['subject_id'] }}][sumber]"
                                                    class="form-select form-select-sm rapor-source-select">
                                                @foreach(\App\Models\GradeLevelSubject::SOURCE_OPTIONS as $value => $label)
                                                    <option value="{{ $value }}" {{ $row['subject_source'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            @php
                                                $sumberBadge = match ($row['subject_source']) {
                                                    'pondok' => 'bg-success-subtle text-success',
                                                    'pondok_dinas' => 'bg-warning-subtle text-warning',
                                                    'dinas' => 'bg-primary-subtle text-primary',
                                                    default => 'bg-secondary-subtle text-secondary',
                                                };
                                                $sumberLabel = $row['subject_source']
                                                    ? (\App\Models\GradeLevelSubject::SOURCE_OPTIONS[$row['subject_source']] ?? $row['subject_source'])
                                                    : '—';
                                            @endphp
                                            <span class="badge {{ $sumberBadge }}">{{ $sumberLabel }}</span>
                                        @endif
                                    </td>
                                    @if($row['pakai_jurusan'])
                                    <td class="text-center">
                                        @php $trackUmum = \App\Services\Academic\RombelSubjectProvisioner::isTrackUmum($row['track'] ?? null); @endphp
                                        @if($canEditRapor ?? false)
                                            <select class="form-select form-select-sm"
                                                    data-peta-track
                                                    data-structure="{{ $row['structure_id'] }}"
                                                    data-original="{{ $row['track'] ?? '' }}"
                                                    title="Rombel hanya menerima mapel yang sesuai jurusannya">
                                                @php
                                                    // Daftar jurusan mengikuti master sekolah (halaman Rombongan Belajar);
                                                    // kode lama yang belum terdaftar tetap ditampilkan agar tidak hilang.
                                                    $trackList = \App\Models\Track::forSchool($row['school_id'] ?? null);
                                                    $trackTerpilih = $row['track'] ?? '';
                                                    $trackBelumTerdaftar = filled($trackTerpilih)
                                                        && ! $trackList->contains(fn ($t) => $t->code === $trackTerpilih);
                                                @endphp
                                                <option value="" {{ $trackUmum ? 'selected' : '' }}>Semua</option>
                                                @foreach($trackList as $track)
                                                    <option value="{{ $track->code }}" {{ $trackTerpilih === $track->code ? 'selected' : '' }}>{{ $track->label() }}</option>
                                                @endforeach
                                                @if($trackBelumTerdaftar)
                                                    <option value="{{ $trackTerpilih }}" selected>{{ strtoupper(str_replace('_', ' ', $trackTerpilih)) }} (belum terdaftar)</option>
                                                @endif
                                            </select>
                                        @else
                                            <span class="badge {{ $trackUmum ? 'bg-secondary-subtle text-secondary' : 'bg-info-subtle text-info' }}">
                                                {{ $trackUmum ? 'Semua' : strtoupper((string) $row['track']) }}
                                            </span>
                                        @endif
                                    </td>
                                    @endif
                                    <td class="text-center">
                                        @if($canEditRapor ?? false)
                                            @if($canManageNilaiSettings ?? false)
                                                <div class="rapor-order-control">
                                                    <a href="{{ route('user.kurikulum.struktur.move', ['userId' => $userId, 'grade_level_id' => $row['grade_level_id'], 'subject_id' => $row['subject_id'], 'direction' => 'up', 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"
                                                       class="rapor-order-btn rapor-order-up"
                                                       data-order-move="up"
                                                       data-grade="{{ $row['grade_level_id'] }}"
                                                       data-subject="{{ $row['subject_id'] }}"
                                                       title="Naikkan urutan {{ $row['subject'] }}"
                                                       aria-label="Naikkan urutan rapor {{ $row['subject'] }} tingkat {{ $row['grade'] }}">
                                                        <i class="ri-arrow-up-s-line"></i>
                                                    </a>
                                                    <input type="number"
                                                           form="petaForm"
                                                           name="struktur[{{ $row['grade_level_id'] }}][{{ $row['subject_id'] }}][urutan]"
                                                           data-order-field="urutan"
                                                           value="{{ $row['sort_order'] }}"
                                                           min="-99" max="999" step="1"
                                                           placeholder="—"
                                                           class="form-control form-control-sm text-center rapor-order-input"
                                                           onfocus="this.select()"
                                                           aria-label="Urutan rapor {{ $row['subject'] }} tingkat {{ $row['grade'] }}">
                                                    <a href="{{ route('user.kurikulum.struktur.move', ['userId' => $userId, 'grade_level_id' => $row['grade_level_id'], 'subject_id' => $row['subject_id'], 'direction' => 'down', 'academic_year_id' => $academicYearId, 'semester' => $semester]) }}"
                                                       class="rapor-order-btn rapor-order-down"
                                                       data-order-move="down"
                                                       data-grade="{{ $row['grade_level_id'] }}"
                                                       data-subject="{{ $row['subject_id'] }}"
                                                       title="Turunkan urutan {{ $row['subject'] }}"
                                                       aria-label="Turunkan urutan rapor {{ $row['subject'] }} tingkat {{ $row['grade'] }}">
                                                        <i class="ri-arrow-down-s-line"></i>
                                                    </a>
                                                </div>
                                            @else
                                                <span class="badge bg-light text-dark"
                                                      title="Nomor urut hanya dapat diubah oleh TU, KSP, atau Waka">
                                                    {{ $row['sort_order'] ?? '—' }}
                                                </span>
                                            @endif
                                            <input type="hidden"
                                                   form="petaForm"
                                                   name="struktur[{{ $row['grade_level_id'] }}][{{ $row['subject_id'] }}][rapor]"
                                                   value="{{ $row['is_rapor'] ? 1 : 0 }}">
                                        @else
                                            {{ $row['sort_order'] ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($canEditKktp ?? false)
                                            <input type="number"
                                                   form="petaForm"
                                                   name="kktp[{{ $row['grade_level_id'] }}][{{ $row['subject_id'] }}]"
                                                   value="{{ $row['kktp'] ?? '' }}"
                                                   min="0" max="100" placeholder="—"
                                                   class="form-control form-control-sm text-center"
                                                   data-order-field="kktp"
                                                   style="width:80px;margin:0 auto"
                                                   title="N-KKTP (0-100)">
                                        @else
                                            <span class="badge {{ ($row['kktp'] ?? null) !== null ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                                {{ $row['kktp'] ?? '—' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $row['cp_count'] > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ $row['cp_count'] }}</span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $row['tp_count'] > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ $row['tp_count'] }}</span>
                                    </td>
                                    <td>
                                        @if($row['atp_id'])
                                            <a href="{{ route('user.kurikulum.atp.show', ['userId' => $userId, 'id' => $row['atp_id']]) }}"
                                               class="badge {{ $row['atp_status'] === 'published' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }} text-decoration-none">
                                                {{ \App\Models\AlurTujuanPembelajaran::STATUS_OPTIONS[$row['atp_status']] ?? $row['atp_status'] }} · {{ $row['atp_total_jp'] }} JP
                                            </a>
                                        @elseif($row['can_author_atp'] ?? false)
                                            <a href="{{ route('user.kurikulum.atp.index', ['userId' => $userId, 'academic_year_id' => $academicYearId, 'semester' => $semester, 'subject_id' => $row['subject_id']]) }}"
                                               class="link-primary small text-decoration-underline">
                                                Susun ATP
                                            </a>
                                        @else
                                            <span class="text-muted small" title="Anda tidak mengampu mapel ini">—</span>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ $row['rombel'] }}</td>
                                    <td class="text-center">{{ $row['guru'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="14" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="ri-inbox-archive-line fs-1 d-block mb-2"></i>
                                            @if(($mapelFilter ?? 'all') === 'diampu')
                                                Belum ada mapel yang diampu pada tahun ajaran dan semester ini.
                                            @else
                                                Belum ada mapel per jenjang. Lengkapi di
                                                <a href="{{ route('user.grade-levels.index', ['userId' => $userId]) }}" class="link-primary">Data Kelas</a>.
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if(($canEditJp ?? false) || ($canEditKktp ?? false) || ($canEditRapor ?? false))
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-top">
                        <span class="text-muted small">
                            <i class="ri-information-line me-1"></i>
                            JP, urutan, Pondok/Dinas, dan N-KKTP di sini adalah sumber utama: perubahannya ikut ke
                            rombel, buku nilai, dan rapor semua rombel pada tingkat yang sama.
                            <strong>Nomor urut dan N-KKTP hanya dapat diubah oleh TU, KSP, dan Waka.</strong>
                        </span>
                        <button type="submit" form="petaForm" class="btn btn-primary btn-sm">
                            <i class="ri-save-line me-1"></i>Simpan Peta
                        </button>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('styles')
<style>
    /* Lebar kolom JP: cukup untuk input "40", tidak memakan ruang kolom lain. */
    .table-freeze th.peta-col-jp,
    .table-freeze td.peta-col-jp { width: 96px; min-width: 96px; max-width: 96px; }
    .table-freeze th.peta-col-jp-efektif,
    .table-freeze td.peta-col-jp-efektif { width: 92px; min-width: 92px; max-width: 92px; }
    .table-freeze .jp-input { width: 76px !important; margin: 0 auto; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    // Jurusan simpan langsung saat dipilih: mapel jurusan hanya sampai ke
    // rombel dengan jurusan itu, jadi tidak perlu menunggu "Simpan Peta".
    document.addEventListener('change', async function (event) {
        const select = event.target.closest('[data-peta-track]');
        if (!select) {
            return;
        }

        select.disabled = true;

        try {
            const body = new FormData();
            body.append('_token', document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}');
            body.append('structure_id', select.dataset.structure);
            body.append('track', select.value);

            const response = await fetch('{{ route('user.kurikulum.peta.track', ['userId' => $userId]) }}', {
                method: 'POST',
                body,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                // Pesan validasi Laravel: ambil alasan aslinya agar pengguna
                // tahu apa yang harus diperbaiki (mis. jurusan belum terdaftar).
                const alasan = data.message || '';
                throw new Error(alasan || ('HTTP ' + response.status));
            }

            showTrackNotice(data.message || 'Jurusan tersimpan.', true);
        } catch (error) {
            showTrackNotice(error.message || 'Jurusan gagal disimpan. Muat ulang halaman lalu coba lagi.', false);
            // Kembalikan pilihan ke nilai server agar tidak tampak tersimpan.
            select.value = select.dataset.original || '';
        } finally {
            select.disabled = false;
        }
    });

    function showTrackNotice(message, ok) {
        let box = document.getElementById('petaTrackNotice');
        if (!box) {
            box = document.createElement('div');
            box.id = 'petaTrackNotice';
            const table = document.querySelector('[data-peta-row]')?.closest('table');
            table?.parentElement?.before(box);
        }
        box.className = 'alert alert-dismissible fade show mb-0 rounded-0 border-start-0 border-end-0 py-2 '
            + (ok ? 'alert-success' : 'alert-danger');
        box.textContent = message;
    }

    // Panah urutan menyimpan lewat fetch lalu memindahkan baris di layar,
    // jadi halaman tidak dimuat ulang dan input yang sedang diisi tidak hilang.
    document.addEventListener('click', async function (event) {
        const btn = event.target.closest('[data-order-move]');
        if (!btn) {
            return;
        }

        event.preventDefault();

        if (btn.dataset.working === '1') {
            return;
        }
        btn.dataset.working = '1';

        try {
            const response = await fetch(btn.href, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const data = await response.json();
            applyOrder(btn.dataset.grade, data.subjects || []);
        } catch (error) {
            // Gagal (mis. tahun ajaran terkunci): pakai jalur biasa supaya pesan error muncul.
            window.location.href = btn.href;
        } finally {
            btn.dataset.working = '';
        }
    });

    function applyOrder(gradeId, subjects) {
        const rows = Array.from(document.querySelectorAll('[data-peta-row]'))
            .filter((row) => row.dataset.grade === gradeId);

        if (rows.length === 0) {
            return;
        }

        // Satu mapel bisa punya beberapa baris (per jurusan): semuanya
        // dipindah berurutan, dan urutan rapor ikut disamakan.
        const bySubject = new Map();
        rows.forEach((row) => {
            if (!bySubject.has(row.dataset.subject)) {
                bySubject.set(row.dataset.subject, []);
            }
            bySubject.get(row.dataset.subject).push(row);
        });
        const anchor = rows[0].parentNode;

        subjects.forEach((item) => {
            const group = bySubject.get(item.id);
            if (!group) {
                return;
            }

            group.forEach((row) => {
                const input = row.querySelector('[data-order-field="urutan"]');
                if (input) {
                    input.value = item.sort_order === null || item.sort_order === undefined ? '' : item.sort_order;
                }

                anchor.appendChild(row);
            });
        });
    }
})();
</script>
@endpush

@section('modal')
    <x-modal-confirm id="siapkanPetaModal"
        icon="https://cdn.lordicon.com/lupuorrc.json"
        title="Siapkan Peta Kurikulum TA Ini?"
        message="Struktur mapel, KKTP, dan CP akan disalin dari tahun ajaran sumber ke tahun ajaran terpilih. Tahun ajaran sumber tidak diubah; data yang sudah ada di TA tujuan tidak ditimpa."
        submit-label="Ya, Siapkan"
        submit-icon="ri-archive-drawer-line"
        submit-class="btn-success"
        form-id="siapkanPetaForm" />
@endsection

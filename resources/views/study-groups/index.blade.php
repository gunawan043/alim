@extends('layouts.master')
@section('title') Rombongan Belajar @endsection

@section('css')
    <link href="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" type="text/css" />
    @include('kurikulum._styles')
@endsection

@section('content')
    @php $userId = $userId ?? auth()->id(); @endphp

    @component('components.breadcrumb')
        @slot('li_1') Kurikulum @endslot
        @slot('title') Rombongan Belajar @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Warning: rombel yang melebihi kapasitas --}}
    @php
        $overCapacityGroups = $studyGroups->filter(fn($sg) => ($sg->studentCount ?? 0) > $sg->capacity);
    @endphp
    @if($overCapacityGroups->isNotEmpty())
        <div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="ri-error-warning-fill fs-4"></i>
            <div>
                <strong>{{ $overCapacityGroups->count() }} rombel melebihi kapasitas:</strong>
                @foreach($overCapacityGroups->take(5) as $sg)
                    {{ $sg->full_name }} ({{ $sg->studentCount }}/{{ $sg->capacity }})@if(!$loop->last), @endif
                @endforeach
                @if($overCapacityGroups->count() > 5)
                    dan {{ $overCapacityGroups->count() - 5 }} rombel lainnya.
                @endif
            </div>
        </div>
    @endif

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
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Total Rombel</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['total']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Rombel aktif pada tahun ajaran/filter ini</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-success-subtle rounded fs-2"><i class="ri-user-follow-line text-success"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Santri Terdaftar</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['santri']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Keanggotaan aktif di rombel</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-info-subtle rounded fs-2"><i class="ri-user-star-line text-info"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Wali Kelas</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['wali']) }}<small class="fw-normal text-muted ms-1" style="font-size:12px;">/ {{ $stats['total'] }}</small></h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label">
                        @if($stats['total'] - $stats['wali'] > 0)
                            <span class="badge bg-warning-subtle text-warning stat-label">{{ $stats['total'] - $stats['wali'] }} belum terisi</span>
                        @else
                            <span class="badge bg-success-subtle text-success stat-label">Semua terisi</span>
                        @endif
                    </p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-warning-subtle rounded fs-2"><i class="ri-building-2-line text-warning"></i></span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0 stat-label">Total Kapasitas</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($stats['kapasitas']) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>Daya tampung seluruh rombel</p>
                </div>
            </div>
        </div>
    </div>

    {{-- JURUSAN & MAPEL ROMBEL — hanya tampil untuk Kelas 11 & 12 ── --}}
    @if($jurusan['aktif'])
        <div class="card" id="jurusanRombel">
            <div class="card-header border-bottom-dashed">
                <div class="d-flex flex-wrap align-items-start gap-3">
                    <div class="flex-grow-1">
                        <h5 class="card-title mb-1">Jurusan &amp; Mapel Rombel</h5>
                        <p class="text-muted mb-0" style="font-size:0.82rem">
                            Rombel <strong>tanpa jurusan</strong> menerima semua mapel tingkatnya.
                            Rombel <strong>berjurusan</strong> hanya menerima mapel umum dan mapel yang ditandai jurusan tersebut
                            di Peta Kurikulum.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-soft-primary btn-sm" data-bs-toggle="modal" data-bs-target="#trackModal">
                            <i class="ri-list-settings-line me-1"></i>Kelola Daftar Jurusan
                        </button>
                        <a href="{{ route('user.kurikulum.index', ['userId' => $userId]) }}" class="btn btn-ghost-primary btn-sm">
                            <i class="ri-node-tree me-1"></i>Atur Jurusan Mapel
                        </a>
                    </div>
                </div>
            </div>

            @if(! empty($jurusan['peringatan']))
                <div class="card-body pb-0">
                    @foreach($jurusan['peringatan'] as $pesan)
                        <div class="alert alert-warning d-flex align-items-start gap-2 py-2 mb-2" role="alert" style="font-size:0.82rem">
                            <i class="ri-error-warning-line mt-1"></i>
                            <div>
                                {{ $pesan }}
                                <a href="{{ route('user.kurikulum.index', ['userId' => $userId]) }}" class="alert-link">Periksa Peta Kurikulum</a>.
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if($jurusan['tracks']->isEmpty())
                <div class="card-body">
                    <div class="text-center py-4">
                        <p class="text-muted mb-2" style="font-size:0.85rem">
                            Belum ada jurusan terdaftar. Selama daftar kosong, semua rombel menerima seluruh mapel tingkat.
                        </p>
                        <button class="btn btn-soft-primary btn-sm" data-bs-toggle="modal" data-bs-target="#trackModal">
                            <i class="ri-add-line me-1"></i>Tambah Jurusan
                        </button>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ route('user.study-groups.jurusan.bulk', ['userId' => $userId]) }}" id="bulkJurusanForm">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="peminatan" id="bulkJurusanValue">
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:36px">
                                    <input type="checkbox" class="form-check-input" id="jurusanCheckAll" title="Pilih semua">
                                </th>
                                <th>Rombel</th>
                                <th>Tahun Ajaran</th>
                                <th style="width:220px">Jurusan</th>
                                <th>Mapel yang diterima</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($jurusan['jurusan_rows'] as $row)
                                <tr>
                                    <td>
                                        <input type="checkbox" class="form-check-input jurusan-row-check"
                                               value="{{ $row['id'] }}" name="group_ids[]"
                                               form="bulkJurusanForm" {{ $row['read_only'] ? 'disabled' : '' }}>
                                    </td>
                                    <td>
                                        <a href="{{ route('user.study-groups.show', ['userId' => $userId, 'id' => $row['id']]) }}"
                                           class="fw-medium link-primary">{{ $row['nama'] }}</a>
                                        <div class="text-muted" style="font-size:0.72rem">{{ $row['tingkat'] }}</div>
                                    </td>
                                    <td class="text-muted" style="font-size:0.8rem">{{ $row['tahun_ajaran'] }}</td>
                                    <td>
                                        @if($row['read_only'])
                                            <span class="text-muted" style="font-size:0.8rem">
                                                {{ $row['peminatan'] ? ($jurusan['track_labels'][$row['peminatan']] ?? $row['peminatan']) : 'Tanpa jurusan' }}
                                            </span>
                                        @else
                                            <form method="POST"
                                                  action="{{ route('user.study-groups.jurusan.rombel', ['userId' => $userId, 'id' => $row['id']]) }}">
                                                @csrf
                                                @method('PUT')
                                                <select name="peminatan" class="form-select form-select-sm" onchange="this.form.submit()">
                                                    <option value="" {{ blank($row['peminatan']) ? 'selected' : '' }}>Tanpa jurusan — semua mapel</option>
                                                    @foreach($jurusan['tracks'] as $track)
                                                        <option value="{{ $track->code }}" {{ $row['peminatan'] === $track->code ? 'selected' : '' }}>
                                                            {{ $track->label() }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </form>
                                        @endif
                                    </td>
                                    <td class="text-muted" style="font-size:0.8rem">{{ $row['ringkasan'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="card-body border-top d-flex flex-wrap align-items-center gap-2">
                    <span class="text-muted" style="font-size:0.8rem">Terapkan jurusan ke rombel tercentang:</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk-jurusan="">Tanpa jurusan</button>
                    @foreach($jurusan['tracks'] as $track)
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bulk-jurusan="{{ $track->code }}">
                            {{ $track->label() }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- MODAL: KELOLA DAFTAR JURUSAN ─────────────────────── --}}
        <div class="modal fade" id="trackModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="ri-list-settings-line me-1 text-primary"></i>Daftar Jurusan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted" style="font-size:0.8rem">
                            Jurusan yang terdaftar di sini muncul sebagai pilihan di rombel dan di Peta Kurikulum.
                            Jurusan yang masih dipakai rombel/mapel tidak dapat dihapus — nonaktifkan saja.
                        </p>

                        <div class="table-responsive mb-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Nama jurusan</th>
                                        <th>Kode</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-end" style="width:120px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($jurusan['tracks'] as $track)
                                        <tr>
                                            <td colspan="3">
                                                <form method="POST"
                                                      action="{{ route('user.study-groups.jurusan.update', ['userId' => $userId, 'id' => $track->id]) }}"
                                                      class="d-flex flex-wrap align-items-center gap-2">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="text" name="name" class="form-control form-control-sm"
                                                           value="{{ $track->label() }}" style="max-width:200px" required>
                                                    <code class="text-muted" style="font-size:0.75rem">{{ $track->code }}</code>
                                                    <div class="form-check form-switch mb-0">
                                                        <input class="form-check-input" type="checkbox" name="is_active" value="1"
                                                               id="track-aktif-{{ $track->id }}" {{ $track->is_active ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="track-aktif-{{ $track->id }}"
                                                               style="font-size:0.78rem">Aktif</label>
                                                    </div>
                                                    <button class="btn btn-sm btn-soft-primary">Simpan</button>
                                                </form>
                                            </td>
                                            <td class="text-end">
                                                <form method="POST"
                                                      action="{{ route('user.study-groups.jurusan.destroy', ['userId' => $userId, 'id' => $track->id]) }}"
                                                      onsubmit="return confirm('Hapus jurusan {{ $track->label() }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-soft-danger" title="Hapus">
                                                        <i class="ri-delete-bin-line"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-3" style="font-size:0.82rem">
                                                Belum ada jurusan. Tambahkan lewat formulir di bawah.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <form method="POST" action="{{ route('user.study-groups.jurusan.store', ['userId' => $userId]) }}"
                              class="row g-2 align-items-end border-top pt-3">
                            @csrf
                            <input type="hidden" name="school_id" value="{{ $jurusan['sekolah_id'] }}">
                            <div class="col-sm-5">
                                <label class="form-label fw-semibold" style="font-size:0.8rem">Nama jurusan</label>
                                <input type="text" name="name" class="form-control" placeholder="mis. Tahfidz" required>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label fw-semibold" style="font-size:0.8rem">Kode</label>
                                <input type="text" name="code" class="form-control" placeholder="mis. TAHFIDZ" required>
                            </div>
                            <div class="col-sm-3">
                                <button class="btn btn-primary w-100"><i class="ri-add-line me-1"></i>Tambah</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-12">
            <div class="card" id="studyGroupList">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-3 align-items-center">
                        <div class="col-lg">
                            <h5 class="card-title mb-0">Daftar Rombongan Belajar</h5>
                            <p class="text-muted mb-0">
                                <span class="badge bg-primary-subtle text-primary">{{ $studyGroups->total() }} rombel</span>
                                <span class="text-muted small ms-2">Pengaturan rombel @if(!$isGlobalView) di sekolah Anda @else per sekolah dan tahun ajaran @endif.</span>
                            </p>
                        </div>
                        <div class="col-lg-auto">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <form method="GET" action="{{ route('user.study-groups.index', ['userId' => $userId]) }}" class="d-flex flex-wrap gap-2">
                                    @if($isGlobalView)
                                    <select name="school_id" class="form-select" style="width:160px" onchange="this.form.submit()">
                                        <option value="">Semua Sekolah</option>
                                        @foreach($schools as $s)
                                            <option value="{{ $s->id }}" {{ request('school_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                    @endif
                                    <select name="academic_year_id" class="form-select" style="width:170px" onchange="this.form.submit()">
                                        <option value="">Tahun Ajaran Aktif</option>
                                        @foreach($academicYears as $ay)
                                            <option value="{{ $ay->id }}" {{ request('academic_year_id') == $ay->id ? 'selected' : '' }}>
                                                {{ $ay->name }} ({{ $ay->semester_text }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="search" class="form-control" style="width:170px" placeholder="Cari rombel..." value="{{ request('search') }}">
                                    <button class="btn btn-primary"><i class="ri-search-line"></i></button>
                                    <a href="{{ route('user.study-groups.index', ['userId' => $userId]) }}" class="btn btn-light" title="Reset"><i class="ri-refresh-line"></i></a>
                                </form>
                                <a href="{{ route('user.study-groups.create', ['userId' => $userId]) }}" class="btn btn-success">
                                    <i class="ri-add-line align-bottom me-1"></i> Tambah Rombel
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-header py-2 bg-light border-bottom">
                    <div class="d-flex flex-wrap align-items-center">
                        <span class="text-muted small fw-semibold me-2"><i class="ri-filter-3-line me-1"></i>Filter Cepat:</span>
                        <a href="{{ request()->fullUrlWithQuery(['semua_ta' => null, 'academic_year_id' => null]) }}" class="filter-badge {{ ! request('semua_ta') && ! request('academic_year_id') ? 'active' : '' }}"><i class="ri-calendar-check-line"></i>Tahun Ajaran Aktif</a>
                        <a href="{{ request()->fullUrlWithQuery(['semua_ta' => '1', 'academic_year_id' => null]) }}" class="filter-badge {{ request('semua_ta') ? 'active' : '' }}"><i class="ri-calendar-2-line"></i>Semua Tahun Ajaran</a>
                        <span class="text-muted small ms-2 me-2">·</span>
                        <span class="text-muted small">{{ $stats['santri'] }} santri · {{ $stats['wali'] }} wali kelas</span>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle table-freeze mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                @if($isGlobalView)<th>Satuan Pendidikan</th>@endif
                                <th>Rombel</th>
                                <th>Tahun Ajaran</th>
                                <th>Tingkat</th>
                                <th>Santri</th>
                                <th>Ruang</th>
                                <th>Wali Kelas</th>
                                <th class="text-center">Status</th>
                                <th class="text-end" style="width:90px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($studyGroups as $sg)
                                @php $readOnly = in_array($sg->school_id, $readOnlySchoolIds ?? [], true); @endphp
                                <tr>
                                    <td class="text-muted">{{ $loop->iteration + ($studyGroups->currentPage() - 1) * $studyGroups->perPage() }}</td>
                                    @if($isGlobalView)
                                    <td>
                                        <a href="{{ route('user.schools.show', ['userId' => $userId, 'schoolId' => $sg->school_id]) }}" class="text-muted small">
                                            {{ $sg->school?->name ?? '-' }}
                                        </a>
                                    </td>
                                    @endif
                                    <td>
                                        <a href="{{ route('user.study-groups.show', ['userId' => $userId, 'id' => $sg->id]) }}" class="fw-medium link-primary">
                                            {{ $sg->full_name }}
                                        </a>
                                        @if($readOnly)
                                            <span class="badge bg-info-subtle text-info ms-1" style="font-size:10px;">Operasional · read-only</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge bg-{{ $sg->academicYear?->semester === 'ganjil' ? 'primary' : 'info' }}-subtle text-{{ $sg->academicYear?->semester === 'ganjil' ? 'primary' : 'info' }}">
                                            {{ $sg->academicYear?->name ?? '-' }} {{ $sg->academicYear?->semester_text ?? '' }}
                                        </span>
                                    </td>
                                    <td>{{ $sg->gradeLevel?->name ?? '-' }}</td>
                                    <td>
                                        @php
                                            $filled = $sg->studentCount ?? 0;
                                            $cap    = $sg->capacity;
                                            $pct    = $cap > 0 ? min(100, round($filled / $cap * 100)) : 0;
                                            $color  = $filled >= $cap ? 'danger' : ($filled >= $cap * 0.9 ? 'warning' : 'success');
                                        @endphp
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height:6px;min-width:60px">
                                                <div class="progress-bar bg-{{ $color }}" style="width:{{ $pct }}%"></div>
                                            </div>
                                            <span class="badge bg-{{ $color }}-subtle text-{{ $color }} fw-normal" style="font-size:11px;white-space:nowrap">
                                                {{ $filled }}/{{ $cap }}
                                                @if($filled >= $cap)
                                                    <i class="ri-error-warning-fill ms-1"></i>
                                                @endif
                                            </span>
                                        </div>
                                    </td>
                                    <td>{{ $sg->room ?? '-' }}</td>
                                    <td>
                                        @if($sg->homeroomTeacher)
                                            <span class="text-muted small"><i class="ri-user-star-line me-1"></i>{{ $sg->homeroomTeacher->name }}</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning" style="font-size:10px;">Belum ada</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($sg->is_active)
                                            <span class="badge bg-success-subtle text-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="dropdown">
                                            <button class="btn btn-soft-secondary btn-sm" data-bs-toggle="dropdown">
                                                <i class="ri-more-fill"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li>
                                                    <a class="dropdown-item" href="{{ route('user.study-groups.show', ['userId' => $userId, 'id' => $sg->id]) }}">
                                                        <i class="ri-eye-line me-2"></i>Lihat
                                                    </a>
                                                </li>
                                                {{-- ARSIP PERIODE: buka Data Santri rombel ini pada TA rombel (bukan TA aktif). --}}
                                                <li>
                                                    <a class="dropdown-item" href="{{ route('user.students.index', ['userId' => $userId, 'study_group_id' => $sg->id, 'academic_year_id' => $sg->academic_year_id]) }}">
                                                        <i class="ri-user-search-line me-2 text-info"></i>Lihat Santri
                                                    </a>
                                                </li>
                                                @unless($readOnly)
                                                    <li>
                                                        <a class="dropdown-item" href="{{ route('user.study-groups.edit', ['userId' => $userId, 'id' => $sg->id]) }}">
                                                            <i class="ri-pencil-line me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <a class="dropdown-item text-danger delete-sg" href="javascript:void(0)"
                                                            data-id="{{ $sg->id }}" data-name="{{ $sg->full_name }}">
                                                            <i class="ri-delete-bin-line me-2"></i>Hapus
                                                        </a>
                                                    </li>
                                                @endunless
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $isGlobalView ? '10' : '9' }}" class="text-center py-5">
                                        <div class="avatar-lg mx-auto mb-3">
                                            <div class="avatar-title bg-light rounded-circle">
                                                <i class="ri-group-line fs-1 text-muted"></i>
                                            </div>
                                        </div>
                                        <h5 class="text-muted">Belum ada data rombel</h5>
                                        <a href="{{ route('user.study-groups.create', ['userId' => $userId]) }}" class="btn btn-success">
                                            <i class="ri-add-line me-1"></i>Tambah Rombel
                                        </a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-body pt-0">
                    @include('shared._pagination', ['paginator' => $studyGroups])
                </div>
            </div>
        </div>
    </div>
@endsection

    {{-- Modal hapus (konsep lord-icon/zoomIn) --}}
    <form id="deleteSgForm" method="POST" class="d-none" action="">
        @csrf
        @method('DELETE')
    </form>

    <x-modal-confirm id="deleteSgModal" class="zoomIn"
        icon="https://cdn.lordicon.com/gsqxdxog.json"
        primaryColor="#f7b84b" secondaryColor="#f06548"
        title="Yakin ingin menghapus?"
        submitLabel="Ya, Hapus!"
        submitIcon="ri-delete-bin-line"
        submitClass="btn-danger"
        formId="deleteSgForm">
        <p class="text-center text-muted mb-0" id="deleteSgMessage">Rombel akan dihapus permanen.</p>
    </x-modal-confirm>

@section('script')
    <script src="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.js') }}"></script>
    <script src="https://cdn.lordicon.com/lordicon.js"></script>
    <script>
        (function () {
            var checkAll = document.getElementById('jurusanCheckAll');
            var rows = document.querySelectorAll('.jurusan-row-check');

            if (checkAll) {
                checkAll.addEventListener('change', function () {
                    rows.forEach(function (cb) {
                        if (!cb.disabled) cb.checked = checkAll.checked;
                    });
                });
            }

            // Terapkan jurusan pilihan ke semua rombel yang dicentang.
            document.querySelectorAll('[data-bulk-jurusan]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var dipilih = Array.prototype.slice.call(rows).filter(function (cb) {
                        return cb.checked && !cb.disabled;
                    });
                    var value = btn.getAttribute('data-bulk-jurusan');
                    var label = btn.textContent.trim();

                    if (!dipilih.length) {
                        alert('Centang dulu rombel yang ingin diubah.');
                        return;
                    }

                    if (!confirm('Terapkan jurusan ' + label + ' ke ' + dipilih.length + ' rombel? Mapel rombel akan disusun ulang.')) {
                        return;
                    }

                    document.getElementById('bulkJurusanValue').value = value;
                    document.getElementById('bulkJurusanForm').submit();
                });
            });
        })();

        document.querySelectorAll('.delete-sg').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = this.dataset.id;
                var name = this.dataset.name;
                var form = document.getElementById('deleteSgForm');
                if (form) form.action = '/{{ $userId }}/study-groups/' + id;
                var msg = document.getElementById('deleteSgMessage');
                if (msg) msg.textContent = 'Rombel "' + name + '" akan dihapus permanen.';
                var modalEl = document.getElementById('deleteSgModal');
                if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
        });
    </script>
@endsection

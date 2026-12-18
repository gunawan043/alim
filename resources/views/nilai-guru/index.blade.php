@extends('layouts.master')
@section('title') Buku Nilai @endsection
@php $userId = $userId ?? request()->route('userId') ?? (function_exists('auth') && auth()->check() ? auth()->id() : null); @endphp

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('title') Buku Nilai @endslot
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

    @php
        $department = app(\App\Services\TahfidzAccess::class)->isDepartment(auth()->user());
        $allBooks = $adminBooks->flatten();
        $classBooks = $classBooks ?? $allBooks;
        $classes = $classBooks->pluck('studyGroup')->filter();
        $hasFilter = request()->filled('subject_id') || request()->filled('study_group_id');
        $filteredBooks = $classBooks
            ->filter(fn ($b) => ! request('subject_id') || $b->subject_id == request('subject_id'))
            ->filter(fn ($b) => ! request('study_group_id') || $b->study_group_id == request('study_group_id'))
            ->values();
        $halaqahs = ($tahfidzRows ?? collect())
            ->filter(fn ($row) => ! request('subject_id') || $row['book']->subject_id == request('subject_id'))
            ->filter(fn ($row) => ! request('study_group_id') || $row['memberClasses']->contains('id', request('study_group_id')))
            ->values();
        $subjects = $subjects->concat(($tahfidzRows ?? collect())->pluck('subject'))->filter()->unique('id')->sortBy('name');
        $classes = $classes->concat(($tahfidzRows ?? collect())->flatMap(fn ($row) => $row['memberClasses'] ?? collect()))->unique('id')->sortBy('name', SORT_NATURAL);
        $totalBooks = $classBooks->count() + ($tahfidzRows ?? collect())->count();
        $shown = $filteredBooks->count() + $halaqahs->count();
        $totalSubjects = $subjects->count();
        $totalGroups = $classes->count();

        $stats = [
            'books'    => ['label' => 'Total Buku Admin', 'value' => $totalBooks,    'icon' => 'ri-book-2-line',      'color' => 'primary', 'note' => 'Buku administrasi tersedia'],
            'subjects' => ['label' => 'Mata Pelajaran',   'value' => $totalSubjects, 'icon' => 'ri-book-open-line',   'color' => 'info',    'note' => 'Mapel yang diampu'],
            'groups'   => ['label' => 'Kelas',            'value' => $totalGroups,   'icon' => 'ri-group-line',       'color' => 'success', 'note' => 'Kelas yang diampu'],
            'shown'    => ['label' => 'Hasil Filter',     'value' => $shown,          'icon' => 'ri-filter-3-line',    'color' => 'warning', 'note' => 'Buku sesuai filter'],
        ];

        // Tab, statistik, filter, dan tabel berada dalam satu card.
        $isArsipView = $isArsipView ?? false;
        $arsipBooks = $arsipBooks ?? collect();
        $arsipTotal = $arsipBooks->sum(fn ($periode) => $periode['books']->count());
        $showTabs = ($isCoordinatorRumpun ?? false) || $arsipBooks->isNotEmpty() || $allBooks->isNotEmpty() || ($tahfidzRows ?? collect())->isNotEmpty();
    @endphp

    {{-- ============================================================
         CARD UTAMA — tab di header card, isi di body card
    ============================================================ --}}
    <div class="row">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-header border-bottom-dashed">
                        @if(! $isArsipView && $department)
                            <div class="mb-3">
                                <a href="{{ route('user.tahfidz.attendance.index', ['userId' => $userId]) }}" class="btn btn-light border btn-sm">
                                    <i class="ri-calendar-check-line me-1"></i>Presensi lintas halaqah
                                </a>
                            </div>
                        @endif
                        @if(! $isArsipView && $activeYear)
                            <div class="mb-3">
                                <span class="badge bg-primary-subtle text-primary fs-12 p-2">
                                    <i class="ri-calendar-line me-1"></i>{{ $activeYear->name }} · Semester {{ ucfirst($activeSemester) }}
                                </span>
                            </div>
                        @endif
                        @if($showTabs)
                        <ul class="nav nav-tabs card-header-tabs mb-0" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link {{ $isArsipView ? '' : 'active' }}"
                                   href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId]) }}">
                                    <i class="ri-book-3-line me-1"></i>Nilai Saya
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $isArsipView ? 'active' : '' }}"
                                   href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId, 'arsip' => 1]) }}"
                                   title="Buku nilai semester dan tahun ajaran sebelumnya">
                                    <i class="ri-archive-line me-1"></i>Buku Nilai Lampau
                                    @if($arsipTotal > 0)
                                        <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $arsipTotal }}</span>
                                    @endif
                                </a>
                            </li>
                            @if($isCoordinatorRumpun ?? false)
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('user.schools.guru-mapel.koordinator', ['userId' => $userId]) }}">
                                        <i class="ri-team-line me-1"></i>Buku Nilai Koordinator
                                    </a>
                                </li>
                            @endif
                        </ul>
                    @else
                        <h5 class="card-title mb-0">Nilai Saya</h5>
                    @endif
                </div>

                <div class="card-body">
                    @if($isArsipView)
                        {{-- BUKU NILAI LAMPAU — semester & tahun ajaran lain yang
                             tidak sedang aktif. Hanya daftar: nilai dibuka
                             baca-saja lewat wizard. --}}
                        <p class="text-muted small mb-3">
                            Buku nilai periode lain — semester atau tahun ajaran yang tidak sedang aktif, serta
                            buku ganda lama yang tidak dipakai SK. Arsip hanya dapat dilihat, tidak dapat diubah.
                            Buku periode aktif ada di tab <strong>Nilai Saya</strong>.
                        </p>

                        @forelse($arsipBooks as $periode)
                            <h6 class="text-muted text-uppercase small {{ $loop->first ? 'mt-0' : 'mt-4' }} mb-2">
                                Tahun ajaran {{ $periode['tahun'] }} · {{ ucfirst($periode['semester']) }}
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width:50px;">No</th>
                                            <th>Mata Pelajaran</th>
                                            <th>Kelas</th>
                                            <th class="text-center">Semester</th>
                                            <th class="text-center" style="width:90px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($periode['books'] as $i => $book)
                                            <tr>
                                                <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                <td>
                                                    <span class="fw-semibold">{{ $book->subject->name ?? '—' }}</span>
                                                    @if($book->subject?->code)
                                                        <span class="text-muted ms-1">{{ $book->subject?->code }}</span>
                                                    @endif
                                                    @if(! $book->is_active)
                                                        <span class="badge bg-secondary-subtle text-secondary ms-1"
                                                              title="Buku ganda lama: konteks mapel+rombel yang sama sudah punya buku lain. Nilainya tetap tersimpan dan dapat dibaca di sini.">
                                                            Buku ganda lama
                                                        </span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary-subtle text-primary">
                                                        <i class="ri-group-line me-1"></i>Kelas {{ $book->studyGroup->name ?? '—' }}
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-secondary-subtle text-secondary">
                                                        {{ ucfirst($book->semester ?? '—') }}
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book->id]) }}"
                                                       class="btn btn-sm btn-outline-secondary" title="Lihat nilai (arsip)">
                                                        <i class="ri-eye-line me-1"></i> Lihat
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @empty
                            <div class="text-center py-5">
                                <i class="ri-archive-line fs-1 text-muted"></i>
                                <h6 class="text-muted mb-1 mt-3">Belum ada buku nilai lampau</h6>
                                <p class="text-muted mb-0 small">
                                    Buku nilai dari semester atau tahun ajaran sebelumnya akan muncul di sini.
                                </p>
                            </div>
                        @endforelse
                    @else
                        @if($totalBooks > 0)
                            @if($classBooks->isNotEmpty())
                            {{-- STATS CARDS --}}
                            <div class="row">
                                @foreach($stats as $key => $card)
                                    <div class="col-xl-3 col-md-6">
                                        <div class="card card-animate stat-card h-90">
                                            <div class="card-body py-3">
                                                <div class="d-flex align-items-center gap-2 mb-2">
                                                    <div class="avatar-sm flex-shrink-0">
                                                        <span class="avatar-title bg-{{ $card['color'] }}-subtle rounded">
                                                            <i class="{{ $card['icon'] }} text-{{ $card['color'] }}"></i>
                                                        </span>
                                                    </div>
                                                    <div class="flex-grow-1">
                                                        <p class="stat-label mb-0">{{ $card['label'] }}</p>
                                                        <h3 class="stat-value">{{ number_format($card['value']) }}</h3>
                                                    </div>
                                                </div>
                                                <p class="stat-note mb-0"><i class="ri-information-line me-1"></i>{{ $card['note'] }}</p>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @endif

                            {{-- BUKU HALAQAH — khusus guru tahfidz --}}
                            @if($halaqahs->isNotEmpty())
                                <div class="mb-4">
                                    <h5 class="mb-1"><i class="ri-book-3-line me-2 text-primary"></i>Buku Nilai Halaqah (Tahfidz)</h5>
                                    <p class="text-muted mb-2 small">
                                        Buku nilai tahfidz diikat ke halaqah Anda — bukan rombel. Nilai diisi dengan kolom
                                        Ziyadah, Rabt, STS, dan SAS dan tersimpan otomatis.
                                    </p>
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th class="text-center" style="width:50px;">No</th>
                                                    <th>Halaqah</th>
                                                    <th>Rombel / Tingkat Santri</th>
                                                    <th>Mata Pelajaran</th>
                                                    <th class="text-center">Santri</th>
                                                    <th class="text-center">Semester</th>
                                                    <th class="text-center" style="width:110px;">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($halaqahs as $i => $row)
                                                    @php
                                                        $group = $row['group'];
                                                        $links = $row['adminBooks'] ?? collect();
                                                        $linkedBook = $links->firstWhere('study_group_id', request('study_group_id') ?: $group->study_group_id) ?? $links->first();
                                                        $params = ['userId' => $userId, 'group_id' => $group->id];
                                                        $openUrl = $linkedBook
                                                            ? route('user.schools.guru-mapel.w1', $params + ['adminBookId' => $linkedBook->id])
                                                            : route('user.tahfidz.penilaian.index', $params + ['subject_id' => $row['book']->subject_id, 'semester' => $row['book']->semester]);
                                                    @endphp
                                                    <tr>
                                                        <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                        <td class="fw-semibold">
                                                            {{ $group->name }}
                                                            @if($group->school?->name)
                                                                <div class="small text-muted fw-normal">{{ $group->school->name }}</div>
                                                            @endif
                                                        </td>
                                                        <td class="small text-muted">
                                                            @if($row['memberClasses']->isNotEmpty())
                                                                Rombel {{ $row['memberClasses']->pluck('name')->join(', ') }}
                                                            @elseif($group->studyGroup?->name)
                                                                Rombel {{ $group->studyGroup->name }}
                                                            @else
                                                                Lintas rombel
                                                            @endif
                                                        </td>
                                                        <td>{{ $row['subject']?->name ?? 'Tahfidz' }}</td>
                                                        <td class="text-center">{{ $row['member_count'] }} santri</td>
                                                        <td class="text-center">
                                                            <span class="badge bg-{{ $row['book']->semester == 'ganjil' ? 'info' : 'warning' }}-subtle text-{{ $row['book']->semester == 'ganjil' ? 'info' : 'warning' }}">
                                                                {{ ucfirst($row['book']->semester) }}
                                                            </span>
                                                        </td>
                                                        <td class="text-center">
                                                            <div class="d-flex gap-1 justify-content-center flex-wrap">
                                                                <a href="{{ $openUrl }}"
                                                                   class="btn btn-sm btn-outline-primary">
                                                                    <i class="ri-folder-open-line me-1"></i> Buka
                                                                </a>
                                                                <a href="{{ route('user.tahfidz.gradebook.index', $params) }}"
                                                                   class="btn btn-sm btn-outline-secondary" title="Rekap setoran dan Tasmi'">
                                                                    Rekap
                                                                </a>
                                                                @unless($linkedBook)
                                                                    <a href="{{ route('user.tahfidz.attendance.index', $params) }}"
                                                                       class="btn btn-sm btn-outline-secondary">
                                                                        Presensi
                                                                    </a>
                                                                @endunless
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif

                            {{-- FILTER CEPAT (inline) --}}
                            <form method="GET" id="filterForm" class="mb-3">
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md-5">
                                        <label class="form-label fs-12 text-muted mb-1">Mata Pelajaran</label>
                                        <select name="subject_id" class="form-select form-select-sm">
                                            <option value="">Semua Mapel</option>
                                            @foreach($subjects as $sub)
                                                <option value="{{ $sub->id }}" {{ request('subject_id') == $sub->id ? 'selected' : '' }}>{{ $sub->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-5">
                                        <label class="form-label fs-12 text-muted mb-1">Kelas</label>
                                        <select name="study_group_id" class="form-select form-select-sm">
                                            <option value="">Semua Kelas</option>
                                            @foreach($classes as $sg)
                                                <option value="{{ $sg->id }}" {{ request('study_group_id') == $sg->id ? 'selected' : '' }}>{{ $sg->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-auto d-flex gap-2">
                                        <button type="submit" class="btn btn-primary btn-sm flex-shrink-0">
                                            <i class="ri-filter-3-line me-1"></i> Terapkan
                                        </button>
                                        <a href="{{ request()->url() }}"
                                           class="btn btn-light btn-sm flex-shrink-0" title="Reset filter">
                                            <i class="ri-refresh-line"></i>
                                        </a>
                                    </div>
                                </div>
                            </form>

                            {{-- Counter --}}
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <small class="text-muted">
                                    <i class="ri-file-list-line me-1"></i> Menampilkan
                                    <strong>{{ $filteredBooks->count() }}</strong> dari
                                    <strong>{{ $classBooks->count() }}</strong> buku admin
                                </small>
                            </div>

                            {{-- TABEL BUKU AKTIF --}}
                            <div class="table-container">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width:50px;">No</th>
                                            <th>Mata Pelajaran</th>
                                            <th>Kelas</th>
                                            <th class="text-center">Semester</th>
                                            <th class="text-center" style="width:110px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($filteredBooks as $i => $book)
                                            <tr>
                                                <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                <td>
                                                    <span class="fw-semibold">{{ $book->subject->name ?? '—' }}</span>
                                                    @if($book->subject?->code)
                                                        <span class="text-muted ms-1">{{ $book->subject?->code }}</span>
                                                    @endif
                                                    @if(! $book->is_active)
                                                        <span class="badge bg-secondary-subtle text-secondary ms-1"
                                                              title="Buku ini ditandai nonaktif saat sinkronisasi SK (buku ganda warisan data lama). Nilainya tetap tersimpan dan dapat Anda buka.">
                                                            Buku ganda lama
                                                        </span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary-subtle text-primary">
                                                        <i class="ri-group-line me-1"></i>Kelas {{ $book->studyGroup->name ?? '—' }}
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-{{ $book->semester == 'ganjil' ? 'info' : 'warning' }}-subtle text-{{ $book->semester == 'ganjil' ? 'info' : 'warning' }}">
                                                        <i class="ri-{{ $book->semester == 'ganjil' ? 'sun-line' : 'moon-line' }} me-1"></i>
                                                        {{ ucfirst($book->semester) }}
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <div class="d-flex gap-1 justify-content-center">
                                                        <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book->id]) }}"
                                                           class="btn btn-sm btn-outline-primary" title="Buka Buku Admin">
                                                            <i class="ri-folder-open-line me-1"></i> Buka
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-center py-5">
                                                    <lord-icon
                                                        src="https://cdn.lordicon.com/msoeawqm.json"
                                                        trigger="loop"
                                                        colors="primary:#121331,secondary:#08a88a"
                                                        style="width:75px;height:75px">
                                                    </lord-icon>
                                                    <h6 class="text-muted mb-1 mt-3">Belum ada buku admin</h6>
                                                    <p class="text-muted mb-0 small">Belum ada mapel yang diampu.</p>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="text-center py-5">
                                <lord-icon
                                    src="https://cdn.lordicon.com/msoeawqm.json"
                                    trigger="loop"
                                    colors="primary:#121331,secondary:#08a88a"
                                    style="width:75px;height:75px">
                                </lord-icon>
                                <h6 class="text-muted mb-1 mt-3">Belum ada buku admin</h6>
                                <p class="text-muted mb-0 small">Belum ada mapel yang diampu.</p>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

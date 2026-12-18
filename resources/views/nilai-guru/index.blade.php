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
        $classes = $classBooks->pluck('studyGroup')->filter();
        $hasFilter = request()->filled('subject_id') || request()->filled('study_group_id');
        $filteredBooks = $classBooks
            ->filter(fn ($b) => ! request('subject_id') || $b->subject_id == request('subject_id'))
            ->filter(fn ($b) => ! request('study_group_id') || $b->study_group_id == request('study_group_id'));
        $halaqahs = $tahfidzRows
            ->filter(fn ($row) => ! request('subject_id') || $row['book']->subject_id == request('subject_id'))
            ->filter(fn ($row) => ! request('study_group_id') || $row['memberClasses']->contains('id', request('study_group_id')));
        $subjects = $subjects->concat($tahfidzRows->pluck('subject'))->filter()->unique('id')->sortBy('name');
        $classes = $classes->concat($tahfidzRows->flatMap(fn ($row) => $row['memberClasses']))->unique('id')->sortBy('name', SORT_NATURAL);
        $totalBooks = $classBooks->count() + $tahfidzRows->count();
        $shown = $filteredBooks->count() + $halaqahs->count();
        $arsipTotal = $arsipBooks->sum(fn ($periode) => $periode['books']->count());
    @endphp
    <style>
        .nilai-list .nilai-cover { width: 44px; height: 48px; border-radius: 5px 10px 10px 5px;
            display: grid; place-items: center; flex: none; border-inline-start: 4px solid currentColor; font-size: 22px; }
        .nilai-list .nilai-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); }
        .nilai-list .nilai-item { min-width: 0; display: flex; flex-direction: column; gap: 1rem; padding: 1rem;
            border: 1px solid var(--vz-border-color, #d8e0e7); border-radius: 12px; transition: border-color .15s, box-shadow .15s; }
        .nilai-list .nilai-item:hover, .nilai-list .nilai-item:focus-within { border-color: var(--vz-primary, #405189); box-shadow: 0 5px 14px rgba(28,48,77,.08); }
        .nilai-list .nilai-heading { overflow-wrap: anywhere; min-width: 0; }
        .nilai-list .nilai-toolbar { background: var(--vz-light, #f4f6f9); border-radius: 10px; padding: .85rem; }
        .nilai-list .nilai-tabs { gap: .25rem; flex-wrap: nowrap; overflow-x: auto; white-space: nowrap; }
        .nilai-list .nilai-tabs .nav-link { padding: .75rem .9rem; }
        .nilai-list .btn-success { --vz-btn-bg: #087763; --vz-btn-border-color: #087763; --vz-btn-hover-bg: #055e50; --vz-btn-hover-border-color: #055e50; }
        .nilai-list .btn-success:not(:hover):not(:active) { background-color: #087763; border-color: #087763; color: #fff; }
        .nilai-list .btn-success:hover { background-color: #055e50; border-color: #055e50; color: #fff; }
        .nilai-list .text-success { color: #087763 !important; background-color: #e1f5ef !important; }
        .nilai-list .text-primary { color: #24558a !important; background-color: #eaf2fc !important; }
        .nilai-list .btn-outline-primary:not(:hover) { color: #24558a; background: #eaf2fc; border-color: #c6dbef; }
        .nilai-list .btn-primary { background: #24558a; border-color: #24558a; }
        .nilai-list .btn-primary:hover { background: #184372; }
        .nilai-list .nilai-item .btn { min-height: 38px; display: inline-flex; justify-content: center; align-items: center; }
        @media (max-width: 575px) {
            .nilai-list .nilai-tabs .nav-link { padding: .65rem .55rem; }
            .nilai-list .nilai-item { padding: .8rem; }
            .nilai-list .nilai-item .btn { flex: 1 1 auto; }
            .nilai-list .nilai-heading { flex: 1; }
        }
    </style>
    <div class="row nilai-list">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-header pb-0">
                    <div class="d-flex align-items-center gap-3 flex-wrap mb-3">
                        <div class="nilai-cover bg-primary-subtle text-primary"><i class="ri-book-open-line"></i></div>
                        <div class="flex-grow-1">
                            <h4 class="mb-1">{{ $isArsipView ? 'Arsip Buku Nilai' : ($department ? 'Buku Nilai Tahfidz' : 'Buku Nilai Saya') }}</h4>
                            <div class="text-muted">{{ $isArsipView ? 'Riwayat buku per semester' : ($department ? 'Pilih halaqah untuk melihat presensi dan nilai santri.' : 'Pilih buku untuk membuka presensi, jurnal, dan nilai.') }}</div>
                        </div>
                        @if(! $isArsipView && $department)
                            <a href="{{ route('user.tahfidz.attendance.index', ['userId' => $userId]) }}" class="btn btn-light border">
                                <i class="ri-calendar-check-line me-1"></i>Presensi lintas halaqah
                            </a>
                        @endif
                        @if(! $isArsipView && $activeYear)
                            <span class="badge bg-primary-subtle text-primary fs-12 p-2">
                                <i class="ri-calendar-line me-1"></i>{{ $activeYear->name }} · Semester {{ ucfirst($activeSemester) }}
                            </span>
                        @endif
                    </div>
                    <nav aria-label="Daftar buku nilai">
                        <ul class="nav nav-tabs nilai-tabs">
                            <li class="nav-item">
                                <a class="nav-link {{ $isArsipView ? '' : 'active' }}"
                                   href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId]) }}">
                                    <i class="ri-book-3-line me-1"></i>Buku aktif <span class="badge bg-primary-subtle text-primary ms-1">{{ $totalBooks }}</span>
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
                    </nav>
                </div>

                <div class="card-body">
                    @if($isArsipView)
                        {{-- BUKU NILAI LAMPAU — semester & tahun ajaran lain yang
                             tidak sedang aktif. Hanya daftar: nilai dibuka
                             baca-saja lewat wizard. --}}
                        <p class="text-muted small mb-3">
                            Buku nilai periode lain — semester atau tahun ajaran yang tidak sedang aktif, serta
                            buku ganda lama yang tidak dipakai SK. Arsip hanya dapat dilihat, tidak dapat diubah.
                            Buku periode aktif ada di tab <strong>Buku aktif</strong>.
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
                                                        <i class="ri-group-line me-1"></i>{{ $book->studyGroup->name ?? '—' }}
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
                        @if($totalBooks > 1 || $classes->count() > 1 || $hasFilter)
                            <form method="GET" class="nilai-toolbar mb-4">
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md">
                                        <label class="form-label mb-1" for="nilai-subject">Mata pelajaran</label>
                                        <select id="nilai-subject" name="subject_id" class="form-select">
                                            <option value="">Semua mata pelajaran</option>
                                            @foreach($subjects as $subject)
                                                <option value="{{ $subject->id }}" @selected(request('subject_id') == $subject->id)>{{ $subject->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 col-md">
                                        <label class="form-label mb-1" for="nilai-class">Kelas</label>
                                        <select id="nilai-class" name="study_group_id" class="form-select">
                                            <option value="">Semua kelas</option>
                                            @foreach($classes as $class)
                                                <option value="{{ $class->id }}" @selected(request('study_group_id') == $class->id)>{{ $class->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-auto d-flex gap-2">
                                        <button type="submit" class="btn btn-primary flex-fill"><i class="ri-filter-3-line me-1"></i>Terapkan</button>
                                        @if($hasFilter)
                                            <a href="{{ request()->url() }}" class="btn btn-light border">Atur ulang</a>
                                        @endif
                                    </div>
                                </div>
                            </form>
                        @endif
                        @if($halaqahs->isNotEmpty())
                            <h5 class="mb-3">Buku Nilai Halaqah <span class="badge bg-success-subtle text-success ms-1">{{ $halaqahs->count() }}</span></h5>
                            <div class="nilai-grid">
                                @foreach($halaqahs as $row)
                                    @php
                                        $group = $row['group'];
                                        $links = $row['adminBooks'];
                                        $linkedBook = $links->firstWhere('study_group_id', request('study_group_id') ?: $group->study_group_id) ?? $links->first();
                                        $params = ['userId' => $userId, 'group_id' => $group->id];
                                        $openUrl = $linkedBook
                                            ? route('user.schools.guru-mapel.w1', $params + ['adminBookId' => $linkedBook->id])
                                            : route('user.tahfidz.penilaian.index', $params + ['subject_id' => $row['book']->subject_id, 'semester' => $row['book']->semester]);
                                    @endphp
                                    <article class="nilai-item">
                                        <div class="d-flex align-items-start gap-3">
                                            <div class="nilai-cover bg-success-subtle text-success"><i class="ri-book-read-line"></i></div>
                                            <div class="nilai-heading">
                                                <h5 class="mb-1">{{ $group->name }}</h5>
                                                <div class="text-muted">{{ $row['subject']?->name ?? 'Tahfidz' }}</div>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="badge bg-success-subtle text-success fs-12"><i class="ri-group-line me-1"></i>{{ $row['member_count'] }} santri</span>
                                            @if($row['memberClasses']->isNotEmpty())
                                                <small>Rombel {{ $row['memberClasses']->pluck('name')->join(', ') }}</small>
                                            @endif
                                            <small class="text-muted">{{ $group->school?->name }}</small>
                                        </div>
                                        <div class="d-flex align-items-center flex-wrap gap-2 mt-auto">
                                            <a href="{{ $openUrl }}" class="btn btn-success flex-grow-1" aria-label="Buka {{ $group->name }}">
                                                Buka buku <i class="ri-arrow-right-line ms-2"></i>
                                            </a>
                                            @unless($linkedBook)
                                                <a href="{{ route('user.tahfidz.attendance.index', $params) }}" class="btn btn-light border">Presensi</a>
                                            @endunless
                                            <a href="{{ route('user.tahfidz.gradebook.index', $params) }}" class="btn btn-light border" aria-label="Rekap setoran dan Tasmi’ {{ $group->name }}">Rekap setoran</a>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                        @if($filteredBooks->isNotEmpty())
                            <h5 class="mb-3 {{ $halaqahs->isNotEmpty() ? 'mt-4' : '' }}">Buku per kelas <span class="badge bg-primary-subtle text-primary ms-1">{{ $filteredBooks->count() }}</span></h5>
                            <div class="nilai-grid">
                                @foreach($filteredBooks as $book)
                                    <article class="nilai-item">
                                        <div class="d-flex align-items-start gap-3">
                                            <div class="nilai-cover bg-primary-subtle text-primary"><i class="ri-book-2-line"></i></div>
                                            <div class="nilai-heading">
                                                <h5 class="mb-1">{{ $book->subject?->name ?? 'Mata pelajaran' }}</h5>
                                                <div class="text-muted">Kelas {{ $book->studyGroup?->name ?? '—' }} · {{ ucfirst($book->semester) }}</div>
                                            </div>
                                        </div>
                                        <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book->id]) }}"
                                           class="btn btn-outline-primary mt-auto" aria-label="Buka {{ $book->subject?->name }} kelas {{ $book->studyGroup?->name }}">
                                            Buka buku <i class="ri-arrow-right-line ms-2"></i>
                                        </a>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                        @if(! $shown)
                            <div class="text-center py-5">
                                <i class="ri-book-open-line fs-1 text-muted"></i>
                                <h5 class="mt-2">{{ $hasFilter ? 'Tidak ada buku yang sesuai' : 'Belum ada buku aktif' }}</h5>
                                @if($hasFilter)
                                    <a href="{{ request()->url() }}">Lihat semua buku</a>
                                @else
                                    <p class="text-muted mb-0">Buku akan muncul setelah penugasan mengajar atau halaqah Anda aktif.</p>
                                @endif
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

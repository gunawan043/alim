@extends('layouts.master')
@section('title') Nilai Tahfidz @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Nilai Tahfidz @endslot
        @slot('title') Nilai Tahfidz @endslot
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
    @if($weightError)
        <div class="alert alert-warning d-flex gap-2 align-items-start">
            <i class="ri-error-warning-line fs-5"></i>
            <div>{{ $weightError }}</div>
        </div>
    @endif

    {{-- Info buku --}}
    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Format Tahfidz</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $book['adminBook']->subject->name ?? '-' }}</span>
                        <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas - {{ $book['adminBook']->studyGroup->name }}</span>
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($book['adminBook']->semester) }}</span>
                        <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $book['adminBook']->academicYear->name ?? '-' }}</span>
                        @if($group)
                            <span class="badge bg-info-subtle text-info"><i class="ri-team-line me-1"></i>Halaqah {{ $group->name }}</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $book['adminBook']->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card-header border-bottom-dashed py-2 mb-3">
        <div class="d-flex gap-1 flex-wrap">
            <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Presensi Siswa</a>
            <a href="{{ route('user.schools.guru-mapel.w2', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
            <a href="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-primary">Nilai Tahfidz</a>
            <a href="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Penghargaan Akademik</a>
            <a href="{{ route('user.schools.guru-mapel.w6', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Catatan Guru</a>
        </div>
    </div>

    @if($isRosterMode)
        <div class="alert alert-light border d-flex gap-2 align-items-start mb-3">
            <i class="ri-information-line fs-5 text-primary"></i>
            <div class="small">
                <div class="fw-semibold">Dinilai per rombel.</div>
                Rombel ini belum memiliki halaqah, sehingga nilai disimpan per rombel sesuai SK mengajar.
                NPT dan Tikrar tidak dihitung pada mode ini karena keduanya bersumber dari target dan setoran halaqah.
            </div>
        </div>
    @endif

    @if(! $group && ! $isRosterMode)
        <div class="alert alert-info d-flex gap-2 align-items-start">
            <i class="ri-information-line fs-5"></i>
            <div>
                <div class="fw-semibold">Belum ada halaqah untuk rombel ini.</div>
                <div class="small">
                    Minta koordinator tahfidz membuat halaqah dan memasukkan santrinya, lalu muat ulang halaman ini.
                </div>
            </div>
        </div>
    @else
        @if($groups->count() > 1)
            <div class="card mb-3">
                <div class="card-body py-2">
                    <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
                        <label class="form-label small mb-0"><i class="ri-filter-3-line me-1"></i>Halaqah</label>
                        <select name="group_id" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            @foreach($groups as $row)
                                <option value="{{ $row['group']->id }}" {{ $group->id === $row['group']->id ? 'selected' : '' }}>
                                    {{ $row['group']->name }} ({{ $row['member_count'] }} santri rombel ini)
                                </option>
                            @endforeach
                        </select>
                        <span class="text-muted small">Satu rombel dapat mengambil santri dari beberapa halaqah.</span>
                    </form>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('user.schools.guru-mapel.w3.store', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}">
            @csrf
            <input type="hidden" name="tahfidz_group_id" value="{{ $group?->id }}">

            <div class="card">
                <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="card-title mb-0">{{ $group?->name ?? $book['adminBook']->studyGroup->name }} &middot; {{ $book['adminBook']->studyGroup->name }}</h5>
                        <p class="text-muted mb-0 small">
                            @if($isRosterMode)
                                Nilai disimpan per rombel, sehingga rapor dan leger membaca angka yang sama.
                            @else
                                Nilai ditulis ke buku halaqah, sehingga rapor dan leger membaca angka yang sama.
                                NPT dan Tikrar terisi otomatis dari target hafalan dan setoran.
                            @endif
                        </p>
                    </div>
                    <div class="d-flex gap-1 flex-wrap">
                        @foreach($weights as $key => $w)
                            @if($w > 0)
                                <span class="badge bg-light text-dark border">{{ strtoupper($key) }} {{ rtrim(rtrim(number_format((float) $w, 2), '0'), '.') }}%</span>
                            @endif
                        @endforeach
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:45px">No</th>
                                <th>NIS</th>
                                <th>Nama</th>
                                <th class="text-center">NPT</th>
                                <th class="text-center">Ziyadah</th>
                                <th class="text-center">Rabt</th>
                                <th class="text-center">Tikrar</th>
                                <th class="text-center">STS</th>
                                <th class="text-center">SAS</th>
                                <th class="text-center">NR Final</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $i => $row)
                                @php
                                    $score = $row['score'];
                                    $sid = $row['member']['student_id'];
                                    $auto = $row['auto'];
                                    $locked = $book['adminBook']->isPublished() && ! $book['adminBook']->auto_publish;
                                @endphp
                                <tr>
                                    <td class="text-center text-muted">{{ $i + 1 }}</td>
                                    <td class="text-muted"><code>{{ $row['member']['nis'] ?? '-' }}</code></td>
                                    <td class="fw-medium">{{ $row['member']['name'] }}</td>
                                    <td class="text-center">
                                        <span class="text-muted">{{ $auto['npt'] !== null ? number_format((float) $auto['npt'], 2) : '—' }}</span>
                                    </td>
                                    @foreach(['ziyadah', 'rabt'] as $col)
                                        <td class="text-center">
                                            <input type="number" min="0" max="100" step="0.01"
                                                   name="scores[{{ $sid }}][{{ $col }}]"
                                                   class="form-control form-control-sm text-center"
                                                   value="{{ $score?->{$col} }}"
                                                   {{ $locked ? 'readonly' : '' }}>
                                        </td>
                                    @endforeach
                                    <td class="text-center">
                                        <span class="text-muted">{{ $auto['tikrar'] !== null ? number_format((float) $auto['tikrar'], 2) : '—' }}</span>
                                    </td>
                                    @foreach(['sts', 'sas'] as $col)
                                        <td class="text-center">
                                            <input type="number" min="0" max="100" step="0.01"
                                                   name="scores[{{ $sid }}][{{ $col }}]"
                                                   class="form-control form-control-sm text-center"
                                                   value="{{ $score?->{$col} }}"
                                                   {{ $locked ? 'readonly' : '' }}>
                                        </td>
                                    @endforeach
                                    <td class="text-center fw-semibold">
                                        {{ $score?->nr_final !== null ? number_format((float) $score->nr_final, 2) : '—' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-5">
                                        Belum ada santri aktif di rombel ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($rows->isNotEmpty() && ! ($book['adminBook']->isPublished() && ! $book['adminBook']->auto_publish))
                    <div class="card-footer d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="ri-save-line me-1"></i>Simpan Nilai
                        </button>
                    </div>
                @endif
            </div>
        </form>
    @endif
@endsection

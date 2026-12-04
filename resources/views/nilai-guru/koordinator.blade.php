@extends('layouts.master')
@section('title') Buku Nilai Koordinator @endsection
@php $userId = $userId ?? request()->route('userId') ?? auth()->id(); @endphp

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Nilai @endslot
        @slot('title') Buku Nilai Koordinator @endslot
    @endcomponent

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item">
            <a class="nav-link" href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId]) }}">
                <i class="ri-book-3-line me-1"></i>Nilai Saya
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="{{ route('user.schools.guru-mapel.koordinator', ['userId' => $userId]) }}">
                <i class="ri-team-line me-1"></i>Buku Nilai Koordinator
            </a>
        </li>
    </ul>

    <div class="card">
        <div class="card-header border-bottom-dashed">
            <h5 class="card-title mb-0">Buku Nilai Koordinator</h5>
            <p class="text-muted mb-0 small">
                Buku nilai guru pada rumpun yang Anda koordinasikan
                ({{ $coordinatorGroups->pluck('name')->implode(', ') }}).
                Nilai tetap diisi oleh guru pengampunya; Anda dapat membuka untuk memantau.
                @if($academicYear) Tahun ajaran {{ $academicYear->name }}. @endif
            </p>
        </div>
        <div class="card-body">
            @forelse($rowsByGroup as $groupData)
                @php $rows = $groupData['rows']; @endphp

                @if($coordinatorGroups->count() > 1)
                    <h6 class="text-muted text-uppercase small mt-3 mb-2">Rumpun {{ $groupData['group']->name }}</h6>
                @endif

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:50px;">No</th>
                                <th>Mata Pelajaran</th>
                                <th>Kelas</th>
                                <th>Guru</th>
                                <th class="text-center">Semester</th>
                                <th class="text-center" style="width:110px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $i => $row)
                                <tr>
                                    <td class="text-center text-muted">{{ $i + 1 }}</td>
                                    <td>
                                        <span class="fw-semibold">{{ $row['subject_name'] }}</span>
                                        <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $groupData['group']->name }}</span>
                                    </td>
                                    <td><span class="badge bg-primary-subtle text-primary">{{ $row['study_group_name'] }}</span></td>
                                    <td class="small">{{ $row['teacher_name'] }}</td>
                                    <td class="text-center">
                                        <span class="badge bg-{{ $row['semester'] == 'ganjil' ? 'info' : 'warning' }}-subtle text-{{ $row['semester'] == 'ganjil' ? 'info' : 'warning' }}">
                                            {{ ucfirst($row['semester'] ?? '—') }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $row['book']->id, 'guru' => $row['teacher_id']]) }}"
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="ri-folder-open-line me-1"></i>Buka
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">Belum ada buku nilai guru di rumpun ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @empty
                <div class="text-center py-5 text-muted">
                    <i class="ri-team-line fs-1 d-block mb-2"></i>
                    <p class="mb-0">Anda tidak mengoordinasikan rumpun mapel mana pun di satuan pendidikan ini.</p>
                </div>
            @endforelse
        </div>
    </div>
@endsection

@extends('layouts.master')
@section('title', 'Absensi Halaqah')
@section('content')
    @include('tahfidz._styles')
    @component('components.breadcrumb')
        @slot('li_1') Tahfidz @endslot
        @slot('li_2') Buku Nilai @endslot
        @slot('title') Absensi Halaqah @endslot
    @endcomponent

    @if(session('success'))<div class="alert alert-success alert-dismissible fade show"><i class="ri-check-line me-1"></i>{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if(session('error'))<div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if($errors->any())<div class="alert alert-danger alert-dismissible fade show"><strong>Periksa data absensi.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><button class="btn-close" data-bs-dismiss="alert"></button></div>@endif

    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Absensi Halaqah</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        @if($group)
                            <span class="badge bg-primary-subtle text-primary"><i class="ri-team-line me-1"></i>{{ $group->name }}</span>
                            <span class="badge bg-secondary-subtle text-secondary"><i class="ri-building-line me-1"></i>Rombel {{ $classNames->join(', ') ?: 'belum tercatat' }}</span>
                            <span class="badge bg-dark-subtle text-dark"><i class="ri-school-line me-1"></i>{{ $group->school?->name ?? '—' }}</span>
                            <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $academicYear?->name ?? 'Tahun aktif' }}</span>
                            <span class="badge bg-info-subtle text-info">{{ ucfirst($group->gender) }}</span>
                        @else
                            <span class="text-muted small">Pilih halaqah untuk membuka buku absensi.</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-auto d-flex flex-wrap align-items-center gap-2">
                    <a href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId]) }}" class="btn btn-soft-primary btn-sm">
                        <i class="ri-arrow-left-line me-1"></i>Buku Nilai
                    </a>
                    @if($groups->isNotEmpty())
                        <form method="GET" action="{{ route('user.tahfidz.attendance.index', ['userId' => $userId]) }}">
                            @if($group)
                            <input type="hidden" name="tab" value="{{ $tab }}">
                            <input type="hidden" name="date" value="{{ $dateString }}">
                            <input type="hidden" name="session_type" value="{{ $sessionType }}">
                            <input type="hidden" name="month" value="{{ $month }}">
                            @endif
                            <select aria-label="Halaqah" name="group_id" class="form-select form-select-sm" style="min-width:220px" onchange="this.form.submit()">
                                @unless($group)<option value="">Pilih halaqah</option>@endunless
                                @foreach($groups as $availableGroup)
                                    <option value="{{ $availableGroup->id }}" @selected($group?->id === $availableGroup->id)>
                                        {{ $availableGroup->name }} · {{ $availableGroup->school?->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if(! $group)
        <div class="alert alert-info"><i class="ri-information-line me-1"></i>Belum ada halaqah yang dapat dibuka. Hubungi koordinator Tahfidz sekolah.</div>
    @else
        @include('tahfidz.attendance.panel', [
            'attendanceRoute' => 'user.tahfidz.attendance.index',
            'attendanceStore' => 'user.tahfidz.attendance.store',
            'routeParams' => ['userId' => $userId],
        ])
    @endif
@endsection

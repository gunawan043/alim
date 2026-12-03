@extends('layouts.master')
@section('title', 'Setoran Tahfizh')
@section('content')
    @php $userId = $userId ?? auth()->id(); @endphp
    @include('tahfidz._styles')
    @component('components.breadcrumb') @slot('li_1') Tahfidz @endslot @slot('li_2') Operasional @endslot @slot('title') Setoran Tahfizh @endslot @endcomponent
    @if(session('success'))<div class="alert alert-success alert-dismissible fade show"><i class="ri-check-line me-1"></i>{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if(session('error'))<div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if($errors->any())<div class="alert alert-danger alert-dismissible fade show"><strong>Periksa kembali data setoran.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><button class="btn-close" data-bs-dismiss="alert"></button></div>@endif

    <div class="row tahfidz-stat">
        @foreach([
            ['Total Setoran', $stats['total'], 'ri-file-list-3-line', 'primary', 'Sesuai filter aktif'],
            ['Pending / Audit Manual', $stats['pending'], 'ri-time-line', 'warning', 'Data lama atau manual'],
            ['Terverifikasi', $stats['verified'], 'ri-check-double-line', 'success', 'Termasuk otomatis'],
            ['Hari Ini', $stats['today'], 'ri-calendar-check-line', 'info', 'Setoran tanggal ini'],
        ] as [$label, $value, $icon, $color, $note])
            <div class="col-xl-3 col-md-6">
                <div class="card card-animate"><div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-{{ $color }}-subtle rounded fs-2"><i class="{{ $icon }} text-{{ $color }}"></i></span></div>
                        <div class="flex-grow-1"><p class="text-uppercase fw-medium text-muted mb-0 stat-label">{{ $label }}</p><h3 class="fw-bold ff-secondary mb-0">{{ number_format($value) }}</h3></div>
                    </div>
                    <p class="text-muted mb-0 stat-label"><i class="ri-information-line me-1"></i>{{ $note }}</p>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h5 class="card-title mb-0"><i class="ri-file-add-line text-primary me-1"></i>Setoran Tahfizh</h5><p class="text-muted mb-0 small">Input harian guru halaqah; setoran baru otomatis masuk progres. Verifikasi manual tersedia untuk audit.</p></div>
            <div class="d-flex gap-2">
                <a href="{{ route('user.tahfidz.halaqah.index', ['userId'=>$userId]) }}" class="btn btn-soft-info"><i class="ri-team-line me-1"></i>Halaqah</a>
                <a href="{{ route('user.tahfidz.setoran-bulk.index', ['userId'=>$userId]) }}" class="btn btn-primary"><i class="ri-file-add-line me-1"></i>Input Harian</a>
                @if($groups->isNotEmpty())
                    <a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId]) }}" class="btn btn-primary"><i class="ri-add-line me-1"></i>Input Setoran</a>
                @endif
            </div>
        </div>
        <div class="card-body border-bottom">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-4"><label class="form-label small">Halaqah</label><select name="group_id" class="form-select" onchange="this.form.submit()"><option value="">Semua</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected(request('group_id')===$group->id)>{{ $group->name }} — {{ $group->school?->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label small">Dari</label><input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small">Sampai</label><input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control"></div>
                <div class="col-md-2"><label class="form-label small">Verifikasi</label><select name="verification" class="form-select" onchange="this.form.submit()"><option value="">Semua</option><option value="pending" @selected(request('verification')==='pending')>Pending</option><option value="verified" @selected(request('verification')==='verified')>Verified</option></select></div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 tahfidz-table">
                <thead class="table-light"><tr><th>Tanggal</th><th>Santri</th><th>Halaqah</th><th>Materi</th><th>Jenis</th><th>Nilai</th><th>Verifikasi</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                    @forelse($setorans as $setoran)
                        <tr>
                            <td>{{ $setoran->setoran_date?->format('d M Y') }}</td>
                            <td><div class="fw-medium">{{ $setoran->student?->name }}</div><div class="text-muted small">{{ $setoran->student?->nis }}</div></td>
                            <td>{{ $setoran->group?->name }}</td>
                            <td class="small">{{ $setoran->juz ? 'Juz '.$setoran->juz : '' }} {{ $setoran->surah_start_name }}{{ $setoran->ayat_start ? ':'.$setoran->ayat_start : '' }}{{ $setoran->surah_end_name ? ' — '.$setoran->surah_end_name : '' }}{{ $setoran->ayat_end ? ':'.$setoran->ayat_end : '' }}</td>
                            <td>{{ ucfirst($setoran->setoran_type) }}</td>
                            <td>{{ $setoran->nilai_setoran ?? '—' }}</td>
                            <td><span class="badge {{ $setoran->verification_status==='verified' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }}">{{ $setoran->verification_status }}</span>@if($setoran->verifier)<div class="text-muted" style="font-size:10px;">{{ $setoran->verifier->name }}</div>@endif</td>
                            <td class="text-end">
                                @if($setoran->verification_status !== 'verified' || $setoran->verification_notes === 'auto-verified')
                                    <a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId,'student_id'=>$setoran->student_id,'edit'=>$setoran->id]) }}" class="btn btn-sm btn-outline-warning" title="Edit"><i class="ri-edit-line"></i></a>
                                    @if($canVerify && $setoran->verification_status === 'pending')
                                        <form method="POST" action="{{ route('user.tahfidz.setoran.verify', ['userId'=>$userId,'id'=>$setoran->id]) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary" title="Verifikasi manual"><i class="ri-check-double-line"></i></button></form>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-setoran" title="Hapus"
                                            data-action="{{ route('user.tahfidz.setoran.destroy', ['userId'=>$userId,'id'=>$setoran->id]) }}"
                                            data-name="{{ $setoran->student?->name }}"><i class="ri-delete-bin-line"></i></button>
                                @else
                                    <span class="text-muted small">Terkunci</span>
                                @endif
                            </td>
                        </tr>
                    @empty<tr><td colspan="8" class="text-center text-muted py-4">Belum ada setoran.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        @if($setorans->hasPages())<div class="card-body border-top">{{ $setorans->links() }}</div>@endif
    </div>


    <form id="deleteSetoranForm" method="POST" class="d-none">@csrf @method('DELETE')</form>
    <x-modal-confirm id="deleteSetoranModal" title="Hapus Setoran?" message="Setoran <strong id='deleteSetoranName'>ini</strong> akan dihapus. Setoran terverifikasi tidak dapat dihapus."
        submit-label="Ya, Hapus" submit-icon="ri-delete-bin-line" submit-class="btn-danger" form-id="deleteSetoranForm" />
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.delete-setoran').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('deleteSetoranForm').action = this.dataset.action;
                document.getElementById('deleteSetoranName').textContent = this.dataset.name;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteSetoranModal')).show();
            });
        });
    });
</script>
@endpush

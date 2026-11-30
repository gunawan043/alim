@extends('layouts.master')
@section('title') Edit {{ $studyGroup->full_name }} @endsection

@section('css')
    @include('kurikulum._styles')
@endsection

@section('content')
    @php $userId = $userId ?? auth()->id(); @endphp

    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.study-groups.index', ['userId' => $userId]) }}">Rombongan Belajar</a> @endslot
        @slot('title') Edit {{ $studyGroup->full_name }} @endslot
    @endcomponent

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form method="POST" action="{{ route('user.study-groups.update', ['userId' => $userId, 'id' => $studyGroup->id]) }}">
        @csrf
        @method('PUT')
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header border-bottom-dashed d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title mb-0"><i class="ri-pencil-line text-primary me-1"></i>Edit Rombongan Belajar</h5>
                            <p class="text-muted mb-0 small">{{ $studyGroup->academicYear?->name }} · {{ $studyGroup->gradeLevel?->name }}</p>
                        </div>
                        <span class="badge {{ $studyGroup->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                            {{ $studyGroup->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Sekolah</label>
                                <input type="text" class="form-control" value="{{ $studyGroup->school->name ?? '' }}" readonly>
                                <input type="hidden" name="school_id" value="{{ $studyGroup->school_id }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tahun Ajaran <span class="text-danger">*</span></label>
                                <select name="academic_year_id" class="form-select" required>
                                    @foreach($academicYears as $ay)
                                        <option value="{{ $ay->id }}" {{ old('academic_year_id', $studyGroup->academic_year_id) == $ay->id ? 'selected' : '' }}>
                                            {{ $ay->name }} ({{ $ay->semester_text }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tingkat Kelas <span class="text-danger">*</span></label>
                                <select name="grade_level_id" class="form-select" required>
                                    @foreach($gradeLevels as $gl)
                                        <option value="{{ $gl->id }}" {{ old('grade_level_id', $studyGroup->grade_level_id) == $gl->id ? 'selected' : '' }}>{{ $gl->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Nama Rombel <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" value="{{ old('name', $studyGroup->name) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Kode Rombel</label>
                                <input type="text" name="code" class="form-control" value="{{ old('code', $studyGroup->code) }}" maxlength="20">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Kapasitas</label>
                                <input type="number" name="capacity" class="form-control" value="{{ old('capacity', $studyGroup->capacity) }}" min="1" max="200">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Ruang Kelas</label>
                                <input type="text" name="room" class="form-control" value="{{ old('room', $studyGroup->room) }}" maxlength="50">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Jurusan <span class="text-muted">(Kelas 11 &amp; 12)</span></label>
                                @php $daftarJurusan = \App\Models\Track::forSchool($studyGroup->school_id); @endphp
                                <select name="peminatan" class="form-select" @if($daftarJurusan->isEmpty()) disabled @endif>
                                    <option value="">Tanpa jurusan — semua mapel tingkat</option>
                                    @foreach($daftarJurusan as $track)
                                        <option value="{{ $track->code }}" {{ old('peminatan', $studyGroup->peminatan) === $track->code ? 'selected' : '' }}>
                                            {{ $track->label() }}
                                        </option>
                                    @endforeach
                                    @if(filled($studyGroup->peminatan) && ! $daftarJurusan->contains(fn ($t) => $t->code === $studyGroup->peminatan))
                                        <option value="{{ $studyGroup->peminatan }}" selected>{{ $studyGroup->peminatanLabel() }} (belum terdaftar)</option>
                                    @endif
                                </select>
                                <small class="text-muted">
                                    @if($daftarJurusan->isEmpty())
                                        Belum ada jurusan terdaftar —
                                        <a href="{{ route('user.study-groups.index', ['userId' => $userId]) }}">kelola daftar jurusan</a>.
                                    @else
                                        Mengubah jurusan menyusun ulang mapel rombel.
                                    @endif
                                </small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Wali Kelas</label>
                                <select name="homeroom_teacher_id" id="homeroom_teacher_id_edit" class="form-select js-select2-wali">
                                    <option value="">— Pilih Wali Kelas —</option>
                                    @foreach($teachers as $t)
                                        <option value="{{ $t->id }}" {{ old('homeroom_teacher_id', $studyGroup->homeroom_teacher_id) == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Kurikulum</label>
                                <select name="curriculum_type" class="form-select">
                                    <option value="merdeka" {{ old('curriculum_type', $studyGroup->curriculum_type) === 'merdeka' ? 'selected' : '' }}>Merdeka</option>
                                    <option value="2013" {{ old('curriculum_type', $studyGroup->curriculum_type) === '2013' ? 'selected' : '' }}>2013</option>
                                    <option value="ktsp" {{ old('curriculum_type', $studyGroup->curriculum_type) === 'ktsp' ? 'selected' : '' }}>KTSP</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Shift</label>
                                <select name="shift" class="form-select">
                                    <option value="pagi" {{ old('shift', $studyGroup->shift) === 'pagi' ? 'selected' : '' }}>Pagi</option>
                                    <option value="siang" {{ old('shift', $studyGroup->shift) === 'siang' ? 'selected' : '' }}>Siang</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Catatan</label>
                                <textarea name="notes" class="form-control" rows="2">{{ old('notes', $studyGroup->notes) }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" {{ old('is_active', $studyGroup->is_active) ? 'checked' : '' }}>
                                    <label class="form-check-label">Rombel aktif</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <div class="d-flex justify-content-end gap-2">
                            <a href="{{ route('user.study-groups.index', ['userId' => $userId]) }}" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-success">
                                <i class="ri-save-line me-1"></i> Simpan Perubahan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@push('scripts')
<script>
    $(function () {
        $('.js-select2-wali').select2({ width: '100%', placeholder: '— Cari / Pilih Wali Kelas —', allowClear: true });
    });
</script>
@endpush
@endsection
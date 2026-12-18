@extends('layouts.master')

@section('title', 'Input Hafalan Santri')
@section('content')
    @php $userId = $userId ?? auth()->id(); @endphp
    @include('tahfidz._styles')
    @component('components.breadcrumb') @slot('li_1') Tahfidz @endslot @slot('li_2') Operasional @endslot @slot('title') Input Hafalan Santri @endslot @endcomponent

    @if(session('success'))<div class="alert alert-success alert-dismissible fade show"><i class="ri-check-line me-1"></i>{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if(session('error'))<div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if($errors->any())<div class="alert alert-danger alert-dismissible fade show"><strong>Periksa data setoran.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><button class="btn-close" data-bs-dismiss="alert"></button></div>@endif

    <div class="card">
        <div class="card-header border-bottom-dashed">
            <h5 class="card-title mb-0"><i class="ri-search-eye-line text-primary me-1"></i>Pilih Santri</h5>
            <p class="text-muted mb-0 small">Cari seluruh santri di satuan pendidikan. Format: <strong>Kelas | NIS | Nama</strong>.</p>
        </div>
        <div class="card-body">
            <form method="GET">
                <div class="row g-2 align-items-end">
                    <div class="col-md-9"><label class="form-label small">Santri</label><select name="student_id" id="studentPicker" class="form-select" data-placeholder="Ketik kelas, NIS, atau nama santri..."><option value="">— Pilih Santri —</option>@foreach($schoolStudents as $student)<option value="{{ $student->id }}" @selected((string)request('student_id')===(string)$student->id)>{{ $studentClassMap[$student->id] ?? $student->currentClassHistory?->studyGroup?->name ?? '—' }} | {{ $student->nis ?? '—' }} | {{ $student->name }}@if(($presenceToday[$student->id] ?? null)) · {{ $presenceToday[$student->id]['label'] }}@endif</option>@endforeach</select></div>
                    <div class="col-md-3"><button class="btn btn-primary w-100" style="min-height:38px;"><i class="ri-eye-line me-1"></i>Tampilkan Riwayat</button></div>
                </div>
                <div class="form-text mt-1">Pencarian santri mencakup semua santri aktif di satuan pendidikan; tabel di bawah hanya menampilkan santri halaqah Anda. Dropdown surah hanya berisi nama surah, bukan nama santri.</div>
            </form>
        </div>
    </div>

    @if($selected)
        <div class="card mt-3">
            <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <h5 class="card-title mb-1">{{ $selected->name }} @if(($presenceToday[$selected->id] ?? null))<span class="badge bg-{{ $presenceToday[$selected->id]['color'] }}-subtle text-{{ $presenceToday[$selected->id]['color'] }} ms-1">{{ $presenceToday[$selected->id]['label'] }}</span>@endif</h5>
                    <div class="text-muted small">{{ $selected->nis }} · {{ $selectedGroup?->name ?? 'Tanpa halaqah' }} · {{ $selectedGroup?->school?->name }}</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('user.tahfidz.santri.show', ['userId'=>$userId,'studentId'=>$selected->id]) }}" class="btn btn-outline-primary"><i class="ri-profile-line me-1"></i>Detail Tahfidz</a>
                    <a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId]) }}" class="btn btn-light"><i class="ri-user-search-line me-1"></i>Ganti Santri</a>
                </div>
            </div>

            @if($canInput)
                <div class="card-body border-bottom">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="text-muted small me-1">Input:</span>
                        <button type="button" class="btn btn-primary" onclick="openHafalanModal('ziyadah')">
                            <i class="ri-add-line me-1"></i>Input Ziyadah
                        </button>
                        <button type="button" class="btn btn-primary" onclick="openHafalanModal('robet')">
                            <i class="ri-link me-1"></i>Input Rabt
                        </button>
                        @if($selectedGroup)
                        <a href="{{ route('user.tahfidz.penilaian.index', ['userId'=>$userId, 'group_id'=>$selectedGroup->id]) }}" class="btn btn-outline-secondary">
                            <i class="ri-file-list-3-line me-1"></i>Input STS &amp; SAS
                        </a>
                        @endif
                    </div>
                    <div class="form-text mt-1">
                        Nilai STS/SAS diisi per halaqah di Buku Nilai Tahfidz, bukan per santri, agar sejajar dengan santri lain.
                    </div>
                </div>
            @endif
            <div class="card-body">
                @if($isSubstitute)
                    @if($selectedGroup)
                    <div class="alert alert-info mb-3"><i class="ri-user-shared-line me-1"></i>Mode guru pengganti: Anda menginput untuk halaqah <strong>{{ $selectedGroup->name }}</strong>, bukan halaqah utama Anda.</div>
                @else
                    <div class="alert alert-info mb-3"><i class="ri-user-shared-line me-1"></i>Santri ini <strong>belum terdaftar di halaqah mana pun</strong>. Setoran akan dicatat atas namanya tanpa halaqah dan tetap menambah progres juz-nya.</div>
                @endif
                @endif
                @unless($canInput)
                    <div class="alert alert-warning mb-3"><i class="ri-lock-line me-1"></i>Anda hanya dapat melihat riwayat santri ini. Input setoran memerlukan penugasan halaqah.</div>
                @endunless
                <div class="row g-3">
                    <div class="col-md-3"><div class="border rounded p-3 h-100"><div class="text-muted small">Setoran Terakhir</div><div class="fw-bold">{{ $lastSetoran?->setoran_date?->format('d M Y') ?? '—' }}</div><div class="text-muted small">{{ $lastSetoran?->setoran_type_label ?? 'Belum ada setoran' }}</div></div></div>
                    <div class="col-md-3"><div class="border rounded p-3 h-100"><div class="text-muted small">Juz Selesai</div><div class="fw-bold">{{ $progress->whereIn('status', ['selesai_ziyadah','sudah_tasmi'])->count() }} juz</div><div class="text-muted small">{{ $progress->count() }} juz tercatat</div></div></div>
                    <div class="col-md-3"><div class="border rounded p-3 h-100"><div class="text-muted small">Capaian Target</div><div class="fw-bold">{{ $recap?->pencapaian_target_persen !== null ? number_format((float) $recap->pencapaian_target_persen, 1).'%' : '—' }}</div><div class="text-muted small">{{ $target?->juz_start ? 'Juz '.$target->juz_start.'–'.($target->juz_end ?? $target->juz_start) : 'Target belum diatur' }}</div></div></div>
                    <div class="col-md-3"><div class="border rounded p-3 h-100"><div class="text-muted small">Rata-rata Nilai</div><div class="fw-bold">{{ $recap?->rata_rata_nilai !== null ? number_format((float) $recap->rata_rata_nilai, 2) : '—' }}</div><div class="text-muted small">Setoran terverifikasi</div></div></div>
                </div>

                @if($progress->isNotEmpty())
                    <div class="d-flex flex-wrap gap-1 mt-3">
                        @foreach($progress as $row)
                            <span class="badge {{ in_array($row->status, ['selesai_ziyadah','sudah_tasmi'], true) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }}">J{{ $row->juz_number }} · {{ number_format((float) $row->percentage, 0) }}%</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center"><h5 class="card-title mb-0"><i class="ri-history-line text-primary me-1"></i>Riwayat Hafalan</h5><a href="{{ route('user.tahfidz.setoran.index', ['userId'=>$userId,'student_id'=>$selected->id]) }}" class="btn btn-sm btn-outline-primary">Semua Setoran</a></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 tahfidz-table">
                    <thead class="table-light"><tr><th>Tanggal</th><th>Jenis</th><th>Materi</th><th class="text-center">Halaman</th><th class="text-center">Nilai</th><th>Status</th><th>Verifikasi</th><th>Guru</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($history as $setoran)
                            <tr>
                                <td>{{ $setoran->setoran_date?->format('d/m/Y') }}</td>
                                <td>{{ $setoran->setoran_type_label }}</td>
                                <td class="small">{{ $setoran->juz ? 'Juz '.$setoran->juz : '' }} {{ $setoran->surah_start_name }}{{ $setoran->ayat_start ? ':'.$setoran->ayat_start : '' }}{{ $setoran->surah_end_name ? ' — '.$setoran->surah_end_name : '' }}{{ $setoran->ayat_end ? ':'.$setoran->ayat_end : '' }}</td>
                                <td class="text-center">{{ $setoran->jumlah_halaman ?? '—' }}</td>
                                <td class="text-center fw-semibold">{{ $setoran->nilai_setoran ?? '—' }}</td>
                                <td><span class="badge {{ $setoran->status==='lulus' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }}">{{ $setoran->status_label }}</span></td>
                                <td><span class="badge {{ $setoran->verification_status==='verified' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ $setoran->verification_status }}</span></td>
                                <td class="small">{{ $setoran->teacher?->name }}</td>
                                <td class="text-end">
                                    @if($setoran->verification_status !== 'verified' || $setoran->verification_notes === 'auto-verified')
                                        <a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId,'student_id'=>$selected->id,'edit'=>$setoran->id]) }}" class="btn btn-sm btn-outline-warning" title="Edit setoran"><i class="ri-edit-line"></i></a>
                                    @else
                                        <span class="text-muted small">Terkunci</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Belum ada riwayat hafalan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="card mt-3">
            <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0"><i class="ri-user-search-line text-primary me-1"></i>Santri di Halaqah Anda</h5></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 tahfidz-table">
                    <thead class="table-light"><tr><th>Nama Santri</th><th>NIS</th><th>Halaqah</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($members as $member)
                            <tr>
                                <td class="fw-medium">{{ $member->student?->name }}</td>
                                <td>{{ $member->student?->nis }}</td>
                                <td>{{ $member->group?->name }}</td>
                                <td class="text-end"><a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId,'student_id'=>$member->student_id]) }}" class="btn btn-sm btn-primary"><i class="ri-arrow-right-line me-1"></i>Pilih</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-5"><i class="ri-user-search-line fs-3 d-block mb-2"></i>Belum ada santri di halaqah Anda. Gunakan pencarian di atas untuk santri dari halaqah lain.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($selected && $canInput)
        @include('tahfidz.partials.modal-hafalan', [
            'userId' => $userId,
            'santri' => $selected,
            'selectedGroup' => $selectedGroup,
            'surahs' => $surahs,
            'lastSetoran' => $lastSetoran,
            'target' => $target,
            'pekanOtomatis' => $pekanOtomatis,
            'editSetoran' => $editSetoran,
            'returnTo' => 'input',
            'scope' => 'input',
        ])
    @endif
@endsection

@include('tahfidz.partials.skrip-hafalan', [
    'userId' => $userId,
    'santri' => $selected,
    'inputJenis' => session('input_jenis'),
    'scope' => 'input',
])
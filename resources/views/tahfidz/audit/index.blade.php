@extends('layouts.master')
@section('title', 'Audit Akhir Tahfidz')
@section('content')
    @php
        $userId = $userId ?? auth()->id();
        $adaTemuan = $stats['total_issues'] > 0;
        $kelompok = [
            ['Setoran pending', $stats['pending'], $stats['pending_old'].' lebih dari 7 hari'],
            ['Progres juz', $stats['verified_without_progress'] + $stats['recap_missing'], 'Belum progres atau rekap'],
            ['Target & mutaba’ah', $stats['target_missing'] + $stats['mutabaah_missing'], 'Belum diatur atau tertinggal'],
            ['Tasmi & syahadah', $stats['tasmi_without_certificate'] + $stats['certificate_issues'], 'Belum lengkap'],
        ];
        $daftar = [
            ['Setoran terverifikasi tanpa progres juz', $verifiedWithoutProgress, 'student_id', 'Tidak ada temuan.', 'user.tahfidz.santri.show', 'santri', 'eye'],
            ['Progres juz tanpa rekap', $recapMissing, 'student_id', 'Tidak ada temuan.', 'user.tahfidz.santri.show', 'santri', 'eye'],
            ['Target belum diatur', $targetMissing, 'tahfidz_group_id', 'Semua santri memiliki target.', 'user.tahfidz.halaqah.show', 'halaqah', 'tambah'],
            ['Mutaba’ah tertinggal lebih dari 7 hari', $membersWithoutMutabaah, 'student_id', 'Semua mutaba’ah terpantau.', 'user.tahfidz.mutabaah.index', 'mutabaah', 'kalender'],
        ];
    @endphp
    @include('tahfidz._styles')

    <style>
        .audit-stat { border: 1px solid #e3e6ea; border-radius: .5rem; background: #fff; padding: 1rem 1.1rem; height: 100%; }
        .audit-stat__label { font-size: .6875rem; letter-spacing: .06em; text-transform: uppercase; color: #8a94a6; margin-bottom: .25rem; }
        .audit-stat__value { font-size: 1.5rem; font-weight: 600; color: #1f2a44; line-height: 1.2; }
        .audit-stat__value--temuan { color: #b45309; }
        .audit-stat__value--bersih { color: #15803d; }
        .audit-stat__note { font-size: .75rem; color: #8a94a6; margin-top: .15rem; }
        .audit-ringkas { border: 1px solid #e3e6ea; border-left: 3px solid #00416c; border-radius: .5rem; background: #fff; padding: .9rem 1.1rem; display: flex; gap: .75rem; align-items: flex-start; }
        .audit-ringkas--temuan { border-left-color: #ffae01; }
        .audit-ringkas--bersih { border-left-color: #16a34a; }
        .audit-ringkas__judul { font-size: .9375rem; font-weight: 600; color: #1f2a44; margin-bottom: .1rem; }
        .audit-ringkas__desc { font-size: .8125rem; color: #6b7280; margin: 0; }
        .audit-section { border: 1px solid #e3e6ea; border-radius: .5rem; background: #fff; height: 100%; }
        .audit-section__head { padding: .85rem 1.1rem; border-bottom: 1px solid #eef0f3; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
        .audit-section__title { font-size: .9375rem; font-weight: 600; color: #1f2a44; margin: 0; }
        .audit-kosong { padding: 1.75rem 1rem; text-align: center; color: #8a94a6; font-size: .8125rem; }
        .audit-table td, .audit-table th { vertical-align: middle; }
        @media (max-width: 575.98px) { .audit-aksi .btn { flex: 1 1 auto; } }
    </style>

    @component('components.breadcrumb') @slot('li_1') Tahfidz @endslot @slot('li_2') Audit @endslot @slot('title') Audit Akhir Tahfidz @endslot @endcomponent

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="santri-stat__label" style="font-size:.6875rem;letter-spacing:.06em;text-transform:uppercase;color:#8a94a6;">Tahun ajaran</div>
            <div class="fw-semibold" style="color:#1f2a44;">{{ $academicYear?->name ?? '—' }}@if($academicYear?->semester) · {{ ucfirst($academicYear->semester) }}@endif</div>
        </div>
        <div class="d-flex flex-wrap gap-2 audit-aksi">
            @if($stats['pending'] > 0)
                <button type="button" class="btn btn-outline-primary auto-verify-pending"><i class="ri-check-double-line me-1"></i>Verifikasi otomatis ({{ $stats['pending'] }})</button>
            @endif
            <a href="{{ route('user.tahfidz.audit.index', array_merge(request()->query(), ['userId'=>$userId,'export'=>1])) }}" class="btn btn-light border"><i class="ri-download-2-line me-1"></i>Ekspor Excel</a>
        </div>
    </div>

    <div class="audit-ringkas {{ $adaTemuan ? 'audit-ringkas--temuan' : 'audit-ringkas--bersih' }} mb-3">
        <i class="ri-shield-check-line fs-5" style="color: {{ $adaTemuan ? '#b45309' : '#15803d' }};"></i>
        <div>
            <div class="audit-ringkas__judul">{{ $adaTemuan ? $stats['total_issues'].' temuan perlu ditindaklanjuti' : 'Tidak ada temuan audit' }}</div>
            <p class="audit-ringkas__desc">{{ $adaTemuan ? 'Periksa daftar di bawah, lalu buka halaman terkait untuk memperbaikinya.' : 'Seluruh setoran, progres, target, dan syahadah pada periode ini tercatat lengkap.' }}</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach($kelompok as [$label, $nilai, $catatan])
            <div class="col-xl-3 col-md-6">
                <div class="audit-stat">
                    <div class="audit-stat__label">{{ $label }}</div>
                    <div class="audit-stat__value {{ $nilai > 0 ? 'audit-stat__value--temuan' : 'audit-stat__value--bersih' }}">{{ number_format($nilai) }}</div>
                    <div class="audit-stat__note">{{ $catatan }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="audit-section mb-3">
        <div class="audit-section__head">
            <h6 class="audit-section__title">Setoran pending lebih dari 7 hari</h6>
            <a href="{{ route('user.tahfidz.setoran.index', ['userId'=>$userId,'verification'=>'pending']) }}" class="btn btn-sm btn-outline-primary">Buka verifikasi</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 audit-table">
                <thead class="table-light"><tr><th>Tanggal</th><th>Santri</th><th>Halaqah</th><th class="text-end">Nilai</th></tr></thead>
                <tbody>
                    @forelse($pendingOld as $setoran)
                        <tr><td>{{ $setoran->setoran_date?->format('d/m/Y') }}</td><td>{{ $setoran->student?->name }}</td><td>{{ $setoran->group?->name ?? 'Tanpa halaqah' }}</td><td class="text-end">{{ $setoran->nilai_setoran ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="audit-kosong">Tidak ada setoran pending lama.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach(array_slice($daftar, 0, 2) as [$judul, $baris, $kolomLink, $kosong, $route, $parameter, $ikon])
            <div class="col-lg-6">
                <div class="audit-section">
                    <div class="audit-section__head"><h6 class="audit-section__title">{{ $judul }}</h6><span class="badge bg-light text-dark border">{{ $baris->count() }}</span></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 audit-table">
                            <thead class="table-light"><tr><th>Santri</th><th>Halaqah</th><th class="text-end">Aksi</th></tr></thead>
                            <tbody>
                                @forelse($baris as $item)
                                    <tr>
                                        <td>{{ $item->student?->name }}</td>
                                        <td>{{ $item->group?->name ?? 'Tanpa halaqah' }}</td>
                                        <td class="text-end"><a href="{{ route($route, ['userId'=>$userId,'studentId'=>$item->student_id]) }}" class="btn btn-sm btn-outline-primary" title="Buka detail santri"><i class="ri-eye-line"></i></a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="audit-kosong">{{ $kosong }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        @foreach(array_slice($daftar, 2) as [$judul, $baris, $kolomLink, $kosong, $route, $parameter, $ikon])
            <div class="col-lg-6">
                <div class="audit-section">
                    <div class="audit-section__head"><h6 class="audit-section__title">{{ $judul }}</h6><span class="badge bg-light text-dark border">{{ $baris->count() }}</span></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 audit-table">
                            <thead class="table-light"><tr><th>Santri</th><th>Halaqah</th><th class="text-end">Aksi</th></tr></thead>
                            <tbody>
                                @forelse($baris as $item)
                                    <tr>
                                        <td>{{ $item->student?->name }}</td>
                                        <td>{{ $item->group?->name ?? 'Tanpa halaqah' }}</td>
                                        <td class="text-end">
                                            @if($route === 'user.tahfidz.halaqah.show')
                                                <a href="{{ route($route, ['userId'=>$userId,'id'=>$item->{$kolomLink}]) }}" class="btn btn-sm btn-outline-primary" title="Buka halaqah"><i class="ri-add-line"></i></a>
                                            @else
                                                <a href="{{ route($route, ['userId'=>$userId,'student_id'=>$item->{$kolomLink}]) }}" class="btn btn-sm btn-outline-primary" title="Buka {{ $judul }}"><i class="ri-calendar-check-line"></i></a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="audit-kosong">{{ $kosong }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="audit-section">
                <div class="audit-section__head"><h6 class="audit-section__title">Nilai tasmi’ belum bersyahadah</h6><span class="badge bg-light text-dark border">{{ $tasmiWithoutCertificate->count() }}</span></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 audit-table">
                        <thead class="table-light"><tr><th>Santri</th><th>Sesi</th><th>Nilai</th><th class="text-end">Aksi</th></tr></thead>
                        <tbody>
                            @forelse($tasmiWithoutCertificate as $participant)
                                <tr><td>{{ $participant->student?->name }}</td><td>{{ $participant->session?->session_name }}</td><td>{{ $participant->score?->nilai_akhir !== null ? number_format((float) $participant->score->nilai_akhir, 2) : '—' }}</td><td class="text-end"><a href="{{ route('user.tahfidz.tasmi.show', ['userId'=>$userId,'id'=>$participant->tasmian_session_id]) }}" class="btn btn-sm btn-outline-primary" title="Buka sesi tasmi’"><i class="ri-eye-line"></i></a></td></tr>
                            @empty
                                <tr><td colspan="4" class="audit-kosong">Semua nilai tasmi’ sudah bersyahadah.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="audit-section">
                <div class="audit-section__head">
                    <h6 class="audit-section__title">Syahadah belum lengkap</h6>
                    <a href="{{ route('user.tahfidz.tasmi.certificate.audit', ['userId'=>$userId]) }}" class="btn btn-sm btn-outline-primary">Audit detail</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 audit-table">
                        <thead class="table-light"><tr><th>Santri</th><th>Nomor</th><th>Nilai</th><th class="text-end">Aksi</th></tr></thead>
                        <tbody>
                            @forelse($certificateIssues as $certificate)
                                <tr><td>{{ $certificate->student?->name }}</td><td class="small">{{ $certificate->certificate_number ?: '—' }}</td><td>{{ $certificate->nilai_akhir !== null ? number_format((float) $certificate->nilai_akhir, 2) : '—' }}</td><td class="text-end"><a href="{{ route('user.tahfidz.tasmi.certificate.print', ['userId'=>$userId,'certificateId'=>$certificate->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cetak syahadah"><i class="ri-printer-line"></i></a></td></tr>
                            @empty
                                <tr><td colspan="4" class="audit-kosong">Tidak ada syahadah bermasalah.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if($stats['pending'] > 0)
        <form id="autoVerifyPendingForm" method="POST" action="{{ route('user.tahfidz.audit.auto-verify', ['userId'=>$userId]) }}" class="d-none">@csrf</form>
        <x-modal-confirm id="autoVerifyPendingModal" title="Verifikasi Otomatis?" message="Semua setoran pending pada akses Anda akan diverifikasi otomatis dan progres juz dihitung ulang." submit-label="Ya, Verifikasi" submit-icon="ri-check-double-line" submit-class="btn-warning" form-id="autoVerifyPendingForm" />
    @endif
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.auto-verify-pending').forEach(function (button) {
            button.addEventListener('click', function () {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('autoVerifyPendingModal')).show();
            });
        });
    });
</script>
@endpush

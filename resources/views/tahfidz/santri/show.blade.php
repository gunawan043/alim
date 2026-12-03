@extends('layouts.master')
@section('title', 'Detail Tahfidz — '.$student->name)
@section('content')
    @php $userId = $userId ?? auth()->id(); @endphp
    @include('tahfidz._styles')
    @component('components.breadcrumb') @slot('li_1') Tahfidz @endslot @slot('li_2') Detail Santri @endslot @slot('title') {{ $student->name }} @endslot @endcomponent

    @if($errors->any())<div class="alert alert-danger"><strong>Periksa data tindak lanjut.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @php
        $kelas = $student->currentClassHistory?->studyGroup?->name ?? $member->group?->studyGroup?->name ?? '—';
        $inisial = collect(explode(' ', trim($student->name)))->filter()->take(2)
            ->map(fn ($kata) => mb_strtoupper(mb_substr($kata, 0, 1)))->implode('');
        // Ambang sama dengan layanan analisis: >=60 kritis, >=35 waspada, sisanya aman.
        $skorRisiko = (int) $analysis['risk_score'];
        $risikoWarna = $skorRisiko >= 60 ? 'danger' : ($skorRisiko >= 35 ? 'warning' : 'success');
        $risiko = $analysis['risk_label'];
    @endphp

    <style>
        .santri-hero { border: 1px solid #e3e6ea; border-radius: .5rem; background: #fff; overflow: hidden; }
        .santri-hero__bar { height: 3px; background: var(--alim-navy, #00416c); }
        .santri-hero__avatar { width: 52px; height: 52px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #00416c; color: #fff; font-size: 1.05rem; font-weight: 600; letter-spacing: .02em; flex-shrink: 0; }
        .santri-hero__meta { display: flex; flex-wrap: wrap; gap: .35rem 1rem; font-size: .8125rem; color: #6b7280; }
        .santri-hero__meta span { display: inline-flex; align-items: center; gap: .3rem; }
        .santri-stat { border: 1px solid #e3e6ea; border-radius: .5rem; background: #fff; padding: 1rem 1.1rem; height: 100%; }
        .santri-stat__label { font-size: .6875rem; letter-spacing: .06em; text-transform: uppercase; color: #8a94a6; margin-bottom: .25rem; }
        .santri-stat__value { font-size: 1.5rem; font-weight: 600; color: #1f2a44; line-height: 1.2; }
        .santri-stat__note { font-size: .75rem; color: #8a94a6; margin-top: .15rem; }
        .santri-section { border: 1px solid #e3e6ea; border-radius: .5rem; background: #fff; }
        .santri-section__head { padding: .85rem 1.1rem; border-bottom: 1px solid #eef0f3; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
        .santri-section__title { font-size: .9375rem; font-weight: 600; color: #1f2a44; margin: 0; }
        .santri-section__desc { font-size: .75rem; color: #8a94a6; margin: .1rem 0 0; }
        .santri-find { font-size: .8125rem; color: #5b6472; display: flex; gap: .45rem; align-items: flex-start; margin-bottom: .35rem; }
        .santri-find::before { content: ""; width: 5px; height: 5px; border-radius: 50%; background: var(--alim-gold, #ffae01); margin-top: .45rem; flex-shrink: 0; }
        .santri-find--kosong::before { background: #16a34a; }
        .santri-juz { display: flex; flex-wrap: wrap; gap: .4rem; }
        .santri-juz__item { border: 1px solid #e3e6ea; border-radius: .375rem; padding: .3rem .55rem; font-size: .75rem; color: #5b6472; }
        .santri-juz__item--tuntas { border-color: #bbf7d0; background: #f0fdf4; color: #15803d; }
        .santri-kosong { padding: 2rem 1rem; text-align: center; color: #8a94a6; font-size: .8125rem; }
        @media (max-width: 575.98px) {
            .santri-hero__actions .btn { flex: 1 1 auto; }
        }
    </style>

    <div class="santri-hero mb-3">
        <div class="santri-hero__bar"></div>
        <div class="p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-start gap-3">
                <div class="santri-hero__avatar">{{ $inisial ?: 'S' }}</div>
                <div class="flex-grow-1 min-w-0">
                    <h5 class="mb-1 fw-semibold" style="color:#1f2a44;">{{ $student->name }}</h5>
                    <div class="santri-hero__meta">
                        <span><i class="ri-hashtag"></i>{{ $student->nis ?? '—' }}</span>
                        <span><i class="ri-graduation-cap-line"></i>{{ $kelas }}</span>
                        <span><i class="ri-building-line"></i>{{ $student->school?->name ?? '—' }}</span>
                        <span><i class="ri-team-line"></i>Halaqah {{ $member->group?->name ?? '—' }}</span>
                        <span><i class="ri-user-line"></i>{{ $member->group?->teacher?->name ?? 'Belum ada guru' }}</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 santri-hero__actions">
                    <a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId,'student_id'=>$student->id]) }}" class="btn btn-primary"><i class="ri-add-line me-1"></i>Input Hafalan</a>
                    <a href="{{ url()->previous() }}" class="btn btn-light border">Kembali</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach([
            ['Setoran', $stats['setoran'], $stats['verified'].' terverifikasi'],
            ['Juz selesai', $stats['juz'], 'Ziyadah dan tasmi’'],
            ['Rata nilai', $stats['average'] !== null ? number_format((float) $stats['average'], 2) : '—', 'Setoran terverifikasi'],
            ['Capaian target', $stats['target'] !== null ? number_format((float) $stats['target'], 1).'%' : '—', $stats['certificates'].' syahadah'],
        ] as [$label, $nilai, $catatan])
            <div class="col-xl-3 col-md-6">
                <div class="santri-stat">
                    <div class="santri-stat__label">{{ $label }}</div>
                    <div class="santri-stat__value">{{ $nilai }}</div>
                    <div class="santri-stat__note">{{ $catatan }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="santri-section mb-3">
        <div class="santri-section__head">
            <div>
                <h6 class="santri-section__title">Analisis risiko hafalan</h6>
                <p class="santri-section__desc">Dihitung dari frekuensi setoran, tren nilai, target, dan mutaba’ah.</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-{{ $risikoWarna }}-subtle text-{{ $risikoWarna }}">{{ $risiko }} · {{ $analysis['risk_score'] }}/100</span>
                <button type="button" class="btn btn-primary btn-sm" onclick="openInterventionModal()"><i class="ri-add-line me-1"></i>Buat tindak lanjut</button>
            </div>
        </div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-6 col-md-3"><div class="santri-stat"><div class="santri-stat__label">Setoran 7 / 30 hari</div><div class="santri-stat__value">{{ $analysis['count_7'] }} / {{ $analysis['count_30'] }}</div><div class="santri-stat__note">Terakhir {{ $analysis['days_since_last'] !== null ? $analysis['days_since_last'].' hari lalu' : 'belum ada' }}</div></div></div>
                <div class="col-6 col-md-3"><div class="santri-stat"><div class="santri-stat__label">Rata-rata nilai</div><div class="santri-stat__value">{{ $analysis['average'] !== null ? number_format($analysis['average'], 2) : '—' }}</div><div class="santri-stat__note">{{ $analysis['low_scores'] }} nilai &lt; 70 · {{ $analysis['repeat_count'] }} ulang</div></div></div>
                <div class="col-6 col-md-3"><div class="santri-stat"><div class="santri-stat__label">Capaian target</div><div class="santri-stat__value">{{ $analysis['target_percent'] !== null ? number_format($analysis['target_percent'], 1).'%' : '—' }}</div><div class="santri-stat__note">{{ $analysis['juz_completed'] }} juz selesai</div></div></div>
                <div class="col-6 col-md-3"><div class="santri-stat"><div class="santri-stat__label">Mutaba’ah</div><div class="santri-stat__value">{{ $analysis['last_mutabaah'] ? \Carbon\Carbon::parse($analysis['last_mutabaah'])->format('d/m/Y') : '—' }}</div><div class="santri-stat__note">{{ $analysis['mutabaah_days'] !== null ? $analysis['mutabaah_days'].' hari lalu' : 'belum ada' }}</div></div></div>
            </div>
            <div class="row g-3 mt-2">
                <div class="col-lg-6">
                    <div class="fw-semibold small mb-2" style="color:#1f2a44;">Temuan</div>
                    @forelse($analysis['reasons'] as $reason)
                        <div class="santri-find">{{ $reason }}</div>
                    @empty
                        <div class="santri-find santri-find--kosong">Tidak ada temuan risiko.</div>
                    @endforelse
                </div>
                <div class="col-lg-6">
                    <div class="fw-semibold small mb-2" style="color:#1f2a44;">Saran tindakan</div>
                    @foreach($analysis['recommendations'] as $recommendation)
                        <div class="santri-find">{{ $recommendation }}</div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="santri-section mb-3">
        <div class="santri-section__head"><h6 class="santri-section__title">Tindak lanjut</h6><span class="badge bg-primary-subtle text-primary">{{ $interventions->where('status','open')->count() }} berjalan</span></div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Jenis</th><th>Catatan</th><th>Batas</th><th>Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
            @forelse($interventions as $intervention)
                <tr><td>{{ $intervention->type_label }}<div class="text-muted small">{{ $intervention->assignedTo?->name }}</div></td><td class="small">{{ \Illuminate\Support\Str::limit($intervention->notes, 90) }}</td><td>{{ $intervention->due_date?->format('d/m/Y') ?? '—' }}</td><td><span class="badge {{ $intervention->status==='open' ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success' }}">{{ $intervention->status_label }}</span></td><td class="text-end">@if($intervention->status==='open')<form method="POST" action="{{ route('user.tahfidz.interventions.complete', ['userId'=>$userId,'interventionId'=>$intervention->id]) }}">@csrf<button class="btn btn-sm btn-outline-success" title="Tandai selesai"><i class="ri-check-line"></i></button></form>@endif</td></tr>
            @empty<tr><td colspan="5" class="text-center text-muted py-3">Belum ada tindak lanjut.</td></tr>@endforelse
        </tbody></table></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="santri-section h-100">
                <div class="santri-section__head"><h6 class="santri-section__title">Progres juz</h6></div>
                <div class="card-body">
                    @if($progress->isNotEmpty())
                        <div class="santri-juz">
                            @foreach($progress as $row)
                                <span class="santri-juz__item {{ in_array($row->status, ['selesai_ziyadah','sudah_tasmi'], true) ? 'santri-juz__item--tuntas' : '' }}" title="{{ $row->halaman_completed }}/{{ $row->total_halaman_juz }} halaman">Juz {{ $row->juz_number }} · {{ number_format((float) $row->percentage, 0) }}%</span>
                            @endforeach
                        </div>
                    @else
                        <div class="santri-kosong">Belum ada progres juz.</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="santri-section h-100">
                <div class="santri-section__head"><h6 class="santri-section__title">Target terakhir</h6></div>
                <div class="card-body">
                    @if($targets->isNotEmpty())
                        @php $target = $targets->last(); @endphp
                        <div class="row g-2">
                            <div class="col-6"><div class="text-muted small">Semester</div><div class="fw-semibold">{{ ucfirst($target->semester) }} · Bulan {{ $target->target_bulan }}</div></div>
                            <div class="col-6"><div class="text-muted small">Juz</div><div class="fw-semibold">{{ $target->juz_start ?? '—' }}{{ $target->juz_end ? '–'.$target->juz_end : '' }}</div></div>
                            <div class="col-6"><div class="text-muted small">Halaman</div><div class="fw-semibold">{{ $target->target_halaman ?? '—' }}</div></div>
                            <div class="col-6"><div class="text-muted small">Hadits</div><div class="fw-semibold">{{ $target->target_hadits ?? 0 }}</div></div>
                        </div>
                    @else
                        <div class="santri-kosong">Target belum diatur.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="santri-section mb-3">
        <div class="santri-section__head"><h6 class="santri-section__title">Riwayat setoran</h6><span class="badge bg-primary-subtle text-primary">{{ $history->count() }}</span></div>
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
                                    <a href="{{ route('user.tahfidz.input.index', ['userId'=>$userId,'student_id'=>$setoran->student_id ?? $selected->id ?? '', 'edit'=>$setoran->id]) }}" class="btn btn-sm btn-outline-warning" title="Edit setoran"><i class="ri-edit-line"></i></a>
                                @else
                                    <span class="text-muted small">Terkunci</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">Belum ada setoran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="santri-section h-100">
                <div class="santri-section__head"><h6 class="santri-section__title">Mutaba’ah terakhir</h6></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Tanggal</th><th class="text-center">Tilawah</th><th class="text-center">Tikror</th><th>Catatan</th></tr></thead><tbody>
                    @forelse($mutabaah as $record)
                        <tr><td>{{ $record->record_date?->format('d/m/Y') }}</td><td class="text-center">{{ $record->tilawah_halaman }}</td><td class="text-center">{{ $record->tikror_mandiri_halaman }}</td><td class="small text-muted">{{ \Illuminate\Support\Str::limit($record->catatan_musyrif, 60) }}</td></tr>
                    @empty<tr><td colspan="4" class="text-center text-muted py-3">Belum ada mutaba’ah.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="santri-section h-100">
                <div class="santri-section__head"><h6 class="santri-section__title">Tasmi’ dan syahadah</h6></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Sesi</th><th class="text-center">Nilai</th><th>Predikat</th><th>Syahadah</th></tr></thead><tbody>
                    @forelse($tasmi as $participant)
                        <tr><td>{{ $participant->session?->session_name }}</td><td class="text-center">{{ $participant->score?->nilai_akhir !== null ? number_format((float) $participant->score->nilai_akhir, 2) : '—' }}</td><td>{{ $participant->score?->predikat_label ?? '—' }}</td><td>@if($participant->certificate)<a href="{{ route('user.tahfidz.tasmi.certificate.print', ['userId'=>$userId,'certificateId'=>$participant->certificate->id]) }}" target="_blank" class="small">{{ $participant->certificate->certificate_number }}</a>@else<span class="text-muted small">Belum</span>@endif</td></tr>
                    @empty<tr><td colspan="4" class="text-center text-muted py-3">Belum ada tasmi’.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="interventionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('user.tahfidz.santri.interventions.store', ['userId'=>$userId,'studentId'=>$student->id]) }}">
                    @csrf
                    <div class="modal-header bg-primary-subtle"><h5 class="modal-title"><i class="ri-task-line me-1"></i>Buat Tindak Lanjut</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Jenis Tindakan <span class="text-danger">*</span></label><select name="type" class="form-select" required>@foreach(['bimbingan_tambahan'=>'Bimbingan Tambahan','panggilan_wali'=>'Panggilan Wali','target_ulang'=>'Penyesuaian Target','motivasi'=>'Motivasi','lainnya'=>'Lainnya'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        <div class="mb-3"><label class="form-label">Batas Waktu</label><input type="date" name="due_date" class="form-control"></div>
                        <div><label class="form-label">Catatan / Rencana</label><textarea name="notes" rows="4" class="form-control" placeholder="Contoh: hubungi wali, jadwalkan tikror 3x sepekan..."></textarea></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary"><i class="ri-save-line me-1"></i>Simpan Tindak Lanjut</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    function openInterventionModal() {
        if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('interventionModal')).show();
    }
    document.addEventListener('DOMContentLoaded', function () {
        @if($errors->any())
            openInterventionModal();
        @endif
    });
</script>
@endpush

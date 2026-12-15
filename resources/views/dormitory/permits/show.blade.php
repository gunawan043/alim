@extends('layouts.master')
@section('title') Detail Izin @endsection

@section('css')
    <link href="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" type="text/css" />
    <style>
        /* ── Detail izin — mengikuti bahasa visual halaqah (Hero + stat + section) ── */
        .iz-hero { border-left: 4px solid var(--bs-primary); }
        .iz-hero .iz-meta { display: flex; flex-wrap: wrap; gap: .35rem .9rem; }
        .iz-hero .iz-meta span { display: inline-flex; align-items: center; gap: .3rem; color: var(--bs-secondary-color); font-size: .8125rem; }
        .iz-hero .iz-meta strong { color: var(--bs-emphasis-color); font-weight: 600; }
        .iz-stat { border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .75rem .9rem; height: 100%; background: var(--bs-body-bg); }
        .iz-stat .iz-stat-label { font-size: .6875rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); font-weight: 600; }
        .iz-stat .iz-stat-value { font-size: 1rem; font-weight: 700; line-height: 1.3; }
        .iz-stat .iz-stat-note { font-size: .7rem; color: var(--bs-secondary-color); }
        .iz-help { font-size: .8125rem; color: var(--bs-secondary-color); margin: .15rem 0 0; }
        .iz-section { display: flex; align-items: flex-start; gap: .6rem; }
        .iz-section .iz-section-icon { flex: 0 0 auto; width: 2.1rem; height: 2.1rem; border-radius: .5rem; display: flex; align-items: center; justify-content: center; background: var(--bs-primary-bg-subtle); color: var(--bs-primary); }
        .iz-toolbar { display: flex; flex-wrap: wrap; gap: .5rem; }
        .iz-toolbar .btn { white-space: nowrap; }

        /* Baris label–nilai */
        .iz-dl { margin: 0; }
        .iz-dl .iz-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: .625rem 0; border-bottom: 1px dashed var(--bs-border-color); font-size: .875rem; }
        .iz-dl .iz-row:last-child { border-bottom: 0; }
        .iz-dl dt { font-weight: 500; color: var(--bs-secondary-color); display: inline-flex; align-items: center; gap: .4rem; margin: 0; flex-shrink: 0; }
        .iz-dl dd { margin: 0; text-align: right; font-weight: 500; color: var(--bs-emphasis-color); }
        .iz-dl dd .is-empty { color: var(--bs-tertiary-color); font-weight: 400; }

        /* Timeline vertikal */
        .iz-timeline { list-style: none; padding: 0; margin: 0; }
        .iz-timeline .iz-step { position: relative; display: flex; gap: .75rem; padding-bottom: 1rem; }
        .iz-timeline .iz-step:last-child { padding-bottom: 0; }
        .iz-timeline .iz-step::before { content: ''; position: absolute; left: 15px; top: 32px; bottom: 0; width: 1.5px; background: var(--bs-border-color); }
        .iz-timeline .iz-step:last-child::before { display: none; }
        .iz-timeline .iz-dot { flex: 0 0 32px; width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: .9rem; z-index: 1; }
        .iz-timeline .iz-dot-pending { background: var(--bs-body-bg); border: 1.5px dashed var(--bs-border-color); color: var(--bs-tertiary-color); }
        .iz-timeline .iz-step-title { font-size: .8125rem; font-weight: 600; color: var(--bs-emphasis-color); line-height: 1.3; }
        .iz-timeline .iz-step-time { font-size: .75rem; color: var(--bs-secondary-color); white-space: nowrap; }
        .iz-timeline .iz-step-desc { font-size: .75rem; color: var(--bs-secondary-color); margin-top: .1rem; }
        .iz-timeline .iz-step.is-pending .iz-step-title { color: var(--bs-tertiary-color); font-weight: 500; }

        /* Alur status (di hero) */
        .iz-flow { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; font-size: .75rem; color: var(--bs-secondary-color); }
        .iz-flow .iz-node { display: inline-flex; align-items: center; gap: .3rem; }
        .iz-flow .iz-node .iz-node-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--bs-border-color); }
        .iz-flow .iz-node.is-done .iz-node-dot { background: var(--bs-success); }
        .iz-flow .iz-node.is-current .iz-node-dot { background: var(--bs-primary); box-shadow: 0 0 0 3px var(--bs-primary-bg-subtle); }
        .iz-flow .iz-node.is-danger .iz-node-dot { background: var(--bs-danger); }
        .iz-flow .iz-sep { width: 18px; height: 1.5px; background: var(--bs-border-color); }

        @media (max-width: 767.98px) {
            .iz-toolbar { width: 100%; }
            .iz-toolbar .btn { flex: 1 1 calc(50% - .5rem); }
            .iz-dl .iz-row { flex-direction: column; gap: .15rem; }
            .iz-dl dd { text-align: left; }
        }
    </style>
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Asrama @endslot
        @slot('li_2') <a href="{{ route('user.asrama.show', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">{{ $dormitory->name }}</a> @endslot
        @slot('li_3') <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">Perizinan</a> @endslot
        @slot('li_4') {{ $permit->student?->name ?? 'Izin' }} @endslot
        @slot('title') Detail Perizinan @endslot
    @endcomponent

    @if(session('success'))
        <x-modal-result
            id="permitResultModal"
            title="Berhasil!"
            :message="session('success')"
            primary-action-label="Selesai"
        />
    @elseif(session('error'))
        <x-modal-result
            id="permitResultModal"
            icon="https://cdn.lordicon.com/tdrtiskw.json"
            primary-color="#ffffff"
            secondary-color="#dc3545"
            title="Gagal!"
            :message="session('error')"
            primary-action-label="Tutup"
        />
    @endif

    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="ri-alert-line me-2"></i>{{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @php
        $statusConfig = [
            'pending'   => ['icon' => 'ri-time-line', 'text' => 'Menunggu Persetujuan', 'color' => 'warning', 'tone' => 'bg-warning-subtle text-warning'],
            'approved'  => ['icon' => 'ri-logout-box-r-line', 'text' => 'Belum Keluar', 'color' => 'info', 'tone' => 'bg-info-subtle text-info'],
            'picked_up' => ['icon' => 'ri-walk-line', 'text' => 'Sedang di Luar Asrama', 'color' => 'warning', 'tone' => 'bg-warning-subtle text-warning'],
            'returned'  => ['icon' => 'ri-login-box-line', 'text' => 'Sudah Kembali', 'color' => 'success', 'tone' => 'bg-success-subtle text-success'],
            'rejected'  => ['icon' => 'ri-close-circle-line', 'text' => 'Ditolak', 'color' => 'danger', 'tone' => 'bg-danger-subtle text-danger'],
            'overdue'   => ['icon' => 'ri-alert-line', 'text' => 'Melewati Jadwal', 'color' => 'danger', 'tone' => 'bg-danger-subtle text-danger'],
            'late_return' => ['icon' => 'ri-timer-line', 'text' => 'Terlambat Kembali (Dikonfirmasi)', 'color' => 'secondary', 'tone' => 'bg-purple-subtle text-purple'],
        ];
        $st = $statusConfig[$permit->status] ?? ['icon' => 'ri-file-list-line', 'text' => ucfirst((string) $permit->status), 'color' => 'secondary', 'tone' => 'bg-secondary-subtle text-secondary'];
        $isLive = in_array($permit->status, ['approved', 'overdue', 'picked_up', 'late_return']) && ! $permit->actual_return_datetime;
        $isOverdueExpected = $permit->expected_return_datetime && $permit->expected_return_datetime->isPast() && ! $permit->actual_return_datetime;

        $classHistory = $permit->student?->currentClassHistory;
        $className = null;
        if ($classHistory) {
            $className = $classHistory->studyGroup
                ? trim(($classHistory->studyGroup->gradeLevel?->name ?? '').' '.($classHistory->studyGroup->name ?? ''))
                : trim(($classHistory->gradeLevel?->name ?? '').' '.($classHistory->name ?? ''));
            $className = $className !== '' ? $className : null;
        }
    @endphp

    {{-- ── Ringkasan izin ─────────────────────────────────────────────── --}}
    <div class="card iz-hero">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div class="flex-grow-1">
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                        <h5 class="card-title mb-0">{{ $permit->student?->name ?? 'Santri Tidak Diketahui' }}</h5>
                        <span class="badge rounded-pill {{ $st['tone'] }}"><i class="{{ $st['icon'] }} me-1"></i>{{ $st['text'] }}</span>
                    </div>
                    <div class="iz-meta">
                        @if($permit->student?->nisn)
                            <span><i class="ri-article-line"></i>NISN: <strong>{{ $permit->student->nisn }}</strong></span>
                        @endif
                        <span><i class="ri-home-8-line"></i>Kamar: <strong>{{ $permit->room?->name ?? '—' }}</strong></span>
                        <span><i class="ri-graduation-cap-line"></i>Kelas: <strong>{{ $className ?? '—' }}</strong></span>
                        <span><i class="ri-list-check"></i>Jenis: <strong>{{ $permit->permit_type_text }}</strong></span>
                    </div>

                    <div class="iz-flow mt-3">
                        @php
                            $flowDots = match($permit->status) {
                                'pending'  => [['current', 'Diajukan'], ['', 'Disetujui'], ['', 'Berangkat'], ['', 'Kembali']],
                                'approved' => [['done', 'Diajukan'], ['done', 'Disetujui'], ['current', 'Belum Keluar'], ['', 'Kembali']],
                                'picked_up'=> [['done', 'Diajukan'], ['done', 'Disetujui'], ['current', 'di Luar Asrama'], ['', 'Kembali']],
                                'overdue'  => [['done', 'Diajukan'], ['done', 'Disetujui'], ['danger', 'Belum Keluar (terlambat)'], ['', 'Kembali']],
                                'late_return' => [['done', 'Diajukan'], ['done', 'Disetujui'], ['done', 'Berangkat'], ['current', 'Terlambat (dikonfirmasi)']],
                                'returned' => [['done', 'Diajukan'], ['done', 'Disetujui'], ['done', 'Berangkat'], ['done', 'Kembali']],
                                'rejected' => [['done', 'Diajukan'], ['danger', 'Ditolak']],
                                default    => [],
                            };
                        @endphp
                        @foreach($flowDots as $i => $node)
                            @if($i > 0)<span class="iz-sep"></span>@endif
                            <span class="iz-node {{ $node[0] }}"><span class="iz-node-dot"></span>{{ $node[1] }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="iz-toolbar align-self-start">
                    @if($permit->status === 'pending' && $canApprovePermit)
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#approveModal">
                            <i class="ri-check-line me-1"></i>Setujui Izin
                        </button>
                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
                            <i class="ri-close-line me-1"></i>Tolak Izin
                        </button>
                    @endif
                    @if(in_array($permit->status, ['approved', 'overdue']))
                        <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#updateStatusModal">
                            <i class="ri-edit-box-line me-1"></i>Ubah Status
                        </button>
                    @endif
                    @if($isLive)
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#returnModal">
                            <i class="ri-login-box-line me-1"></i>Catat Kedatangan
                        </button>
                    @endif
                    @if(in_array($permit->status, ['pending', 'approved', 'picked_up', 'returned', 'overdue', 'late_return']))
                        <a href="{{ route('user.asrama.permits.card', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}"
                           target="_blank" class="btn btn-outline-primary">
                            <i class="ri-printer-line me-1"></i>Cetak Kartu
                        </a>
                    @endif
                    @if(in_array($permit->status, ['pending', 'approved', 'rejected'], true) && is_null($permit->pickup_scanned_at))
                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deletePermitModal">
                            <i class="ri-delete-bin-line me-1"></i>Batalkan Izin
                        </button>
                    @endif
                    <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="btn btn-light">
                        <i class="ri-arrow-left-line me-1"></i>Daftar Izin
                    </a>
                </div>
            </div>

            <div class="row g-2 mt-3">
                <div class="col-6 col-xl-3">
                    <div class="iz-stat">
                        <div class="iz-stat-label">Tujuan</div>
                        <div class="iz-stat-value">{{ $permit->destination ?: '—' }}</div>
                        <div class="iz-stat-note">{{ $permit->purpose ?: 'Tanpa catatan keperluan' }}</div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="iz-stat">
                        <div class="iz-stat-label">Berangkat</div>
                        <div class="iz-stat-value">{{ $permit->departure_datetime ? $permit->departure_datetime->format('d/m/Y H:i') : '—' }}</div>
                        <div class="iz-stat-note">{{ $permit->departure_datetime ? $permit->departure_datetime->locale('id')->isoFormat('dddd') : 'Belum ditentukan' }}</div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="iz-stat">
                        <div class="iz-stat-label">Estimasi Kembali</div>
                        <div class="iz-stat-value {{ $isOverdueExpected ? 'text-danger' : '' }}">{{ $permit->expected_return_datetime ? $permit->expected_return_datetime->format('d/m/Y H:i') : '—' }}</div>
                        <div class="iz-stat-note {{ $isOverdueExpected ? 'text-danger' : '' }}">{{ $isOverdueExpected ? 'Melewati jadwal kembali' : ($permit->expected_return_datetime ? $permit->expected_return_datetime->locale('id')->isoFormat('dddd') : 'Belum ditentukan') }}</div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="iz-stat">
                        <div class="iz-stat-label">Kedatangan Aktual</div>
                        <div class="iz-stat-value {{ $permit->actual_return_datetime ? 'text-success' : '' }}">{{ $permit->actual_return_datetime ? $permit->actual_return_datetime->format('d/m/Y H:i') : 'Belum kembali' }}</div>
                        <div class="iz-stat-note">{{ $permit->actual_return_datetime ? 'Dicatat '.$permit->actual_return_datetime->locale('id')->isoFormat('dddd') : 'Menunggu kedatangan' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-0">
        {{-- ── Informasi izin ───────────────────────────────────────── --}}
        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div class="iz-section">
                        <div class="iz-section-icon"><i class="ri-file-text-line"></i></div>
                        <div>
                            <h6 class="card-title mb-0">Informasi Izin</h6>
                            <p class="iz-help">Data pengajuan yang dibuat wali atau petugas asrama.</p>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <dl class="iz-dl">
                        <div class="iz-row">
                            <dt><i class="ri-user-3-line"></i>Santri</dt>
                            <dd>{{ $permit->student?->name ?? '—' }}</dd>
                        </div>
                        <div class="iz-row">
                            <dt><i class="ri-home-8-line"></i>Kamar</dt>
                            <dd>{{ $permit->room?->name ?? '—' }}</dd>
                        </div>
                        <div class="iz-row">
                            <dt><i class="ri-list-check"></i>Jenis Izin</dt>
                            <dd><span class="badge bg-primary-subtle text-primary">{{ $permit->permit_type_text }}</span></dd>
                        </div>
                        <div class="iz-row">
                            <dt><i class="ri-map-pin-line"></i>Tujuan</dt>
                            <dd>{{ $permit->destination ?: '—' }}</dd>
                        </div>
                        <div class="iz-row">
                            <dt><i class="ri-edit-line"></i>Keperluan</dt>
                            <dd>{{ $permit->purpose ?: '—' }}</dd>
                        </div>
                        @if($permit->mahrom)
                        <div class="iz-row">
                            <dt><i class="ri-shield-user-line"></i>Mahrom</dt>
                            <dd>{{ $permit->mahrom->name ?? '—' }}</dd>
                        </div>
                        @endif
                        @if($permit->approval_note)
                        <div class="iz-row">
                            <dt><i class="ri-sticky-note-line"></i>Catatan Persetujuan</dt>
                            <dd>{{ $permit->approval_note }}</dd>
                        </div>
                        @endif
                        @if($permit->document_url)
                        <div class="iz-row">
                            <dt><i class="ri-attachment-2"></i>Dokumen Lampiran</dt>
                            <dd>
                                <a href="{{ asset('storage/'.$permit->document_url) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                    <i class="ri-download-line me-1"></i>Download Dokumen
                                </a>
                            </dd>
                        </div>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        {{-- ── Timeline ──────────────────────────────────────────────── --}}
        <div class="col-xl-5">
            @php
                $steps = [];

                if ($permit->created_at) {
                    $steps[] = [
                        'icon' => 'ri-file-add-line', 'tone' => 'bg-primary-subtle text-primary',
                        'label' => 'Permohonan Diajukan',
                        'date' => $permit->created_at,
                        'desc' => $permit->student?->name ? 'Oleh '.$permit->student->name : '',
                    ];
                }

                if ($permit->approved_by) {
                    $approvedDate = $permit->approved_at ?? $permit->updated_at;
                    $steps[] = [
                        'icon' => 'ri-check-double-line', 'tone' => 'bg-success-subtle text-success',
                        'label' => 'Disetujui',
                        'date' => $approvedDate,
                        'desc' => 'oleh '.($permit->approvedBy?->name ?? 'Admin'),
                    ];
                } elseif ($permit->status === 'rejected') {
                    $steps[] = [
                        'icon' => 'ri-close-circle-line', 'tone' => 'bg-danger-subtle text-danger',
                        'label' => 'Ditolak',
                        'date' => $permit->updated_at,
                        'desc' => $permit->approval_note ?: '',
                    ];
                }

                $pickerName = $permit->pickup_details['picker_name'] ?? $permit->companion_name;
                $pickerRelation = $permit->pickup_details['picker_relation'] ?? $permit->companion_relation;

                if ($permit->pickup_scanned_at) {
                    $descParts = [];
                    if ($pickerName) {
                        $descParts[] = 'Penjemput: '.$pickerName.($pickerRelation ? ' ('.ucfirst($pickerRelation).')' : '');
                    }
                    if ($permit->pickup_scanned_by) {
                        $descParts[] = 'oleh '.(\App\Models\User::find($permit->pickup_scanned_by)?->name ?? 'Scanner');
                    } else {
                        $descParts[] = 'via QR Publik';
                    }
                    $steps[] = [
                        'icon' => 'ri-logout-box-r-line', 'tone' => 'bg-info-subtle text-info',
                        'label' => 'Berangkat',
                        'date' => $permit->pickup_scanned_at,
                        'desc' => implode(' · ', $descParts),
                    ];
                } elseif ($permit->scanned_at) {
                    $steps[] = [
                        'icon' => 'ri-qr-scan-2-line', 'tone' => 'bg-info-subtle text-info',
                        'label' => 'Berangkat (QR)',
                        'date' => $permit->scanned_at,
                        'desc' => 'via QR Publik',
                    ];
                }

                if ($permit->return_scanned_at) {
                    $steps[] = [
                        'icon' => 'ri-login-box-line', 'tone' => 'bg-success-subtle text-success',
                        'label' => 'Kedatangan',
                        'date' => $permit->return_scanned_at,
                        'desc' => $permit->return_scanned_by ? 'oleh '.(\App\Models\User::find($permit->return_scanned_by)?->name ?? 'Scanner') : 'via QR Publik',
                    ];
                } elseif ($permit->actual_return_datetime) {
                    $steps[] = [
                        'icon' => 'ri-login-box-line', 'tone' => 'bg-success-subtle text-success',
                        'label' => 'Kedatangan',
                        'date' => $permit->actual_return_datetime,
                        'desc' => 'dicatat manual',
                    ];
                }

                $waitingLabel = match($permit->status) {
                    'pending' => 'Menunggu persetujuan Kepala/Wakil Asrama',
                    'approved', 'overdue' => 'Menunggu keberangkatan',
                    'picked_up' => 'Menunggu kedatangan kembali',
                    'late_return' => 'Terlambat kembali — dikonfirmasi (tidak dikenai sanksi poin)',
                    default => null,
                };
            @endphp

            <div class="card h-100">
                <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div class="iz-section">
                        <div class="iz-section-icon"><i class="ri-timeline-line"></i></div>
                        <div>
                            <h6 class="card-title mb-0">Timeline Perizinan</h6>
                            <p class="iz-help">Perjalanan izin dari pengajuan sampai kembali ke asrama.</p>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <ol class="iz-timeline">
                        @forelse($steps as $step)
                            <li class="iz-step">
                                <span class="iz-dot {{ $step['tone'] }}"><i class="{{ $step['icon'] }}"></i></span>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <span class="iz-step-title">{{ $step['label'] }}</span>
                                        <span class="iz-step-time">{{ $step['date']?->format('d/m/Y H:i') }}</span>
                                    </div>
                                    @if($step['desc'])
                                        <div class="iz-step-desc">{{ $step['desc'] }}</div>
                                    @endif
                                </div>
                            </li>
                        @empty
                            <li class="text-muted small py-2">Belum ada aktivitas.</li>
                        @endforelse
                        @if($waitingLabel)
                            <li class="iz-step is-pending">
                                <span class="iz-dot iz-dot-pending"><i class="ri-time-line"></i></span>
                                <div class="flex-grow-1">
                                    <span class="iz-step-title">{{ $waitingLabel }}</span>
                                </div>
                            </li>
                        @endif
                    </ol>

                    @if($isLive)
                        <div class="alert alert-danger py-2 px-3 mt-3 mb-0 small">
                            <i class="ri-error-warning-line me-1"></i>
                            Santri masih dalam status pulang dan belum mencatat kedatangan.
                            Estimasi kembali: <strong>{{ $permit->expected_return_datetime ? $permit->expected_return_datetime->format('d/m/Y H:i') : '—' }}</strong>.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ── Penjemput & kartu ─────────────────────────────────────────── --}}
    @php
        $hasRencana = $permit->companion_name || $permit->companion_relation || $permit->companion_phone;
        $hasScan = ! empty($pickerName) || ! empty($pickerRelation);
        $showCardCard = in_array($permit->status, ['pending', 'approved', 'picked_up', 'returned', 'overdue', 'late_return']) || ($canAuthorizePickup && ! in_array($permit->status, ['returned', 'rejected'], true));
    @endphp
    @if($hasRencana || $hasScan || $showCardCard)
    <div class="row g-3 mt-0">
        <div class="col-xl-7">
            @if($hasRencana || $hasScan)
                <div class="card h-100">
                    <div class="card-header border-bottom-dashed d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div class="iz-section">
                            <div class="iz-section-icon"><i class="ri-user-heart-line"></i></div>
                            <div>
                                <h6 class="card-title mb-0">Data Penjemput</h6>
                                <p class="iz-help">Rencana dari wali dibandingkan dengan data aktual saat penjemputan.</p>
                            </div>
                        </div>
                        @if($hasScan)
                            <span class="badge bg-success-subtle text-success"><i class="ri-checkbox-circle-line me-1"></i>Aktual Tercatat</span>
                        @else
                            <span class="badge bg-warning-subtle text-warning"><i class="ri-time-line me-1"></i>Menunggu Penjemput</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            @if($hasRencana)
                                <div class="col-md-6">
                                    <div class="iz-stat-label text-muted mb-2"><i class="ri-file-text-line me-1"></i>Rencana (dari Wali)</div>
                                    <dl class="iz-dl">
                                        <div class="iz-row">
                                            <dt><i class="ri-user-3-line"></i>Nama</dt>
                                            <dd>
                                                {{ $permit->companion_name ?? '—' }}
                                                @if($pickerName && $pickerName !== $permit->companion_name)
                                                    <span class="badge bg-warning-subtle text-warning ms-1">berbeda</span>
                                                @endif
                                            </dd>
                                        </div>
                                        <div class="iz-row">
                                            <dt><i class="ri-group-line"></i>Hubungan</dt>
                                            <dd>{{ $permit->companion_relation ? ucfirst($permit->companion_relation) : '—' }} @if($permit->companion_is_mahrom)<span class="badge bg-dark-subtle text-body ms-1"><i class="ri-shield-check-line me-1"></i>Mahrom</span>@endif</dd>
                                        </div>
                                        <div class="iz-row">
                                            <dt><i class="ri-phone-line"></i>Telepon</dt>
                                            <dd>
                                                @if($permit->companion_phone)
                                                    <a href="tel:{{ $permit->companion_phone }}" class="text-decoration-none text-body">{{ $permit->companion_phone }}</a>
                                                @else
                                                    —
                                                @endif
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                            @endif

                            @if($hasScan)
                                <div class="col-md-6">
                                    <div class="iz-stat-label text-success mb-2"><i class="ri-user-star-line me-1"></i>Aktual saat penjemputan</div>
                                    <dl class="iz-dl">
                                        <div class="iz-row">
                                            <dt><i class="ri-user-3-line"></i>Nama</dt>
                                            <dd>{{ $pickerName ?? '—' }}</dd>
                                        </div>
                                        <div class="iz-row">
                                            <dt><i class="ri-group-line"></i>Hubungan</dt>
                                            <dd>{{ $pickerRelation ? ucfirst($pickerRelation) : '—' }}</dd>
                                        </div>
                                        <div class="iz-row">
                                            <dt><i class="ri-time-line"></i>Waktu</dt>
                                            <dd>
                                                {{ $permit->pickup_scanned_at ? $permit->pickup_scanned_at->format('d/m/Y H:i') : '—' }}
                                                @if($permit->pickup_scanned_by)
                                                    <span class="text-muted fw-normal">· oleh {{ \App\Models\User::find($permit->pickup_scanned_by)?->name ?? 'Scanner' }}</span>
                                                @endif
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                            @endif
                        </div>

                        @if($permit->pickup_authorization_status)
                            <div class="border-top pt-3 mt-3">
                                @if($permit->pickup_authorization_status === 'approved')
                                    <div class="alert alert-success py-2 mb-0 small">
                                        <i class="ri-shield-check-line me-1"></i>
                                        Penjemput terverifikasi
                                        @if($permit->pickup_authorized_at) · {{ $permit->pickup_authorized_at->format('d/m/Y H:i') }} @endif
                                    </div>
                                @elseif($permit->pickup_authorization_status === 'rejected')
                                    <div class="alert alert-danger py-2 mb-0 small">
                                        <i class="ri-close-circle-line me-1"></i>
                                        Penjemput ditolak. QR lama sudah dicabut.
                                    </div>
                                @else
                                    <div class="alert alert-warning py-2 small">
                                        <i class="ri-shield-user-line me-1"></i>
                                        <strong>Penjemput di luar daftar mahrom.</strong>
                                        Scan keluar diblokir sampai diverifikasi Kepala/Wakil Asrama.
                                    </div>
                                    @if($canAuthorizePickup)
                                        <form method="POST" action="{{ route('user.asrama.permits.pickup-authorization', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}">
                                            @csrf
                                            <label for="pickup_authorization_note" class="form-label small fw-semibold">Catatan verifikasi</label>
                                            <textarea name="pickup_authorization_note" id="pickup_authorization_note" class="form-control form-control-sm mb-2" rows="2" placeholder="Contoh: sudah dikonfirmasi ke orang tua via telepon"></textarea>
                                            <div class="d-flex gap-2">
                                                <button type="submit" name="pickup_authorization_status" value="approved" class="btn btn-sm btn-success">
                                                    <i class="ri-check-line me-1"></i> Setujui
                                                </button>
                                                <button type="submit" name="pickup_authorization_status" value="rejected" class="btn btn-sm btn-outline-danger">
                                                    <i class="ri-close-line me-1"></i> Tolak
                                                </button>
                                            </div>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-xl-5">
            @if($showCardCard)
                <div class="card h-100">
                    <div class="card-header border-bottom-dashed">
                        <div class="iz-section">
                            <div class="iz-section-icon"><i class="ri-qr-code-line"></i></div>
                            <div>
                                <h6 class="card-title mb-0">Kartu Izin &amp; QR</h6>
                                <p class="iz-help">Kartu dicetak untuk diserahkan ke santri; QR dipindai saat keluar dan kembali.</p>
                            </div>
                        </div>
                    </div>
                    <div class="card-body d-flex flex-column gap-2">
                        @if(in_array($permit->status, ['pending', 'approved', 'picked_up', 'returned', 'overdue', 'late_return']))
                            <a href="{{ route('user.asrama.permits.card', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}"
                               target="_blank" class="btn btn-outline-primary w-100 btn-sm">
                                <i class="ri-printer-line me-1"></i> Cetak Kartu Izin
                            </a>
                            @if($permit->status === 'pending')
                                <div class="small text-warning"><i class="ri-time-line me-1"></i>Izin masih menunggu persetujuan; kartu berlaku setelah disetujui{{ $permit->isMassal() ? ' (otomatis saat scan)' : '' }}.</div>
                            @endif
                            @if($canAuthorizePickup && in_array($permit->status, ['approved', 'overdue']) && ! $permit->card_issued_at)
                                <form method="POST" action="{{ route('user.asrama.permits.issue-card', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-success w-100 btn-sm">
                                        <i class="ri-hand-coin-line me-1"></i> Tandai Kartu Diserahkan
                                    </button>
                                </form>
                            @elseif($permit->card_issued_at)
                                <div class="small text-success">
                                    <i class="ri-checkbox-circle-line me-1"></i>Kartu diserahkan {{ $permit->card_issued_at->format('d/m/Y H:i') }}
                                </div>
                            @endif
                        @endif

                        @if($canAuthorizePickup && ! in_array($permit->status, ['returned', 'rejected'], true))
                            <hr class="my-2">
                            <form method="POST" action="{{ route('user.asrama.permits.regenerate-card', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}"
                                  onsubmit="return confirm('Buat QR baru? Kartu harus dicetak ulang setelah ini.')">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary w-100 btn-sm">
                                    <i class="ri-refresh-line me-1"></i> Regenerate QR
                                </button>
                            </form>
                            <form method="POST" action="{{ route('user.asrama.permits.revoke-card', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}"
                                  onsubmit="return confirm('Cabut QR kartu ini? Kartu lama tidak dapat digunakan lagi.')">
                                @csrf
                                <label class="form-label small fw-semibold mb-1 mt-1" for="revoke_reason">Alasan pencabutan QR</label>
                                <input type="text" name="reason" id="revoke_reason" class="form-control form-control-sm mb-2" required maxlength="500" placeholder="mis. kartu hilang / difoto pihak lain">
                                <button type="submit" class="btn btn-outline-danger w-100 btn-sm">
                                    <i class="ri-qr-scan-2-line me-1"></i> Cabut QR Kartu
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
    @endif

    @if($permit->status === 'pending' && $canApprovePermit)
    {{-- Modal Setujui Izin dengan Check Kuota --}}
    <div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="approveModalLabel">Setujui Izin Santri?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="approveForm" action="{{ route('user.asrama.permits.approve', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}">
                    @csrf
                    <div class="modal-body">
                        <div class="row mb-3">
                            <div class="col-6"><strong>Santri:</strong> {{ $permit->student?->name }}</div>
                            <div class="col-6"><strong>Tujuan:</strong> {{ $permit->destination ?? '—' }}</div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-12"><small class="text-muted">{{ $permit->departure_datetime?->format('d/m/Y H:i') }} → {{ $permit->expected_return_datetime?->format('d/m/Y H:i') }}</small></div>
                        </div>
                        <div class="mb-3">
                            <label class="fw-semibold mb-2 d-block">Jenis Izin</label>
                            <select name="permit_type" class="form-select">
                                @foreach(['pulang','sakit','berobat','keperluan_keluarga','keluar_kota','darurat','lainnya','musibah','walimah_keluarga','haji_umrah','wisuda_keluarga','keperluan_penting'] as $type)
                                    <option value="{{ $type }}" {{ $permit->permit_type == $type ? 'selected' : '' }}>
                                        {!! match($type) {
                                            'pulang' => 'Pulang',
                                            'sakit' => 'Sakit',
                                            'berobat' => 'Berobat',
                                            'keperluan_keluarga' => 'Keperluan Keluarga',
                                            'keluar_kota' => 'Keluar Kota',
                                            'darurat' => 'Darurat',
                                            'lainnya' => 'Lainnya',
                                            'musibah' => 'Musibah',
                                            'walimah_keluarga' => 'Walimah Orang Tua/Saudara Kandung',
                                            'haji_umrah' => 'Haji/Umrah',
                                            'wisuda_keluarga' => 'Wisuda Orang Tua/Saudara Kandung',
                                            'keperluan_penting' => 'Keperluan Penting Lainnya',
                                            default => ucfirst($type),
                                        }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="fw-semibold mb-2 d-block">Catatan Persetujuan</label>
                            <textarea name="approval_note" class="form-control" rows="2" placeholder="Masukkan catatan persetujuan (opsional)"></textarea>
                        </div>
                        <input type="hidden" name="student_id" value="{{ $permit->student_id }}">
                        <input type="hidden" name="asrama_uuid" value="{{ $dormitory->id }}">
                        <input type="hidden" name="permit_type_original" value="{{ $permit->permit_type }}">
                        <input type="hidden" name="departure_datetime" value="{{ $permit->departure_datetime?->format('Y-m-d\TH:i') }}">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="approveSubmitBtn">
                            <i class="ri-check-line me-1"></i> Setujui
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal Peringatan Kuota --}}
    <div class="modal fade" id="quotaWarningModal" tabindex="-1" aria-labelledby="quotaWarningModalLabel">
        <div class="modal-dialog modal-md">
            <div class="modal-content">
                <div class="modal-header bg-warning-subtle">
                    <h5 class="modal-title" id="quotaWarningModalLabel"><i class="ri-error-warning-line text-danger me-2"></i>Peringatan Kuota</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning fs-14 mb-0" id="quotaWarningContent"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <a href="#" class="btn btn-outline-danger ms-2" id="editPermitTypeLink">
                        <i class="ri-edit-line me-1"></i> Ubah Jenis Izin
                    </a>
                    <button type="button" class="btn btn-success" id="forceApproveBtn">
                        <i class="ri-check-line me-1"></i> Tetap Setujui
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Tolak Izin --}}
    <x-modal-confirm
        id="rejectModal"
        icon="https://cdn.lordicon.com/tdrtiskw.json"
        secondary-color="#dc3545"
        title="Tolak Izin Santri?"
        submit-label="Ya, Tolak"
        submit-icon="ri-close-line"
        submit-class="btn-danger"
        form-id="rejectForm"
    >
        <form method="POST" id="rejectForm"
              action="{{ route('user.asrama.permits.reject', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}">
            @csrf
            <div class="mb-2">
                <div class="fw-semibold">Santri: {{ $permit->student?->name }}</div>
            </div>
            <div class="mb-2">
                <label class="form-label" for="rejection_reason">
                    Alasan Penolakan <span class="text-danger">*</span>
                </label>
                <textarea name="rejection_reason"
                          id="rejection_reason"
                          class="form-control"
                          rows="3"
                          placeholder="Jelaskan alasan penolakan..."
                          required></textarea>
            </div>
        </form>
    </x-modal-confirm>
    @endif

    {{-- Modal: Ubah Status --}}
    @if(in_array($permit->status, ['approved', 'overdue']))
    <x-modal id="updateStatusModal" size="sm">
        @slot('title')<i class="ri-update-3-line me-1"></i>Ubah Status Izin @endslot
        <form method="POST" id="updateStatusForm"
              action="{{ route('user.asrama.permits.update-status', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}">
            @csrf
            <div class="mb-3">
                <label class="form-label fw-semibold">Pilih Status Baru</label>
                <select name="status" class="form-select" required>
                    <option value="">-- Pilih status --</option>
                    <option value="picked_up" {{ old('status', $permit->status == 'picked_up' ? 'selected' : '') }}>Sedang di Luar Asrama</option>
                    <option value="returned" {{ old('status', $permit->status == 'returned' ? 'selected' : '') }}>Sudah Kembali ke Asrama</option>
                    <option value="overdue" {{ old('status', $permit->status == 'overdue' ? 'selected' : '') }}>Terlambat Pulang</option>
                    <option value="late_return" {{ old('status', $permit->status == 'late_return' ? 'selected' : '') }}>Terlambat Kembali (Dikonfirmasi — tanpa sanksi poin)</option>
                </select>
                <small class="text-muted mt-1 d-block">Status ini akan memperbarui tanggal dan catatan izin santri</small>
            </div>
        </form>
        @slot('actions')
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
            <button type="submit" form="updateStatusForm" class="btn btn-primary">
                <i class="ri-check-line me-1"></i> Simpan Perubahan
            </button>
        @endslot
    </x-modal>
    @endif

    {{-- Modal: Catat Kedatangan --}}
    @if($isLive)
    <x-modal-confirm
        id="returnModal"
        icon="https://cdn.lordicon.com/lupuorrc.json"
        secondary-color="#0dcaf0"
        title="Catat Kedatangan Santri?"
        submit-label="Simpan"
        submit-icon="ri-check-line"
        submit-class="btn-info"
        form-id="returnForm"
    >
        <form method="POST" id="returnForm"
              action="{{ route('user.asrama.permits.return', ['userId' => $userId, 'asramaUuid' => $dormitory->id, 'permitUuid' => $permit->id]) }}">
            @csrf
            <div class="mb-2">
                <div class="fw-semibold">Santri: {{ $permit->student?->name }}</div>
                <small class="text-muted">
                    Estimasi kembali: {{ $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '—' }}
                </small>
            </div>
            <label class="form-label fw-semibold">Waktu Kembali <span class="text-danger">*</span></label>
            <input type="datetime-local" name="actual_return_datetime" class="form-control"
                   value="{{ now()->format('Y-m-d\TH:i') }}" required>

            <div class="form-check mt-3">
                <input type="checkbox" name="card_returned" id="card_returned" class="form-check-input" value="1" required>
                <label class="form-check-label" for="card_returned">Kartu izin sudah dikembalikan</label>
            </div>
            <div class="form-check mt-2">
                <input type="checkbox" name="inspection_done" id="inspection_done" class="form-check-input" value="1" required>
                <label class="form-check-label" for="inspection_done">Pemeriksaan barang bawaan sudah dilakukan</label>
            </div>
            <div class="mt-3">
                <label class="form-label fw-semibold">Alasan jika terlambat</label>
                <textarea name="late_return_reason" class="form-control" rows="2" maxlength="1000"
                          placeholder="Wajib diisi jika melewati waktu izin">{{ old('late_return_reason') }}</textarea>
            </div>
            <div class="mt-2">
                <label class="form-label small text-muted">Catatan pemeriksaan (opsional)</label>
                <input type="text" name="return_notes" class="form-control form-control-sm" maxlength="1000"
                       value="{{ old('return_notes') }}">
            </div>
        </form>
    </x-modal-confirm>
    @endif

    @if(in_array($permit->status, ['pending', 'approved', 'rejected'], true) && is_null($permit->pickup_scanned_at))
    {{-- Modal: Batalkan / Hapus Izin --}}
    <x-modal-confirm
        id="deletePermitModal"
        icon="https://cdn.lordicon.com/tdrtiskw.json"
        secondary-color="#dc3545"
        title="Hapus Izin Santri Ini?"
        submit-label="Ya, Batalkan Izin"
        submit-icon="ri-delete-bin-line"
        submit-class="btn-danger"
        form-id="deletePermitForm"
    >
        <div class="text-center">
            <p class="mb-1 text-muted">Anda akan menghapus izin milik:</p>
            <h5 class="fw-bold text-danger mb-2">{{ $permit->student?->name ?? '—' }}</h5>
            <p class="small text-muted mb-3">
                Izin {{ $permit->permit_type_text }} · {{ $permit->departure_datetime?->format('d/m/Y H:i') ?? '—' }}
                &rarr; {{ $permit->expected_return_datetime?->format('d/m/Y H:i') ?? '—' }}
            </p>
        </div>
        <form method="POST" id="deletePermitForm" action="{{ route('user.asrama.permits.bulk-action', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
            @csrf
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="permit_ids[]" value="{{ $permit->id }}">
        </form>
    </x-modal-confirm>
    @endif
@endsection

@section('script')
<script>
// Auto-show result modal (success/error) on page load if present
(function () {
    const resultModalEl = document.getElementById('permitResultModal');
    if (resultModalEl) {
        const resultModal = new bootstrap.Modal(resultModalEl, { backdrop: 'static', keyboard: true });
        resultModal.show();
        resultModalEl.addEventListener('hidden.bs.modal', function () {
            resultModalEl.remove();
        });
    }
})();

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('approveForm');
    if (!form) return;

    const studentId = form.querySelector('[name="student_id"]').value;
    const originalPermitType = form.querySelector('[name="permit_type_original"]').value;
    const departureDatetime = form.querySelector('[name="departure_datetime"]').value;
    const approveBtn = document.getElementById('approveSubmitBtn');
    const warningContent = document.getElementById('quotaWarningContent');
    const forceApproveBtn = document.getElementById('forceApproveBtn');
    const editPermitTypeLink = document.getElementById('editPermitTypeLink');

    const baseUrl = `{{ route('user.asrama.permits.quota.check', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}`;

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const originalHTML = approveBtn.innerHTML;
        approveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memproses...';
        approveBtn.disabled = true;

        try {
            const newPermitType = form.querySelector('select[name="permit_type"]').value;
            const permitTypeChanged = newPermitType !== originalPermitType;

            if (!permitTypeChanged) {
                const res = await fetch(baseUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        student_id: studentId,
                        permit_type: originalPermitType,
                        departure_datetime: departureDatetime,
                    })
                });

                if (res.ok) {
                    const data = await res.json();
                    if (data.over) {
                        const periodLabel = data.period_label_id || 'periode ini';
                        let html = `Kuota untuk izin <strong>${originalPermitType}</strong> sudah penuh.<br>`;
                        html += `<strong>${data.used}/${data.quota}</strong> terpakai pada ${periodLabel}.<br>`;
                        if (data.remaining !== null && data.remaining !== undefined) {
                            html += `<br><strong>Tersisa ${data.remaining} slot</strong>.`;
                        }
                        html += `<br><br>Untuk melanjutkan, ubah jenis izin menjadi <em>darurat</em> atau yang lain di sebelah kiri, lalu klik Setujui lagi.`;
                        warningContent.innerHTML = html;
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('quotaWarningModal')).show();
                        approveBtn.innerHTML = originalHTML;
                        approveBtn.disabled = false;
                        return;
                    }
                }
            }

            form.submit();
        } catch (err) {
            console.error('Quota check error:', err);
            approveBtn.innerHTML = originalHTML;
            approveBtn.disabled = false;
            alert('Terjadi kesalahan saat memeriksa kuota.');
        }
    });

    if (forceApproveBtn) {
        forceApproveBtn.addEventListener('click', function () {
            const warningModalEl = document.getElementById('quotaWarningModal');
            const modal = bootstrap.Modal.getInstance(warningModalEl);
            if (modal) modal.hide();
            form.submit();
        });
    }

    if (editPermitTypeLink) {
        editPermitTypeLink.addEventListener('click', function (e) {
            e.preventDefault();
            const warningModalEl = document.getElementById('quotaWarningModal');
            const m = bootstrap.Modal.getInstance(warningModalEl);
            if (m) m.hide();
            const approveModalEl = document.getElementById('approveModal');
            bootstrap.Modal.getOrCreateInstance(approveModalEl).show();
            setTimeout(() => {
                const sel = approveModalEl.querySelector('select[name="permit_type"]');
                if (sel) {
                    sel.focus();
                    sel.classList.add('is-invalid');
                    setTimeout(() => sel.classList.remove('is-invalid'), 3000);
                }
            }, 400);
        });
    }
});
</script>
@endsection

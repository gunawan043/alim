@extends('layouts.master')
@section('title') Detail Broadcast @endsection

@section('content')
    @php
        $broadcastIndexRoute = $broadcastIndexRoute ?? 'user.broadcasts.index';
        $broadcastIndexParams = $broadcastIndexParams ?? ['userId' => $userId];

        $severityLabels = [
            'info' => ['label' => 'Info', 'tone' => 'info'],
            'warning' => ['label' => 'Peringatan', 'tone' => 'warning'],
            'urgent' => ['label' => 'Penting', 'tone' => 'danger'],
            'emergency' => ['label' => 'Darurat', 'tone' => 'danger'],
        ];
        $channelLabels = ['inapp' => 'Aplikasi', 'push' => 'Push', 'wa' => 'WhatsApp'];
        $recipientLabels = ['wali' => 'Wali Santri', 'gtk' => 'GTK', 'both' => 'Wali & GTK'];
        $severity = $severityLabels[$broadcast->severity] ?? ['label' => $broadcast->severity, 'tone' => 'secondary'];

        $targetLabel = match ($broadcast->target_type) {
            'global' => 'Semua sekolah',
            'school' => $broadcast->school?->name ?? 'Sekolah',
            'dormitory' => 'Asrama '.($broadcast->dormitory?->name ?? ''),
            default => 'Kelas '.($broadcast->studyGroup?->name ?? ''),
        };

        $total = max(0, (int) $stats['recipients']);
        $percent = fn (int $value) => $total > 0 ? round($value / $total * 100) : 0;

        // Satu query untuk seluruh halaman (sebelumnya satu query per baris).
        $ackedUserIds = \App\Models\AnnouncementAcknowledgement::query()
            ->where('reference_type', \App\Models\HumasAnnouncement::class)
            ->where('reference_id', $broadcast->id)
            ->whereIn('user_id', $recipients->pluck('user_id')->filter()->all())
            ->pluck('user_id')
            ->map(fn ($id) => (string) $id)
            ->flip();

        $readFilter = request('read');
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route($broadcastIndexRoute, $broadcastIndexParams) }}">Broadcast</a> @endslot
        @slot('title') Detail Broadcast @endslot
    @endcomponent

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-check-line me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    <div class="row g-3 mb-4">
        @foreach([
            'recipients' => ['Penerima', 'primary', 'ri-group-line', null],
            'read' => ['Sudah dibaca', 'success', 'ri-eye-line', $percent((int) $stats['read'])],
            'acknowledged' => ['Sudah konfirmasi', 'info', 'ri-check-double-line', $broadcast->ack_required ? $percent((int) $stats['acknowledged']) : null],
        ] as $key => [$label, $tone, $icon, $rate])
            <div class="col-md-4">
                <div class="card card-animate h-100 mb-0">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-sm"><span class="avatar-title bg-{{ $tone }}-subtle text-{{ $tone }} rounded fs-4"><i class="{{ $icon }}"></i></span></div>
                            <div class="flex-grow-1">
                                <p class="text-muted mb-0 small">{{ $label }}</p>
                                <h4 class="mb-0">
                                    {{ number_format((int) $stats[$key], 0, ',', '.') }}
                                    @if($rate !== null)
                                        <span class="fs-13 text-muted fw-normal">({{ $rate }}%)</span>
                                    @endif
                                </h4>
                            </div>
                        </div>
                        @if($rate !== null)
                            <div class="progress progress-sm mt-3" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $rate }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar bg-{{ $tone }}" style="width: {{ $rate }}%"></div>
                            </div>
                        @elseif($key === 'acknowledged')
                            <p class="text-muted small mb-0 mt-2">Broadcast ini tidak meminta konfirmasi.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card mb-4">
        <div class="card-header border-bottom-dashed d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <div>
                <h5 class="mb-1">{{ $broadcast->title }}</h5>
                <p class="text-muted small mb-0">
                    Dikirim {{ $broadcast->published_at?->translatedFormat('d M Y, H:i') ?? '—' }}
                    @if($broadcast->creator) oleh {{ $broadcast->creator->name }} @endif
                </p>
            </div>
            <span class="badge bg-{{ $severity['tone'] }}-subtle text-{{ $severity['tone'] }} fs-12">{{ $severity['label'] }}</span>
        </div>
        <div class="card-body">
            <div class="row g-4">
                @if($broadcast->banner_url)
                    <div class="col-md-auto">
                        <img src="{{ $broadcast->banner_url }}" alt="Banner broadcast" class="rounded border broadcast-banner" width="216" height="270" loading="lazy">
                    </div>
                @endif
                <div class="col">
                    @if($broadcast->activity_start_date)
                        <div class="alert alert-info py-2 mb-3 small">
                            <i class="ri-calendar-event-line me-1"></i>
                            Tanggal kegiatan: <strong>{{ $broadcast->activity_start_date->translatedFormat('d M Y') }}</strong>
                            @if($broadcast->activity_end_date && ! $broadcast->activity_end_date->equalTo($broadcast->activity_start_date))
                                – <strong>{{ $broadcast->activity_end_date->translatedFormat('d M Y') }}</strong>
                            @endif
                        </div>
                    @endif
                    <p class="mb-4 broadcast-content">{{ $broadcast->content }}</p>
                    <dl class="row small mb-0 broadcast-meta">
                        <dt class="col-sm-3 text-muted fw-normal">Target</dt><dd class="col-sm-9">{{ $targetLabel }}</dd>
                        <dt class="col-sm-3 text-muted fw-normal">Penerima</dt><dd class="col-sm-9">{{ $recipientLabels[$broadcast->recipient_group] ?? $broadcast->recipient_group }}</dd>
                        <dt class="col-sm-3 text-muted fw-normal">Kanal</dt><dd class="col-sm-9">{{ collect($broadcast->channels ?? [])->map(fn ($c) => $channelLabels[$c] ?? $c)->implode(' · ') }}</dd>
                        <dt class="col-sm-3 text-muted fw-normal">Wajib konfirmasi</dt><dd class="col-sm-9">{{ $broadcast->ack_required ? 'Ya' : 'Tidak' }}</dd>
                        <dt class="col-sm-3 text-muted fw-normal">Kedaluwarsa</dt><dd class="col-sm-9">{{ $broadcast->expires_at?->translatedFormat('d M Y, H:i') ?? 'Tidak ada' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom-dashed d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <h6 class="mb-0"><i class="ri-list-check me-1"></i>Status penerima</h6>
            <nav class="btn-group btn-group-sm" aria-label="Saring status baca">
                @foreach(['' => 'Semua', 'unread' => 'Belum dibaca', 'read' => 'Sudah dibaca'] as $value => $label)
                    <a href="{{ request()->fullUrlWithQuery(['read' => $value ?: null, 'page' => null]) }}"
                       class="btn {{ (string) $readFilter === (string) $value ? 'btn-primary' : 'btn-light' }}"
                       @if((string) $readFilter === (string) $value) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Penerima</th><th>Santri</th><th>Dibaca</th>@if($broadcast->ack_required)<th>Dikonfirmasi</th>@endif</tr>
                    </thead>
                    <tbody>
                        @forelse($recipients as $notification)
                            @php($acked = $ackedUserIds->has((string) $notification->user_id))
                            <tr>
                                <td>{{ $notification->user?->name ?? '—' }}</td>
                                <td>{{ data_get($notification->data, 'student_name') ?: '—' }}</td>
                                <td>
                                    @if($notification->is_read)
                                        <span class="badge bg-success-subtle text-success">Sudah</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Belum</span>
                                    @endif
                                </td>
                                @if($broadcast->ack_required)
                                    <td>
                                        <span class="badge bg-{{ $acked ? 'success' : 'secondary' }}-subtle text-{{ $acked ? 'success' : 'secondary' }}">{{ $acked ? 'Sudah' : 'Belum' }}</span>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <x-empty-state :colspan="$broadcast->ack_required ? 4 : 3"
                                title="{{ $readFilter ? 'Tidak ada penerima dengan status ini' : 'Belum ada penerima' }}"
                                message="{{ $readFilter ? 'Coba saringan lain.' : 'Target broadcast ini tidak memiliki penerima aktif.' }}" />
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($recipients->hasPages())<div class="card-footer">{{ $recipients->links() }}</div>@endif
    </div>

    <style>
        .broadcast-banner { width: 216px; height: 270px; object-fit: cover; }
        .broadcast-content { white-space: pre-wrap; max-width: 68ch; line-height: 1.6; }
        .broadcast-meta dd { margin-bottom: .35rem; }
    </style>
@endsection

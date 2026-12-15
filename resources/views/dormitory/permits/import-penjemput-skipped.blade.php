@extends('layouts.master')
@section('title', 'Tindak Lanjut Baris Dilewati — '.($dormitory->name ?? 'Asrama'))

@section('content')
    @php $userId = $userId ?? request()->route('userId') ?? (is_object($userId ?? null) ? $userId->id : null); @endphp
    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">Daftar Perizinan</a> @endslot
        @slot('li_2') <a href="{{ route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">Import Perizinan</a> @endslot
        @slot('title') Tindak Lanjut Baris Dilewati @endslot
    @endcomponent

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-checkbox-circle-line me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="ri-alert-line me-1"></i>{{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @php
        $rows = $followUp['rows'] ?? [];
        $pendingCount = collect($rows)->where('status', 'pending')->count();
        $matchedCount = collect($rows)->where('status', 'matched')->count();
        $skippedCount = collect($rows)->where('status', 'skipped')->count();
    @endphp

    <div class="card mb-3">
        <div class="card-body py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="card-title mb-1"><i class="ri-user-unfollow-line me-1 text-warning"></i>Tindak Lanjut Baris Dilewati</h5>
                <p class="text-muted small mb-0">
                    Data valid sudah tersimpan. Baris berikut dilewati saat impor — <strong>cocokkan</strong> ke santri yang benar atau <strong>lewati</strong> secara eksplisit.
                </p>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <span class="badge bg-warning-subtle text-warning">Menunggu: {{ $pendingCount }}</span>
                <span class="badge bg-success-subtle text-success">Dicocokkan: {{ $matchedCount }}</span>
                <span class="badge bg-secondary-subtle text-secondary">Dilewati: {{ $skippedCount }}</span>
                <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="btn btn-primary btn-sm">
                    <i class="ri-arrow-left-line me-1"></i> Selesai &amp; Kembali ke Daftar Izin
                </a>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width:50px;">Baris</th>
                            <th>Nama Santri (dari import)</th>
                            <th>Kelas / Kamar</th>
                            <th>Penjemput</th>
                            <th>No Hp</th>
                            <th>Hubungan</th>
                            <th style="min-width:360px;">Tindak Lanjut</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            @php $rowStatus = $row['status'] ?? 'pending'; @endphp
                            <tr>
                                <td class="text-muted small">{{ $row['row'] }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $row['nama_santri'] }}</div>
                                    @if(! empty($row['message']) && $rowStatus === 'pending')
                                        <small class="text-danger d-block">{{ $row['message'] }}</small>
                                    @endif
                                </td>
                                <td>{{ $row['kelas_kamar'] ?: '—' }}</td>
                                <td>{{ $row['nama_penjemput'] ?: '—' }}</td>
                                <td>{{ $row['no_hp'] ?: '—' }}</td>
                                <td>{{ $row['hubungan'] ?: '—' }}</td>
                                <td>
                                    @if($rowStatus === 'matched')
                                        <span class="badge bg-success-subtle text-success"><i class="ri-check-line me-1"></i>Dicocokkan</span>
                                        <div class="small fw-semibold mt-1">{{ $row['matched_student_name'] ?? '—' }}</div>
                                        <small class="text-muted d-block">{{ $row['message'] ?? '' }}</small>
                                    @elseif($rowStatus === 'skipped')
                                        <span class="badge bg-secondary-subtle text-secondary"><i class="ri-skip-forward-line me-1"></i>Dilewati</span>
                                        <small class="text-muted d-block">{{ $row['message'] ?? '' }}</small>
                                    @else
                                        <div class="d-flex flex-wrap gap-2 align-items-end">
                                            <form method="POST" class="d-flex gap-2 align-items-center"
                                                  action="{{ route('user.asrama.permits.import-penjemput.follow-up', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
                                                @csrf
                                                <input type="hidden" name="row" value="{{ $row['row'] }}">
                                                <input type="hidden" name="decision" value="match">
                                                <select name="student_id" class="form-select form-select-sm" style="min-width:220px;" required>
                                                    <option value="">-- Pilih santri --</option>
                                                    @foreach($students as $st)
                                                        <option value="{{ $st['student_id'] }}">
                                                            {{ $st['name'] }} · {{ $st['kelas'] ?: '—' }} · {{ $st['kamar'] ?: '—' }}
                                                            @if(! empty($st['current_picker'])) (penjemput: {{ $st['current_picker'] }}) @endif
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-outline-primary btn-sm">
                                                    <i class="ri-link me-1"></i>Cocokkan
                                                </button>
                                            </form>
                                            <form method="POST" class="d-inline"
                                                  action="{{ route('user.asrama.permits.import-penjemput.follow-up', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                                                  onsubmit="return confirm('Lewati baris {{ $row['row'] }} secara eksplisit? Pastikan data ini memang tidak diimpor.');">
                                                @csrf
                                                <input type="hidden" name="row" value="{{ $row['row'] }}">
                                                <input type="hidden" name="decision" value="skip">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm">
                                                    <i class="ri-skip-forward-line me-1"></i>Lewati
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada baris dilewati.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

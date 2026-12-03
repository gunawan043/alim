@extends('layouts.master')
@section('title', 'Cadangan '.$decree->decree_number)

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') SK @endslot
        @slot('li_2') <a href="{{ route('user.institution-decrees.show', ['userId' => $userId, 'id' => $decree->id]) }}">{{ $decree->decree_number }}</a> @endslot
        @slot('title') Cadangan Isi SK @endslot
    @endcomponent

    <div class="alert alert-info d-flex gap-2 align-items-start">
        <i class="ri-information-line fs-18"></i>
        <div>
            <strong>Cadangan dibuat otomatis setiap simpan.</strong>
            Setiap penyimpanan SK mencatat isi lengkap (penugasan, tugas tambahan, jabatan) sebelum dan sesudah perubahan.
            Bila isi SK kosong atau salah, pilih cadangan lalu tekan <em>Pulihkan</em>. Isi sebelum pemulihan ikut dicadangkan,
            jadi pemulihan bisa dibatalkan dengan memulihkan cadangan berikutnya.
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom-dashed d-flex flex-wrap gap-2 align-items-center">
            <div>
                <h5 class="card-title mb-0">{{ $decree->decree_number }}</h5>
                <p class="text-muted small mb-0">{{ $decree->title }} · {{ $decree->school?->name }} · {{ $decree->academicYear?->name }}</p>
            </div>
            <a href="{{ route('user.institution-decrees.show', ['userId' => $userId, 'id' => $decree->id]) }}"
               class="btn btn-sm btn-light border ms-auto">
                <i class="ri-arrow-left-line me-1"></i> Kembali ke SK
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th class="text-center">GTK</th>
                            <th class="text-center">Baris mapel</th>
                            <th class="text-center">Tugas tambahan</th>
                            <th>Oleh</th>
                            <th class="text-end">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($backups as $index => $backup)
                            <tr>
                                <td class="small">
                                    {{ $backup->created_at?->translatedFormat('d M Y H:i:s') }}
                                    @if ($index === 0)
                                        <span class="badge bg-success-subtle text-success ms-1">Terbaru</span>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $backup->source }}</td>
                                <td class="text-center small">{{ $backup->assignments }}</td>
                                <td class="text-center small">{{ $backup->assignment_rows }}</td>
                                <td class="text-center small">{{ $backup->tasks }}</td>
                                <td class="small text-muted">{{ $backup->creator?->name ?? '—' }}</td>
                                <td class="text-end">
                                    <form method="POST"
                                          action="{{ route('user.institution-decrees.backups.restore', ['userId' => $userId, 'id' => $decree->id, 'backupId' => $backup->id]) }}"
                                          onsubmit="return confirm('Pulihkan isi SK dari cadangan {{ $backup->created_at?->format('d M Y H:i') }}? Isi sekarang dicadangkan lebih dulu.');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            <i class="ri-history-line me-1"></i> Pulihkan
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted small py-4">
                                    Belum ada cadangan. Cadangan pertama dibuat saat SK disimpan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

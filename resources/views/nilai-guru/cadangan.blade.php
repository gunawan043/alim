@extends('layouts.master')
@section('title', 'Cadangan Nilai '.($book->subject?->name ?? ''))

@section('content')
    @php
        // Koordinator membuka buku guru lain lewat ?guru=; parameter itu harus
        // dibawa ke tautan wizard agar pagar kerja tetap sama.
        $guruParam = $guruKoordinator ?? null;
        $link = fn (string $routeName) => route($routeName, array_filter([
            'userId' => $userId,
            'adminBookId' => $book->id,
            'guru' => $guruParam,
        ], fn ($v) => $v !== null));
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') <a href="{{ $link('user.schools.guru-mapel.w3') }}">{{ $book->subject?->name }} · {{ $book->studyGroup?->name }}</a> @endslot
        @slot('title') Cadangan Nilai @endslot
    @endcomponent

    <div class="alert alert-info d-flex gap-2 align-items-start">
        <i class="ri-information-line fs-18"></i>
        <div>
            <strong>Cadangan dibuat otomatis setiap simpan.</strong>
            Setiap penyimpanan nilai mencatat isi buku sebelum dan sesudah perubahan: nilai sumatif,
            formatif, tahfidz, beserta pengaturan kolom dan bobot. Bila nilai kosong, salah, atau kolom
            terhapus, pilih cadangan lalu tekan <em>Pulihkan</em>. Isi sebelum pemulihan ikut dicadangkan,
            jadi pemulihan bisa dibatalkan dengan memulihkan cadangan berikutnya.
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom-dashed d-flex flex-wrap gap-2 align-items-center">
            <div>
                <h5 class="card-title mb-0">{{ $book->subject?->name ?? 'Buku nilai' }} · {{ $book->studyGroup?->name }}</h5>
                <p class="text-muted small mb-0">
                    {{ $book->teacher?->name }}
                    @if ($book->semester)
                        · Semester {{ ucfirst($book->semester) }}
                    @endif
                    @if ($book->isPublished())
                        · <span class="badge bg-success-subtle text-success">Terbit</span>
                    @endif
                    @if ($book->isLocked())
                        · <span class="badge bg-warning-subtle text-warning">Terkunci</span>
                    @endif
                </p>
            </div>
            <a href="{{ $link('user.schools.guru-mapel.w3') }}"
               class="btn btn-sm btn-light border ms-auto">
                <i class="ri-arrow-left-line me-1"></i> Kembali ke buku nilai
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th class="text-center">Siswa</th>
                            <th class="text-center">Sumatif</th>
                            <th class="text-center">Formatif</th>
                            <th class="text-center">Tahfidz</th>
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
                                <td class="small text-muted">{{ $backup->sourceLabel() }}</td>
                                <td class="text-center small">{{ $backup->students }}</td>
                                <td class="text-center small">{{ $backup->sumatif_rows }}</td>
                                <td class="text-center small">{{ $backup->formatif_rows }}</td>
                                <td class="text-center small">{{ $backup->tahfidz_rows }}</td>
                                <td class="small text-muted">{{ $backup->creator?->name ?? '—' }}</td>
                                <td class="text-end">
                                    <form method="POST"
                                          action="{{ route('user.schools.guru-mapel.cadangan.pulihkan', ['userId' => $userId, 'adminBookId' => $book->id, 'backupId' => $backup->id]) }}"
                                          onsubmit="return confirm('Pulihkan nilai dari cadangan {{ $backup->created_at?->format('d M Y H:i') }}? Nilai sekarang dicadangkan lebih dulu.');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            <i class="ri-history-line me-1"></i> Pulihkan
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted small py-4">
                                    Belum ada cadangan. Cadangan pertama dibuat saat nilai disimpan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

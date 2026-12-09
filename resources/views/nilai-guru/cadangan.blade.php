@extends('layouts.master')
@section('title', 'Cadangan Nilai '.($book->subject?->name ?? ''))

@section('css')
    <style>
        /* Daftar cadangan — mengikuti pola halaman Data GTK. */
        .sesi-head {
            background-color: rgba(10, 95, 158, .045);
        }

        .sesi-head td {
            font-size: 12px;
            line-height: 1.6;
            border-bottom: 1px solid var(--bs-border-color);
        }

        /* Baris simpanan di bawah satu sesi: garis tipis, tanpa hover penuh
           agar pembacaan per sesi tetap jelas. */
        .cadangan-table tbody tr:not(.sesi-head) td {
            border-bottom: 1px dashed var(--bs-border-color-translucent);
        }

        .cadangan-table tbody tr:last-child td {
            border-bottom: 0;
        }

        /* Tombol tindakan seragam tinggi & lebar minimum supaya kolom kanan
           tidak bergerigi. */
        .aksi-cadangan .btn {
            min-width: 104px;
            padding-top: .22rem;
            padding-bottom: .22rem;
        }

        .header-hari {
            background-color: var(--vz-light-bg-subtle);
            border-top: 1px solid var(--bs-border-color);
            border-bottom: 1px solid var(--bs-border-color);
        }

        /* Tabel di dalam kartu tidak boleh memaksa lebar 100%: tombol tindakan
           ber-nowrap membuat tabel melebar dan garis tepi kartu terpotong. */
        .cadangan-wrap {
            overflow-x: auto;
            border-bottom-left-radius: var(--vz-card-border-radius);
            border-bottom-right-radius: var(--vz-card-border-radius);
        }

        .cadangan-table {
            width: 100%;
        }

        .cadangan-table td.col-jenis,
        .cadangan-table td.col-oleh {
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .cadangan-table thead th {
            font-size: 11.5px;
            letter-spacing: .02em;
            text-transform: uppercase;
            color: #5a5f6e;
            font-weight: 600;
        }

        .penjelasan {
            font-size: 12px;
            line-height: 1.6;
        }

        /* Penjelasan dibaca orang non-teknis: teks sekunder bawaan (#878a99)
           terlalu pucat di atas latar terang, jadi dinaikkan kontrasnya. */
        .penjelasan .text-muted,
        .sesi-head .text-muted,
        .label-bantu {
            color: #5a5f6e !important;
        }

        .cadangan-table td.col-nama,
        .cadangan-table td.col-jenis {
            white-space: normal;
        }

        [data-bs-theme="dark"] .sesi-head {
            background-color: rgba(255, 255, 255, .03);
        }
    </style>
@endsection

@section('content')
    @php
        // Koordinator membuka buku guru lain lewat ?guru=; parameter itu harus
        // dibawa ke tautan wizard agar pagar kerja tetap sama.
        $guruParam = $guruKoordinator ?? null;
        $link = fn (string $routeName, array $params = []) => route($routeName, array_filter(array_merge([
            'userId' => $userId,
            'adminBookId' => $book->id,
            'guru' => $guruParam,
        ], $params), fn ($v) => $v !== null));

        $adaFilter = ($filterTanggal ?? null) || ($filterJenis ?? '') || ($filterCari ?? '') !== '';
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') <a href="{{ $link('user.schools.guru-mapel.w3') }}">{{ $book->subject?->name }} · {{ $book->studyGroup?->name }}</a> @endslot
        @slot('title') Cadangan Nilai @endslot
    @endcomponent

    <div class="alert alert-info d-flex gap-2 align-items-start">
        <i class="ri-information-line fs-18"></i>
        <div class="penjelasan">
            <strong>Cadangan dibuat otomatis setiap kali nilai disimpan.</strong>
            Isi buku dicatat sebelum dan sesudah perubahan: nilai sumatif, formatif, tahfidz, beserta
            pengaturan kolom dan bobot. Bila nilai kosong, salah, atau kolom terhapus, pilih cadangan lalu
            tekan <em>Lihat isi</em> untuk melihat perbandingannya, kemudian pulihkan.
            Isi sebelum pemulihan ikut dicadangkan, jadi pemulihan bisa dibatalkan dengan memulihkan
            cadangan berikutnya.
            <br>
            <span class="text-muted">
                Daftar ini dikelompokkan <strong>per hari</strong> dan <strong>per sesi edit</strong>:
                simpanan yang berdekatan (selang maksimal 15 menit) dianggap satu kali kerja.
                Angka <strong>santri berubah</strong> menunjukkan berapa santri yang nilainya berbeda dari
                simpanan sebelumnya pada sesi itu.
            </span>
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
                    · <span class="text-muted">{{ number_format($totalCadangan) }} cadangan tersimpan</span>
                </p>
            </div>
            <a href="{{ $link('user.schools.guru-mapel.w3') }}"
               class="btn btn-sm btn-light border ms-auto">
                <i class="ri-arrow-left-line me-1"></i> Kembali ke buku nilai
            </a>
        </div>

        {{-- Filter: tanggal edit, jenis simpanan, dan nama guru pembuat. --}}
        <div class="card-body border-bottom-dashed pb-3">
            <form method="GET" action="{{ $link('user.schools.guru-mapel.cadangan') }}" class="row g-2 align-items-end">
                @if ($guruParam)
                    <input type="hidden" name="guru" value="{{ $guruParam }}">
                @endif

                <div class="col-lg-3 col-md-6">
                    <label class="form-label small label-bantu mb-1" for="filterTanggal">
                        <i class="ri-calendar-line me-1"></i>Tanggal edit
                    </label>
                    <input type="date" class="form-control form-control-sm" id="filterTanggal" name="tanggal"
                           value="{{ $filterTanggal }}" max="{{ now()->toDateString() }}">
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label small label-bantu mb-1" for="filterJenis">
                        <i class="ri-filter-3-line me-1"></i>Jenis simpanan
                    </label>
                    <select class="form-select form-select-sm" id="filterJenis" name="jenis">
                        <option value="">Semua jenis</option>
                        @foreach ($jenisTersedia as $nilai => $label)
                            <option value="{{ $nilai }}" @selected($filterJenis === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label small label-bantu mb-1" for="filterCari">
                        <i class="ri-user-search-line me-1"></i>Nama guru yang menyimpan
                    </label>
                    <input type="search" class="form-control form-control-sm" id="filterCari" name="cari"
                           value="{{ $filterCari }}" placeholder="Ketik nama guru…">
                </div>

                <div class="col-lg-3 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="ri-search-line me-1"></i> Terapkan
                    </button>
                    @if ($adaFilter)
                        <a href="{{ $link('user.schools.guru-mapel.cadangan') }}" class="btn btn-sm btn-light border">
                            <i class="ri-close-line me-1"></i> Hapus filter
                        </a>
                    @endif
                </div>
            </form>

            @if ($tanggalTersedia->isNotEmpty())
                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                    <span class="label-bantu penjelasan me-1">Tanggal yang punya cadangan:</span>
                    @foreach ($tanggalTersedia->take(12) as $tgl)
                        @php $aktif = $filterTanggal === $tgl; @endphp
                        <a href="{{ $link('user.schools.guru-mapel.cadangan', array_filter([
                                'tanggal' => $aktif ? null : $tgl,
                                'jenis' => $filterJenis ?: null,
                                'cari' => $filterCari !== '' ? $filterCari : null,
                            ])) }}"
                           class="badge {{ $aktif ? 'bg-primary' : 'bg-primary-subtle text-primary' }} text-decoration-none">
                            {{ \Illuminate\Support\Carbon::parse($tgl)->locale('id')->translatedFormat('d M Y') }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card-body p-0">
            @forelse ($perHari as $hari)
                <div class="px-3 py-2 header-hari d-flex flex-wrap align-items-center gap-2">
                    <h6 class="mb-0 fw-semibold">
                        <i class="ri-calendar-2-line me-1 text-primary"></i>{{ $hari['label'] }}
                    </h6>
                    <span class="badge bg-secondary-subtle text-secondary">
                        {{ count($hari['sesi']) }} sesi · {{ $hari['jumlah_simpan'] }} simpanan
                    </span>
                </div>

                <div class="cadangan-wrap">
                    <table class="table table-sm table-hover align-middle mb-0 cadangan-table">
                        <thead class="table-light">
                            <tr>
                                <th>Waktu</th>
                                <th class="col-jenis">Jenis</th>
                                <th class="text-center">Santri</th>
                                <th class="text-center">Sumatif</th>
                                <th class="text-center">Formatif</th>
                                <th class="text-center">Tahfidz</th>
                                <th>Oleh</th>
                                <th class="text-end">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($hari['sesi'] as $sesi)
                                <tr class="sesi-head">
                                    <td colspan="8" class="py-2">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-semibold">
                                                <i class="ri-time-line me-1"></i>Sesi edit
                                                {{ $sesi['awal']->format('H:i') }}–{{ $sesi['akhir']->format('H:i') }}
                                            </span>
                                            <span class="text-muted">
                                                · {{ count($sesi['backups']) }} simpanan
                                                @if ($sesi['menit'] > 0)
                                                    · {{ $sesi['menit'] }} menit
                                                @endif
                                            </span>
                                            @if ($sesi['diubah'] !== null)
                                                <span class="badge bg-warning-subtle text-warning">
                                                    <i class="ri-edit-line me-1"></i>{{ $sesi['diubah'] }} santri berubah
                                                </span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary">
                                                    <i class="ri-file-add-line me-1"></i>simpanan pertama pada daftar ini
                                                </span>
                                            @endif
                                            @if (! empty($sesi['oleh']))
                                                <span class="text-muted">
                                                    <i class="ri-user-line me-1"></i>{{ implode(', ', $sesi['oleh']) }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>

                                @foreach ($sesi['backups'] as $backup)
                                    <tr>
                                        <td class="small text-nowrap">
                                            {{ $backup->created_at?->format('H:i:s') }}
                                        </td>
                                        <td class="small text-muted col-jenis">{{ $backup->sourceLabel() }}</td>
                                        <td class="text-center small">{{ $backup->students }}</td>
                                        <td class="text-center small">{{ $backup->sumatif_rows }}</td>
                                        <td class="text-center small">{{ $backup->formatif_rows }}</td>
                                        <td class="text-center small">{{ $backup->tahfidz_rows }}</td>
                                        <td class="small text-muted col-oleh">{{ $backup->creator?->name ?? '—' }}</td>
                                        <td class="text-end text-nowrap aksi-cadangan">
                                            {{-- Preview lebih dulu: guru perlu tahu isi cadangan
                                                 sebelum memutuskan memulihkannya. --}}
                                            <a href="{{ $link('user.schools.guru-mapel.cadangan.preview', ['backupId' => $backup->id]) }}"
                                               class="btn btn-sm btn-light border">
                                                <i class="ri-eye-line me-1"></i> Lihat isi
                                            </a>
                                            @unless ($isArsip)
                                                <form method="POST"
                                                      class="d-inline"
                                                      action="{{ $link('user.schools.guru-mapel.cadangan.pulihkan', ['backupId' => $backup->id]) }}"
                                                      onsubmit="return confirm('Pulihkan SEMUA nilai buku dari cadangan {{ $backup->created_at?->format('d M Y H:i') }}? Nilai sekarang dicadangkan lebih dulu.\n\nBila hanya ingin memulihkan sebagian santri, tekan Batal lalu pilih “Lihat isi”.');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                                        <i class="ri-history-line me-1"></i> Pulihkan semua
                                                    </button>
                                                </form>
                                            @endunless
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @empty
                <div class="text-center text-muted small py-5">
                    @if ($adaFilter)
                        <i class="ri-filter-off-line fs-24 d-block mb-2"></i>
                        Tidak ada cadangan yang cocok dengan filter.
                        <div class="mt-2">
                            <a href="{{ $link('user.schools.guru-mapel.cadangan') }}" class="btn btn-sm btn-light border">
                                <i class="ri-close-line me-1"></i> Hapus filter
                            </a>
                        </div>
                    @else
                        <i class="ri-inbox-line fs-24 d-block mb-2"></i>
                        Belum ada cadangan. Cadangan pertama dibuat saat nilai disimpan.
                    @endif
                </div>
            @endforelse
        </div>
    </div>
@endsection

@extends('layouts.master')
@section('title', 'Preview Cadangan Nilai '.($book->subject?->name ?? ''))

@section('css')
    <style>
        /* Halaman perbandingan cadangan — mengikuti pola halaman Data GTK. */
        .cadangan-table th,
        .cadangan-table td {
            vertical-align: middle;
            white-space: nowrap;
        }

        .cadangan-table td.col-nama {
            white-space: normal;
            min-width: 190px;
        }

        /* Kolom angka cukup sempit supaya tabel lebar (banyak kolom) tetap
           muat tanpa menggulir terlalu jauh. */
        .cadangan-table th:not(.col-nama):not(.col-pilih):not(.col-kondisi),
        .cadangan-table td.angka {
            padding-left: .3rem;
            padding-right: .3rem;
            min-width: 58px;
        }

        /* Nama panjang tidak boleh memaksa tabel melebar. */
        .cadangan-table td.col-nama,
        .cadangan-table th.col-nama {
            max-width: 200px;
        }

        .cadangan-table td.col-kondisi {
            min-width: 118px;
        }

        .cadangan-table th.col-kondisi {
            min-width: 0;
            padding-left: .4rem;
            padding-right: .4rem;
        }

        /* Nama & centang menempel di kiri saat tabel digeser ke samping,
           supaya baris tetap terbaca walaupun kolomnya banyak.
           Latarnya wajib sama dengan latar kartu (bukan body) agar tidak
           tampak sebagai pita abu-abu di dalam tabel. */
        .cadangan-table th.col-pilih,
        .cadangan-table td.col-pilih,
        .cadangan-table th.col-nama,
        .cadangan-table td.col-nama {
            position: sticky;
            left: 0;
            z-index: 1;
            background-color: var(--vz-card-bg);
        }

        .cadangan-table th.col-pilih,
        .cadangan-table th.col-nama {
            z-index: 3;
            background-color: var(--bs-tertiary-bg);
        }

        .cadangan-table td.col-nama {
            left: 44px;
        }

        .cadangan-table th.col-nama {
            left: 44px;
        }

        .cadangan-table thead th.col-pilih,
        .cadangan-table thead th.col-nama {
            z-index: 4;
        }

        /* Judul grup kolom (Sumatif Harian, STS, Formatif, …). */
        .cadangan-table th.grup-kolom {
            white-space: normal;
            font-size: 10px;
            letter-spacing: .05em;
            text-transform: uppercase;
            color: #5a5f6e;
            font-weight: 600;
            padding-top: .35rem;
            padding-bottom: .15rem;
            border-bottom: 1px solid var(--bs-border-color);
        }

        /* Rentang kolom tanpa judul grup (nilai turunan). */
        .cadangan-table th.grup-kosong {
            border-bottom: 1px solid var(--bs-border-color);
        }

        /* Nama kolom pada baris kedua. Judul boleh turun baris agar tetap
           berada di kolomnya (tabel memakai nowrap untuk angka). */
        .cadangan-table th.kolom-judul {
            font-size: 12px;
            font-weight: 600;
            padding-top: .2rem;
            padding-bottom: .2rem;
            vertical-align: bottom;
            white-space: normal;
            line-height: 1.25;
        }

        /* Cadangan / Sekarang pada baris ketiga. */
        .cadangan-table th.sub-kolom {
            font-size: 10px;
            font-weight: 400;
            color: #5a5f6e;
            padding-top: 0;
            padding-bottom: .3rem;
        }

        /* Bobot / keterangan kecil di bawah nama kolom. Lebar penuh dan
           display block wajib: tanpa itu teksnya menimpa nama kolom. */
        .cadangan-table th .bobot-kolom {
            display: block;
            width: 100%;
            font-size: 10px;
            font-style: italic;
            font-weight: 400;
            color: #5a5f6e;
            line-height: 1.2;
        }

        /* Kondisi menempel di kanan agar tetap terlihat saat digeser. */
        .cadangan-table th.col-kondisi,
        .cadangan-table td.col-kondisi {
            position: sticky;
            right: 0;
            z-index: 2;
            background-color: var(--vz-card-bg);
        }

        .cadangan-table th.col-kondisi {
            z-index: 4;
            background-color: var(--bs-tertiary-bg);
        }

        /* Kolom "Sekarang" jadi acuan baca, diberi latar tipis. */
        .cadangan-table .col-sekarang {
            background-color: rgba(10, 95, 158, .035);
        }

        .cadangan-table .angka {
            font-variant-numeric: tabular-nums;
            font-feature-settings: "tnum";
            text-align: center;
        }

        .cadangan-table .angka-kosong {
            color: var(--bs-secondary-color);
        }

        /* Angka yang berbeda ditebalkan agar mudah ditemukan mata. */
        .cadangan-table .angka-beda-cadangan {
            color: var(--bs-success);
            font-weight: 600;
        }

        .cadangan-table .angka-beda-sekarang {
            color: var(--bs-primary);
            font-weight: 600;
        }

        /* Penanda kondisi di tepi kiri baris. */
        .cadangan-table tbody tr.baris-pulihkan > td.col-nama {
            box-shadow: inset 3px 0 0 var(--bs-success);
        }

        .cadangan-table tbody tr.baris-kosong > td.col-nama {
            box-shadow: inset 3px 0 0 var(--bs-danger);
        }

        .cadangan-table tbody tr.baris-beda > td.col-nama {
            box-shadow: inset 3px 0 0 var(--bs-warning);
        }

        .cadangan-table tbody tr.baris-pulihkan {
            background-color: rgba(25, 135, 84, .04);
        }

        .cadangan-table tbody tr.baris-kosong {
            background-color: rgba(220, 53, 69, .035);
        }

        .penjelasan {
            font-size: 12px;
            line-height: 1.6;
        }

        /* Penjelasan dibaca orang non-teknis: teks sekunder bawaan terlalu
           pucat di atas latar terang. */
        .penjelasan .text-muted,
        .legend-bantu {
            color: #5a5f6e !important;
        }

        /* Kolom pilih: tetap di kiri agar mudah dijangkau jempol dan mata. */
        .cadangan-table th.col-pilih,
        .cadangan-table td.col-pilih {
            width: 44px;
            text-align: center;
        }

        .cadangan-table td.col-pilih .form-check-input {
            width: 1.1rem;
            height: 1.1rem;
            cursor: pointer;
        }

        /* Baris terpilih: latar berlaku juga pada sel yang menempel, kalau
           tidak sel itu tetap berwarna kartu dan baris terlihat terpotong. */
        .cadangan-table tbody tr.baris-dipilih > td {
            background-color: #eaf1f8;
        }

        .cadangan-table tbody tr.baris-dipilih td.col-pilih,
        .cadangan-table tbody tr.baris-dipilih td.col-nama,
        .cadangan-table tbody tr.baris-dipilih td.col-kondisi {
            background-color: #eaf1f8;
        }

        /* Baris tanpa perubahan tetap bisa dipilih, tetapi tidak mengundang. */
        .cadangan-table tbody tr.baris-sama td.col-pilih {
            opacity: .55;
        }

        .bar-pulih-sebagian {
            position: sticky;
            bottom: 0;
            z-index: 2;
        }

        [data-bs-theme="dark"] .cadangan-table .col-sekarang {
            background-color: rgba(255, 255, 255, .03);
        }
    </style>
@endsection

@section('content')
    @php
        // Koordinator membuka buku guru lain lewat ?guru=; bawa terus parameter
        // itu agar pagar kerja di halaman berikutnya tetap sama.
        $guruParam = $guruKoordinator ?? null;
        $link = fn (string $routeName, array $params = []) => route($routeName, array_filter(array_merge([
            'userId' => $userId,
            'adminBookId' => $book->id,
            'guru' => $guruParam,
        ], $params), fn ($v) => $v !== null));

        // Angka satu format: bulat bila utuh, dua desimal bila pecahan.
        $fmt = function ($nilai) {
            if ($nilai === null) {
                return null;
            }
            $n = (float) $nilai;
            return floor($n) == $n
                ? number_format($n, 0, ',', '.')
                : number_format($n, 2, ',', '.');
        };

        $kondisiMeta = [
            'memulihkan' => ['badge' => 'success', 'label' => 'Nilai hilang', 'baris' => 'baris-pulihkan', 'ikon' => 'ri-checkbox-circle-line'],
            'cadangan-kosong' => ['badge' => 'danger', 'label' => 'Cadangan kosong', 'baris' => 'baris-kosong', 'ikon' => 'ri-close-circle-line'],
            'beda' => ['badge' => 'warning', 'label' => 'Berbeda', 'baris' => 'baris-beda', 'ikon' => 'ri-edit-circle-line'],
            'sama' => ['badge' => 'secondary', 'label' => 'Sama', 'baris' => '', 'ikon' => 'ri-checkbox-blank-circle-line'],
        ];
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') <a href="{{ $link('user.schools.guru-mapel.cadangan') }}">Cadangan Nilai</a> @endslot
        @slot('title') Preview Cadangan @endslot
    @endcomponent

    {{-- Apa halaman ini dan bagaimana membacanya — dijelaskan dengan bahasa sehari-hari. --}}
    <div class="alert alert-info d-flex gap-2 align-items-start">
        <i class="ri-question-line fs-18"></i>
        <div class="penjelasan">
            <strong>Halaman ini membandingkan isi cadangan dengan nilai yang tersimpan sekarang.</strong>
            Tujuannya supaya Bapak/Ibu bisa melihat lebih dulu apakah cadangan ini memang berisi nilai
            yang hilang, sebelum memutuskan memulihkannya. Tidak ada nilai yang berubah saat halaman ini dibuka.
            <br>
            <span class="text-muted">
                Cara membaca: angka di kolom <strong>Cadangan</strong> adalah nilai pada saat cadangan dibuat,
                sedangkan <strong>Sekarang</strong> adalah nilai yang tersimpan saat ini.
                Baris berwarna hijau berarti cadangan menyelamatkan nilai yang sekarang hilang.
            </span>
            <br>
            <span class="text-muted">
                <strong>Ingin memulihkan sebagian santri saja?</strong>
                Centang nama santri pada kolom paling kiri, lalu tekan
                <em>Pulihkan yang dicentang</em> di bagian bawah tabel. Santri lain tidak akan berubah.
            </span>
        </div>
    </div>

    {{-- Kartu statistik: pola yang sama dengan halaman Data GTK. --}}
    <div class="row g-3 mb-1">
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-success-subtle rounded fs-2">
                                <i class="ri-arrow-go-back-line text-success"></i>
                            </span>
                        </div>
                        <div>
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Nilai hilang bisa dipulihkan</p>
                            <h3 class="fw-bold ff-secondary mb-0">
                                {{ number_format($ringkasan['hilang']) }}
                                <small class="fw-normal text-muted ms-1" style="font-size:12px;">siswa</small>
                            </h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 mt-2 penjelasan">
                        Nilainya ada di cadangan ini, tetapi hilang di data sekarang.
                    </p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-warning-subtle rounded fs-2">
                                <i class="ri-edit-circle-line text-warning"></i>
                            </span>
                        </div>
                        <div>
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Nilai berubah</p>
                            <h3 class="fw-bold ff-secondary mb-0">
                                {{ number_format($ringkasan['cadangan_lebih_lengkap']) }}
                                <small class="fw-normal text-muted ms-1" style="font-size:12px;">siswa</small>
                            </h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 mt-2 penjelasan">
                        Nilainya berbeda antara cadangan dan data sekarang.
                    </p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-danger-subtle rounded fs-2">
                                <i class="ri-error-warning-line text-danger"></i>
                            </span>
                        </div>
                        <div>
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Cadangan lebih kosong</p>
                            <h3 class="fw-bold ff-secondary mb-0">
                                {{ number_format($ringkasan['sekarang_lebih_lengkap']) }}
                                <small class="fw-normal text-muted ms-1" style="font-size:12px;">siswa</small>
                            </h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 mt-2 penjelasan">
                        Cadangan ini kosong, padahal sekarang sudah ada nilainya.
                    </p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card card-animate h-90">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-secondary-subtle rounded fs-2">
                                <i class="ri-group-line text-secondary"></i>
                            </span>
                        </div>
                        <div>
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Siswa berbeda</p>
                            <h3 class="fw-bold ff-secondary mb-0">
                                {{ number_format($ringkasan['beda']) }}
                                <small class="fw-normal text-muted ms-1" style="font-size:12px;">dari {{ count($baris) }}</small>
                            </h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0 mt-2 penjelasan">
                        Jumlah siswa yang nilainya tidak sama dengan sekarang.
                    </p>
                </div>
            </div>
        </div>
    </div>

    @if ($ringkasan['sekarang_lebih_lengkap'] > 0)
        <div class="alert alert-warning d-flex gap-2 align-items-start mt-3">
            <i class="ri-alert-line fs-18"></i>
            <div class="penjelasan">
                <strong>Hati-hati sebelum memulihkan.</strong>
                Sebagian isi cadangan ini lebih kosong daripada data sekarang. Kalau dipulihkan,
                nilai yang sekarang sudah terisi pada baris tersebut akan ikut terhapus.
                Baris seperti ini ditandai merah pada tabel di bawah.
            </div>
        </div>
    @endif

    @if (! empty($configBeda))
        <div class="alert alert-info d-flex gap-2 align-items-start mt-3">
            <i class="ri-information-line fs-18"></i>
            <div class="penjelasan">
                <strong>Pengaturan buku ikut berbeda.</strong>
                Bobot nilai atau susunan kolom pada cadangan ini berbeda dengan pengaturan sekarang
                (<strong>{{ implode(', ', $configBeda) }}</strong>). Memulihkan cadangan akan mengembalikan
                pengaturan tersebut juga.
            </div>
        </div>
    @endif

    <div class="row mt-3">
        <div class="col-lg-12">
            <div class="card" id="cadanganPreview">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-4 align-items-center">
                        <div class="col-sm">
                            <div>
                                <h5 class="card-title mb-0">
                                    Perbandingan nilai — {{ $book->subject?->name ?? 'Buku nilai' }} · {{ $book->studyGroup?->name }}
                                </h5>
                                <p class="text-muted mb-0">
                                    <span class="badge bg-primary-subtle text-primary">{{ $backup->created_at?->translatedFormat('d M Y, H:i') }}</span>
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $backup->sourceLabel() }}</span>
                                    <span class="text-muted ms-2" style="font-size:12px;">
                                        <i class="ri-user-line me-1"></i>{{ $backup->creator?->name ?? '—' }}
                                    </span>
                                </p>
                            </div>
                        </div>
                        <div class="col-sm-auto">
                            <a href="{{ $link('user.schools.guru-mapel.cadangan') }}" class="btn btn-light border">
                                <i class="ri-arrow-left-line me-1"></i> Daftar cadangan
                            </a>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    {{-- Keterangan warna: apa arti tiap penanda. --}}
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="legend-bantu penjelasan me-1">Arti warna baris:</span>
                        <span class="badge bg-success-subtle text-success"><i class="ri-checkbox-circle-line me-1"></i>Nilai hilang — cadangan bisa mengembalikannya</span>
                        <span class="badge bg-warning-subtle text-warning"><i class="ri-edit-circle-line me-1"></i>Berbeda — nilainya tidak sama</span>
                        <span class="badge bg-danger-subtle text-danger"><i class="ri-close-circle-line me-1"></i>Cadangan kosong — jangan dipulihkan</span>
                    </div>

                    {{-- Satu formulir untuk semua centang; tombolnya di footer tabel. --}}
                    <form method="POST"
                          id="formPulihkanSantri"
                          action="{{ $link('user.schools.guru-mapel.cadangan.pulihkan-santri', ['backupId' => $backup->id]) }}">
                        @csrf

                        @php
                            // Header tiga baris:
                            //   1. nama grup (di-merge seluas rentangnya),
                            //   2. nama kolom (2 sel: Cadangan & Sekarang),
                            //   3. label Cadangan / Sekarang.
                            // Grup yang sama dan berdampingan dihitung sekali,
                            // jadi "Sumatif Harian" = satu sel selebar jumlah
                            // kolom sumatif (bukan satu sel per kolom).
                            $grupBaris = [];
                            foreach ($kolom as $field => $meta) {
                                $grupBaris[] = $meta['grup'] ?? '';
                            }

                            $rentangGrup = [];
                            foreach ($grupBaris as $grup) {
                                $terakhir = array_key_last($rentangGrup);
                                if ($terakhir !== null && $rentangGrup[$terakhir][0] === $grup) {
                                    $rentangGrup[$terakhir][1]++;
                                } else {
                                    $rentangGrup[] = [$grup, 1];
                                }
                            }
                            $jumlahKolom = count($kolom);
                        @endphp

                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="legend-bantu penjelasan">
                                <i class="ri-layout-column-line me-1"></i>
                                {{ $jumlahKolom }} kolom nilai, susunannya sama dengan tabel isian.
                                Geser tabel ke samping untuk melihat kolom lainnya.
                            </span>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            @unless ($isArsip)
                                <button type="button" class="btn btn-sm btn-light border" id="btnPilihBeda">
                                    <i class="ri-checkbox-multiple-line me-1"></i> Centang semua yang berbeda
                                </button>
                                <button type="button" class="btn btn-sm btn-light border" id="btnKosongkanPilih">
                                    <i class="ri-close-line me-1"></i> Hapus centang
                                </button>
                            @endunless
                            <span class="legend-bantu penjelasan" id="infoPilih">Belum ada santri yang dicentang.</span>
                        </div>

                        <div class="table-container" style="position:relative;width:100%;overflow-x:auto;">
                            <table class="table table-hover align-middle cadangan-table mb-0">
                                <thead class="table-light">
                                    {{-- Baris 1: grup. Rentang kosong tetap memakai
                                         colspan agar jumlah sel seimbang. --}}
                                    <tr>
                                        @unless ($isArsip)
                                            <th rowspan="3" class="col-pilih">
                                                <input type="checkbox" class="form-check-input" id="pilihSemuaBeda"
                                                       aria-label="Centang semua santri yang nilainya berbeda">
                                            </th>
                                        @endunless
                                        <th rowspan="3" class="col-nama">Nama Siswa</th>
                                        @foreach ($rentangGrup as [$grup, $lebar])
                                            @if ($grup !== '')
                                                {{-- Merge: satu sel selebar seluruh kolom grup. --}}
                                                <th colspan="{{ $lebar * 2 }}"
                                                    class="text-center grup-kolom">{{ $grup }}</th>
                                            @else
                                                {{-- Kolom tanpa grup: penahan kosong per sel
                                                     agar judul grup di kiri tetap sejajar. --}}
                                                @for ($i = 0; $i < $lebar * 2; $i++)
                                                    <th class="grup-kosong"></th>
                                                @endfor
                                            @endif
                                        @endforeach
                                        <th rowspan="3" class="text-center col-kondisi"><span class="d-lg-none">Kondisi</span></th>
                                    </tr>
                                    {{-- Baris 2: nama kolom + bobot, masing-masing 2 sel
                                         (Cadangan & Sekarang). --}}
                                    <tr>
                                        @foreach ($kolom as $field => $meta)
                                            <th colspan="2" class="text-center kolom-judul">
                                                {{ $meta['label'] }}
                                                @if (! empty($meta['bobot']))
                                                    <small class="d-block bobot-kolom">{{ $meta['bobot'] }}</small>
                                                @elseif (! empty($meta['sub']))
                                                    <small class="d-block bobot-kolom">{{ $meta['sub'] }}</small>
                                                @endif
                                            </th>
                                        @endforeach
                                    </tr>
                                    {{-- Baris 3: Cadangan / Sekarang untuk tiap kolom. --}}
                                    <tr>
                                        @foreach ($kolom as $field => $meta)
                                            <th class="text-center text-muted sub-kolom">Cadangan</th>
                                            <th class="text-center text-muted col-sekarang sub-kolom">Sekarang</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($baris as $item)
                                        @php
                                            $meta = $kondisiMeta[$item['kondisi']] ?? $kondisiMeta['sama'];
                                            $kelasBaris = trim(($meta['baris'] ?: 'baris-sama'));
                                        @endphp
                                        <tr class="{{ $kelasBaris }}" data-ada-beda="{{ $item['ada_beda'] ? '1' : '0' }}">
                                            @unless ($isArsip)
                                                <td class="col-pilih">
                                                    <input type="checkbox"
                                                           class="form-check-input pilih-santri"
                                                           name="student_ids[]"
                                                           value="{{ $item['student_id'] }}"
                                                           data-nama="{{ $item['nama'] }}"
                                                           aria-label="Pilih {{ $item['nama'] }}">
                                                </td>
                                            @endunless
                                            <td class="col-nama">
                                                <span class="fw-medium">{{ $item['nama'] }}</span>
                                            </td>

                                            @foreach ($item['sel'] as $field => $sel)
                                                @php
                                                    $beda = $sel['status'] === 'beda';
                                                    $cad = $fmt($sel['cadangan']);
                                                    $sek = $fmt($sel['sekarang']);
                                                @endphp
                                                <td class="angka {{ $cad === null ? 'angka-kosong' : ($beda ? 'angka-beda-cadangan' : '') }}">
                                                    {{ $cad ?? '—' }}
                                                </td>
                                                <td class="angka col-sekarang {{ $sek === null ? 'angka-kosong' : ($beda ? 'angka-beda-sekarang' : '') }}">
                                                    {{ $sek ?? '—' }}
                                                </td>
                                            @endforeach

                                            <td class="text-center col-kondisi">
                                                <span class="badge bg-{{ $meta['badge'] }}-subtle text-{{ $meta['badge'] }}">
                                                    <i class="{{ $meta['ikon'] }} me-1"></i>{{ $meta['label'] }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ count($kolom) * 2 + ($isArsip ? 2 : 3) }}" class="text-center text-muted py-4">
                                                Tidak ada siswa pada rombel ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @unless ($isArsip)
                            <div class="bar-pulih-sebagian border-top-dashed bg-body d-flex flex-wrap gap-3 align-items-center px-3 py-3 mt-0">
                                <div class="penjelasan">
                                    <strong>Pulihkan sebagian santri.</strong>
                                    <span class="legend-bantu">
                                        Hanya santri yang dicentang yang nilainya dikembalikan ke isi cadangan ini.
                                        Santri lain, termasuk yang tidak tampil di tabel, tidak disentuh.
                                        Isi buku sekarang dicadangkan lebih dulu, jadi pemulihan masih bisa dibatalkan.
                                    </span>
                                </div>
                                <button type="submit" class="btn btn-success ms-auto" id="btnPulihkanTerpilih" disabled>
                                    <i class="ri-checkbox-multiple-line me-1"></i> Pulihkan yang dicentang
                                </button>
                            </div>
                        @endunless
                    </form>
                </div>

                <div class="card-footer d-flex flex-wrap gap-3 align-items-center">
                    <div class="penjelasan text-muted">
                        <i class="ri-file-list-3-line me-1"></i>
                        Penilaian formatif: {{ $jumlahFormatifCadangan }} baris di cadangan ·
                        {{ $jumlahFormatifSekarang }} baris sekarang.
                        Isi buku sebelum dipulihkan ikut dicadangkan, jadi pemulihan masih bisa dibatalkan.
                    </div>

                    @if (! $isArsip)
                        <form method="POST"
                              action="{{ $link('user.schools.guru-mapel.cadangan.pulihkan', ['backupId' => $backup->id]) }}"
                              class="ms-auto"
                              onsubmit="return confirm('Pulihkan SELURUH nilai buku dari cadangan {{ $backup->created_at?->format('d M Y H:i') }}? Nilai sekarang dicadangkan lebih dulu, jadi masih bisa dibatalkan.\n\nBila hanya ingin memulihkan sebagian santri, tekan Batal lalu centang namanya pada tabel.');">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="ri-history-line me-1"></i> Pulihkan seluruh buku
                            </button>
                        </form>
                    @else
                        <span class="badge bg-secondary-subtle text-secondary ms-auto">
                            <i class="ri-lock-line me-1"></i>Buku arsip — hanya bisa dibaca
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        (function () {
            const form = document.getElementById('formPulihkanSantri');
            if (!form) return;

            const kotak = Array.from(form.querySelectorAll('.pilih-santri'));
            const tombol = document.getElementById('btnPulihkanTerpilih');
            const info = document.getElementById('infoPilih');
            const btnBeda = document.getElementById('btnPilihBeda');
            const btnKosong = document.getElementById('btnKosongkanPilih');

            function segarkan() {
                const dipilih = kotak.filter((k) => k.checked);

                kotak.forEach((k) => k.closest('tr').classList.toggle('baris-dipilih', k.checked));

                if (tombol) tombol.disabled = dipilih.length === 0;

                if (info) {
                    if (dipilih.length === 0) {
                        info.textContent = 'Belum ada santri yang dicentang.';
                    } else {
                        const nama = dipilih.slice(0, 3).map((k) => k.dataset.nama).join(', ');
                        info.textContent = dipilih.length + ' santri dipilih'
                            + (dipilih.length > 3 ? ' (' + nama + ', …)' : ' (' + nama + ')');
                    }
                }
            }

            kotak.forEach((k) => k.addEventListener('change', segarkan));

            // Centang di kepala tabel = centang semua santri yang berbeda.
            const pilihSemua = document.getElementById('pilihSemuaBeda');
            if (pilihSemua) {
                pilihSemua.addEventListener('change', function () {
                    kotak.forEach((k) => {
                        if (k.closest('tr').dataset.adaBeda === '1') k.checked = pilihSemua.checked;
                    });
                    segarkan();
                });
            }

            if (btnBeda) {
                btnBeda.addEventListener('click', function () {
                    kotak.forEach((k) => {
                        if (k.closest('tr').dataset.adaBeda === '1') k.checked = true;
                    });
                    segarkan();
                });
            }

            if (btnKosong) {
                btnKosong.addEventListener('click', function () {
                    kotak.forEach((k) => { k.checked = false; });
                    segarkan();
                });
            }

            // Konfirmasi sekali lagi sebelum menulis: pemulihan mengubah nilai.
            form.addEventListener('submit', function (e) {
                const dipilih = kotak.filter((k) => k.checked);
                if (dipilih.length === 0) {
                    e.preventDefault();
                    return;
                }

                const nama = dipilih.map((k) => k.dataset.nama).join(', ');
                if (!confirm('Pulihkan nilai ' + dipilih.length + ' santri ini ke isi cadangan?\n\n' + nama
                    + '\n\nNilai santri lain tidak akan berubah. Isi buku sekarang dicadangkan lebih dulu.')) {
                    e.preventDefault();
                }
            });

            segarkan();
        })();
    </script>
@endsection

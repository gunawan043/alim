@extends('layouts.master')
@section('title') Nilai Sumatif @endsection

@section('content')
    @php
        // Tampilan angka buku nilai mengikuti pembulatan sekolah.
        // Presisi 2 desimal; nol desimal yang tidak perlu dibuang.
        $nilaiRounding = $nilaiRounding ?? \App\Support\NilaiRounding::NEAREST;
        $fmtBuku = fn ($value, string $empty = '—') => \App\Support\NilaiRounding::formatTrimmed(
            $value !== null ? (float) $value : null,
            $nilaiRounding,
            2,
            $empty,
        );
        $fmtBukuInput = fn ($value) => $value !== null && $value !== ''
            ? \App\Support\NilaiRounding::formatTrimmed((float) $value, \App\Support\NilaiRounding::DECIMAL, 2, '')
            : '';
        // Angka otomatis pada kolom isian manual (NR Final) ditulis sebagai
        // value dengan latar abu, bukan placeholder: guru harus bisa
        // menyalinnya ke Excel, dan placeholder tidak ikut tersalin.
        $autoNilai = fn ($value) => $value !== null && $value !== '' ? (float) $value : null;
        // Angka NR Final otomatis mengikuti aturan tampilan sekolah: mode
        // "terdekat" menampilkan 89 (bukan 89.17). Nilai tersimpan tetap
        // desimalnya; pembulatan hanya untuk yang dibaca guru.
        $tampilOtomatis = fn ($value) => \App\Support\NilaiRounding::formatTrimmed(
            $value !== null ? (float) $value : null,
            $nilaiRounding,
            2,
            '',
        );
    @endphp
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Nilai Sumatif @endslot
        @slot('title') Nilai Sumatif @endslot
    @endcomponent

    @if($isArsip ?? false)
        <div class="alert alert-secondary d-flex align-items-center gap-2 mb-3">
            <i class="ri-archive-line fs-5"></i>
            <div class="small">
                <strong>Buku arsip (tahun ajaran {{ $book['adminBook']->academicYear->name ?? 'lalu' }}).</strong>
                Nilai hanya dapat dilihat. Perubahan sudah tidak dapat disimpan karena tahun ajarannya
                telah berakhir.
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <style>
        .form-control {
            border: none !important;
            box-shadow: none !important;
            outline: none;
        }

        /* NR Final otomatis tampil sebagai value (bisa disalin), dibedakan
           dari koreksi manual dengan huruf miring + latar abu tipis. */
        .nrf-otomatis {
            color: #5a5f6e;
            background-color: #eef1f5 !important;
            cursor: text;
        }

        .form-control:focus {
            border: none !important;
            box-shadow: none !important;
            outline: none;
        }

        /* Peringatan Nilai Murni kosong: ikon kecil di sudut sel, tidak
           menambah tinggi baris tabel. */
        td .murni-warning:not(.d-none) {
            position: absolute;
            top: 0;
            right: 2px;
            display: inline-block;
            font-size: .7rem;
            line-height: 1;
            pointer-events: auto;
            cursor: help;
        }

        #sumatif-table tbody td:has(.murni-warning) {
            position: relative;
        }

        /* Baris yang ditolak server (mis. Nilai Murni kosong padahal STS
           terisi) — ditandai agar guru tahu baris mana yang belum tersimpan. */
        #form-nilai tbody tr.baris-ditolak td {
            background-color: rgba(220, 53, 69, .08) !important;
        }

        #form-nilai tbody tr.baris-ditolak td:first-child {
            box-shadow: inset 3px 0 0 #dc3545;
        }
    </style>

    {{-- Info Buku (gaya kartu Jurnal) --}}
    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Nilai Sumatif</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $book['adminBook']->subject->name ?? '-' }}</span>
                        <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas - {{ $book['adminBook']->studyGroup->name }}</span>
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($book['adminBook']->semester) }}</span>
                        <span class="badge bg-warning-subtle text-warning"><i class="ri-calendar-2-line me-1"></i>{{ $book['adminBook']->academicYear->name ?? '-' }}</span>
                        <span id="autosave-indicator" class="badge bg-light text-primary border d-flex align-items-center gap-1" style="font-size:.75rem;">
                            <span id="autosave-dot" class="rounded-circle bg-secondary" style="width:8px;height:8px;display:inline-block;"></span>
                            <span id="autosave-text">Menunggu perubahan…</span>
                        </span>
                    </div>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    @php $ab = $book['adminBook']; @endphp
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="autoPublishToggle"
                               {{ $ab->auto_publish ? 'checked' : '' }}>
                        <label class="form-check-label small" for="autoPublishToggle">
                            Auto publish
                        </label>
                    </div>
                    @if($ab->auto_publish)
                        <span class="badge bg-success-subtle text-success" style="font-size:11px;padding:6px 10px;">
                            <i class="ri-flashlight-line me-1"></i>Nilai langsung terbaca wali
                        </span>
                    @endif
                    @if(! $ab->auto_publish && $ab->isPublished())
                        <span class="badge bg-success-subtle text-success" style="font-size:11px;padding:6px 10px;">
                            <i class="ri-eye-line me-1"></i>Dipublikasikan ke wali
                        </span>
                        <form method="POST" action="{{ route('user.schools.nilai-kelas.buku.unpublish', ['userId' => $userId, 'studyGroupId' => $ab->study_group_id, 'adminBookId' => $ab->id]) }}"
                              class="d-inline" onsubmit="return confirm('Batalkan publikasi nilai buku ini?')">
                            @csrf
                            <button class="btn btn-outline-danger btn-sm"><i class="ri-eye-off-line me-1"></i>Batalkan Publish</button>
                        </form>
                    @elseif(! $ab->auto_publish)
                        <form method="POST" action="{{ route('user.schools.nilai-kelas.buku.publish', ['userId' => $userId, 'studyGroupId' => $ab->study_group_id, 'adminBookId' => $ab->id]) }}"
                              class="d-inline" onsubmit="return confirm('Publikasikan nilai buku ini ke wali santri?')">
                            @csrf
                            <button class="btn btn-success btn-sm"><i class="ri-send-plane-line me-1"></i>Publish ke Wali</button>
                        </form>
                    @endif
                    <a href="{{ route('user.kurikulum.realisasi.index', ['userId' => $userId, 'academic_year_id' => $book['adminBook']->academic_year_id, 'semester' => $book['adminBook']->semester]) }}" class="btn btn-soft-primary btn-sm">
                        <i class="ri-line-chart-line me-1"></i> Realisasi
                    </a>
                    <a class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" href="#collapseBobotNR" role="button" aria-expanded="false" aria-controls="collapseBobotNR">
                        <i class="ri-settings-3-line me-1"></i> Pengaturan NR Final
                    </a>
                    <a href="{{ route('user.schools.guru-mapel.export', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}"
                       class="btn btn-outline-secondary btn-sm"
                       title="Unduh seluruh tab Buku Nilai sebagai sheet Excel">
                        <i class="ri-file-excel-2-line me-1"></i> Export Excel
                    </a>
                    <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#guardianColumnsModal">
                        <i class="ri-eye-line me-1"></i> Kolom Wali &amp; API
                        <span class="badge bg-success-subtle text-success ms-1" id="guardian-visible-count">{{ count($guardianVisibleColumns) }}</span>
                    </button>
                    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $b->id]) }}" {{ $b->id == $book['adminBook']->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            {{-- Collapsible: Pengaturan Bobot NR Final --}}
            <div class="collapse mt-2" id="collapseBobotNR">
                <div class="border rounded p-2" style="background:#f8f9fa;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="fw-semibold" style="font-size:.75rem;">Bobot NR Final:</span>
                        <div class="input-group input-group-sm" style="width:120px;">
                            <span class="input-group-text" style="font-size:.7rem;">RS %</span>
                            <input type="number" id="wRs" class="form-control" min="0" max="100" step="0.5"
                                value="{{ $book['adminBook']->nr_final_weight_rs ?? 50.0 }}">
                        </div>
                        <div class="input-group input-group-sm" style="width:120px;">
                            <span class="input-group-text" style="font-size:.7rem;">STS %</span>
                            <input type="number" id="wSts" class="form-control" min="0" max="100" step="0.5"
                                value="{{ $book['adminBook']->nr_final_weight_sts ?? 25.0 }}">
                        </div>
                        <div class="input-group input-group-sm" style="width:120px;">
                            <span class="input-group-text" style="font-size:.7rem;">SAS %</span>
                            <input type="number" id="wSas" class="form-control" min="0" max="100" step="0.5"
                                value="{{ $book['adminBook']->nr_final_weight_sas ?? 25.0 }}">
                        </div>
                        <div id="bobot-sum" class="badge bg-secondary" style="font-size:.7rem;">Total: 100%</div>
                        <span id="bobot-status" class="text-muted" style="font-size:.7rem;"></span>
                    </div>
                    <div class="text-muted mt-1" style="font-size:.7rem;">
                        <i class="ri-information-line me-1"></i>
                        Persentase di sini adalah <strong>bobot</strong> tiap komponen pada nilai akhir.
                        Contoh: RS 50% + STS 25% + SAS 25% = NR Final
                        (RS×50 + STS×25 + SAS×25) ÷ 100. Bila semua bobot dibuat 0,
                        NR Final menjadi rata-rata biasa dari RS, STS, dan SAS.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <div class="card">
                <div class="card-header border-bottom-dashed py-2 d-flex flex-wrap align-items-center gap-2">
                    <div class="d-flex gap-1 flex-wrap">
                        <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Presensi Siswa</a>
                        <a href="{{ route('user.schools.guru-mapel.w2', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
                        <a href="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-primary">Nilai Sumatif</a>
                        <a href="{{ route('user.schools.guru-mapel.w4', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Asesmen Formatif</a>
                        <a href="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Penghargaan Akademik</a>
                        <a href="{{ route('user.schools.guru-mapel.w6', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary">Catatan Guru</a>
                        <a href="{{ route('user.schools.guru-mapel.cadangan', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}" class="btn btn-outline-secondary" title="Cadangan isi buku nilai">
                            <i class="ri-database-2-line me-1"></i> Cadangan Nilai
                        </a>
                    </div>
                    @include('partials.urutan-santri', [
                        'urutanStudyGroupId' => $book['adminBook']->study_group_id,
                        'urutanUserId' => $userId,
                        'urutanAktif' => $studentOrder ?? null,
                        'urutanBolehSimpan' => $canManageStudentOrder ?? false,
                        'urutanCatatan' => \App\Support\StudentOrder::label($studentOrder ?? \App\Support\StudentOrder::NIS),
                    ])

                    {{-- Kunci RSA & NR Murni: berlaku seluruh satuan pendidikan. --}}
                    @if($canManageStudentOrder ?? false)
                        <form method="POST"
                              action="{{ route('user.schools.nilai-kelas.kunci-nilai-turunan', ['userId' => $userId, 'studyGroupId' => $book['adminBook']->study_group_id]) }}"
                              class="d-flex align-items-center gap-1 mb-0">
                            @csrf
                            <input type="hidden" name="locked" value="{{ ($nilaiTurunanLocked ?? false) ? 0 : 1 }}">
                            <button type="submit"
                                    class="btn btn-sm {{ ($nilaiTurunanLocked ?? false) ? 'btn-warning' : 'btn-outline-secondary' }}"
                                    title="{{ ($nilaiTurunanLocked ?? false) ? 'Klik untuk membuka koreksi manual RSA & NR Murni' : 'Kunci RSA & NR Murni agar hanya dihitung otomatis' }}">
                                <i class="ri-{{ ($nilaiTurunanLocked ?? false) ? 'lock-2-line' : 'lock-unlock-line' }} me-1"></i>
                                {{ ($nilaiTurunanLocked ?? false) ? 'RSA & NR Murni Terkunci' : 'Kunci RSA & NR Murni' }}
                            </button>
                        </form>
                    @elseif($nilaiTurunanLocked ?? false)
                        <span class="badge bg-warning-subtle text-warning border" style="font-size:10px;"
                              title="Diatur oleh TU, Waka, atau Kepala Satuan Pendidikan">
                            <i class="ri-lock-2-line me-1"></i>RSA &amp; NR Murni dikunci
                        </span>
                    @endif
                </div>

                <form id="form-nilai" method="POST" action="{{ route('user.schools.guru-mapel.w3.store', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}">
                    @csrf
                    @php $autosaveUrl = route('user.schools.guru-mapel.autosave', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]); @endphp
                    <div class="table-responsive nilai-scroll mx-3 my-3">
                        <table id="sumatif-table" class="table table-bordered table-hover align-middle mb-0 js-tools-table">
                            <thead class="table-light">
                                <tr>
                                    <th rowspan="2" style="vertical-align:middle;text-align:center;">#</th>
                                    <th rowspan="2" style="vertical-align:middle;text-align:center;">NIS</th>
                                    <th rowspan="2" style="vertical-align:middle;text-align:center;">Nama Siswa</th>
                                    @if($isHadits ?? false)
                                        <th rowspan="2" style="vertical-align:middle;min-width:90px;text-align:center;background:#fdf3d7;"
                                            title="Jumlah hafalan santri (tidak ikut rata-rata nilai)">
                                            <i class="ri-book-read-line"></i> Jumlah Hafalan
                                        </th>
                                    @endif
                                    <th colspan="{{ count($columns) }}" style="vertical-align:middle;text-align:center;">
                                        Sumatif Harian
                                        <button type="button" class="btn btn-outline-primary btn-sm ms-2 py-0 px-2" style="font-size:.65rem;"
                                                data-bs-toggle="modal" data-bs-target="#kolomModal">
                                            <i class="ri-settings-3-line"></i> Kelola Kolom
                                        </button>
                                    </th>
                                    <th rowspan="2" style="vertical-align:middle;min-width:65px;text-align:center;">RS<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $book['adminBook']->nr_final_weight_rs ?? 50.0 }}%</small></th>
                                    <th rowspan="2" style="vertical-align:middle;min-width:75px;text-align:center;">Nilai Murni<br>STS</th>
                                    @if($stsColumns === [])
                                        <th rowspan="2" style="vertical-align:middle;min-width:65px;text-align:center;">STS<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $book['adminBook']->nr_final_weight_sts ?? 25.0 }}%</small>
                                            <button type="button" class="btn btn-outline-secondary btn-sm mt-1 py-0 px-1 d-block mx-auto" style="font-size:.6rem;"
                                                    onclick="komponenOpen('sts')" title="Aktifkan komponen Praktik/Tulis">
                                                <i class="ri-settings-3-line"></i> Komponen
                                            </button>
                                        </th>
                                    @else
                                        <th colspan="{{ count($stsColumns) + 1 }}" style="vertical-align:middle;text-align:center;">
                                            STS<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $book['adminBook']->nr_final_weight_sts ?? 25.0 }}%</small>
                                            <button type="button" class="btn btn-outline-primary btn-sm ms-2 py-0 px-2" style="font-size:.65rem;"
                                                    onclick="komponenOpen('sts')">
                                                <i class="ri-settings-3-line"></i> Komponen
                                            </button>
                                        </th>
                                    @endif
                                    <th rowspan="2" style="vertical-align:middle;min-width:75px;text-align:center;">Nilai Murni<br>SAS</th>
                                    @if($sasColumns === [])
                                        <th rowspan="2" style="vertical-align:middle;min-width:65px;text-align:center;">SAS<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $book['adminBook']->nr_final_weight_sas ?? 25.0 }}%</small>
                                            <button type="button" class="btn btn-outline-secondary btn-sm mt-1 py-0 px-1 d-block mx-auto" style="font-size:.6rem;"
                                                    onclick="komponenOpen('sas')" title="Aktifkan komponen Praktik/Tulis">
                                                <i class="ri-settings-3-line"></i> Komponen
                                            </button>
                                        </th>
                                    @else
                                        <th colspan="{{ count($sasColumns) + 1 }}" style="vertical-align:middle;text-align:center;">
                                            SAS<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $book['adminBook']->nr_final_weight_sas ?? 25.0 }}%</small>
                                            <button type="button" class="btn btn-outline-primary btn-sm ms-2 py-0 px-2" style="font-size:.65rem;"
                                                    onclick="komponenOpen('sas')">
                                                <i class="ri-settings-3-line"></i> Komponen
                                            </button>
                                        </th>
                                    @endif
                                    <th rowspan="2" style="vertical-align:middle;min-width:65px;text-align:center;">RSA</th>
                                    <th rowspan="2" style="vertical-align:middle;min-width:65px;text-align:center;">NR Murni</th>
                                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Raport STS</th>
                                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">NR Final</th>
                                    <th rowspan="2" style="vertical-align:middle;min-width:240px;text-align:center;">Ket.</th>
                                </tr>
                                <tr>
                                    @foreach($columns as $col)
                                        <th style="text-align:center;min-width:65px;" title="{{ $col['legacy'] ? 'Kolom legacy (S1–S6)' : 'Kolom tambahan' }}">
                                            {{ $col['label'] }}
                                        </th>
                                    @endforeach
                                    @if($stsColumns !== [])
                                        @foreach($stsColumns as $col)
                                            <th style="text-align:center;min-width:60px;" title="Komponen STS — {{ $col['label'] }}{{ ($col['bobot'] ?? null) ? ' (bobot '.$col['bobot'].'%)' : '' }}">{{ $col['label'] }}@if(($col['bobot'] ?? null))<br><small style="font-size:.6rem;color:#6c757d;">{{ $col['bobot'] }}%</small>@endif</th>
                                        @endforeach
                                        <th style="text-align:center;min-width:60px;" title="Nilai akhir STS = rata-rata {{ collect($stsColumns)->contains(fn ($c) => ($c['bobot'] ?? null) > 0) ? 'tertimbang' : 'komponen' }}">Nilai</th>
                                    @endif
                                    @if($sasColumns !== [])
                                        @foreach($sasColumns as $col)
                                            <th style="text-align:center;min-width:60px;" title="Komponen SAS — {{ $col['label'] }}{{ ($col['bobot'] ?? null) ? ' (bobot '.$col['bobot'].'%)' : '' }}">{{ $col['label'] }}@if(($col['bobot'] ?? null))<br><small style="font-size:.6rem;color:#6c757d;">{{ $col['bobot'] }}%</small>@endif</th>
                                        @endforeach
                                        <th style="text-align:center;min-width:60px;" title="Nilai akhir SAS = rata-rata {{ collect($sasColumns)->contains(fn ($c) => ($c['bobot'] ?? null) > 0) ? 'tertimbang' : 'komponen' }}">Nilai</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($students as $i => $s)
                                @php $n = $sumatifMap->get($s->student_id); $shVals = $shMap[$s->student_id] ?? []; @endphp
                                <tr>
                                    <td class="text-center fw-bold text-muted">{{ $i + 1 }}</td>
                                    <td class="text-muted text-center"><code>{{ $s->student->nis ?? '-' }}</code></td>
<td><span class="">{{ mb_strtoupper($s->student->name) }}</span>                                    </td>
                                    @if($isHadits ?? false)
                                        <td class="p-0" style="background:#fdf3d7;">
                                            <input type="text" class="hafalan-input"
                                                   name="sumatif[{{ $s->student_id }}][jumlah_hafalan]"
                                                   value="{{ $n?->jumlah_hafalan !== null ? $n->jumlah_hafalan : '' }}"
                                                   maxlength="100" placeholder="---"
                                                   title="Jumlah hafalan santri (angka atau teks) — tidak ikut rata-rata nilai"
                                                   style="width:100%;text-align:center;background:transparent;border:none;text-align-last:center;font-weight:600;">
                                        </td>
                                    @endif
                                    @foreach($columns as $col)
                                        @if($col['id'] === 's6')
                                            @php
                                                $fmtS6 = $formatifMap[$s->student_id] ?? null;
                                                $s6Val = $n?->s6 ?? ($fmtS6?->nr_final !== null ? (float) $fmtS6->nr_final : null);
                                            @endphp
                                            <td class="text-center" style="font-style:italic;" title="S6 otomatis = rata-rata Penilaian Asesmen Formatif">
                                                <span id="s6-{{ $s->student_id }}">{{ $fmtBuku($s6Val) }}</span>
                                            </td>
                                        @else
                                        <td>
                                            <input type="number" name="sumatif[{{ $s->student_id }}][sh][{{ $col['id'] }}]"
                                                   value="{{ $fmtBukuInput($shVals[$col['id']] ?? null) }}"
                                                   min="0" max="100" placeholder="---"
                                                   style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;">
                                        </td>
                                        @endif
                                    @endforeach
                                    <td class="bg-light text-center" style="font-style:italic;color:#6c757d;">
                                        <span id="rs-{{ $s->student_id }}" data-student="{{ $s->student_id }}">{{ $fmtBuku($n?->rs, '-') }}</span>
                                    </td>
                                    <td>
                                        <input type="number" name="sumatif[{{ $s->student_id }}][sts_murni]" value="{{ $fmtBukuInput($n?->sts_murni) }}" min="0" max="100" placeholder="---" class="murni-sts" title="Nilai hasil ujian STS (tanpa elemen lain)" style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;">
                                        {{-- Peringatan: STS terisi tanpa Nilai Murni. Simpanan tetap
                                             berhasil, tetapi murni perlu dilengkapi sebagai rujukan. --}}
                                        <span class="murni-warning text-warning d-none" data-murni-for="sts"
                                              title="STS sudah terisi tetapi Nilai Murni STS kosong — lengkapi sebagai rujukan.">
                                            <i class="ri-alert-line"></i>
                                        </span>
                                    </td>
                                    @if($stsColumns === [])
                                        <td><input type="number" name="sumatif[{{ $s->student_id }}][sts]" value="{{ $fmtBukuInput($n?->sts) }}" min="0" max="100" placeholder="---" class="input-sts" @if(! ($murniOptional ?? false) && ($n->sts_murni ?? null) === null) readonly @endif title="{{ ($murniOptional ?? false) ? '' : 'Wajib isi Nilai Murni STS terlebih dahulu' }}" style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    @else
                                        @php $stsVals = $stsComponentMap[$s->student_id] ?? []; @endphp
                                        @foreach($stsColumns as $col)
                                            <td><input type="number" name="sumatif[{{ $s->student_id }}][sts_components][{{ $col['id'] }}]"
                                                       value="{{ $fmtBukuInput($stsVals[$col['id']] ?? null) }}" min="0" max="100" placeholder="---"
                                                       class="komponen-input komponen-sts" data-jenis="sts" data-student="{{ $s->student_id }}" data-bobot="{{ $col['bobot'] ?? '' }}"
                                                       @if(! ($murniOptional ?? false) && ($n->sts_murni ?? null) === null) readonly @endif
                                                       title="{{ ($murniOptional ?? false) ? '' : 'Wajib isi Nilai Murni STS terlebih dahulu' }}"
                                                       style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                        @endforeach
                                        <td class="bg-light text-center" style="font-weight:600;color:#0d6efd;">
                                            <span id="sts-final-{{ $s->student_id }}">{{ $fmtBuku($n?->sts, '—') }}</span>
                                        </td>
                                    @endif
                                    <td>
                                        <input type="number" name="sumatif[{{ $s->student_id }}][sas_murni]" value="{{ $fmtBukuInput($n?->sas_murni) }}" min="0" max="100" placeholder="---" class="murni-sas" title="Nilai hasil ujian SAS (tanpa elemen lain)" style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;">
                                        <span class="murni-warning text-warning d-none" data-murni-for="sas"
                                              title="SAS sudah terisi tetapi Nilai Murni SAS kosong — lengkapi sebagai rujukan.">
                                            <i class="ri-alert-line"></i>
                                        </span>
                                    </td>
                                    @if($sasColumns === [])
                                        <td><input type="number" name="sumatif[{{ $s->student_id }}][sas]" value="{{ $fmtBukuInput($n?->sas) }}" min="0" max="100" placeholder="---" class="input-sas" @if(! ($murniOptional ?? false) && ($n->sas_murni ?? null) === null) readonly @endif title="{{ ($murniOptional ?? false) ? '' : 'Wajib isi Nilai Murni SAS terlebih dahulu' }}" style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    @else
                                        @php $sasVals = $sasComponentMap[$s->student_id] ?? []; @endphp
                                        @foreach($sasColumns as $col)
                                            <td><input type="number" name="sumatif[{{ $s->student_id }}][sas_components][{{ $col['id'] }}]"
                                                       value="{{ $fmtBukuInput($sasVals[$col['id']] ?? null) }}" min="0" max="100" placeholder="---"
                                                       class="komponen-input komponen-sas" data-jenis="sas" data-student="{{ $s->student_id }}" data-bobot="{{ $col['bobot'] ?? '' }}"
                                                       @if(! ($murniOptional ?? false) && ($n->sas_murni ?? null) === null) readonly @endif
                                                       title="{{ ($murniOptional ?? false) ? '' : 'Wajib isi Nilai Murni SAS terlebih dahulu' }}"
                                                       style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                        @endforeach
                                        <td class="bg-light text-center" style="font-weight:600;color:#0d6efd;">
                                            <span id="sas-final-{{ $s->student_id }}">{{ $fmtBuku($n?->sas, '—') }}</span>
                                        </td>
                                    @endif
                                    @php $turunanLocked = $nilaiTurunanLocked ?? false; @endphp
                                    <td class="bg-light text-center" style="font-style:italic;color:#6c757d;">
                                        {{-- RSA bisa diisi manual; kosong = otomatis (rata-rata STS & SAS).
                                             Saat terkunci, sel hanya menampilkan angka otomatis. --}}
                                        @if($turunanLocked)
                                            <span id="rsa-{{ $s->student_id }}" data-student="{{ $s->student_id }}" class="rsa-terkunci"
                                                  title="Dikunci: RSA dihitung otomatis (rata-rata STS &amp; SAS)">{{ $fmtBuku($n?->rsa, '---') }}</span>
                                        @else
                                            <input type="number" id="rsa-{{ $s->student_id }}" data-student="{{ $s->student_id }}"
                                                   name="sumatif[{{ $s->student_id }}][rsa]"
                                                   value="{{ $n?->rsa_manual ? $fmtBukuInput($n->rsa) : '' }}"
                                                   placeholder="{{ $fmtBuku($n?->rsa, '---') }}"
                                                   min="0" max="100" step="0.01"
                                                   class="rsa-input"
                                                   title="RSA manual — kosongkan untuk kembali otomatis (rata-rata STS &amp; SAS)"
                                                   style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;font-style:italic;font-weight:600;">
                                        @endif
                                    </td>
                                    <td class="bg-light text-center" style="font-style:italic;color:#6c757d;">
                                        {{-- NR Murni bisa diisi manual; kosong = otomatis (rata-rata RS & RSA). --}}
                                        @if($turunanLocked)
                                            <span id="nrm-{{ $s->student_id }}" data-student="{{ $s->student_id }}" class="rsa-terkunci"
                                                  title="Dikunci: NR Murni dihitung otomatis (rata-rata RS &amp; RSA)">{{ $fmtBuku($n?->nr_murni, '---') }}</span>
                                        @else
                                            @php
                                                $nrmOtomatis = $n?->nr_murni_manual ? null : $autoNilai($n?->nr_murni);
                                                $nrmTeks = $n?->nr_murni_manual ? $fmtBukuInput($n->nr_murni) : $tampilOtomatis($nrmOtomatis);
                                            @endphp
                                            <input type="number" id="nrm-{{ $s->student_id }}" data-student="{{ $s->student_id }}"
                                                   name="sumatif[{{ $s->student_id }}][nr_murni]"
                                                   value="{{ $nrmTeks }}"
                                                   placeholder="—"
                                                   data-otomatis="{{ $nrmTeks }}"
                                                   data-otomatis-server="{{ $nrmOtomatis !== null ? '1' : '' }}"
                                                   @class(['rsa-input', 'nr-murni-input', 'nrf-otomatis' => $nrmOtomatis !== null])
                                                   min="0" max="100" step="0.01"
                                                   title="NR Murni manual — kosongkan untuk kembali otomatis (rata-rata RS &amp; RSA)"
                                                   style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;font-style:italic;font-weight:600;">
                                        @endif
                                    </td>
                                    <td><input type="number" name="sumatif[{{ $s->student_id }}][raport_sts]" value="{{ $fmtBukuInput($n?->raport_sts) }}" min="0" max="100" placeholder="---" style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                    <td class="bg-light text-center fw-bold" style="font-style:italic;color:#0d6efd;">
                                        {{-- NR Final bisa ditimpa manual; kosong = otomatis. --}}
                                        <input type="number" id="nrf-{{ $s->student_id }}" data-student="{{ $s->student_id }}"
                                               name="sumatif[{{ $s->student_id }}][nr_final]"
                                               @php
                                                   $nrfOtomatis = $n?->nr_final_manual ? null : $autoNilai($n?->nr_final);
                                                   $nrfTeks = $n?->nr_final_manual ? $fmtBukuInput($n->nr_final) : $tampilOtomatis($nrfOtomatis);
                                               @endphp
                                               value="{{ $nrfTeks }}"
                                               placeholder="—"
                                               data-otomatis="{{ $nrfTeks }}"
                                               data-otomatis-server="{{ $nrfOtomatis !== null ? '1' : '' }}"
                                               @class(['rsa-input', 'nr-final-input', 'nrf-copyable', 'nrf-otomatis' => $nrfOtomatis !== null])
                                               min="0" max="100" step="0.01"
                                               title="NR Final manual — kosongkan untuk kembali otomatis (bobot RS, STS, dan SAS). Bisa ditempel dari Excel: klik sel lalu tekan Ctrl+V."
                                               style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;font-style:italic;font-weight:700;">
                                    </td>
                                    <td><input type="text" name="sumatif[{{ $s->student_id }}][ket]" value="{{ $n->ket ?? '' }}" placeholder="---" style="width:100%;text-align:left;background:#f8f9fa00;border:none;text-align-last:center;"></td>
                                </tr>
                                @empty
                                <tr><td colspan="{{ 13 + count($columns) + count($stsColumns) + count($sasColumns) + (($isHadits ?? false) ? 1 : 0) }}" class="text-center text-muted py-3">Belum ada siswa.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer border-top-dashed bg-light">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="text-muted">RS = Rata-rata SH &bull; STS = Sumatif Tengah Semester &bull; SAS = Sumatif Akhir Semester &bull; RSA = auto &bull; NR Final = (RS×bobot RS + STS×bobot STS + SAS×bobot SAS) ÷ 100 — boleh dikoreksi manual, bisa disalin/ditempel dari Excel</span>
                            <div id="infoTempelNrf" class="small mt-1"></div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <label class="text-muted small mb-0" style="white-space:nowrap;"><i class="ri-stack-line me-1"></i>Paket Soal Final</label>
                                    <select name="paket_soal_id" class="form-select form-select-sm" style="min-width:220px;">
                                        <option value="">— Tanpa paket (input manual) —</option>
                                        @foreach($paketOptions as $paket)
                                            <option value="{{ $paket->id }}" {{ $selectedPaketId === $paket->id ? 'selected' : '' }}>
                                                {{ $paket->kode_paket }} — {{ \Illuminate\Support\Str::limit($paket->judul, 40) }} ✓
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <span id="save-status" class="text-muted" style="font-size:.8rem;"></span>
                                <button type="submit" class="btn btn-primary">
                                    <i class="ri-save-line me-1"></i> Simpan Nilai
                                </button>
                            </div>
                        </div>
                        @if($paketOptions->isEmpty())
                            <small class="text-muted d-block mt-1">
                                Hanya paket soal <strong>final (approved + dipublikasikan)</strong> dari Bank Soal Terpusat yang dapat dipakai sebagai asesmen final.
                            </small>
                        @endif
                    </div>
                </form>
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header"><h6 class="mb-0"><i class="ri-help-line me-1 text-secondary"></i> Petunjuk Pengisian</h6></div>
                <div class="card-body" style="font-size:.75rem;">
                    <ol class="mb-0 ps-3">
                        <li class="mb-2">Isi nilai <strong>Sumatif Harian</strong> (kolom dapat ditambah melalui tombol <strong>Kelola Kolom</strong>), <strong>STS</strong>, dan <strong>SAS</strong> untuk setiap siswa (0–100).</li>
                        <li class="mb-2"><strong>RS</strong> = rata-rata semua kolom Sumatif Harian yang terisi; <strong>RSA</strong> dan <strong>NR Murni</strong> dihitung otomatis.</li>
                        <li class="mb-2"><strong>Nilai Murni STS/SAS</strong> = nilai <em>hasil ujian</em> (tanpa ditambah elemen penilaian lain). Kolom <strong>STS</strong> &amp; <strong>SAS</strong> terkunci sampai Nilai Murni terisi; setelah terisi, kolom STS/SAS otomatis mengikuti Nilai Murni dan tetap dapat dikoreksi.</li>
                        <li class="mb-2"><strong>NR Final</strong> = RS×bobot RS + STS×bobot STS + SAS×bobot SAS (aturan sama dengan Leger & Rapor). Isian manual akan dipakai sebagai nilai akhir; kosongkan untuk kembali otomatis.</li>
                        <li class="mb-2"><strong>Tempel banyak NR Final sekaligus:</strong> salin satu kolom nilai dari Excel (satu angka per baris), klik sel NR Final santri pertama, lalu tekan <kbd>Ctrl</kbd>+<kbd>V</kbd>. Nilai mengalir ke bawah sesuai urutan santri; angka di luar 0–100 dilewati.</li>
                        <li>Klik <strong>Simpan Nilai</strong> atau biarkan tersimpan otomatis (autosave) saat berpindah sel.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: peringatan Nilai Murni (konsep modal lord-icon/zoomIn) --}}
    {{-- Modal: peringatan Nilai Murni (template lord-icon / zoomIn) --}}
    <div class="modal fade zoomIn" id="murniModalW3" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mt-2 text-center">
                        <lord-icon src="https://cdn.lordicon.com/tdrtiskw.json" trigger="loop"
                            colors="primary:#f7b84b,secondary:#005981" style="width:100px;height:100px"></lord-icon>
                        <div class="mt-4 pt-2 fs-15 mx-4 mx-sm-5">
                            <h4>Nilai Murni Belum Diisi</h4>
                            <p class="text-muted mx-4 mb-0" id="murniModalW3Body">
                                Isi <strong>Nilai Murni</strong> (nilai hasil ujian, tanpa elemen lain) terlebih dahulu sebelum mengisi kolom STS/SAS.
                            </p>
                        </div>
                    </div>
                    <div class="d-flex gap-2 justify-content-center mt-4 mb-2">
                        <button type="button" class="btn w-sm btn-light" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn w-sm btn-primary" id="murniModalW3Focus">Isi Nilai Murni Sekarang</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.lordicon.com/lordicon.js"></script>

    @if(session('success'))
        {{-- Modal sukses (konsep modal lord-icon/zoomIn) --}}
        <x-modal-success id="savedModalW3" title="Tersimpan!" message="{{ session('success') }}" />
    @endif
    <style>
    /* ── Buku Nilai — tabel gaya Leger (tema terang/gelap) ── */
    .nilai-scroll { max-height: 72vh; overflow: auto; }
    #sumatif-table { font-size: 12px; }
    /* Hierarki lapisan: header identitas (40) > header lain (30) > body identitas (10) */
    #sumatif-table thead th {
        position: sticky; top: 0; z-index: 30;
        background: var(--bs-tertiary-bg); font-weight: 600;
    }
    #sumatif-table thead tr:first-child th:nth-child(-n+3) { z-index: 40; }
    #sumatif-table tbody td:nth-child(-n+3) {
        position: sticky; z-index: 10; background: var(--bs-body-bg);
    }
    #sumatif-table thead tr:first-child th:nth-child(1), #sumatif-table tbody td:nth-child(1) { left: 0; width: 50px; min-width: 50px; max-width: 50px; }
    #sumatif-table thead tr:first-child th:nth-child(2), #sumatif-table tbody td:nth-child(2) { left: 50px; width: 90px; min-width: 90px; max-width: 90px; }
    #sumatif-table thead tr:first-child th:nth-child(3), #sumatif-table tbody td:nth-child(3) { left: 140px; min-width: 200px; white-space: nowrap; }
    #sumatif-table tbody td:nth-child(3) { box-shadow: inset -1px 0 0 var(--bs-border-color); }
    /* Layar kecil: kolom beku dimatikan agar tabel bisa digeser ke samping */
    @media (max-width: 991.98px) {
        #sumatif-table thead tr:first-child th:nth-child(-n+3),
        #sumatif-table tbody td:nth-child(-n+3) { left: auto !important; }
    }
    #sumatif-table tbody tr:hover td { background: rgba(var(--bs-primary-rgb), .05); }
    #sumatif-table tbody tr:hover td:nth-child(-n+3) { background: var(--bs-secondary-bg); }
    #sumatif-table input {
        width: 100%; height: 28px; border: 0; border-radius: 0;
        background: transparent; text-align: center;
        font-size: 12px; color: var(--bs-body-color);
    }
    #sumatif-table input::placeholder { text-align: center; opacity: .45; }
    #sumatif-table input:focus { outline: none; border: 0; box-shadow: none; background: rgba(var(--bs-primary-rgb), .06); }
    /* RSA manual: angka otomatis hanya tampil sebagai placeholder */
    #sumatif-table input.rsa-input::placeholder { opacity: .6; font-weight: 500; }
    /* RSA & NR Murni terkunci: angka otomatis saja, tanpa input */
    #sumatif-table .rsa-terkunci {
        display: block; padding: 4px 2px; text-align: center;
        font-style: italic; font-weight: 600; color: #6c757d; cursor: default;
    }
</style>
    @if(session('success'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var el = document.getElementById('savedModalW3');
                if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
            });
        </script>
    @endif

    {{-- Modal: Kelola Kolom Sumatif Harian --}}
    <div class="modal fade" id="kolomModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-layout-column-line me-1"></i> Kelola Kolom Sumatif Harian</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small py-2">
                        Kolom <strong>S1–S6 (legacy)</strong> wajib dipertahankan untuk kompatibilitas dan tidak dapat dihapus —
                        hanya labelnya yang bisa diganti. Kolom <strong>baru</strong> dapat ditambah, diganti nama, diurutkan, dan dihapus.
                    </div>
                    <div id="kolom-list"></div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="kolomAdd()">
                        <i class="ri-add-line me-1"></i>Tambah Kolom
                    </button>
                </div>
                <div class="modal-footer">
                    <span id="kolom-status" class="text-muted small me-auto"></span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="kolomSave()">
                        <i class="ri-save-line me-1"></i>Simpan Kolom
                    </button>
                </div>
            </div>
        </div>
    </div>
    {{-- Modal: Komponen STS/SAS (mis. Praktik & Tulis) --}}
    <div class="modal fade" id="komponenModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="komponen-title"><i class="ri-layout-column-line me-1"></i> Kelola Komponen STS</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="komponen-jenis" value="sts">
                    <div class="alert alert-info small py-2">
                        Nilai akhir <strong>STS/SAS</strong> = rata-rata komponen yang terisi.
                        Isi <strong>Bobot</strong> bila tiap komponen perlu porsi berbeda (mis. Praktik 40%, Tulis 60%).
                        Kosongkan semua komponen lalu simpan untuk mematikan fitur dan kembali ke satu kolom nilai.
                    </div>
                    <div id="komponen-list"></div>
                    <div id="komponen-bobot-info" class="text-muted small mt-1"></div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="komponenAdd()">
                        <i class="ri-add-line me-1"></i>Tambah Komponen
                    </button>
                </div>
                <div class="modal-footer">
                    <span id="komponen-status" class="text-muted small me-auto"></span>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="komponen-reset" onclick="komponenReset()"
                            title="Hapus semua komponen dan kembalikan ke satu kolom nilai">
                        <i class="ri-arrow-go-back-line me-1"></i>Reset ke 1 Kolom
                    </button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="komponenSave()">
                        <i class="ri-save-line me-1"></i>Simpan Komponen
                    </button>
                </div>
            </div>
        </div>
    </div>
    @include('nilai-guru.partials.table-tools')
    {{-- Modal: kolom nilai yang boleh dilihat wali & API --}}
    <div class="modal fade" id="guardianColumnsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-eye-line me-2 text-success"></i>Kolom Wali &amp; API</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        Pilih kolom nilai yang boleh dilihat wali santri dan diproses API untuk mapel
                        <strong>{{ $book['adminBook']->subject->name ?? '-' }}</strong>.
                    </p>
                    <div class="row g-2">
                        @foreach($guardianColumns as $columnKey => $columnLabel)
                            <div class="col-12 col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input guardian-column-checkbox" type="checkbox"
                                           name="guardian_columns[]" value="{{ $columnKey }}"
                                           id="guardian-col-{{ $columnKey }}"
                                           @checked(in_array($columnKey, $guardianVisibleColumns, true))>
                                    <label class="form-check-label" for="guardian-col-{{ $columnKey }}">{{ $columnLabel }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div id="guardian-columns-status" class="small mt-3"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success" onclick="guardianColumnsSave()">
                        <i class="ri-save-3-line me-1"></i>Simpan Kolom
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal kegagalan simpan: indikator kecil di header mudah terlewat,
         sehingga nilai yang gagal tersimpan harus diberitahukan lewat dialog
         yang tidak bisa diabaikan. Sukses tetap cukup lewat indikator biasa. --}}
    <div class="modal fade zoomIn" id="nilaiGagalSimpanModal" tabindex="-1"
         aria-labelledby="nilaiGagalSimpanTitle" aria-hidden="true"
         data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center p-4 p-sm-5">
                    <div class="mb-3">
                        <span class="avatar avatar-xl bg-danger-subtle text-danger rounded-circle d-inline-flex align-items-center justify-content-center">
                            <i class="ri-error-warning-line fs-1"></i>
                        </span>
                    </div>

                    <h4 class="mb-3" id="nilaiGagalSimpanTitle">Nilai Belum Tersimpan</h4>
                    <p class="text-muted mb-2">
                        Perubahan nilai terakhir <strong>belum berhasil disimpan</strong> ke server.
                    </p>
                    <div id="nilaiGagalSimpanPesan" class="alert alert-danger py-2 mb-3 small text-start d-none"></div>
                    <p class="text-muted small mb-4">
                        Jangan tutup halaman ini dulu. Periksa koneksi, lalu klik
                        <strong>Coba Simpan Lagi</strong>.
                    </p>

                    <div class="hstack gap-2 justify-content-center flex-wrap">
                        <button type="button" class="btn btn-primary" id="nilaiGagalSimpanRetry">
                            <i class="ri-refresh-line me-1"></i>Coba Simpan Lagi
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Partial peringatan "nilai belum tersimpan" dimiliki pekerjaan lain dan
     belum di-commit; jangan di-include agar halaman tidak gagal render. --}}
@if (view()->exists('partials.unsaved-changes-guard'))
    @include('partials.unsaved-changes-guard')
@endif
@endsection

@push('scripts')
<script>
(function() {
    const statusEl = document.getElementById('save-status');
    const dotEl = document.getElementById('autosave-dot');
    const textEl = document.getElementById('autosave-text');
    const form = document.getElementById('form-nilai');

    // CSRF token from meta tag (set by layouts/master.blade.php)
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const guard = window.UnsavedChangesGuard || null;

    let debounceTimer = null;
    let saveInFlight = false;
    let revision = 0;
    let savedRevision = 0;
    let savePromise = null;
    let saveChain = Promise.resolve(true);
    const DEBOUNCE_MS = 1500;

    // ─── Status helpers ───────────────────────────────────────────
    function setIndicator(dotColor, text) {
        dotEl.className = 'rounded-circle ' + dotColor;
        textEl.textContent = text;
    }

    function showSuccess() {
        const time = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        setIndicator('bg-success', 'Tersimpan otomatis ' + time);
        statusEl.textContent = '';
        setTimeout(() => setIndicator('bg-secondary', 'Menunggu perubahan…'), 3000);
    }

    // ─── Modal kegagalan simpan ───────────────────────────────────
    // Indikator di header terlalu kecil untuk diandalkan; kegagalan simpan
    // harus terlihat jelas karena nilainya benar-benar belum masuk server.
    const gagalModalEl = document.getElementById('nilaiGagalSimpanModal');
    const gagalPesanEl = document.getElementById('nilaiGagalSimpanPesan');
    const gagalRetryBtn = document.getElementById('nilaiGagalSimpanRetry');
    let gagalModal = null;
    let gagalTimer = null;
    let gagalDitutupPaksa = 0;

    function tampilkanGagalSimpan(msg) {
        if (!gagalModalEl) return;

        if (gagalPesanEl) {
            if (msg) {
                gagalPesanEl.textContent = msg;
                gagalPesanEl.classList.remove('d-none');
            } else {
                gagalPesanEl.classList.add('d-none');
            }
        }

        if (window.bootstrap && !gagalModal) {
            gagalModal = bootstrap.Modal.getOrCreateInstance(gagalModalEl);
        }

        if (gagalModal) {
            gagalModal.show();
        }
    }

    if (gagalModalEl) {
        gagalModalEl.addEventListener('hidden.bs.modal', function () {
            // Dialog tidak boleh hilang selama perubahan masih belum tersimpan:
            // munculkan lagi sebentar kemudian agar guru tidak lanjut tanpa sadar.
            // Dibatasi sekali agar tidak mengunci guru di dalam dialog.
            if (gagalDitutupPaksa >= 1) return;

            clearTimeout(gagalTimer);
            gagalTimer = setTimeout(function () {
                if (revision !== savedRevision) {
                    gagalDitutupPaksa++;
                    tampilkanGagalSimpan(null);
                }
            }, 600);
        });
    }

    if (gagalRetryBtn) {
        gagalRetryBtn.addEventListener('click', function () {
            if (gagalModal) gagalModal.hide();
            doSave();
        });
    }

    // Tandai baris yang ditolak server agar guru langsung tahu baris mana yang
    // perlu diperbaiki, bukan menebak dari pesan umum.
    function tandaiBarisDitolak(rejected) {
        document.querySelectorAll('#form-nilai tbody tr.baris-ditolak')
            .forEach(tr => tr.classList.remove('baris-ditolak'));

        rejected.forEach(function (item) {
            if (!item || !item.student_id) return;
            const input = document.querySelector(
                '#form-nilai input[name="sumatif[' + item.student_id + '][sts]"]'
            );
            const tr = input ? input.closest('tr') : null;
            if (tr) tr.classList.add('baris-ditolak');
        });
    }

    function showError(msg, rejected) {
        // Jangan kembali ke "Menunggu…": biarkan merah sampai simpan berikutnya
        // berhasil agar guru tahu nilainya masih belum tersimpan.
        setIndicator('bg-danger', 'Belum tersimpan');
        statusEl.textContent = msg || 'Gagal menyimpan';
        statusEl.style.color = '#dc3545';

        if (Array.isArray(rejected) && rejected.length) tandaiBarisDitolak(rejected);

        tampilkanGagalSimpan(msg || null);
    }

    function markDirty() {
        revision++;
        if (guard) guard.markDirty('sumatif');
    }

    // ─── Per-row computed cells (auto fields) — update via stable IDs ────
    var NILAI_ROUNDING = @json($nilaiRounding ?? 'nearest');

    function fmtBuku(value, empty) {
        if (value === null || value === undefined || value === '' || isNaN(Number(value))) {
            return empty || '—';
        }
        var n = Number(value);
        // Terdekat = setengah ke atas (88,5 → 89), sama dengan server.
        if (NILAI_ROUNDING === 'nearest') return String(Math.floor(n + 0.5));
        if (NILAI_ROUNDING === 'up') return String(Math.ceil(n));
        let text = n.toFixed(2);
        if (text.indexOf('.') !== -1) {
            text = text.replace(/0+$/, '').replace(/\.$/, '');
        }
        return text;
    }

    function updateRowCells(studentId, data) {
        const set = (prefix, val) => {
            const el = document.getElementById(prefix + studentId);
            if (el) el.textContent = fmtBuku(val, '-');
        };
        // Sel yang kini berupa input manual (RSA, NR Murni): jangan timpa
        // isian guru, cukup perbarui angka otomatis pada placeholder.
        const setPlaceholder = (prefix, val) => {
            const el = document.getElementById(prefix + studentId);
            if (!el) return;
            const text = fmtBuku(val, '---');
            if (el.tagName === 'INPUT') {
                // NR Final & NR Murni otomatis disimpan sebagai value; angka
                // lama yang masih utuh diganti hasil hitung terbaru, tetapi
                // koreksi manual guru tidak pernah ditimpa.
                if (el.classList.contains('nr-final-input') || el.classList.contains('nr-murni-input')) {
                    const lama = el.dataset.otomatis || '';
                    const sekarang = String(el.value).trim();
                    // Angka otomatis yang datang dari server tetap otomatis:
                    // isian dikirim form sama dengan angka lama, bukan koreksi guru.
                    if (sekarang !== '' && sekarang !== lama) return;
                    if (val === null || val === undefined) {
                        el.value = '';
                        el.dataset.otomatis = '';
                        el.dataset.otomatisServer = '';
                        el.classList.remove('nrf-otomatis');
                        return;
                    }
                    el.value = text;
                    el.dataset.otomatis = text;
                    el.dataset.otomatisServer = '1';
                    el.classList.add('nrf-otomatis');
                    return;
                }
                el.placeholder = text;
            } else {
                el.textContent = fmtBuku(val, '-');
            }
        };
        if (data.rs !== undefined)        set('rs-', data.rs);
        // Nilai akhir STS/SAS (kolom tunggal maupun hasil komponen berbobot)
        // diperbarui langsung dari hasil simpan, tanpa perlu muat ulang halaman.
        if (data.sts !== undefined)       set('sts-final-', data.sts);
        if (data.sas !== undefined)       set('sas-final-', data.sas);
        if (data.rsa !== undefined)       setPlaceholder('rsa-', data.rsa);
        if (data.nr_murni !== undefined)  setPlaceholder('nrm-', data.nr_murni);
        if (data.nr_final !== undefined)  setPlaceholder('nrf-', data.nr_final);
    }

    // Legacy column-index fallback (unused, kept for safety)
    function updateRowCellsByCol(studentId, data) {
        const row = document.querySelector(`input[name="sumatif[${studentId}][s1]"]`)?.closest('tr');
        if (!row) return;
        const setText = (col, val) => {
            const td = row.querySelector(`td:nth-child(${col})`);
            if (td) td.textContent = (val !== null && val !== undefined) ? val : '-';
        };
        if (data.rs !== undefined)        setText(13, data.rs);
        if (data.rsa !== undefined)       setText(15, data.rsa);
        if (data.nr_murni !== undefined) setText(16, data.nr_murni);
    }

    // Update all saved rows from server response
    function updateAllRows(savedRows) {
        if (!Array.isArray(savedRows)) return;
        savedRows.forEach(function(row) {
            updateRowCells(row.student_id, row);
        });
    }

    // ─── Actual save request ──────────────────────────────────────
    function performSave() {
        saveInFlight = true;
        const sentRevision = revision;

        setIndicator('bg-warning', 'Menyimpan…');
        statusEl.textContent = '';
        statusEl.style.color = '#0d6efd';

        const formData = new FormData(form);
        formData.append('type', 'sumatif');

        // Sel otomatis (NR Murni/NR Final hasil hitungan) dikirim kosong bila
        // guru tidak menyentuhnya. Server lalu menghitung ulang dari nilai
        // asli, bukan menganggap angka otomatis lama sebagai koreksi manual.
        form.querySelectorAll('input[data-otomatis-server="1"]').forEach(function (el) {
            const teks = String(el.value).trim();
            const otomatis = el.dataset.otomatis || '';
            if (teks !== '' && teks === otomatis) {
                formData.set(el.name, '');
            }
        });

        savePromise = fetch('{{ $autosaveUrl }}', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData,
        })
        .then(res => {
            if (!res.ok) {
                return res.json().catch(() => ({})).then(data => {
                    const err = new Error((data && data.message) || ('HTTP ' + res.status));
                    err.rejected = data && data.rejected;
                    throw err;
                });
            }
            return res.json();
        })
        .then(data => {
            if (!data || (data.saved !== true && data.success !== true)) {
                const err = new Error((data && data.message) || 'Gagal menyimpan');
                err.rejected = data && data.rejected;
                throw err;
            }

            // Update ALL rows that were saved
            if (Array.isArray(data.saved_rows)) {
                updateAllRows(data.saved_rows);
            } else if (data.student_id) {
                // Fallback for single-row response
                updateRowCells(data.student_id, data);
            }

            // Sebagian baris ditolak (mis. Nilai Murni dihapus padahal STS
            // masih terisi). Baris lain tetap tersimpan; guru diberi tahu
            // baris mana yang belum masuk tanpa membuatnya mengira semua gagal.
            if (Array.isArray(data.rejected) && data.rejected.length) {
                tandaiBarisDitolak(data.rejected);
                setIndicator('bg-warning', 'Sebagian tersimpan');
                statusEl.textContent = data.rejected.length + ' baris belum tersimpan: isi Nilai Murni STS/SAS.';
                statusEl.style.color = '#f0ad4e';
                return true;
            }

            savedRevision = sentRevision;

            // Simpan berhasil: tutup modal kegagalan bila masih terbuka.
            clearTimeout(gagalTimer);
            gagalDitutupPaksa = 0;
            if (gagalModal) gagalModal.hide();

            showSuccess();
            return true;
        })
        .catch(error => {
            showError(
                error && error.message ? error.message : 'Gagal menyimpan',
                error && error.rejected
            );
            return false;
        })
        .finally(() => {
            saveInFlight = false;
            savePromise = null;
        });

        // Rantai ini memastikan pemanggil (termasuk tombol "Simpan Sekarang")
        // menunggu sampai perubahan TERBARU ikut tersimpan.
        saveChain = savePromise.then(ok => {
            if (!ok) {
                if (guard) guard.markDirty('sumatif');
                return false;
            }

            if (revision === savedRevision) {
                if (guard) guard.markSaved('sumatif');
                return true;
            }

            if (guard) guard.markDirty('sumatif');
            return doSave();
        });

        return saveChain;
    }

    function doSave() {
        if (!form) return Promise.resolve(true);
        if (saveInFlight) return saveChain;
        return performSave();
    }

    // ─── Debounced trigger ─────────────────────────────────────────
    function triggerSave() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(doSave, DEBOUNCE_MS);
    }

    // ─── Simpan paksa saat halaman ditutup / ditinggalkan ─────────
    // Jeda autosave 1.500 ms berarti nilai yang baru diketik lalu halaman
    // ditutup belum terkirim sama sekali. Kirim sekali lagi dengan
    // sendBeacon: request tetap berjalan walau halaman sudah dibongkar.
    let unloadSaved = false;

    function simpanSaatDitutup() {
        if (!form || unloadSaved) return;
        if (revision === savedRevision) return;

        const formData = new FormData(form);
        formData.append('type', 'sumatif');
        formData.append('_token', csrfToken);

        const url = @json($autosaveUrl);

        try {
            if (navigator.sendBeacon) {
                // sendBeacon tidak bisa mengirim header khusus; token CSRF
                // disertakan lewat body dan dibaca VerifyCsrfToken dari sana.
                if (navigator.sendBeacon(url, formData)) {
                    unloadSaved = true;
                }
            } else {
                // Cadangan untuk peramban tanpa sendBeacon: keepalive membuat
                // fetch tetap selesai setelah halaman ditinggalkan.
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                    keepalive: true,
                });
                unloadSaved = true;
            }
        } catch (e) {
            // Jangan pernah menghentikan proses penutupan halaman karena ini.
        }
    }

    // pagehide menangkap tab ditutup, pindah halaman, dan kembali ke BFCache.
    window.addEventListener('pagehide', simpanSaatDitutup);

    // visibilitychange menangkap ponsel yang ditinggal / aplikasi di background,
    // kondisi paling sering saat guru menutup tab dari perangkat.
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            simpanSaatDitutup();
        }
    });

    // Halaman dipulihkan dari BFCache: kiriman paksa sebelumnya mungkin belum
    // diterima, dan guru bisa mengedit lagi. Izinkan pengiriman berikutnya.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            unloadSaved = false;
            revision++;
        }
    });

    // ─── Attach to all form inputs ────────────────────────────────
    if (form) {
        // Tombol "Simpan Nilai" adalah simpan penuh, bukan navigasi.
        form.dataset.unsavedGuardAllow = '1';

        form.querySelectorAll('input, select').forEach(function(el) {
            el.addEventListener('input', function () { markDirty(); triggerSave(); });
            el.addEventListener('change', function () { markDirty(); triggerSave(); });
        });

        // Tombol "Simpan Nilai" mengirim form penuh; jangan diblokir prompt.
        form.addEventListener('submit', function () {
            if (guard) guard.allowNavigation();
        });
    }

    if (guard) guard.register('sumatif', doSave);

    // ─── Bobot NR Final management ─────────────────────────────────
    (function bobotSetup() {
        const wRsEl   = document.getElementById('wRs');
        const wStsEl  = document.getElementById('wSts');
        const wSasEl  = document.getElementById('wSas');
        const sumEl   = document.getElementById('bobot-sum');
        const statusEl = document.getElementById('bobot-status');
        const bobotForm = document.getElementById('form-nilai');

        let bobotTimer = null;

        function getTotal() {
            return (
                (parseFloat(wRsEl.value)  || 0) +
                (parseFloat(wStsEl.value) || 0) +
                (parseFloat(wSasEl.value) || 0)
            );
        }

        function renderTotal() {
            const t = getTotal();
            sumEl.textContent = 'Total: ' + t.toFixed(1) + '%';
            if (Math.abs(t - 100) < 0.01) {
                sumEl.className = 'badge bg-success';
                statusEl.textContent = '';
            } else {
                sumEl.className = 'badge bg-danger';
                statusEl.textContent = 'Total harus 100%';
            }
        }

        function saveBobot() {
            const t = getTotal();
            if (Math.abs(t - 100) > 0.01) return; // Jangan simpan kalau total bukan 100

            const fd = new FormData();
            fd.append('_token', csrfToken);
            fd.append('nr_final_weight_rs',  wRsEl.value);
            fd.append('nr_final_weight_sts', wStsEl.value);
            fd.append('nr_final_weight_sas', wSasEl.value);

            statusEl.textContent = 'Menyimpan…';

            fetch('{{ route('user.schools.guru-mapel.w3.bobot', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]) }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                body: fd,
            })
            .then(res => res.ok ? res.json() : Promise.reject())
            .then(() => {
                statusEl.textContent = 'Tersimpan! Memuat ulang…';
                setTimeout(() => { window.location.reload(); }, 700);
            })
            .catch(() => {
                statusEl.textContent = 'Gagal menyimpan bobot';
            });
        }

        function triggerBobotSave() {
            clearTimeout(bobotTimer);
            bobotTimer = setTimeout(saveBobot, 1200);
        }

        [wRsEl, wStsEl, wSasEl].forEach(el => {
            el.addEventListener('input', () => {
                renderTotal();
                triggerBobotSave();
                // NR Final otomatis langsung memakai bobot baru di layar.
                window.NRF_BOBOT = {
                    rs: parseFloat(wRsEl.value) || 0,
                    sts: parseFloat(wStsEl.value) || 0,
                    sas: parseFloat(wSasEl.value) || 0,
                };
                document.querySelectorAll('#form-nilai tbody tr').forEach(function (row) {
                    if (window.nrfPratinjauOtomatis) window.nrfPratinjauOtomatis(row);
                });
            });
        });

        renderTotal();
    })();
})();
</script>

<script>
// ─── Kelola Kolom Sumatif Harian (tambah/rename/hapus/urut) ─────
const kolomColumnsUrl = @json(route('user.schools.guru-mapel.w3.columns', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]));
const kolomLegacyIds = @json(\App\Services\SumatifHarianService::LEGACY_IDS);
let kolomData = @json($columns);

function kolomIsLegacy(id) { return kolomLegacyIds.includes(id); }

function kolomRender() {
    const wrap = document.getElementById('kolom-list');
    if (!wrap) return;

    wrap.innerHTML = kolomData.map(function (c, i) {
        const legacy = kolomIsLegacy(c.id);
        const safeLabel = String(c.label).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        return '<div class="input-group input-group-sm mb-2">' +
            '<span class="input-group-text" style="width:110px;font-size:.7rem;">' + (legacy ? 'Legacy' : 'Baru') + '</span>' +
            '<input type="text" class="form-control kolom-label" maxlength="60" value="' + safeLabel + '" oninput="kolomData[' + i + '].label = this.value">' +
            '<button type="button" class="btn btn-outline-secondary" onclick="kolomMove(' + i + ', -1)" ' + (i === 0 ? 'disabled' : '') + '><i class="ri-arrow-up-line"></i></button>' +
            '<button type="button" class="btn btn-outline-secondary" onclick="kolomMove(' + i + ', 1)" ' + (i === kolomData.length - 1 ? 'disabled' : '') + '><i class="ri-arrow-down-line"></i></button>' +
            (legacy
                ? '<button type="button" class="btn btn-outline-secondary" disabled title="Kolom legacy tidak dapat dihapus"><i class="ri-lock-line"></i></button>'
                : '<button type="button" class="btn btn-outline-danger" onclick="kolomRemove(' + i + ')" title="Hapus kolom"><i class="ri-delete-bin-line"></i></button>') +
            '</div>';
    }).join('');
}

function kolomUuid() {
    if (window.crypto && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        const r = Math.random() * 16 | 0;
        const v = c === 'x' ? r : (r & 0x3 | 0x8);
        return v.toString(16);
    });
}

function kolomAdd() {
    kolomData.push({ id: kolomUuid(), label: 'Sumatif Baru', legacy: false });
    kolomRender();
}

var pendingKolomSumatif = null;

document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('hapusKolomSumatifConfirm');
    if (!btn) return;
    btn.addEventListener('click', function () {
        if (pendingKolomSumatif === null) return;
        kolomData.splice(pendingKolomSumatif, 1);
        pendingKolomSumatif = null;
        var modalEl = document.getElementById('hapusKolomSumatifModal');
        if (modalEl && window.bootstrap) bootstrap.Modal.getInstance(modalEl)?.hide();
        kolomRender();
    });
});

function kolomRemove(i) {
    pendingKolomSumatif = i;
    var body = document.getElementById('hapusKolomSumatifBody');
    if (body) {
        body.innerHTML = 'Kolom <strong>' + kolomData[i].label + '</strong> akan dihapus. Nilai pada kolom ini ikut terhapus dari semua siswa.';
    }
    var modalEl = document.getElementById('hapusKolomSumatifModal');
    if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function kolomMove(i, dir) {
    const j = i + dir;
    if (j < 0 || j >= kolomData.length) return;
    const tmp = kolomData[i];
    kolomData[i] = kolomData[j];
    kolomData[j] = tmp;
    kolomRender();
}

function kolomSave() {
    const status = document.getElementById('kolom-status');
    status.textContent = 'Menyimpan…';

    fetch(kolomColumnsUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({
            columns: kolomData.map(function (c) { return { id: c.id, label: c.label }; }),
        }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));

        if (! res.ok) {
            status.textContent = data.message || ('Gagal menyimpan kolom (HTTP ' + res.status + ')');
            return;
        }

        if (data.success) {
            window.location.reload();
        } else {
            status.textContent = data.message || 'Gagal menyimpan kolom';
        }
    })
    .catch(() => { status.textContent = 'Gagal menyimpan kolom'; });
}

document.getElementById('kolomModal')?.addEventListener('show.bs.modal', function () {
    kolomRender();
    document.getElementById('kolom-status').textContent = '';
});

// ─── Komponen STS/SAS (Praktik/Tulis) ───────────────────────────
const komponenUrl = @json(route('user.schools.guru-mapel.w3.komponen', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]));
const komponenPreset = [{ id: 'praktik', label: 'Praktik', bobot: null }, { id: 'tulis', label: 'Tulis', bobot: null }];
let komponenJenis = 'sts';
let komponenData = { sts: @json($stsColumns), sas: @json($sasColumns) };
// Status tersimpan di server: tombol reset hanya aktif bila fitur memang sedang dipakai.
const komponenTersimpan = { sts: (@json($stsColumns)).length > 0, sas: (@json($sasColumns)).length > 0 };

function komponenEscape(value) {
    return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
}

function komponenRender() {
    const wrap = document.getElementById('komponen-list');
    if (!wrap) return;

    const rows = komponenData[komponenJenis] || [];
    const resetBtn = document.getElementById('komponen-reset');
    if (resetBtn) resetBtn.disabled = ! komponenTersimpan[komponenJenis];

    if (rows.length === 0) {
        wrap.innerHTML = '<div class="text-muted small mb-2">Belum ada komponen. Tambahkan komponen untuk mengaktifkan fitur.</div>';
        return;
    }

    wrap.innerHTML = rows.map(function (c, i) {
        const bobot = (c.bobot === null || c.bobot === undefined || c.bobot === '') ? '' : c.bobot;
        return '<div class="input-group input-group-sm mb-2">' +
            '<span class="input-group-text" style="width:42px;">' + (i + 1) + '</span>' +
            '<input type="text" class="form-control" maxlength="60" value="' + komponenEscape(c.label) + '" oninput="komponenData[\'' + komponenJenis + '\'][' + i + '].label = this.value">' +
            '<span class="input-group-text">Bobot</span>' +
            '<input type="number" class="form-control" style="max-width:90px;" min="0" max="100" step="0.01" placeholder="—" value="' + komponenEscape(bobot) + '" oninput="komponenData[\'' + komponenJenis + '\'][' + i + '].bobot = this.value">' +
            '<span class="input-group-text">%</span>' +
            '<button type="button" class="btn btn-outline-secondary" onclick="komponenMove(' + i + ', -1)" ' + (i === 0 ? 'disabled' : '') + '><i class="ri-arrow-up-line"></i></button>' +
            '<button type="button" class="btn btn-outline-secondary" onclick="komponenMove(' + i + ', 1)" ' + (i === rows.length - 1 ? 'disabled' : '') + '><i class="ri-arrow-down-line"></i></button>' +
            '<button type="button" class="btn btn-outline-danger" onclick="komponenRemove(' + i + ')" title="Hapus komponen"><i class="ri-delete-bin-line"></i></button>' +
            '</div>';
    }).join('');

    // Ringkasan bobot: kosong = rata-rata biasa, terisi = rata-rata tertimbang.
    const bobotTerisi = rows
        .map(function (c) { return (c.bobot === null || c.bobot === undefined || c.bobot === '') ? null : parseFloat(c.bobot); })
        .filter(function (b) { return b !== null && ! isNaN(b) && b > 0; });
    const totalBobot = bobotTerisi.reduce(function (a, b) { return a + b; }, 0);
    const info = document.getElementById('komponen-bobot-info');
    if (info) {
        info.textContent = bobotTerisi.length === 0
            ? 'Bobot kosong: nilai ' + komponenJenis.toUpperCase() + ' dihitung rata-rata biasa.'
            : 'Total bobot terisi: ' + totalBobot + '%. Nilai ' + komponenJenis.toUpperCase() + ' = jumlah (nilai × bobot) ÷ ' + totalBobot + '%.';
    }
}

function komponenUuid() {
    if (window.crypto && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        const r = Math.random() * 16 | 0;
        const v = c === 'x' ? r : (r & 0x3 | 0x8);
        return v.toString(16);
    });
}

function komponenOpen(jenis) {
    komponenJenis = jenis === 'sas' ? 'sas' : 'sts';

    // Fitur belum aktif: tawarkan preset Praktik + Tulis.
    if (!komponenData[komponenJenis] || komponenData[komponenJenis].length === 0) {
        komponenData[komponenJenis] = komponenPreset.map(function (c) {
            return { id: c.id, label: c.label, bobot: c.bobot };
        });
    }

    document.getElementById('komponen-jenis').value = komponenJenis;
    document.getElementById('komponen-title').textContent = 'Kelola Komponen ' + komponenJenis.toUpperCase();
    document.getElementById('komponen-status').textContent = '';
    komponenRender();

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('komponenModal')).show();
    }
}

function komponenAdd() {
    komponenData[komponenJenis].push({ id: komponenUuid(), label: 'Komponen Baru', bobot: null });
    komponenRender();
}

function komponenRemove(i) {
    komponenData[komponenJenis].splice(i, 1);
    komponenRender();
}

function komponenMove(i, dir) {
    const rows = komponenData[komponenJenis];
    const j = i + dir;
    if (j < 0 || j >= rows.length) return;
    const tmp = rows[i];
    rows[i] = rows[j];
    rows[j] = tmp;
    komponenRender();
}

/**
 * Reset ke satu kolom: hapus seluruh komponen jenis ini.
 * Nilai akhir STS/SAS yang sudah tersimpan tetap dipakai pada kolom tunggal.
 */
function komponenReset() {
    const jenis = komponenJenis.toUpperCase();
    const labels = (komponenData[komponenJenis] || []).map(function (c) { return c.label; }).join(', ');

    if (!confirm('Kembalikan ' + jenis + ' ke satu kolom nilai?\n\nKomponen (' + (labels || 'semua') + ') akan dihapus beserta nilai komponennya.\nNilai akhir ' + jenis + ' yang sudah tersimpan tetap dipertahankan pada kolom tunggal.')) {
        return;
    }

    komponenData[komponenJenis] = [];
    komponenRender();
    komponenSave();
}

function komponenSave() {
    const status = document.getElementById('komponen-status');
    status.textContent = 'Menyimpan…';

    fetch(komponenUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({
            jenis: komponenJenis,
            columns: (komponenData[komponenJenis] || []).map(function (c) {
                return {
                    id: c.id,
                    label: c.label,
                    bobot: (c.bobot === null || c.bobot === undefined || c.bobot === '') ? null : c.bobot,
                };
            }),
        }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));

        if (! res.ok) {
            status.textContent = data.message || ('Gagal menyimpan komponen (HTTP ' + res.status + ')');
            return;
        }

        if (data.success) {
            window.location.reload();
        } else {
            status.textContent = data.message || 'Gagal menyimpan komponen';
        }
    })
    .catch(() => { status.textContent = 'Gagal menyimpan komponen'; });
}

// Nilai akhir STS/SAS ditampilkan langsung saat komponen diisi.
document.addEventListener('input', function (event) {
    const input = event.target;
    if (! input.classList || ! input.classList.contains('komponen-input')) return;

    const jenis = input.dataset.jenis;
    const studentId = input.dataset.student;
    const fields = [];

    document.querySelectorAll('.komponen-input[data-jenis="' + jenis + '"][data-student="' + studentId + '"]').forEach(function (el) {
        const value = parseFloat(el.value);
        if (! isNaN(value)) fields.push({ nilai: value, bobot: parseFloat(el.dataset.bobot) });
    });

    const output = document.getElementById(jenis + '-final-' + studentId);
    if (! output) return;

    // Ada bobot: jumlah (nilai × bobot) ÷ total bobot. Tanpa bobot: rata-rata biasa.
    const berbobot = fields.filter(function (f) { return ! isNaN(f.bobot) && f.bobot > 0; });
    if (berbobot.length > 0) {
        let tertimbang = 0, totalBobot = 0;
        berbobot.forEach(function (f) { tertimbang += f.nilai * f.bobot; totalBobot += f.bobot; });
        output.textContent = totalBobot > 0 ? fmtBuku(tertimbang / totalBobot) : '—';
        return;
    }

    const sum = fields.reduce(function (a, f) { return a + f.nilai; }, 0);
    output.textContent = fields.length > 0 ? fmtBuku(sum / fields.length) : '—';
});

// ─── Gerbang Nilai Murni: STS/SAS terkunci sampai Nilai Murni terisi ───
// Pengecualian: Tahfidz, Hadits, dan Bahasa Inggris kelas 1–3 SD tidak wajib.
var MURNI_OPTIONAL = @json($murniOptional ?? false);

// Peringatan kolom Nilai Murni: STS/SAS sudah terisi tetapi murninya kosong.
// Simpanan tetap berhasil (nilai lama dipertahankan sebagai rujukan), tetapi
// guru perlu tahu bahwa murni baris itu belum lengkap.
function updateMurniWarning(row) {
    if (!row || !row.querySelector) return;

    [['sts', 'input-sts', 'komponen-sts'], ['sas', 'input-sas', 'komponen-sas']].forEach(function (cfg) {
        const jenis = cfg[0];
        const murni = row.querySelector('.murni-' + jenis);
        const badge = row.querySelector('.murni-warning[data-murni-for="' + jenis + '"]');
        if (!murni || !badge) return;

        // STS/SAS dianggap terisi bila kolom tunggal atau salah satu komponennya ada isinya.
        let terisi = false;
        const target = row.querySelector('.' + cfg[1]);
        if (target && String(target.value).trim() !== '') terisi = true;

        if (!terisi) {
            row.querySelectorAll('.' + cfg[2]).forEach(function (el) {
                if (String(el.value).trim() !== '') terisi = true;
            });
        }

        const murniKosong = String(murni.value).trim() === '';
        badge.classList.toggle('d-none', !(terisi && murniKosong && !MURNI_OPTIONAL));
    });
}

function applyMurniGate(autoFill) {
    document.querySelectorAll('#form-nilai tbody tr').forEach(function (row) {
        [['murni-sts', 'input-sts', 'komponen-sts'], ['murni-sas', 'input-sas', 'komponen-sas']].forEach(function (pair) {
            const murni = row.querySelector('.' + pair[0]);
            if (!murni) return;

            const locked = !MURNI_OPTIONAL && murni.value === '';
            const target = row.querySelector('.' + pair[1]);

            if (target) {
                target.readOnly = locked;
                target.classList.toggle('bg-light', locked);

                // Bantu isi otomatis saat guru MENGETIK Nilai Murni (tetap
                // bisa disesuaikan). Jangan mengisi saat halaman dimuat:
                // sel yang sengaja dikosongkan guru harus tetap kosong.
                var autoFilled = target.dataset.autofilled === '1';
                if (autoFill && !locked && murni.value !== '' && (target.value === '' || autoFilled)) {
                    target.value = murni.value;
                    target.dataset.autofilled = '1';
                }
            }

            // Komponen mengikuti gerbang yang sama, tanpa isi otomatis.
            row.querySelectorAll('.' + pair[2]).forEach(function (el) {
                el.readOnly = locked;
                el.classList.toggle('bg-light', locked);
            });
        });

        updateMurniWarning(row);
    });
}

document.addEventListener('input', function (e) {
    if (!e.target.classList) return;

    if (e.target.classList.contains('murni-sts') || e.target.classList.contains('murni-sas')) {
        applyMurniGate(true);
        return;
    }

    // Guru mengoreksi kolom STS/SAS secara manual → hentikan auto-isi agar
    // perubahan Nilai Murni berikutnya tidak menimpa koreksi tersebut.
    if (e.target.classList.contains('input-sts') || e.target.classList.contains('input-sas')) {
        delete e.target.dataset.autofilled;
    }

    // Ketikan pada kolom STS/SAS (tunggal maupun komponen) ikut memperbarui
    // peringatan Nilai Murni di baris yang sama.
    if (e.target.closest) {
        const row = e.target.closest('#form-nilai tbody tr');
        if (row) {
            updateMurniWarning(row);
            nrfPratinjauOtomatis(row);
        }
    }
});

document.addEventListener('DOMContentLoaded', function () { applyMurniGate(false); });
applyMurniGate(false);
</script>
<script>
// ─── NR Final otomatis: dipakai hanya bila belum dikoreksi ─────────
// Angka otomatis tampil sebagai value supaya bisa disalin. Begitu guru
// mengetik sendiri, angkanya menjadi koreksi manual dan tidak ditimpa
// hitungan berikutnya sampai dikosongkan.
(function () {
    const form = document.getElementById('form-nilai');
    if (!form) return;

    // Bobot NR Final aktif (diubah lewat panel Bobot NR Final).
    window.NRF_BOBOT = {
        rs: parseFloat(@json((float) ($book['adminBook']->nr_final_weight_rs ?? 50.0))),
        sts: parseFloat(@json((float) ($book['adminBook']->nr_final_weight_sts ?? 25.0))),
        sas: parseFloat(@json((float) ($book['adminBook']->nr_final_weight_sas ?? 25.0))),
    };

    function angkaDari(input) {
        if (!input) return null;
        const v = String(input.value).trim();
        return v === '' || isNaN(Number(v)) ? null : Number(v);
    }

    // Hitung ulang angka otomatis satu baris dari isian di layar, memakai
    // aturan yang sama dengan server: RS = rata-rata kolom SH terisi,
    // SAS memakai Nilai Murni SAS bila ada, NR Final berbobot (bila semua
    // bobot 0 → rata-rata biasa RS, STS, SAS).
    window.nrfPratinjauOtomatis = function (row) {
        if (!row) return;

        const isian = row.querySelectorAll('input[name$="[sh][s1]"], input[name$="[sh][s2]"], input[name$="[sh][s3]"], input[name$="[sh][s4]"], input[name$="[sh][s5]"], input[name$="[sh][s6]"]');
        let jumlah = 0, n = 0;
        isian.forEach(function (i) {
            const v = angkaDari(i);
            if (v !== null) { jumlah += v; n++; }
        });
        const rs = n > 0 ? jumlah / n : null;

        const murniSts = angkaDari(row.querySelector('.murni-sts'));
        const sts = angkaDari(row.querySelector('.input-sts')) ?? murniSts;
        const murniSas = angkaDari(row.querySelector('.murni-sas'));
        const sas = angkaDari(row.querySelector('.input-sas')) ?? murniSas;

        function teksAngka(hasil) {
            if (hasil === null) return '';
            // Aturan tampilan sekolah: "terdekat" → 89 (bukan 89.17),
            // "ke atas" → 90, desimal → 89.17. Sama dengan server.
            const bulat = NILAI_ROUNDING === 'nearest' ? Math.floor(hasil + 0.5)
                : NILAI_ROUNDING === 'up' ? Math.ceil(hasil)
                : Math.round(hasil * 100) / 100;
            return String(bulat);
        }

        // Sel otomatis: angka lama diganti hasil baru; koreksi manual dilewati.
        // Hasil kosong (mis. salah satu kolom dikosongkan) ikut mengosongkan
        // sel, agar angka lama dari server tidak tertinggal.
        function tulis(el, hasil) {
            if (!el) return null;
            const lama = el.dataset.otomatis || '';
            const sekarang = String(el.value).trim();
            if (sekarang !== '' && sekarang !== lama) return sekarang; // manual
            const teks = teksAngka(hasil);
            el.value = teks;
            el.dataset.otomatis = teks;
            el.classList.toggle('nrf-otomatis', teks !== '');
            return teks === '' ? null : Number(teks);
        }

        // RSA = rata-rata STS & SAS (Nilai Murni STS/SAS dipakai bila ada).
        const rsaEl = row.querySelector('input[id^="rsa-"]');
        const rsaOtomatis = (sts !== null && sas !== null) ? (sts + sas) / 2 : null;
        const rsa = tulis(rsaEl, rsaOtomatis) ?? (rsaOtomatis !== null ? Number(teksAngka(rsaOtomatis)) : null);

        // NR Murni = rata-rata RS & RSA.
        const nrmEl = row.querySelector('input.nr-murni-input');
        const nrm = tulis(nrmEl, (rs !== null && rsa !== null) ? (rs + rsa) / 2 : null);

        // NR Final = RS/STS/SAS berbobot — rumus yang sama dengan server
        // (NilaiSumatif::calcNrFinal): dibagi 100, kosong bila bobot total 0.
        const el = row.querySelector('input.nr-final-input');
        if (!el) return;
        let hasil = null;
        if (rs !== null && sts !== null && sas !== null) {
            const w = window.NRF_BOBOT || { rs: 50, sts: 25, sas: 25 };
            const wRs = Number(w.rs) || 0;
            const wSts = Number(w.sts) || 0;
            const wSas = Number(w.sas) || 0;
            if (wRs + wSts + wSas > 0) {
                hasil = (rs * wRs + sts * wSts + sas * wSas) / 100;
            }
        }
        tulis(el, hasil);
    };

    function lepasOtomatis(el) {
        const lama = el.dataset.otomatis || '';
        const nilai = String(el.value).trim();
        if (nilai !== '' && nilai !== lama) {
            el.classList.remove('nrf-otomatis');
            return true;
        }
        return false;
    }

    // Tempel satu angka ke sel otomatis = koreksi manual.
    form.querySelectorAll('input.nrf-copyable').forEach(function (el) {
        el.addEventListener('paste', function () {
            setTimeout(function () { lepasOtomatis(el); }, 0);
        });

        // Sel yang kosong lalu diisi pratinjau otomatis: angka itu hasil
        // hitungan, bukan koreksi guru — harus tetap bisa diperbarui.
        el.addEventListener('input', function () {
            const otomatis = el.dataset.otomatis || '';
            if (otomatis === '' && String(el.value).trim() !== '') {
                el.dataset.otomatis = String(el.value).trim();
                el.classList.add('nrf-otomatis');
            }
        });

        // Fokus lalu langsung mengetik: angka otomatis dibersihkan agar
        // tidak tersambung dengan ketikan baru (mis. "85" menjadi "8512").
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === 'Tab') return;
            if ((el.dataset.otomatis || '') !== '' && String(el.value).trim() === el.dataset.otomatis) {
                el.value = '';
                el.classList.remove('nrf-otomatis');
            }
        });
    });

    // NR Murni otomatis: angka lama dilepas saat guru mengetik sendiri.
    form.querySelectorAll('input.nr-murni-input').forEach(function (el) {
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === 'Tab') return;
            if ((el.dataset.otomatis || '') !== '' && String(el.value).trim() === el.dataset.otomatis) {
                el.value = '';
                el.classList.remove('nrf-otomatis');
            }
        });
    });
})();
</script>
<script>
// ─── Tempel NR Final dari Excel / Google Sheets ────────────────────
// Guru menyalin satu kolom nilai dari spreadsheet lalu menempelnya mulai
// dari sel NR Final mana pun; nilai mengalir ke bawah. Isi yang bukan
// angka (atau di luar 0–100) dilewati dengan pesan, bukan dibuang diam-diam.
(function () {
    function baris() {
        return Array.from(document.querySelectorAll('#form-nilai input.nrf-copyable'));
    }

    function pecah(text) {
        return String(text).replace(/\r\n/g, '\n').replace(/\r/g, '\n')
            .split('\n').map(function (b) { return b.trim(); })
            .filter(function (b) { return b !== ''; });
    }

    function tempel(awal, teks) {
        var daftar = baris();
        var mulai = daftar.indexOf(awal);
        if (mulai === -1) return;

        var isi = pecah(teks);
        var terisi = 0, dilewati = 0, lebih = 0;
        var terakhir = null;

        isi.forEach(function (teksSel, i) {
            var target = daftar[mulai + i];
            if (!target) { lebih++; return; }

            // Nilai bisa berformat "85,5" atau "85.5" — koma dijadikan titik.
            var angka = teksSel.replace(',', '.');
            if (!/^\d+(\.\d+)?$/.test(angka) || Number(angka) > 100) {
                dilewati++;
                return;
            }

            target.value = angka;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            terisi++;
            terakhir = target;
        });

        if (terakhir) {
            terakhir.focus();
            terakhir.blur();
        }

        var pesan = terisi + ' nilai ditempel ke NR Final.';
        if (dilewati) pesan += ' ' + dilewati + ' dilewati karena bukan angka 0–100.';
        if (lebih) pesan += ' ' + lebih + ' baris tidak muat (sudah di santri terakhir).';
        tampilkanInfo(pesan, dilewati > 0 || lebih > 0);
    }

    function tampilkanInfo(pesan, peringatan) {
        var el = document.getElementById('infoTempelNrf');
        if (!el) return;
        el.className = 'small mt-2 ' + (peringatan ? 'text-warning' : 'text-success');
        el.textContent = pesan;
        clearTimeout(tampilkanInfo.timer);
        tampilkanInfo.timer = setTimeout(function () { el.textContent = ''; }, 8000);
    }

    document.addEventListener('paste', function (e) {
        var target = e.target;
        if (!target || !target.classList || !target.classList.contains('nrf-copyable')) return;

        var teks = (e.clipboardData || window.clipboardData).getData('text');
        if (!teks || teks.indexOf('\n') === -1) return; // satu sel: biarkan tempel biasa

        e.preventDefault();
        tempel(target, teks);
    });

    // Sebagian peramban tidak meneruskan paste ke input number. Sel yang
    // diklik sekali juga langsung terseleksi agar mudah disalin ke Excel.
    document.addEventListener('focusin', function (e) {
        if (e.target.classList && e.target.classList.contains('nrf-copyable')) {
            e.target.select();
        }
    });
})();
</script>
<script>
// ─── Peringatan Nilai Murni: klik kolom STS/SAS yang terkunci ─────
(function () {
    function refresh(row) {
        if (!row || !row.querySelector) return;
        var ms = row.querySelector('.murni-sts'), sts = row.querySelector('.input-sts');
        if (sts) sts.readOnly = !MURNI_OPTIONAL && !(ms && String(ms.value).trim() !== '');
        var ma = row.querySelector('.murni-sas'), sas = row.querySelector('.input-sas');
        if (sas) sas.readOnly = !MURNI_OPTIONAL && !(ma && String(ma.value).trim() !== '');
    }

    document.querySelectorAll('#form-nilai tbody tr').forEach(function (row) {
        refresh(row);
        row.addEventListener('input', function (e) {
            if (e.target.classList && (e.target.classList.contains('murni-sts') || e.target.classList.contains('murni-sas'))) {
                refresh(row);
            }
        });
    });

    document.addEventListener('click', function (e) {
        var inp = e.target;
        if (!inp.classList) return;
        if (MURNI_OPTIONAL) return;
        var isSts = inp.classList.contains('input-sts');
        var isSas = inp.classList.contains('input-sas');
        if ((!isSts && !isSas) || !inp.readOnly) return;

        var need = isSts ? '.murni-sts' : '.murni-sas';
        var label = isSts ? 'Nilai Murni STS' : 'Nilai Murni SAS';
        var kolom = isSts ? 'STS' : 'SAS';
        var row = inp.closest('tr');
        var src = row ? row.querySelector(need) : null;

        var modalEl = document.getElementById('murniModalW3');
        if (!modalEl || !window.bootstrap) return;
        var body = document.getElementById('murniModalW3Body');
        if (body) {
            body.innerHTML = 'Kolom <strong>' + kolom + '</strong> belum dapat diisi. Isi <strong>' + label +
                '</strong> (nilai hasil ujian, tanpa elemen lain) terlebih dahulu.';
        }
        var btn = document.getElementById('murniModalW3Focus');
        if (btn) {
            btn.onclick = function () {
                if (src) { src.focus(); if (src.select) src.select(); }
                var m = bootstrap.Modal.getInstance(modalEl);
                if (m) m.hide();
            };
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        inp.blur();
    });
})();
</script>
<script>
// ─── Header beku multi-baris tabel Nilai Sumatif ───
(function () {
    function applyTops() {
        var table = document.getElementById('sumatif-table');
        if (!table) return;
        var top = 0;
        table.querySelectorAll('thead tr').forEach(function (tr) {
            var h = tr.getBoundingClientRect().height;
            tr.querySelectorAll('th').forEach(function (th) { th.style.top = top + 'px'; });
            top += h;
        });
    }
    document.addEventListener('DOMContentLoaded', applyTops);
    window.addEventListener('load', applyTops);
    window.addEventListener('resize', applyTops);
})();
</script>
<x-modal-confirm id="hapusKolomSumatifModal" class="zoomIn"
    icon="https://cdn.lordicon.com/gsqxdxog.json"
    primaryColor="#f7b84b" secondaryColor="#f06548"
    title="Hapus kolom ini?"
    submitLabel="Ya, Hapus!"
    submitIcon="ri-delete-bin-line"
    submitClass="btn-danger"
    submitId="hapusKolomSumatifConfirm">
    <p class="text-center text-muted mb-0" id="hapusKolomSumatifBody">Kolom akan dihapus.</p>
</x-modal-confirm>
<script>
const guardianVisibilityUrl = @json(route('user.schools.guru-mapel.w3.visibility', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id]));

function guardianColumnsSave() {
    const status = document.getElementById('guardian-columns-status');
    const columns = Array.from(document.querySelectorAll('.guardian-column-checkbox:checked')).map(function (el) {
        return el.value;
    });

    if (status) status.textContent = 'Menyimpan...';

    fetch(guardianVisibilityUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': @json(csrf_token()),
        },
        body: JSON.stringify({ columns: columns }),
    })
        .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
        .then(function (result) {
            if (!result.ok || !result.data.success) {
                throw new Error(result.data.message || 'Gagal menyimpan kolom.');
            }
            const badge = document.getElementById('guardian-visible-count');
            if (badge) badge.textContent = columns.length;
            if (status) status.textContent = result.data.message || 'Kolom berhasil disimpan.';
            bootstrap.Modal.getInstance(document.getElementById('guardianColumnsModal'))?.hide();
        })
        .catch(function (error) {
            if (status) status.textContent = error.message || 'Gagal menyimpan kolom.';
        });
}
</script>
<script>
(function () {
    const toggle = document.getElementById('autoPublishToggle');
    if (!toggle || toggle.dataset.bound === '1') return;
    toggle.dataset.bound = '1';

    toggle.addEventListener('change', function () {
        const target = this.checked;
        toggle.disabled = true;

        fetch(@json(route('user.schools.guru-mapel.w3.publish-mode', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id])), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': @json(csrf_token()),
            },
            body: JSON.stringify({ auto_publish: target ? 1 : 0 }),
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data.success) throw new Error(data.message || 'Gagal mengubah mode publikasi.');
                window.location.reload();
            })
            .catch(function (error) {
                toggle.checked = !target;
                toggle.disabled = false;
                alert(error.message || 'Gagal mengubah mode publikasi.');
            });
    });
})();
</script>
@endpush

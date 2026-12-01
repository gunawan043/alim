@extends('layouts.master')
@section('title') Rekap Absensi Semester @endsection

@section('css')
    <style>
        .table-container { position: relative; width: 100%; overflow-x: auto; }
        .table-freeze {
            table-layout: auto;
            min-width: max-content;
            margin-bottom: 0;
            width: 100%;
        }
        .table-freeze th,
        .table-freeze td {
            white-space: normal;
            overflow: visible;
            text-overflow: clip;
            vertical-align: middle;
            padding: 10px 14px;
            word-break: break-word;
        }
        /* Kolom beku: No, NIS, dan Nama tetap terlihat saat tabel digeser. */
        .table-freeze th:nth-child(1),
        .table-freeze td:nth-child(1),
        .table-freeze th:nth-child(2),
        .table-freeze td:nth-child(2),
        .table-freeze th:nth-child(3),
        .table-freeze td:nth-child(3) {
            position: sticky;
            z-index: 10;
        }
        .table-freeze th:nth-child(1), .table-freeze td:nth-child(1) { left: 0; width: 56px; }
        .table-freeze th:nth-child(2), .table-freeze td:nth-child(2) { left: 56px; width: 110px; }
        .table-freeze th:nth-child(3), .table-freeze td:nth-child(3) {
            left: 166px;
            box-shadow: 2px 0 5px rgba(0,0,0,0.08);
        }
        .table-freeze thead th {
            position: sticky;
            top: 0;
            z-index: 20;
            font-weight: 600;
            border-bottom: 2px solid #dee2e6;
        }
        .table-freeze thead th:nth-child(1),
        .table-freeze thead th:nth-child(2),
        .table-freeze thead th:nth-child(3) { z-index: 30; }
        .card-animate { transition: all .3s ease; }
        .card-animate:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,0,0,.1); }
        .rekap-input {
            width: 68px;
            text-align: center;
            margin: 0 auto;
            font-variant-numeric: tabular-nums;
            background: transparent;
            border: 0;
            box-shadow: none;
            padding: 4px 6px;
            border-radius: 6px;
            transition: background .15s ease;
        }
        /* Tanpa garis kotak: hanya latar halus saat fokus yang menandai sel aktif. */
        .rekap-input:hover { background: rgba(0, 65, 108, .06); }
        .rekap-input:focus {
            background: rgba(0, 65, 108, .10);
            box-shadow: none;
            outline: 0;
        }
        .rekap-input.is-manual { font-weight: 600; color: #00416c; }
        /* Sembunyikan panah naik/turun agar angka tetap rapi seperti cetakan. */
        .rekap-input::-webkit-outer-spin-button,
        .rekap-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .rekap-input { -moz-appearance: textfield; appearance: textfield; }
        .status-col { min-width: 86px; }
        [data-bs-theme="dark"] .table-freeze th:nth-child(3),
        [data-bs-theme="dark"] .table-freeze td:nth-child(3) { background: var(--bs-secondary-bg); }
        [data-bs-theme="dark"] .table-freeze thead th { border-bottom-color: var(--bs-border-color); }
    </style>
@endsection

@section('content')
    @php
        $canEditRekap = $canEditRekap ?? false;

        // Ringkasan untuk kartu statistik: dihitung dari baris yang tampil.
        $jmlSantri = $rekapData->count();
        $sumHadir = $rekapData->sum('hadir');
        $sumTerlambat = $rekapData->sum('terlambat');
        $sumIzin = $rekapData->sum('izin');
        $sumSakit = $rekapData->sum('sakit');
        $sumAlpa = $rekapData->sum('alpa');
        $sumTotal = $sumHadir + $sumTerlambat + $sumIzin + $sumSakit + $sumAlpa;
        $persenRombel = $sumTotal > 0 ? round((($sumHadir + $sumTerlambat) / $sumTotal) * 100, 1) : 0;
        $terisiManual = $rekapData->where('manual', true)->count();
        $lakiLaki = $rekapData->where('gender', 'L')->count();
        $perempuan = $rekapData->where('gender', 'P')->count();
        $jumlahManual = $terisiManual;
    @endphp

    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') <a href="{{ route('user.absensi.harian.index', ['userId' => $userId]) }}">Absensi Harian</a> @endslot
        @slot('title') Rekap Semester @endslot
    @endcomponent

    <div class="row">
        {{-- 1. Jumlah Santri --}}
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-primary-subtle rounded fs-2">
                                <i class="ri-team-line text-primary"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Santri Rombel</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($jmlSantri) }}</h3>
                        </div>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <span class="badge bg-primary-subtle text-primary" style="font-size:10px;">L {{ number_format($lakiLaki) }}</span>
                        <span class="badge bg-danger-subtle text-danger" style="font-size:10px;">P {{ number_format($perempuan) }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. Total Kehadiran --}}
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-success-subtle rounded fs-2">
                                <i class="ri-calendar-check-line text-success"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Hadir + Terlambat</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($sumHadir + $sumTerlambat) }}</h3>
                        </div>
                    </div>
                    <p class="text-muted mb-0" style="font-size:11px;">
                        <i class="ri-information-line me-1"></i>Hadir {{ number_format($sumHadir) }} · Terlambat {{ number_format($sumTerlambat) }}
                    </p>
                </div>
            </div>
        </div>

        {{-- 3. Ketidakhadiran --}}
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-warning-subtle rounded fs-2">
                                <i class="ri-calendar-close-line text-warning"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">Izin · Sakit · Alpa</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ number_format($sumIzin + $sumSakit + $sumAlpa) }}</h3>
                        </div>
                    </div>
                    <div class="d-flex gap-1 flex-wrap">
                        <span class="badge bg-info-subtle text-info" style="font-size:10px;">Izin {{ number_format($sumIzin) }}</span>
                        <span class="badge bg-secondary-subtle text-secondary" style="font-size:10px;">Sakit {{ number_format($sumSakit) }}</span>
                        <span class="badge bg-danger-subtle text-danger" style="font-size:10px;">Alpa {{ number_format($sumAlpa) }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 4. Persentase & status pengisian --}}
        <div class="col-xl-3 col-md-6">
            <div class="card card-animate">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-info-subtle rounded fs-2">
                                <i class="ri-pie-chart-line text-info"></i>
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <p class="text-uppercase fw-medium text-muted mb-0" style="font-size:11px;">% Kehadiran Rombel</p>
                            <h3 class="fw-bold ff-secondary mb-0">{{ $persenRombel }}%</h3>
                        </div>
                    </div>
                    <div class="progress mb-2" style="height:6px;">
                        <div class="progress-bar bg-success" style="width:{{ $persenRombel }}%"></div>
                    </div>
                    <p class="text-muted mb-0" style="font-size:11px;">
                        <i class="ri-edit-line me-1"></i>{{ number_format($terisiManual) }} rekap diisi manual
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <div class="row g-4 align-items-center">
                        <div class="col-sm">
                            <h5 class="card-title mb-0">Rekap Absensi Semester</h5>
                            <p class="text-muted mb-0">
                                Rekapitulasi kehadiran per santri per semester.
                                @if($canEditRekap)
                                    Angka dapat diisi langsung; Hadir &amp; Terlambat tersimpan bersama S/I/A yang dipakai leger.
                                @else
                                    Angka dihitung dari absensi harian dan menjadi dasar leger.
                                @endif
                            </p>
                        </div>
                    </div>
                </div>

                <div class="card-header py-3 bg-light border-bottom">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label">Rombel</label>
                            <select name="study_group_id" class="form-control">
                                <option value="">— Pilih Rombel —</option>
                                @foreach($studyGroups as $sg)
                                    <option value="{{ $sg->id }}" {{ $selectedStudyGroupId == $sg->id ? 'selected' : '' }}>
                                        {{ $sg->full_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tahun Ajaran</label>
                            <select name="academic_year_id" class="form-control">
                                @foreach($academicYears as $ay)
                                    <option value="{{ $ay->id }}" {{ $selectedAyId == $ay->id ? 'selected' : '' }}>
                                        {{ $ay->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Semester</label>
                            <select name="semester" class="form-control">
                                <option value="ganjil" {{ $selectedSemester == 'ganjil' ? 'selected' : '' }}>Ganjil</option>
                                <option value="genap" {{ $selectedSemester == 'genap' ? 'selected' : '' }}>Genap</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="ri-search-line me-1"></i> Tampilkan
                            </button>
                            @if($selectedStudyGroupId)
                                <button type="submit" name="export" value="1" class="btn btn-success">
                                    <i class="ri-file-excel-2-line me-1"></i> Excel
                                </button>
                            @endif
                        </div>
                    </form>
                </div>

                @if(session('success'))
                    <div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger m-3 mb-0">{{ session('error') }}</div>
                @endif

                <div class="card-body">
                    @if($selectedStudyGroupId)
                        <form method="POST"
                              action="{{ route('user.absensi.harian.recap.semester.store', ['userId' => $userId]) }}"
                              id="rekapForm">
                            @csrf
                            <input type="hidden" name="study_group_id" value="{{ $selectedStudyGroupId }}">
                            <input type="hidden" name="academic_year_id" value="{{ $selectedAyId }}">
                            <input type="hidden" name="semester" value="{{ $selectedSemester }}">

                            <div class="table-container">
                                <table class="table table-hover align-middle table-freeze" id="rekapTable" data-paste-grid>
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center">No</th>
                                            <th>NIS</th>
                                            <th style="min-width:220px;">Nama Lengkap</th>
                                            <th class="text-center" style="width:60px;">JK</th>
                                            <th class="text-center status-col">Hadir</th>
                                            <th class="text-center status-col">Terlambat</th>
                                            <th class="text-center status-col">Izin</th>
                                            <th class="text-center status-col">Sakit</th>
                                            <th class="text-center status-col">Alpa</th>
                                            <th class="text-center" style="width:80px;">Total</th>
                                            <th class="text-center" style="width:100px;">% Kehadiran</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($rekapData as $idx => $row)
                                            @php
                                                $total = $row['hadir'] + $row['terlambat'] + $row['izin'] + $row['sakit'] + $row['alpa'];
                                                $persen = $total > 0
                                                    ? round((($row['hadir'] + $row['terlambat']) / $total) * 100, 1)
                                                    : 0;
                                                $persenClass = $persen >= 90 ? 'success' : ($persen >= 75 ? 'warning' : 'danger');
                                            @endphp
                                            <tr data-student-id="{{ $row['student_id'] }}"
                                                data-hadir="{{ $row['hadir'] }}"
                                                data-terlambat="{{ $row['terlambat'] }}"
                                                data-izin="{{ $row['izin'] }}"
                                                data-sakit="{{ $row['sakit'] }}"
                                                data-alpa="{{ $row['alpa'] }}"
                                                data-manual="{{ $row['manual'] ? 1 : 0 }}">
                                                <td class="text-center">{{ $idx + 1 }}</td>
                                                <td><code>{{ $row['nis'] ?? '-' }}</code></td>
                                                <td class="fw-semibold">{{ $row['name'] }}</td>
                                                <td class="text-center">
                                                    <span class="badge bg-{{ $row['gender'] === 'L' ? 'primary' : 'danger' }}-subtle text-{{ $row['gender'] === 'L' ? 'primary' : 'danger' }}">
                                                        {{ $row['gender'] ?: '-' }}
                                                    </span>
                                                </td>
                                                @foreach(['hadir', 'terlambat', 'izin', 'sakit', 'alpa'] as $statusKey)
                                                    <td class="text-center">
                                                        @if($canEditRekap)
                                                            <input type="number" min="0" max="999"
                                                                   class="form-control form-control-sm border-0 shadow-none rekap-input {{ $row['manual'] ? 'is-manual' : '' }}"
                                                                   name="rekap[{{ $row['student_id'] }}][{{ $statusKey }}]"
                                                                   value="{{ $row[$statusKey] }}"
                                                                   data-status="{{ $statusKey }}"
                                                                   aria-label="{{ ucfirst($statusKey) }} {{ $row['name'] }}">
                                                        @else
                                                            <span class="fw-semibold">{{ number_format($row[$statusKey]) }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                                <td class="text-center fw-bold">{{ $total }}</td>
                                                <td class="text-center">
                                                    <span class="badge bg-{{ $persenClass }}-subtle text-{{ $persenClass }}">{{ $persen }}%</span>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="11" class="text-center py-5">
                                                    <lord-icon src="https://cdn.lordicon.com/msoeawqm.json" trigger="loop"
                                                        colors="primary:#121331,secondary:#08a88a" style="width:75px;height:75px"></lord-icon>
                                                    <h5 class="mt-2">Belum ada data kehadiran</h5>
                                                    <p class="text-muted mb-0">Pastikan absensi harian untuk rombel dan periode ini sudah diinput.</p>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            @if($canEditRekap && $rekapData->isNotEmpty())
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                                    <small class="text-muted">
                                        <i class="ri-information-line me-1"></i>
                                        Hadir &amp; Terlambat membentuk <strong>S</strong>, Izin &amp; Sakit membentuk <strong>I</strong>, dan Alpa menjadi <strong>A</strong> di leger.
                                        Kosongkan seluruh kolom satu santri lalu simpan untuk kembali mengikuti absensi harian.
                                        <br>
                                        <i class="ri-file-copy-2-line me-1"></i>
                                        Tempel dari Excel per kolom: klik sel santri pertama di kolom itu, lalu Ctrl+V — nilai mengalir ke bawah dan urutannya mengikuti tabel ini.
                                        Bisa juga Undo dengan Ctrl+Z sebelum disimpan.
                                    </small>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ri-save-3-line me-1"></i> Simpan Rekap
                                    </button>
                                </div>
                            @endif
                        </form>
                    @else
                        <div class="text-center py-5 text-muted">
                            <i class="ri-file-chart-2-line fs-1 text-secondary mb-2 d-block"></i>
                            <strong>Silakan pilih rombel terlebih dahulu</strong>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        // Total & % kehadiran dihitung ulang saat angka diketik, tanpa
        // menunggu simpan, agar TU melihat dampaknya langsung.
        //
        // Tempel dari Excel: satu kolom Excel disebar ke satu kolom tabel di
        // sini (lihat partials/paste-grid). Menyimpan tetap lewat tombol
        // "Simpan Rekap" supaya TU bisa meninjau hasilnya lebih dulu.
        (function () {
            const table = document.getElementById('rekapTable');
            const form = document.getElementById('rekapForm');
            if (!table || !form) return;

            const readNum = (input) => {
                const v = parseInt(input.value, 10);
                return Number.isFinite(v) && v > 0 ? v : 0;
            };

            const recomputeRow = (row) => {
                const inputs = row.querySelectorAll('.rekap-input');
                if (!inputs.length) return;

                let hadir = 0, terlambat = 0, total = 0;
                inputs.forEach((input) => {
                    const n = readNum(input);
                    if (input.dataset.status === 'hadir') hadir = n;
                    if (input.dataset.status === 'terlambat') terlambat = n;
                    total += n;
                });

                const cells = row.querySelectorAll('td');
                const totalCell = cells[cells.length - 2];
                const persenCell = cells[cells.length - 1];
                const persen = total > 0 ? Math.round(((hadir + terlambat) / total) * 1000) / 10 : 0;
                const cls = persen >= 90 ? 'success' : (persen >= 75 ? 'warning' : 'danger');

                totalCell.textContent = total;
                persenCell.innerHTML = '<span class="badge bg-' + cls + '-subtle text-' + cls + '">' + persen + '%</span>';
            };

            const markManual = (row) => {
                row.dataset.manual = '1';
                row.querySelectorAll('.rekap-input').forEach((i) => i.classList.add('is-manual'));
            };

            // Satu baris dihitung ulang per event input; saat menempel matriks,
            // paste-grid mengirim input per sel sehingga semua baris ikut terbarui.
            table.addEventListener('input', (event) => {
                const input = event.target.closest('.rekap-input');
                if (!input) return;

                const row = input.closest('tr');
                recomputeRow(row);
                markManual(row);
            });

            // Proteksi: tempel matriks yang tidak muat (mis. 3 nilai untuk 1 baris
            // terakhir) hanya akan mengisi baris yang ada — beri tahu pengguna.
            const bodyRows = () => Array.from(table.querySelectorAll('tbody tr[data-student-id]'));

            table.addEventListener('paste', function (event) {
                const text = (event.clipboardData || window.clipboardData || {}).getData
                    ? (event.clipboardData || window.clipboardData).getData('text')
                    : '';

                if (!text || (text.indexOf('\t') === -1 && text.indexOf('\n') === -1)) return;

                const input = event.target.closest('.rekap-input');
                if (!input) return;

                const row = input.closest('tr');
                const startIndex = bodyRows().indexOf(row);
                const lines = text.replace(/\r/g, '').replace(/\n+$/, '').split('\n').length;
                const remaining = bodyRows().length - Math.max(startIndex, 0);

                if (lines > remaining) {
                    window.setTimeout(() => {
                        const el = document.createElement('div');
                        el.textContent = lines + ' baris ditempel, tetapi hanya ' + remaining + ' santri tersisa di bawah sel ini. Tempel mulai dari santri pertama kolom tersebut.';
                        el.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:2000;background:#dc3545;color:#fff;padding:10px 16px;border-radius:8px;font-size:13px;box-shadow:0 6px 18px rgba(0,0,0,.2);max-width:90vw;text-align:center;';
                        document.body.appendChild(el);
                        window.setTimeout(() => el.remove(), 6000);
                    }, 0);
                }
            });

            // Menandai baris yang angkanya diubah dari keadaan awal, supaya
            // pengguna tahu mana yang sudah tidak mengikuti absensi harian.
            form.addEventListener('submit', () => {
                table.querySelectorAll('.rekap-input').forEach((input) => {
                    input.classList.toggle('is-manual', input.value !== input.defaultValue);
                });
            });
        })();
    </script>

    @include('partials.paste-grid')
@endsection

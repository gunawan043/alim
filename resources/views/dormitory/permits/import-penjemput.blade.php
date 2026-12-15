@extends('layouts.master')
@section('title', 'Import Perizinan — '.($dormitory->name ?? 'Asrama'))

@section('content')
    @php $userId = $userId ?? request()->route('userId') ?? (is_object($userId ?? null) ? $userId->id : null); @endphp
    @component('components.breadcrumb')
        @slot('li_1') <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">Daftar Perizinan</a> @endslot
        @slot('title') Import Perizinan @endslot
    @endcomponent

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ri-error-warning-line me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @php $isPreview = isset($plan) && is_array($plan); $lastImport = $lastImport ?? null; @endphp

    @if(! empty($lastImport['permit_ids']))
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="small">
                <i class="ri-history-line me-1"></i>
                Impor terakhir ({{ $lastImport['at'] ?? '—' }}) memperbarui
                <strong>{{ count($lastImport['permit_ids']) }}</strong> izin massal.
                Penjemput yang sudah discan tidak ikut diubah.
            </div>
            <form method="POST" class="d-inline"
                  action="{{ route('user.asrama.permits.import-penjemput.cancel', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                  onsubmit="return confirm('Batalkan impor terakhir dan kembalikan penjemput ke data sebelumnya?');">
                @csrf
                <input type="hidden" name="scope" value="all">
                <button type="submit" class="btn btn-outline-danger btn-sm">
                    <i class="ri-close-circle-line me-1"></i> Batalkan Import
                </button>
            </form>
        </div>
    @endif

    @if(! $isPreview)
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header border-bottom-dashed d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <h5 class="card-title mb-0"><i class="ri-user-add-line me-1 text-primary"></i>Upload Data Perizinan</h5>
                            <p class="text-muted small mb-0">{{ $dormitory->name }} · {{ $massalCount }} izin massal aktif</p>
                        </div>
                        <a href="{{ route('user.asrama.permits.import-penjemput.template', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}"
                           class="btn btn-outline-success btn-sm">
                            <i class="ri-file-excel-2-line me-1"></i>Unduh Template
                        </a>
                    </div>
                    <form method="POST" enctype="multipart/form-data"
                          action="{{ route('user.asrama.permits.import-penjemput.preview', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
                        @csrf
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="import_file" class="form-label">Berkas Excel / CSV <span class="text-danger">*</span></label>
                                <input type="file" name="file" id="import_file" class="form-control" accept=".xlsx,.xls,.csv" required>
                                <div class="form-text">Maksimal 10 MB. Format .xlsx, .xls, atau .csv.</div>
                            </div>
                            <div class="alert alert-info small mb-0">
                                <i class="ri-download-2-line me-1"></i>
                                Belum disimpan saat unggah — Anda akan melihat <strong>pratinjau</strong> terlebih dahulu.
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-end gap-2">
                            <a href="{{ route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary"><i class="ri-eye-line me-1"></i> Pratinjau</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-header border-bottom-dashed">
                        <h5 class="card-title mb-0"><i class="ri-file-list-3-line me-1 text-primary"></i>Format Kolom</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning small">
                            Pastikan nama yang tercantum merupakan mahram dari ananda, dan yang menjemput ananda saat kepulangan.
                        </div>
                        <table class="table table-sm table-bordered small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Nama Santri</th>
                                    <th>Kelas / Kamar</th>
                                    <th>Nama Wali / Penjemput</th>
                                    <th>No Hp</th>
                                    <th>Hubungan Kerabat</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Ahmad Fauzi</td>
                                    <td>10/22</td>
                                    <td>Ahmad Subarjo</td>
                                    <td>0812xxxx</td>
                                    <td>Ayah</td>
                                </tr>
                            </tbody>
                        </table>
                        <ul class="text-muted small mt-3 mb-0 ps-3">
                            <li>Pencocokan <strong>berdasarkan nama santri</strong> — harus sama persis dengan data santri.</li>
                            <li>Baris dengan nama persis → langsung siap disimpan, terverifikasi otomatis.</li>
                            <li>Baris yang namanya tidak sama persis akan dilaporkan sebagai <em>Dilewati</em>.</li>
                            <li>Santri yang sama muncul lebih dari sekali dalam berkas → baris pertama diproses, baris berikutnya <em>Dilewati</em>.</li>
                            <li>Penjemput santri yang sudah ada akan diganti dengan data baris baru (santri yang sudah discan keluar tidak diubah).</li>
                            <li>Santri yang masih punya izin lain aktif (berobat, pulang, musibah, …) tidak dibuatkan izin massal baru — penjemput disimpan ke izin aktif tersebut.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    @else
        @php
            // Setelah simpan sebagian, baris yang sudah berhasil ('saved')
            // tidak ditampilkan lagi — hanya sisa baris yang belum berhasil.
            $rows = collect($plan['rows'] ?? [])
                ->reject(fn ($r) => in_array(($r['status'] ?? ''), ['saved', 'done'], true))
                ->values()
                ->all();
            $okCount = collect($rows)->where('status', 'ok')->count();
            $newCount = collect($rows)->where('status', 'new')->count();
            $totalReady = $okCount + $newCount;
            $skippedCount = collect($rows)->filter(fn ($r) => ! in_array($r['status'] ?? '', ['ok', 'new'], true))->count();
            $totalRemaining = count($rows);
            $retry = $plan['retry_settings'] ?? [];
            $permitTypes = $permitTypes ?? \App\Models\PermitType::active()->ordered()->get();
            $saveSummary = $plan['last_store_summary'] ?? ['saved' => 0, 'created' => 0, 'failed' => [], 'locked' => 0];
        @endphp
        @if(($saveSummary['saved'] ?? 0) > 0 || ! empty($saveSummary['failed']))
            <div class="alert alert-success d-flex flex-wrap align-items-center gap-2 mb-3">
                <i class="ri-checkbox-circle-line"></i>
                <div class="small">
                    <strong>{{ $saveSummary['saved'] ?? 0 }} data berhasil disimpan</strong>
                    @if(! empty($saveSummary['created']))
                        ({{ $saveSummary['created'] }} izin massal baru dibuat)
                    @endif.
                    @if(! empty($saveSummary['failed']))
                        <span class="text-danger fw-semibold">{{ count($saveSummary['failed']) }} baris belum berhasil</span> — daftar di bawah hanya berisi sisa baris yang belum berhasil.
                    @endif
                </div>
            </div>
        @endif
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Sisa Baris</p>
                    <h4 class="mb-0 fw-bold">{{ $totalRemaining }}</h4>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Siap Disimpan</p>
                    <h4 class="mb-0 fw-bold text-success">{{ $okCount }}</h4>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Izin Baru</p>
                    <h4 class="mb-0 fw-bold text-primary">{{ $newCount }}</h4>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body py-3">
                    <p class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.66rem;letter-spacing:.5px">Dilewati</p>
                    <h4 class="mb-0 fw-bold text-danger">{{ $skippedCount }}</h4>
                </div></div>
            </div>
        </div>

        <form method="POST" id="importStoreForm"
              action="{{ route('user.asrama.permits.import-penjemput.store', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
            @csrf
            <div class="card">
                <div class="card-header border-bottom-dashed d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="card-title mb-0"><i class="ri-table-line me-1 text-primary"></i>Pratinjau Import Perizinan</h5>
                    <div class="d-flex gap-2">
                        <a href="{{ route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}" class="btn btn-light btn-sm">
                            <i class="ri-upload-2-line me-1"></i> Unggah Ulang
                        </a>
                        <button type="submit" form="importCancelForm" class="btn btn-outline-secondary btn-sm" title="Buang pratinjau ini tanpa menyimpan">
                            <i class="ri-close-circle-line me-1"></i> Batalkan Import
                        </button>
                        <button type="submit" class="btn btn-success btn-sm" @disabled($totalReady === 0)>
                            <i class="ri-save-line me-1"></i> Simpan {{ $totalReady }} Data
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    @if(! empty($saveSummary['failed']))
                        <div class="alert alert-danger small">
                            <i class="ri-error-warning-line me-1"></i>
                            <strong>Belum berhasil ({{ count($saveSummary['failed']) }}):</strong>
                            {{ implode(', ', $saveSummary['failed']) }}
                        </div>
                    @endif
                    @if($skippedCount > 0)
                        <div class="alert alert-warning small">
                            <i class="ri-alert-line me-1"></i>
                            Ada <strong>{{ $skippedCount }} baris dilewati</strong>. Setelah data valid disimpan, Anda akan diarahkan ke halaman <strong>tindak lanjut</strong> untuk mencocokkan atau melewati baris-baris tersebut.
                        </div>
                    @endif
                    @if($newCount > 0)
                        <div class="alert alert-info small">
                            <i class="ri-information-line me-1"></i>
                            <strong>{{ $newCount }} santri</strong> cocok nama tetapi belum punya izin massal — akan dibuatkan <strong>izin massal baru</strong>. Isi pengaturan tanggal keluar &amp; kembali di bawah.
                        </div>
                        <div class="border rounded p-3 mb-3 bg-light">
                            <div class="fw-semibold mb-2"><i class="ri-settings-3-line me-1 text-primary"></i>Pengaturan Izin Massal Baru</div>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="import_permit_type" class="form-label small">Jenis Izin</label>
                                    <select name="permit_type" id="import_permit_type" class="form-select form-select-sm">
                                        @foreach($permitTypes as $type)
                                            <option value="{{ $type->code }}" @selected(old('permit_type', $retry['permit_type'] ?? 'pulang') === $type->code)>{{ $type->name ?? $type->code }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="import_departure" class="form-label small">Tanggal &amp; Jam Keluar <span class="text-danger">*</span></label>
                                    <input type="datetime-local" name="departure_datetime" id="import_departure" class="form-control form-control-sm" value="{{ old('departure_datetime', isset($retry['departure_datetime']) ? \Illuminate\Support\Carbon::parse($retry['departure_datetime'])->format('Y-m-d\TH:i') : null) }}" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="import_return" class="form-label small">Tanggal &amp; Jam Kembali <span class="text-danger">*</span></label>
                                    <input type="datetime-local" name="expected_return_datetime" id="import_return" class="form-control form-control-sm" value="{{ old('expected_return_datetime', isset($retry['expected_return_datetime']) ? \Illuminate\Support\Carbon::parse($retry['expected_return_datetime'])->format('Y-m-d\TH:i') : null) }}" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="import_destination" class="form-label small">Tujuan</label>
                                    <input type="text" name="destination" id="import_destination" class="form-control form-control-sm" value="{{ old('destination', $retry['destination'] ?? null) }}" maxlength="191" placeholder="mis. Rumah wali">
                                </div>
                                <div class="col-md-6">
                                    <label for="import_purpose" class="form-label small">Keperluan</label>
                                    <input type="text" name="purpose" id="import_purpose" class="form-control form-control-sm" value="{{ old('purpose', $retry['purpose'] ?? null) }}" placeholder="mis. Kepulangan bulanan">
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    <div class="form-check">
                                        <input type="checkbox" name="auto_approve" value="1" id="import_auto_approve" class="form-check-input" {{ old('auto_approve', $retry['auto_approve'] ?? null) ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="import_auto_approve">Langsung setujui izin massal baru.</label>
                                    </div>
                                </div>
                            </div>
                            <div class="form-text mt-2">Penjemput dari berkas impor tetap dipakai &amp; terverifikasi otomatis.</div>
                        </div>
                    @endif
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
                                <th style="min-width:320px;">Cocokkan Santri &amp; Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                @php $rowStatus = $row['status'] ?? 'error'; $candidates = $row['candidates'] ?? []; @endphp
                                <tr>
                                    <td class="text-muted small">{{ $row['row'] }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $row['nama_santri'] }}</div>
                                        @if($row['kelas'] || $row['kamar'])
                                            <small class="text-muted">{{ $row['kelas'] ?: '—' }} · {{ $row['kamar'] ?: '—' }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $row['kelas_kamar'] ?: '—' }}</td>
                                    <td>{{ $row['nama_penjemput'] ?: '—' }}</td>
                                    <td>{{ $row['no_hp'] ?: '—' }}</td>
                                    <td>{{ $row['hubungan'] ?: '—' }}</td>
                                    <td>
                                        @if(in_array($rowStatus, ['ok', 'new'], true))
                                            <span class="badge {{ $rowStatus === 'new' ? 'bg-primary-subtle text-primary' : 'bg-success-subtle text-success' }}"><i class="ri-check-line me-1"></i>{{ $rowStatus === 'new' ? 'Izin Baru' : 'Siap' }}</span>
                                            @if(! empty($candidates[0]))
                                                <div class="small fw-semibold mt-1">{{ $candidates[0]['name'] }}
                                                    <span class="text-muted fw-normal">· {{ $candidates[0]['kelas'] ?: '—' }} · {{ $candidates[0]['kamar'] ?: '—' }}</span>
                                                </div>
                                            @endif
                                            <small class="text-muted d-block">{{ $row['message'] }}</small>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger"><i class="ri-close-line me-1"></i>Dilewati</span>
                                            <small class="text-danger d-block">{{ $row['message'] }}</small>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada baris data.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
            </div>
        </form>
        <form method="POST" id="importCancelForm"
              action="{{ route('user.asrama.permits.import-penjemput.cancel', ['userId' => $userId, 'asramaUuid' => $dormitory->id]) }}">
            @csrf
            <input type="hidden" name="scope" value="preview">
        </form>
    @endif
@endsection

@section('script')
<script>
(function () {
    var dep = document.getElementById('import_departure');
    var ret = document.getElementById('import_return');
    if (!dep || !ret) return;
    var HOURS = {{ (int) config('asrama.monthly_return_hours', 24) }};
    var pad = function (n) { return String(n).padStart(2, '0'); };
    dep.addEventListener('change', function () {
        if (!dep.value || ret.value) return;
        var d = new Date(dep.value);
        if (isNaN(d.getTime())) return;
        var r = new Date(d.getTime() + HOURS * 3600000);
        ret.value = r.getFullYear() + '-' + pad(r.getMonth() + 1) + '-' + pad(r.getDate()) + 'T' + pad(r.getHours()) + ':' + pad(r.getMinutes());
    });
})();
</script>
@endsection

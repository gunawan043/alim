@push('styles')
<style>
    .hafalan-modal .modal-dialog { max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); }
    .hafalan-modal .modal-content { display: flex; flex-direction: column; max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); overflow: hidden; }
    .hafalan-modal .modal-body { overflow-y: auto !important; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; flex: 1 1 auto; }
    .hafalan-modal .modal-footer { flex-shrink: 0; }
    @media (max-width: 767.98px) {
        .hafalan-modal .modal-dialog { margin: .5rem; max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); }
        .hafalan-modal .modal-body { max-height: calc(100vh - 170px) !important; max-height: calc(100dvh - 170px) !important; overflow-y: auto !important; padding: 1rem; }
    }
</style>
@endpush

{{-- Modal setoran hafalan (Ziyadah/Rabt) — satu form dipakai halaman
     setoran-harian (inline) dan input-hafalan (per santri). Variabel:
     $userId, $santri, $selectedGroup, $surahs, $lastSetoran, $target,
     $pekanOtomatis, $editSetoran, $returnTo, $scope. --}}
@php
    $editSetoran = $editSetoran ?? null;
    $sedangEdit = $editSetoran !== null;
    $val = fn ($field, $default = null) => old($field, $sedangEdit ? ($editSetoran->{$field} ?? $default) : $default);
    $returnTo = $returnTo ?? 'input';
    $scope = $scope ?? 'input';
    $lastPosition = $lastSetoran ? [
        'juz' => $lastSetoran->juz,
        'surah_start_name' => $lastSetoran->surah_end_name ?: $lastSetoran->surah_start_name,
        'ayat_start' => $lastSetoran->ayat_end ? ((int) $lastSetoran->ayat_end + 1) : $lastSetoran->ayat_start,
        'halaman_start' => $lastSetoran->halaman_end ? ((float) $lastSetoran->halaman_end + 1) : $lastSetoran->halaman_start,
    ] : null;
@endphp

<div class="modal fade hafalan-modal" id="hafalanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="hafalanForm"
                  action="{{ $sedangEdit ? route('user.tahfidz.setoran.update', ['userId' => $userId, 'id' => $editSetoran->id]) : route('user.tahfidz.setoran.store', ['userId' => $userId]) }}">
                @csrf
                @if($sedangEdit) @method('PUT') @endif
                <input type="hidden" name="return_to" value="{{ $returnTo }}">
                <input type="hidden" name="tahfidz_group_id" value="{{ $selectedGroup?->id ?? '' }}">
                <input type="hidden" name="student_id" value="{{ $santri?->id }}">
                <div class="modal-header bg-primary-subtle"><h5 class="modal-title" id="hafalanModalTitle"><i class="{{ $sedangEdit ? 'ri-edit-line' : 'ri-add-line' }} me-1"></i>{{ $sedangEdit ? 'Ubah Setoran' : 'Tambah Setoran' }} — {{ $santri?->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="alert alert-warning d-none" id="draftBar">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="draftRestore" checked>
                            <label class="form-check-label small" for="draftRestore">
                                <i class="ri-draft-line me-1"></i>
                                Ada isian yang belum tersimpan pada perangkat ini. Biarkan tercentang untuk melanjutkan isian tersebut,
                                atau hilangkan centangnya untuk mulai dari kosong.
                            </label>
                        </div>
                    </div>

                    <div class="alert alert-light border small mb-3"><i class="ri-lightbulb-line text-warning me-1"></i>Juz, surah, dan ayat awal otomatis melanjutkan setoran terakhir. Ubah jika tidak sesuai; nilai akhir dan jumlah halaman dihitung otomatis.</div>
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="setoran_date" id="smart_setoran_date" class="form-control" value="{{ old('setoran_date', $sedangEdit ? $editSetoran->setoran_date?->toDateString() : now()->toDateString()) }}" required></div>
                        @php $oldJenis = old('setoran_type', $sedangEdit ? $editSetoran->setoran_type : session('input_jenis', 'ziyadah')); @endphp
                        <div class="col-md-4">
                            <label class="form-label d-block">Jenis Setoran <span class="text-danger">*</span></label>
                            <div class="btn-group w-100" role="group" aria-label="Jenis setoran">
                                @foreach(['ziyadah' => 'Ziyadah', 'robet' => 'Rabt'] as $jenisValue => $jenisLabel)
                                    <input type="radio" class="btn-check" name="setoran_type" id="jenis_{{ $jenisValue }}"
                                           value="{{ $jenisValue }}" autocomplete="off" @checked($oldJenis === $jenisValue) required>
                                    <label class="btn btn-outline-primary" for="jenis_{{ $jenisValue }}">{{ $jenisLabel }}</label>
                                @endforeach
                            </div>
                            <div class="form-text">Ziyadah = hafalan baru. Rabt = mengikat hafalan lama agar tetap terjaga.</div>
                        </div>
                        <div class="col-md-2"><label class="form-label">Juz</label><input type="number" name="juz" id="smart_juz" min="1" max="30" class="form-control" value="{{ $val('juz', $target?->juz_start ?? $lastSetoran?->juz) }}" placeholder="Otomatis"></div>
                        <div class="col-md-3"><label class="form-label" id="smart_hasil_label">Nilai Hafalan</label><input type="number" step="0.01" min="0" max="100" name="hasil_hafalan" id="smart_hasil" class="form-control" value="{{ $val('hasil_hafalan') }}" placeholder="0–100"></div>
                        <div class="col-md-3"><label class="form-label">Nilai Tikrar</label><input type="number" step="0.01" min="0" max="100" name="nilai_tikrar" id="smart_nilai_tikrar" class="form-control" value="{{ $val('nilai_tikrar') }}" placeholder="0–100"><div class="form-text">Dipakai bersama oleh Ziyadah dan Rabt.</div></div>
                        <div class="col-md-2"><label class="form-label">Status <span class="text-danger">*</span></label><select name="status" class="form-select" required><option value="lulus" @selected($val('status','lulus')==='lulus')>Lulus</option><option value="ulang" @selected($val('status')==='ulang')>Ulang</option><option value="ditunda" @selected($val('status')==='ditunda')>Ditunda</option></select></div>
                        <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
                            @if($lastPosition)
                                <button type="button" class="btn btn-outline-primary btn-sm" id="useLastPosition" data-last="{{ json_encode($lastPosition, JSON_HEX_APOS | JSON_HEX_QUOT) }}"><i class="ri-history-line me-1"></i>Ambil Posisi Terakhir</button>
                            @endif
                            <span class="badge bg-primary-subtle text-primary ms-auto" id="scorePreview">Nilai akhir: otomatis</span>
                        </div>
                        <div class="col-12"><label class="form-label">Catatan Guru <span class="text-muted small">(opsional)</span></label><textarea name="catatan_guru" rows="2" class="form-control" placeholder="Catatan singkat...">{{ $val('catatan_guru') }}</textarea></div>
                    </div>

                    <div class="mt-3" id="setoranDetail">
                        <div class="border rounded p-3 bg-light-subtle">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                <div class="fw-semibold"><i class="ri-list-settings-line me-1"></i>Detail Hafalan</div>
                                <span class="badge bg-primary-subtle text-primary" id="positionPreview">Halaman dan baris otomatis</span>
                            </div>

                            {{-- Rentang ayat: inti setoran, diisi lebih dulu. --}}
                            <div class="row g-2 align-items-end">
                                <div class="col-md-5">
                                    <label class="form-label small">Surah awal</label>
                                    <select name="surah_start_name" id="smart_surah_start" class="form-select surah-picker" data-placeholder="Cari nama surah..."><option value="">— Pilih Surah —</option>@foreach($surahs as $surah)<option value="{{ $surah->name_latin }}" data-number="{{ $surah->number }}" @selected($val('surah_start_name', $sedangEdit ? null : ($lastPosition['surah_start_name'] ?? null))===$surah->name_latin)>{{ $surah->number }}. {{ $surah->name_latin }} — {{ $surah->name_arabic }}</option>@endforeach
@if($val('surah_start_name') && ! $surahs->contains('name_latin', $val('surah_start_name')))<option value="{{ $val('surah_start_name') }}" selected>{{ $val('surah_start_name') }}</option>@endif
</select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small">Ayat awal</label>
                                    <input type="number" min="1" name="ayat_start" id="smart_ayat_start" class="form-control" value="{{ $val('ayat_start', $sedangEdit ? null : ($lastPosition['ayat_start'] ?? null)) }}">
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small">Surah akhir <span class="fw-normal text-muted">(kosongkan bila sama)</span></label>
                                    <select name="surah_end_name" id="surahEndPicker" class="form-select surah-picker" data-placeholder="Cari nama surah..."><option value="">— Sama dengan surah awal —</option>@foreach($surahs as $surah)<option value="{{ $surah->name_latin }}" data-number="{{ $surah->number }}" @selected($val('surah_end_name')===$surah->name_latin)>{{ $surah->number }}. {{ $surah->name_latin }} — {{ $surah->name_arabic }}</option>@endforeach
@if($val('surah_end_name') && ! $surahs->contains('name_latin', $val('surah_end_name')))<option value="{{ $val('surah_end_name') }}" selected>{{ $val('surah_end_name') }}</option>@endif
</select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small">Ayat akhir</label>
                                    <input type="number" min="1" name="ayat_end" id="smart_ayat_end" class="form-control" value="{{ $val('ayat_end') }}">
                                </div>
                            </div>

                            <hr class="my-3">

                            {{-- Posisi mushaf: terisi otomatis dari dataset Madinah. --}}
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <div class="small fw-semibold text-muted">Posisi Mushaf Madinah</div>
                                <div class="small text-muted" id="pageHint">
                                    <i class="ri-bookmark-line me-1"></i>Otomatis setelah surah dan ayat dipilih.
                                </div>
                            </div>
                            <div class="row g-2 align-items-end">
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Halaman awal</label>
                                    <input type="number" step="1" min="1" max="604" name="halaman_start" id="smart_halaman_start" class="form-control" value="{{ $val('halaman_start', $sedangEdit ? null : ($lastPosition['halaman_start'] ?? null)) }}">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Baris awal</label>
                                    <input type="number" min="1" max="15" name="baris_start" id="smart_baris_start" class="form-control" value="{{ $val('baris_start') }}">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Halaman akhir</label>
                                    <input type="number" step="1" min="1" max="604" name="halaman_end" id="smart_halaman_end" class="form-control" value="{{ $val('halaman_end') }}">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Baris akhir</label>
                                    <input type="number" min="1" max="15" name="baris_end" id="smart_baris_end" class="form-control" value="{{ $val('baris_end') }}">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Jml halaman</label>
                                    <input type="number" step="1" min="0" name="jumlah_halaman" id="smart_jumlah_halaman" class="form-control" value="{{ $val('jumlah_halaman') }}" placeholder="Otomatis">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Jml baris</label>
                                    <input type="number" min="0" name="jumlah_baris" id="smart_jumlah_baris" class="form-control" value="{{ $val('jumlah_baris') }}" placeholder="Otomatis">
                                </div>
                            </div>
                            <div class="form-text mt-1">
                                Jumlah baris mengikuti kaidah Mushaf Madinah: 15 baris per halaman, halaman penuh dihitung 15 baris.
                            </div>

                            <hr class="my-3">

                            {{-- Penilaian tambahan di luar nilai hafalan. --}}
                            <div class="row g-2 align-items-end">
                                <div class="col-6 col-md-3">
                                    <label class="form-label small">Pekan</label>
                                    @php $pekanAwalan = $val('week_number', $sedangEdit ? null : ($pekanOtomatis ?? null)); @endphp
                                    <input type="number" name="week_number" min="1" max="20" class="form-control" value="{{ $pekanAwalan }}" readonly @if($sedangEdit) data-pekan-ubah="1" @endif>
                                    <div class="form-text">Otomatis mengikuti pekan efektif; tidak melompat bila ada pekan terlewat.</div>
                                </div>
                                <div class="col-12 col-md-5">
                                    <label class="form-label small">Metode</label>
                                    <input name="metode_pembelajaran" class="form-control" value="{{ $val('metode_pembelajaran') }}" placeholder="Talaqqi/Tasmi/Mandiri">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Khofi <span class="fw-normal text-muted">(kali)</span></label>
                                    <input type="number" step="1" min="0" name="khofi" id="smart_khofi" class="form-control" value="{{ $val('khofi') }}" placeholder="0">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label small">Jali <span class="fw-normal text-muted">(kali, −2 poin)</span></label>
                                    <input type="number" step="1" min="0" name="jali" id="smart_jali" class="form-control" value="{{ $val('jali') }}" placeholder="0">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small">Nilai akhir</label>
                                    <input type="number" step="0.01" min="0" max="100" name="nilai_setoran" id="smart_nilai_setoran" class="form-control" value="{{ $val('nilai_setoran') }}" placeholder="Otomatis">
                                </div>
                            </div>
                            <div class="form-text mt-1">
                                Nilai mulai 100: tiap 1 Jali dikurangi 2 poin, tiap 1 Khofi dikurangi 1 poin.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary"><i class="ri-save-line me-1"></i>{{ $sedangEdit ? 'Simpan Perubahan' : 'Simpan Setoran' }}</button></div>
            </form>
        </div>
    </div>
</div>

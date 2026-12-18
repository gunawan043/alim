{{--
    Tabel isian nilai tahfidz — tab "Rekap Nilai" di halaman w3.
    Kolom persis seperti format baku: # · NIS · Nama Siswa · NPT · Ziyadah ·
    Rabt · Tikrar · STS · SAS · Nilai Rapor STS · Nilai Rapor SAS ·
    Total Hafalan · KKM.

    Variabel: $rows, $weights, $kkm, $group, $ab, $userId
--}}
@php $locked = ! $canEditScores || ($ab->isPublished() && ! $ab->auto_publish); @endphp
<form id="form-nilai" method="POST" action="{{ route('user.schools.guru-mapel.w3.store', ['userId' => $userId, 'adminBookId' => $ab->id]) }}">
    @csrf
    <input type="hidden" name="tahfidz_group_id" value="{{ $group?->id }}">

    <div class="table-responsive nilai-scroll px-3 py-3">
        <div class="small text-muted mb-2">
            <i class="ri-information-line me-1"></i>
            <strong>Bobot Nilai Rapor:</strong>
            @foreach(\App\Services\TahfidzGradebookCalculator::KEYS as $key)
                @if((float) ($weights[$key] ?? 0) > 0)
                    {{ strtoupper($key) }} {{ rtrim(rtrim(number_format((float) $weights[$key], 2, '.', ''), '0'), '.') }}%@if(! $loop->last) · @endif
                @endif
            @endforeach
            <span class="ms-1">— total 100%</span>
            <span class="ms-2">· STS/SAS boleh kosong sampai ujian berlangsung.</span>
        </div>
        <table id="tahfidz-table" class="table table-bordered table-hover align-middle mb-0 js-tools-table">
            <thead class="table-light">
                <tr>
                    <th rowspan="2" style="vertical-align:middle;text-align:center;width:50px;">#</th>
                    <th rowspan="2" style="vertical-align:middle;text-align:center;width:90px;">NIS</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:200px;">Nama Siswa</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">NPT</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Ziyadah</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Rabt</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">Tikrar</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">STS</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:70px;text-align:center;">SAS</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:75px;text-align:center;">Nilai Rapor<br>STS</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:75px;text-align:center;">Nilai Rapor<br>SAS</th>
                    <th rowspan="2" style="vertical-align:middle;min-width:85px;text-align:center;">Total Hafalan<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">halaman</small></th>
                    <th rowspan="2" style="vertical-align:middle;min-width:95px;text-align:center;">KKM<br><small style="vertical-align:middle;font-size:.65rem;font-style:italic;color:#6c757d;">{{ $kkm !== null ? rtrim(rtrim(number_format((float) $kkm, 2, '.', ''), '0'), '.') : 'belum diatur' }}</small></th>
                </tr>
            </thead>
            <tbody>
                @php $nomor = 0; @endphp
                @foreach($rows as $row)
                    @php $nomor++; @endphp
                    @php
                        // Baris selalu array ['member','score','auto'] dari
                        // wizard3Tahfidz(). Jangan jatuh ke cast objek — itu
                        // membuat nama & nilai kosong tanpa error.
                        $member = (array) ($row['member'] ?? []);
                        $score = $row['score'] ?? null;
                        $auto = (array) ($row['auto'] ?? []);
                        $sid = $member['student_id'] ?? null;

                        // Angka rapor ditampilkan dari nilai tersimpan;
                        // bila belum pernah disimpan, dihitung dari kolom
                        // saat ini agar guru langsung melihat hasilnya.
                        $calc = app(\App\Services\TahfidzGradebookCalculator::class);
                        $rowVals = [];
                        foreach (\App\Services\TahfidzGradebookCalculator::KEYS as $k) {
                            $rowVals[$k] = $score?->{$k} ?? ($auto[$k] ?? null);
                        }
                        $raporSts = $score?->rapor_sts ?? $calc->raporSts($rowVals, $weights);
                        $raporSas = $score?->rapor_sas ?? $calc->raporSas($rowVals, $weights);
                        $rowKkm = $score?->kkm ?? $kkm;
                        $status = $score?->status_lulus ?? $calc->statusFor($raporSts, $rowKkm);
                        $totalHafalan = $score?->total_hafalan;
                    @endphp
                    <tr>
                        <td class="text-center fw-bold text-muted">{{ $nomor }}</td>
                        <td class="text-muted text-center"><code>{{ $member['nis'] ?? '-' }}</code></td>
                        <td>
                            <span>{{ mb_strtoupper($member['name'] ?? '—') }}</span>
                            @if($group)
                                <small class="d-block text-muted">{{ $member['study_group_name'] ? 'Rombel '.$member['study_group_name'] : 'Rombel belum tercatat' }}</small>
                            @endif
                        </td>
                        @foreach(\App\Services\TahfidzGradebookCalculator::KEYS as $key)
                            @php
                                $val = $score?->{$key};
                                $isAuto = false;
                                if ($val === null && in_array($key, ['npt', 'tikrar'], true)) {
                                    $val = $auto[$key] ?? null;
                                    $isAuto = $val !== null;
                                }
                            @endphp
                            <td>
                                <input type="number" name="scores[{{ $sid }}][{{ $key }}]"
                                       value="{{ $val !== null ? rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.') : '' }}"
                                       min="0" max="100" step="0.01" placeholder="---"
                                       data-student="{{ $sid }}" data-key="{{ $key }}"
                                       class="input-tahfidz{{ $isAuto ? ' auto-value' : '' }}"
                                       {{ $locked ? 'readonly' : '' }}
                                       style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;{{ $isAuto ? 'font-style:italic;color:#6c757d;' : '' }}">
                            </td>
                        @endforeach
                        <td class="bg-light text-center fw-bold" style="font-style:italic;color:#0d6efd;">
                            <span id="rsts-{{ $sid }}">{{ $raporSts !== null ? \App\Support\NilaiRounding::formatTrimmed((float) $raporSts, $nilaiRounding ?? \App\Support\NilaiRounding::NEAREST, 2) : '-' }}</span>
                        </td>
                        <td class="bg-light text-center fw-bold" style="font-style:italic;color:#0d6efd;">
                            <span id="rsas-{{ $sid }}">{{ $raporSas !== null ? \App\Support\NilaiRounding::formatTrimmed((float) $raporSas, $nilaiRounding ?? \App\Support\NilaiRounding::NEAREST, 2) : '-' }}</span>
                        </td>
                        <td class="text-center">
                            <input type="number" name="scores[{{ $sid }}][total_hafalan]"
                                   value="{{ $totalHafalan !== null ? rtrim(rtrim(number_format((float) $totalHafalan, 2, '.', ''), '0'), '.') : '' }}"
                                   min="0" step="0.5" placeholder="---"
                                   data-student="{{ $sid }}" data-key="total_hafalan"
                                   class="input-hafalan" {{ $locked ? 'readonly' : '' }}
                                   style="width:100%;text-align:center;background:#f8f9fa00;border:none;text-align-last:center;">
                        </td>
                        <td class="text-center">
                            @php
                                $badge = match ($status) {
                                    'lulus' => 'bg-success-subtle text-success',
                                    'tidak_lulus' => 'bg-danger-subtle text-danger',
                                    default => 'bg-secondary-subtle text-secondary',
                                };
                                $label = match ($status) {
                                    'lulus' => 'Lulus',
                                    'tidak_lulus' => 'Tidak Lulus',
                                    default => '—',
                                };
                            @endphp
                            <span class="badge {{ $badge }}" id="kkm-{{ $sid }}">{{ $label }}</span>
                        </td>
                    </tr>
                @endforeach
                @if($rows->isEmpty())
                    <tr><td colspan="13" class="text-center text-muted py-3">Belum ada santri aktif di {{ $group ? 'halaqah' : 'rombel' }} ini.</td></tr>
                @endif
            </tbody>
        </table>
    </div>
    <div class="card-footer border-top-dashed bg-light">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="text-muted" style="font-size:.75rem;">
                NPT &amp; Tikrar dapat diisi manual atau otomatis &bull; Nilai Rapor STS = rata-rata berbobot tanpa SAS &bull; Nilai Rapor SAS = rata-rata berbobot seluruh komponen termasuk SAS &bull; KKM = Lulus bila Nilai Rapor STS &ge; KKM
            </span>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span id="save-status" class="text-muted" style="font-size:.8rem;"></span>
                @if($rows->isNotEmpty() && ! $locked)
                    <button type="submit" class="btn btn-primary">
                        <i class="ri-save-line me-1"></i> Simpan Nilai
                    </button>
                @endif
            </div>
        </div>
    </div>
</form>

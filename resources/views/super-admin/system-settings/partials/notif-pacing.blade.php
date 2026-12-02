{{-- Pengaturan jeda pengiriman per channel + per jenis notifikasi.
     Disimpan terpisah dari jam tenang agar satu tombol simpan tidak menimpa
     bagian lain (lihat tombol di masing-masing kartu). --}}
@php
    $pacingGlobal = \App\Support\NotificationPacing::global();
    $pacingStats = $stats;
    $channelGaps = [];
    foreach (\App\Support\NotificationPacing::CHANNELS as $chKey => $chMeta) {
        $channelGaps[$chKey] = \App\Support\NotificationPacing::channelGapInput($chKey);
    }
    $waGapEffective = $channelGaps['wa'] !== null ? (int) $channelGaps['wa'] : $pacingGlobal['gap'];
    $sample100 = \App\Support\NotificationPacing::estimateSeconds(
        ['gap' => $waGapEffective, 'burst' => $pacingGlobal['burst'], 'window' => $pacingGlobal['window'], 'jitter' => $pacingGlobal['jitter'], 'hourly_limit' => $pacingGlobal['hourly_limit']],
        100
    );
    $hourlyFill = $pacingGlobal['hourly_limit'] > 0
        ? min(100, (int) round($pacingStats['hour'] / $pacingGlobal['hourly_limit'] * 100))
        : 0;
@endphp

<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-start gap-3">
        <div>
            <h6 class="mb-0"><i class="ri-timer-flash-line me-1"></i>Jeda Pengiriman</h6>
            <small class="text-muted">
                Mengirim pesan beruntun dalam jumlah besar adalah penyebab utama nomor WhatsApp dibatasi atau diblokir.
            </small>
        </div>
        <span class="badge bg-{{ $waGapEffective === 0 ? 'danger' : ($waGapEffective >= 5 ? 'success' : 'warning') }}-subtle text-{{ $waGapEffective === 0 ? 'danger' : ($waGapEffective >= 5 ? 'success' : 'warning') }} flex-shrink-0">
            {{ $waGapEffective === 0 ? 'Tanpa jeda' : $waGapEffective.' detik / pesan' }}
        </span>
    </div>

    <div class="card-body">
        {{-- Ringkasan kondisi nyata --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="stat-tile">
                    <div class="text-muted small">Terkirim 1 jam</div>
                    <div class="fs-4 fw-semibold">{{ number_format($pacingStats['hour'], 0, ',', '.') }}</div>
                    <div class="progress mt-2" style="height:4px">
                        <div class="progress-bar bg-{{ $hourlyFill >= 90 ? 'danger' : 'primary' }}" style="width: {{ $hourlyFill }}%"></div>
                    </div>
                    <div class="text-muted" style="font-size:.7rem">
                        Batas {{ $pacingGlobal['hourly_limit'] > 0 ? $pacingGlobal['hourly_limit'].'/jam' : 'tidak dibatasi' }}
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-tile">
                    <div class="text-muted small">Hari ini</div>
                    <div class="fs-4 fw-semibold">{{ number_format($pacingStats['day'], 0, ',', '.') }}</div>
                    <div class="text-{{ $pacingStats['failed_day'] > 0 ? 'danger' : 'muted' }}" style="font-size:.7rem">
                        {{ $pacingStats['failed_day'] }} gagal · {{ $pacingStats['deferred_day'] ?? 0 }} ditunda
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-tile">
                    <div class="text-muted small">Jam tersibuk (7 hari)</div>
                    <div class="fs-4 fw-semibold">{{ $pacingStats['busiest_hour'] ?? '—' }}</div>
                    <div class="text-muted" style="font-size:.7rem">
                        {{ $pacingStats['busiest_count'] > 0 ? number_format($pacingStats['busiest_count'], 0, ',', '.').' pesan' : 'belum ada data' }}
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-tile">
                    <div class="text-muted small">Terkirim terakhir</div>
                    <div class="fs-6 fw-semibold">{{ $pacingStats['last_at'] ? \Illuminate\Support\Carbon::parse($pacingStats['last_at'])->diffForHumans() : '—' }}</div>
                    <div class="text-muted" style="font-size:.7rem">Untuk 100 penerima: ± {{ $sample100 > 0 ? ceil($sample100 / 60).' menit' : 'seketika' }}</div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small">Jeda default antar pesan (detik)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="wa_send_gap" class="form-control" min="0" max="120" step="1"
                           value="{{ $pacingGlobal['gap'] }}" id="waGapInput">
                    <span class="input-group-text">detik</span>
                </div>
                <div class="form-text">0 = tanpa jeda. Saran 5–10 detik untuk nomor pribadi.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Kirim langsung (burst)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="wa_send_burst" class="form-control" min="1" max="500" step="1"
                           value="{{ $pacingGlobal['burst'] }}">
                    <span class="input-group-text">pesan</span>
                </div>
                <div class="form-text">Pesan awal yang boleh dikirim tanpa jeda.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Periode hitungan (detik)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="wa_send_window" class="form-control" min="10" max="3600" step="1"
                           value="{{ $pacingGlobal['window'] }}">
                    <span class="input-group-text">detik</span>
                </div>
                <div class="form-text">Setelah diam selama ini, kuota burst pulih.</div>
            </div>
            {{-- Jeda antar pesan WhatsApp (channel wa). Kosong = ikut default.
                 Name `channel_gap[...]` dipakai agar tidak bentrok dengan
                 validasi generik setting `wa_*`. --}}
            <div class="col-md-4">
                <label class="form-label small">Jeda khusus WhatsApp (detik)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="channel_gap[wa]" class="form-control" min="0" max="120" step="1"
                           value="{{ $waGapEffective }}">
                    <span class="input-group-text">detik</span>
                </div>
                <div class="form-text">Jeda untuk channel WhatsApp. Jenis notifikasi bisa punya jeda sendiri di tabel bawah.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Jeda acak tambahan (detik)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="wa_send_jitter" class="form-control" min="0" max="30" step="1"
                           value="{{ $pacingGlobal['jitter'] }}">
                    <span class="input-group-text">detik</span>
                </div>
                <div class="form-text">Jeda yang selalu sama persis juga terlihat seperti bot.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Batas kirim per jam</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="wa_send_hourly_limit" class="form-control" min="0" max="2000" step="10"
                           value="{{ $pacingGlobal['hourly_limit'] }}">
                    <span class="input-group-text">pesan</span>
                </div>
                <div class="form-text">0 = tanpa batas. Sisanya ditunda ke jam berikutnya.</div>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <div class="alert alert-light border small mb-0 w-100" id="gapPreview">
                    @if($waGapEffective <= 0)
                        <span class="text-danger">Tanpa jeda — semua pesan dikirim secepat mungkin.</span>
                    @else
                        {{ $pacingGlobal['burst'] }} pesan pertama langsung, lalu ± {{ $waGapEffective }} detik per pesan.
                        100 penerima ≈ <strong>{{ (int) ceil($sample100 / 60) }} menit</strong>.
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card-footer bg-light-subtle d-flex justify-content-between align-items-center gap-2">
        <small class="text-muted">Berlaku untuk semua jenis notifikasi yang tidak diatur khusus di bawah.</small>
        <button type="submit" name="save_pacing" value="1" class="btn btn-sm btn-primary flex-shrink-0">
            <i class="ri-save-line me-1"></i>Simpan jeda
        </button>
    </div>
</div>

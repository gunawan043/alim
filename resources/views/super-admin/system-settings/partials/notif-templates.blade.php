{{-- Template pesan WhatsApp per jenis notifikasi.
     Kosong = memakai template bawaan (lihat config/whatsapp.php). --}}
@php
    $waTemplates = [
        'picked_up' => ['Dijemput', 'santri, penjemput'],
        'returned' => ['Kembali ke asrama', 'santri, waktu'],
        'sick' => ['Sakit', 'santri, catatan'],
        'rapor' => ['Rapor siap', 'santri, judul'],
        'holiday' => ['Libur / jadwal', 'judul, tanggal'],
        'permit_approved' => ['Izin disetujui', 'santri, tujuan, waktu'],
        'permit_rejected' => ['Izin ditolak', 'santri, catatan'],
        'violation' => ['Pelanggaran', 'santri, catatan'],
        'overdue' => ['Belum kembali', 'santri, estimasi'],
        'achievement' => ['Prestasi', 'santri, judul'],
        'announcement' => ['Pengumuman', 'judul'],
        'visit' => ['Kunjungan', 'santri, waktu'],
    ];
@endphp

<div class="card border-0 shadow-sm h-100">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center gap-2">
        <div>
            <h6 class="mb-0"><i class="ri-file-text-line me-1"></i>Template Pesan</h6>
            <small class="text-muted">Kosongkan untuk memakai template bawaan.</small>
        </div>
        <span class="badge bg-secondary-subtle text-secondary flex-shrink-0">{{ count($waTemplates) }} jenis</span>
    </div>
    <div class="card-body">
        <div class="row g-3">
            @foreach($waTemplates as $tkey => [$tlabel, $tokens])
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100 notif-template-card">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="fw-medium small">{{ $tlabel }}</div>
                                <div class="text-muted" style="font-size:.7rem">Isi: {{ $tokens }}</div>
                            </div>
                            <div class="form-check form-switch mb-0 flex-shrink-0" title="Kirim jenis ini lewat WhatsApp">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       name="wa_event_{{ $tkey }}" value="1"
                                       {{ ($settings['wa_event_'.$tkey] ?? '1') == '1' ? 'checked' : '' }}>
                            </div>
                        </div>
                        <textarea name="wa_template_{{ $tkey }}" rows="3" class="form-control form-control-sm"
                                  placeholder="{{ config('whatsapp.templates.'.$tkey) }}">{{ $settings['wa_template_'.$tkey] ?? '' }}</textarea>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="form-text mt-3">
            Penanda yang tersedia:
            @foreach(['santri', 'waktu', 'penjemput', 'tujuan', 'estimasi', 'catatan', 'mapel', 'rombel', 'judul', 'tanggal'] as $ph)
                <code>{{ '{'.$ph.'}' }}</code>@if(! $loop->last)<span class="text-muted">·</span>@endif
            @endforeach
        </div>
    </div>
</div>

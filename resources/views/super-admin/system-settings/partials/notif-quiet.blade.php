{{-- Jam tenang: menahan notifikasi rutin di malam hari.
     OTP dan peringatan keamanan tetap dikirim. --}}
@php $quiet = \App\Support\NotificationPacing::quietHours(); @endphp

<div class="card border-0 shadow-sm h-100">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
        <div>
            <h6 class="mb-0"><i class="ri-moon-clear-line me-1"></i>Jam Tenang</h6>
            <small class="text-muted">Pesan rutin ditahan, OTP &amp; keamanan tetap dikirim.</small>
        </div>
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="quietEnabled"
                   name="quiet_enabled" value="1" {{ $quiet['enabled'] ? 'checked' : '' }}>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3" id="quietFields">
            <div class="col-6">
                <label class="form-label small">Mulai</label>
                <input type="time" name="quiet_start" class="form-control form-control-sm"
                       value="{{ $quiet['start'] }}">
            </div>
            <div class="col-6">
                <label class="form-label small">Selesai</label>
                <input type="time" name="quiet_end" class="form-control form-control-sm"
                       value="{{ $quiet['end'] }}">
            </div>
            <div class="col-12">
                <div class="alert alert-light border small mb-0">
                    Notifikasi yang ditahan dicatat sebagai <strong>ditunda</strong> di riwayat, bukan gagal —
                    operator bisa mengirim ulang setelah jam tenang berakhir.
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-light-subtle d-flex justify-content-end">
        <button type="submit" name="save_quiet" value="1" class="btn btn-sm btn-primary">
            <i class="ri-save-line me-1"></i>Simpan jam tenang
        </button>
    </div>
</div>

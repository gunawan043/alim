{{-- Channel berlangganan per jenis notifikasi + jeda khusus jenis itu.
     Kolom jeda kosong = mengikuti jeda default (kartu Jeda Pengiriman). --}}
@php
    $channelMatrix = json_decode($settings['notification_channel_matrix'] ?? '[]', true) ?: [];
    $eventGroups = collect(config('notifications.events'))->groupBy('group');
    $urgentEvents = ['otp', 'login_otp', 'two_factor'];
@endphp

<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-start gap-3">
        <div>
            <h6 class="mb-0"><i class="ri-links-line me-1"></i>Channel &amp; Jeda Khusus</h6>
            <small class="text-muted">
                Centang channel yang dipakai tiap jenis notifikasi. Isi <strong>Jeda</strong> hanya untuk jenis yang
                perlu beda dari default — misalnya pengingat pelajaran lebih cepat, broadcast lebih lambat.
            </small>
        </div>
        <div class="d-flex gap-2 flex-shrink-0">
            <button type="button" id="enable-all-notif" class="btn btn-sm btn-soft-success">
                <i class="ri-check-double-line me-1"></i>Aktifkan semua
            </button>
        </div>
    </div>

    {{-- Pencarian jenis notifikasi: menyaring baris berdasarkan nama dan nama
         grup, karena daftar ini panjang dan operator biasanya mencari satu
         jenis tertentu. --}}
    <div class="px-3 py-2 border-bottom-dashed d-flex flex-wrap align-items-center gap-2">
        <div class="input-group input-group-sm notif-search" style="max-width: 320px">
            <span class="input-group-text bg-transparent border-end-0"><i class="ri-search-line"></i></span>
            <input type="search" id="notifEventSearch" class="form-control border-start-0"
                   placeholder="Cari nama notifikasi…" autocomplete="off" aria-label="Cari nama notifikasi">
            <button type="button" class="btn btn-light d-none" id="notifEventSearchClear" aria-label="Hapus pencarian">
                <i class="ri-close-line"></i>
            </button>
        </div>
        <small class="text-muted" id="notifEventSearchInfo"></small>
    </div>

    <div class="card-body p-0">
        @php
            $allChannelsOff = ! empty($channelMatrix)
                && collect($channelMatrix)->every(fn ($channels) => ! collect($channels)->contains(true));
        @endphp
        @if($allChannelsOff)
            <div class="alert alert-warning small rounded-0 border-0 border-bottom mb-0">
                <i class="ri-error-warning-line me-1"></i>
                Semua channel nonaktif — notifikasi tidak tampil di lonceng dan tidak dikirim ke email/WhatsApp.
                Klik <strong>Aktifkan semua</strong>, lalu simpan.
            </div>
        @endif

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 notif-event-table">
                <thead class="table-light">
                    <tr>
                        <th>Jenis Notifikasi</th>
                        @foreach(config('notifications.channels') as $channelKey => $channelMeta)
                            <th class="text-center" style="width:96px">
                                <i class="{{ $channelMeta['icon'] }} me-1"></i>{{ $channelMeta['label'] }}
                            </th>
                        @endforeach
                        <th class="text-center" style="width:132px">Jeda (detik)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($eventGroups as $groupName => $events)
                        <tr class="table-light notif-group-row" data-group="{{ \Illuminate\Support\Str::lower($groupName) }}">
                            <td colspan="{{ count(config('notifications.channels')) + 2 }}"
                                class="fw-semibold small text-uppercase text-muted py-2">{{ $groupName }}</td>
                        </tr>
                        @foreach($events as $eventKey => $event)
                            @php $gapInput = \App\Support\NotificationPacing::eventGapInput($eventKey); @endphp
                            <tr class="notif-event-row" data-search="{{ \Illuminate\Support\Str::lower($event['label'].' '.$groupName.' '.$eventKey) }}">
                                <td>
                                    <div class="fw-medium small">{{ $event['label'] }}</div>
                                    @if(in_array($eventKey, $urgentEvents, true))
                                        <span class="badge bg-danger-subtle text-danger" style="font-size:.65rem">selalu dikirim, bebas jam tenang</span>
                                    @endif
                                </td>
                                @foreach(config('notifications.channels') as $channelKey => $channelMeta)
                                    <td class="text-center">
                                        <input class="form-check-input" type="checkbox"
                                               name="notif_channels[{{ $eventKey }}][{{ $channelKey }}]" value="1"
                                               {{ ($channelMatrix[$eventKey][$channelKey] ?? true) ? 'checked' : '' }}>
                                    </td>
                                @endforeach
                                <td class="text-center">
                                    <input type="number" min="0" max="120" step="1"
                                           name="event_gap[{{ $eventKey }}]"
                                           class="form-control form-control-sm text-center gap-input {{ $gapInput === null ? 'is-default' : '' }}"
                                           value="{{ $gapInput }}" placeholder="ikut default">
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                    <tr id="notifEventEmpty" class="d-none">
                        <td colspan="{{ count(config('notifications.channels')) + 2 }}" class="text-center text-muted small py-4">
                            Tidak ada notifikasi yang cocok dengan pencarian.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-footer bg-light-subtle d-flex justify-content-between align-items-center gap-2">
        <small class="text-muted">Jeda kosong mengikuti default: <strong id="gap-default-label">{{ \App\Support\NotificationPacing::global()['gap'] }} detik</strong>.</small>
        <button type="submit" name="save_events" value="1" class="btn btn-sm btn-primary flex-shrink-0">
            <i class="ri-save-line me-1"></i>Simpan channel &amp; jeda
        </button>
    </div>
</div>

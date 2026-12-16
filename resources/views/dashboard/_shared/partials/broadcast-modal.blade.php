@php
    $hasImage = $broadcasts->contains(fn ($item) => ! empty($item['image']));
    $first = $broadcasts->first();
    $modalId = 'broadcast-modal-'.substr(md5($user->id), 0, 6);
    $storageKey = 'alim.broadcast.seen.'.$user->id;
@endphp

<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true"
     data-alim-broadcast-modal data-storage-key="{{ $storageKey }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable {{ $hasImage ? 'modal-fullscreen broadcast-frame-dialog' : 'modal-lg' }}">
        <div class="modal-content">
            @if($hasImage)
                <button type="button" class="btn-close broadcast-frame-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            @else
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6">
                        <i class="ri-send-plane-2-line me-2 text-primary"></i>Broadcast
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            @endif
            <div class="modal-body">
                @foreach($broadcasts as $index => $broadcast)
                    @php
                        $severity = $broadcast['severity'];
                        $color = match ($severity) {
                            'emergency' => 'danger',
                            'urgent' => 'warning',
                            default => 'info',
                        };
                    @endphp
                    <div data-broadcast-panel="{{ $index }}">
                        @if($broadcast['image'])
                            <button type="button"
                                    class="broadcast-thumb border-0 bg-transparent p-0 w-100 mb-3"
                                    data-broadcast-open="{{ $index }}"
                                    data-has-image="1"
                                    title="Klik untuk melihat keterangan"
                                    aria-label="Klik untuk melihat keterangan broadcast">
                                <img src="{{ $broadcast['image'] }}" alt="Broadcast" class="broadcast-frame-img">
                            </button>
                        @else
                            <button type="button" class="btn btn-sm btn-light border w-100 text-start mb-3"
                                    data-broadcast-open="{{ $index }}">
                                {{ \Illuminate\Support\Str::limit($broadcast['title'], 60) }}
                            </button>
                        @endif

                        <div data-broadcast-detail="{{ $index }}" @if($hasImage) class="broadcast-frame-detail" @endif style="display:none">
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                <span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ ucfirst($severity) }}</span>
                                @if($broadcast['ack_required'])
                                    <span class="badge bg-danger-subtle text-danger">Wajib dibaca</span>
                                @endif
                                @if($broadcast['published_at'])
                                    <span class="badge bg-light text-muted">
                                        {{ \Illuminate\Support\Carbon::parse($broadcast['published_at'])->diffForHumans() }}
                                    </span>
                                @endif
                            </div>
                            <h5 class="mb-2">{{ $broadcast['title'] }}</h5>
                            <p class="mb-3" style="white-space: pre-wrap;">{{ $broadcast['content'] }}</p>
                            <a href="{{ $broadcast['url'] }}" class="btn btn-sm btn-light border">
                                <i class="ri-external-link-line me-1"></i>Buka detail
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
            @unless($hasImage)
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
                        <i class="ri-check-line me-1"></i>Tutup
                    </button>
                    @if($first['ack_required'])
                        <button type="button" class="btn btn-primary" data-broadcast-ack="{{ $first['id'] }}">
                            <i class="ri-check-double-line me-1"></i>Saya sudah membaca
                        </button>
                    @endif
                </div>
            @endunless
        </div>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        var modalEl = document.getElementById(@json($modalId));
        if (!modalEl || !window.bootstrap) return;

        var storageKey = @json($storageKey);
        var items = @json($broadcasts->values());

        function seen() {
            try { return JSON.parse(localStorage.getItem(storageKey) || '[]'); } catch (e) { return []; }
        }

        function markSeen(id) {
            var list = seen();
            if (list.indexOf(id) === -1) {
                list.push(id);
                try { localStorage.setItem(storageKey, JSON.stringify(list)); } catch (e) {}
            }
        }

        var pending = items.filter(function (item) { return seen().indexOf(item.id) === -1; });
        if (!pending.length) return;

        // Tampilkan modal satu kali per pengguna per broadcast.
        window.setTimeout(function () {
            new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: !items.some(function (i) { return i.ack_required; }) }).show();
        }, 800);

        // Semua broadcast tampil sebagai gambar/ringkasan; detail baru muncul saat diklik.
        modalEl.querySelectorAll('[data-broadcast-open]').forEach(function (trigger) {
            trigger.addEventListener('click', function () {
                var index = trigger.getAttribute('data-broadcast-open');
                var detail = modalEl.querySelector('[data-broadcast-detail="' + index + '"]');
                if (!detail) return;

                detail.style.display = '';
                if (trigger.getAttribute('data-has-image') === '1') {
                    trigger.classList.add('d-none');
                }
                detail.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });

        // Klik detail yang sudah terbuka untuk menutup keterangannya lagi.
        modalEl.querySelectorAll('[data-broadcast-detail]').forEach(function (detail) {
            detail.addEventListener('click', function (event) {
                if (event.target.closest('a, button')) return;
                var index = detail.getAttribute('data-broadcast-detail');
                var panel = modalEl.querySelector('[data-broadcast-panel="' + index + '"]');
                var trigger = panel ? panel.querySelector('[data-broadcast-open="' + index + '"]') : null;
                detail.style.display = 'none';
                if (trigger) trigger.classList.remove('d-none');
            });
        });

        function acknowledge(id) {
            var url = @json(route('user.dashboard.broadcasts.acknowledge', ['userId' => $user->id, 'announcementId' => '__ID__']));
            fetch(url.replace('__ID__', id), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                }
            }).then(function (response) { return response.json(); })
              .then(function () { markSeen(id); })
              .catch(function () {});
        }

        modalEl.querySelectorAll('[data-broadcast-ack]').forEach(function (button) {
            button.addEventListener('click', function () {
                acknowledge(button.getAttribute('data-broadcast-ack'));
                bootstrap.Modal.getInstance(modalEl).hide();
            });
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            items.forEach(function (item) { markSeen(item.id); });
            modalEl.querySelectorAll('[data-broadcast-detail]').forEach(function (detail) {
                detail.style.display = 'none';
            });
            modalEl.querySelectorAll('[data-broadcast-open]').forEach(function (trigger) {
                trigger.classList.remove('d-none');
            });
        });
    })();
</script>
@endpush

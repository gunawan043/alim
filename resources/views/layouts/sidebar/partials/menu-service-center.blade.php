{{-- Item terakhir kelompok sidebar "Bantuan & Laporan" (tanpa judul grup
     sendiri) — berlaku untuk semua role/satuan kerja. Isinya tautan wa.me
     dengan template laporan terisi; nomor tujuan dan templatenya diatur Super
     Admin di Pengaturan Sistem → Service Center.

     Nomor tujuan boleh belum diisi: menu tetap tampil supaya jalur bantuan
     tidak hilang. Bila nomor pengirim sesi WhatsApp gateway sudah diketahui,
     pengguna diarahkan menghubunginya (mis. ke nomor pribadi pengelola).

     Dibungkus try/catch karena tabel system_settings belum tentu ada pada
     instalasi baru — sidebar harus tetap tampil tanpa menu ini. --}}
@php
    $scUrl = null;
    $scEnabled = false;
    $scSender = null;

    try {
        $scEnabled = \App\Support\ServiceCenter::isEnabled();
        $scUrl = \App\Support\ServiceCenter::whatsappUrl();
        $scSender = ($scEnabled && $scUrl === null)
            ? \App\Support\ServiceCenter::senderNumber()
            : null;
    } catch (\Throwable) {
        $scEnabled = false;
    }

    $scTarget = $scUrl ?? ($scSender ? 'https://wa.me/'.$scSender : null);
@endphp

@if($scEnabled)
    <li class="nav-item">
        @if($scTarget)
            <a class="nav-link menu-link" href="{{ $scTarget }}" target="_blank" rel="noopener noreferrer"
               title="Laporkan kendala sistem ALIM kepada pusat melalui WhatsApp">
                <i class="ri-customer-service-2-line"></i><span>Service Center</span>
            </a>
        @else
            {{-- Tanpa tautan tujuan: tombol memanggil modal lewat JS (bukan
                 data-bs-toggle) karena modal harus dirender di <body>, bukan di
                 dalam sidebar. --}}
            <button type="button" class="nav-link menu-link border-0 bg-transparent w-100 text-start"
                    id="serviceCenterOpenModal" title="Nomor Service Center belum diatur pusat">
                <i class="ri-customer-service-2-line"></i><span>Service Center</span>
                <span class="badge bg-warning-subtle text-warning ms-1">?</span>
            </button>
        @endif
    </li>

    @unless($scTarget)
        {{-- Modal dibuat di <body> saat tombol diklik. Backdrop Bootstrap
             berukuran selebar layar dan di-append terakhir ke <body>; bila
             modal berada di dalam sidebar, backdrop menutupi modal sehingga
             tombol tutup / klik backdrop tidak berfungsi. --}}
        @push('scripts')
            <script>
                (function () {
                    var openBtn = document.getElementById('serviceCenterOpenModal');
                    if (!openBtn || !window.bootstrap || !window.bootstrap.Modal) return;

                    var MODAL_ID = 'serviceCenterInfoModal';

                    function buildModal() {
                        var existing = document.getElementById(MODAL_ID);
                        if (existing) return existing;

                        var wrap = document.createElement('div');
                        wrap.innerHTML = '<div class="modal fade" id="' + MODAL_ID + '" tabindex="-1" aria-hidden="true">'
                            + '<div class="modal-dialog modal-dialog-centered">'
                            + '<div class="modal-content">'
                            + '<div class="modal-header">'
                            + '<h6 class="modal-title mb-0">Service Center belum tersedia</h6>'
                            + '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>'
                            + '</div>'
                            + '<div class="modal-body small">'
                            + 'Pengelola sistem belum mengatur nomor WhatsApp Service Center. Sampaikan laporan langsung kepada koordinator atau staf TU satuan kerja Anda agar diteruskan ke Super Admin, atau gunakan menu Kritik &amp; Saran / Bug.'
                            + '</div>'
                            + '<div class="modal-footer">'
                            + '<button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Tutup</button>'
                            + '</div>'
                            + '</div></div></div>';

                        var modal = wrap.firstElementChild;
                        document.body.appendChild(modal);

                        return modal;
                    }

                    openBtn.addEventListener('click', function (event) {
                        event.preventDefault();

                        var modalEl = buildModal();

                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    });
                })();
            </script>
        @endpush
    @endunless
@endif

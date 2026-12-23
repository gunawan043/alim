{{-- Reusable pagination partial — preserve all query strings --}}
@php
    $paginator ??= $gtkList ?? null;
    if (!$paginator) { return; }
@endphp

@if($paginator->hasPages())
    @php
        $appendParams = request()->except(['page']);
        $currentPage = $paginator->currentPage();
        $lastPage = $paginator->lastPage();
        $from = $paginator->firstItem() ?? 0;
        $to = $paginator->lastItem() ?? 0;
        $total = $paginator->total();
    @endphp
    {{-- flex-wrap: di layar sempit nomor halaman turun ke baris berikutnya
         alih-alih membuat halaman bisa digeser ke samping. --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <div class="text-muted" style="font-size:0.75rem;">
            Menampilkan {{ $from }} - {{ $to }} dari {{ $total }} data
        </div>
        <nav aria-label="Navigasi halaman">
            <ul class="pagination pagination-rounded flex-wrap mb-0">
                {{-- First --}}
                @if($currentPage > 3)
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->url(1) . ($appendParams ? '&' . http_build_query($appendParams) : '') }}">«</a>
                    </li>
                @endif

                {{-- Previous --}}
                @if($paginator->onFirstPage())
                    <li class="page-item disabled"><span class="page-link">‹</span></li>
                @else
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->previousPageUrl() . ($appendParams ? '&' . http_build_query($appendParams) : '') }}">‹</a>
                    </li>
                @endif

                {{-- Page numbers: pertama, elipsis, di sekitar halaman aktif, terakhir --}}
        @php
            $window = 1;
            $pages = [];
            if ($lastPage <= 7) {
                $pages = range(1, $lastPage);
            } else {
                $pages[] = 1;
                if ($currentPage - $window > 2) { $pages[] = '…'; }
                for ($p = max(2, $currentPage - $window); $p <= min($lastPage - 1, $currentPage + $window); $p++) {
                    $pages[] = $p;
                }
                if ($currentPage + $window < $lastPage - 1) { $pages[] = '…'; }
                $pages[] = $lastPage;
            }
        @endphp
                @foreach($pages as $page)
                    @if ($page === '…')
                        <li class="page-item disabled"><span class="page-link">…</span></li>
                    @else
                        <li class="page-item {{ $page == $currentPage ? 'active' : '' }}">
                            <a class="page-link" href="{{ $paginator->url($page) . ($appendParams ? '&' . http_build_query($appendParams) : '') }}">{{ $page }}</a>
                        </li>
                    @endif
                @endforeach

                {{-- Next --}}
                @if($paginator->hasMorePages())
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->nextPageUrl() . ($appendParams ? '&' . http_build_query($appendParams) : '') }}">›</a>
                    </li>
                @else
                    <li class="page-item disabled"><span class="page-link">›</span></li>
                @endif

                {{-- Last --}}
                @if($currentPage < $lastPage - 2)
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->url($lastPage) . ($appendParams ? '&' . http_build_query($appendParams) : '') }}">»</a>
                    </li>
                @endif
            </ul>
        </nav>
    </div>
@endif

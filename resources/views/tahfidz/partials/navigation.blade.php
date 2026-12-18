<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="{{ $label }}">
    @foreach($tabs as $routeName => [$tabLabel, $icon])
        @if(request()->routeIs($routeName))
            <span class="btn btn-primary pe-none" aria-current="page"><i class="{{ $icon }} me-1"></i>{{ $tabLabel }}</span>
        @else
            <a class="btn btn-light border" href="{{ route($routeName, $params) }}">
                <i class="{{ $icon }} me-1"></i>{{ $tabLabel }}
            </a>
        @endif
    @endforeach
</nav>

@extends('layouts.master')

@section('title', 'Laporan Keamanan — Super Admin')

@section('css')
    @include('dashboard._shared._css')
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Log & Monitoring @endslot
        @slot('title') Laporan Keamanan @endslot
    @endcomponent

    @php
        $kpis = [
            ['key' => 'success', 'label' => 'Login berhasil', 'icon' => 'ri-login-circle-line', 'color' => 'success', 'sub' => $windowDays.' hari terakhir'],
            ['key' => 'failed', 'label' => 'Percobaan gagal', 'icon' => 'ri-close-circle-line', 'color' => $summary['failed'] > 0 ? 'danger' : 'success', 'sub' => $windowDays.' hari terakhir'],
            ['key' => 'suspicious', 'label' => 'Mencurigakan', 'icon' => 'ri-alarm-warning-line', 'color' => $summary['suspicious'] > 0 ? 'warning' : 'success', 'sub' => $windowDays.' hari terakhir'],
            ['key' => 'locked_users', 'label' => 'Akun terkunci', 'icon' => 'ri-lock-line', 'color' => $summary['locked_users'] > 0 ? 'warning' : 'success', 'sub' => 'saat ini'],
            ['key' => 'blocked_ips', 'label' => 'IP diblokir', 'icon' => 'ri-forbid-line', 'color' => $summary['blocked_ips'] > 0 ? 'warning' : 'success', 'sub' => 'saat ini'],
            ['key' => 'privileged', 'label' => 'Aksi istimewa', 'icon' => 'ri-shield-user-line', 'color' => 'info', 'sub' => $windowDays.' hari terakhir'],
            ['key' => 'admins_without_totp', 'label' => 'Admin tanpa autentikator', 'icon' => 'ri-smartphone-line', 'color' => $summary['admins_without_totp'] > 0 ? 'warning' : 'success', 'sub' => 'TOTP belum aktif'],
            ['key' => 'active_tokens', 'label' => 'Token API aktif', 'icon' => 'ri-key-2-line', 'color' => 'secondary', 'sub' => 'belum kedaluwarsa'],
        ];
        $describeMeta = function ($metadata) {
            if (! is_array($metadata) || $metadata === []) {
                return '';
            }
            return collect($metadata)
                ->map(fn ($value, $key) => str_replace('_', ' ', (string) $key).': '.(is_array($value) ? (implode(', ', array_map('strval', $value)) ?: '–') : (is_bool($value) ? ($value ? 'ya' : 'tidak') : (string) $value)))
                ->take(4)
                ->implode(' · ');
        };
    @endphp

    <div class="dashboard-role" data-role="super-admin">
        <section class="dash-section" aria-labelledby="sec-summary">
            <div class="dash-section-header">
                <span class="dash-section-icon"><i class="ri-shield-check-line"></i></span>
                <h6 class="dash-section-title" id="sec-summary">Ringkasan</h6>
                <span class="dash-section-line"></span>
            </div>
            <div class="dash-grid">
                @foreach ($kpis as $kpi)
                    <div class="dash-span" style="--span-xl: 3; --span-md: 6;">
                        <div class="card card-animate h-100" data-kpi="{{ $kpi['key'] }}">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <p class="dash-label">{{ $kpi['label'] }}</p>
                                        <h4 class="widget-stat-value mb-1">{{ number_format($summary[$kpi['key']], 0, ',', '.') }}</h4>
                                        <p class="mb-0 text-muted fs-13">{{ $kpi['sub'] }}</p>
                                    </div>
                                    <span class="avatar-title bg-{{ $kpi['color'] }}-subtle flex-shrink-0">
                                        <i class="{{ $kpi['icon'] }} text-{{ $kpi['color'] }}"></i>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="dash-section" aria-labelledby="sec-trend">
            <div class="dash-section-header">
                <span class="dash-section-icon"><i class="ri-line-chart-line"></i></span>
                <h6 class="dash-section-title" id="sec-trend">Tren login {{ $trendDays }} hari</h6>
                <span class="dash-section-line"></span>
            </div>
            <div class="card">
                <div class="card-body">
                    <div id="chart-security-trend" class="widget-chart-container"
                         role="img"
                         aria-label="Grafik login berhasil, gagal dan mencurigakan per hari"
                         data-categories="{{ json_encode($trend['labels']) }}"
                         data-series="{{ json_encode([
                             ['name' => 'Berhasil', 'data' => $trend['success']],
                             ['name' => 'Gagal', 'data' => $trend['failed']],
                             ['name' => 'Mencurigakan', 'data' => $trend['suspicious']],
                         ]) }}"></div>
                </div>
            </div>
        </section>

        <section class="dash-section" aria-labelledby="sec-sources">
            <div class="dash-section-header">
                <span class="dash-section-icon"><i class="ri-radar-line"></i></span>
                <h6 class="dash-section-title" id="sec-sources">Sumber & sasaran percobaan gagal ({{ $windowDays }} hari)</h6>
                <span class="dash-section-line"></span>
            </div>
            <div class="dash-grid">
                <div class="dash-span" style="--span-xl: 6; --span-md: 12;">
                    <div class="card h-100">
                        <div class="card-header"><h4 class="card-title mb-0">IP terbanyak gagal</h4></div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr><th>IP</th><th class="text-end">Gagal</th><th class="text-end">Akun dicoba</th><th>Terakhir</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($topIps as $ip)
                                        <tr>
                                            <td><code>{{ $ip->ip_address }}</code>
                                                @if ($ip->attempts >= $threshold)
                                                    <span class="badge bg-danger-subtle text-danger ms-1">Perlu dicek</span>
                                                @endif
                                            </td>
                                            <td class="text-end fw-medium">{{ $ip->attempts }}</td>
                                            <td class="text-end">{{ $ip->accounts }}</td>
                                            <td><small class="text-muted">{{ $ip->last_at?->diffForHumans() ?? '–' }}</small></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada percobaan gagal.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="dash-span" style="--span-xl: 6; --span-md: 12;">
                    <div class="card h-100">
                        <div class="card-header"><h4 class="card-title mb-0">Akun paling sering disasar</h4></div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr><th>Akun</th><th class="text-end">Gagal</th><th class="text-end">IP</th><th>Status</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($topAccounts as $account)
                                        <tr>
                                            <td style="max-width: 16rem;">
                                                <div class="text-truncate">{{ $account->user?->name ?? $account->email }}</div>
                                                @if ($account->user)
                                                    <small class="text-muted text-truncate d-block">{{ $account->email }}</small>
                                                @endif
                                            </td>
                                            <td class="text-end fw-medium">{{ $account->attempts }}</td>
                                            <td class="text-end">{{ $account->ips }}</td>
                                            <td>
                                                @if (! $account->exists)
                                                    <span class="badge bg-secondary-subtle text-secondary">Tidak terdaftar</span>
                                                @elseif ($account->is_locked)
                                                    <span class="badge bg-warning-subtle text-warning">Terkunci</span>
                                                @else
                                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada akun yang disasar.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="dash-section" aria-labelledby="sec-blocks">
            <div class="dash-section-header">
                <span class="dash-section-icon"><i class="ri-lock-2-line"></i></span>
                <h6 class="dash-section-title" id="sec-blocks">Kunci & blokir aktif</h6>
                <span class="dash-section-line"></span>
                <a class="btn btn-sm btn-soft-primary" href="{{ route('user.sa.login-activities.index', ['userId' => $userId]) }}">
                    Kelola di Aktivitas Login <i class="ri-arrow-right-line align-middle"></i>
                </a>
            </div>
            <div class="dash-grid">
                <div class="dash-span" style="--span-xl: 6; --span-md: 12;">
                    <div class="card h-100">
                        <div class="card-header"><h4 class="card-title mb-0">Akun terkunci</h4></div>
                        <ul class="list-group list-group-flush">
                            @forelse ($lockedUsers as $locked)
                                <li class="list-group-item d-flex justify-content-between gap-2">
                                    <div style="min-width: 0;">
                                        <p class="mb-0 fw-medium text-truncate">{{ $locked->name }}</p>
                                        <small class="text-muted">{{ $locked->email }}</small>
                                    </div>
                                    <small class="text-muted flex-shrink-0">dibuka {{ $locked->locked_until?->diffForHumans() }}</small>
                                </li>
                            @empty
                                <li class="list-group-item text-center text-muted py-4">Tidak ada akun terkunci.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
                <div class="dash-span" style="--span-xl: 6; --span-md: 12;">
                    <div class="card h-100">
                        <div class="card-header"><h4 class="card-title mb-0">IP diblokir</h4></div>
                        <ul class="list-group list-group-flush">
                            @forelse ($blockedIps as $blocked)
                                <li class="list-group-item d-flex justify-content-between gap-2">
                                    <code>{{ $blocked->ip_address }}</code>
                                    <small class="text-muted">dibuka {{ $blocked->locked_until?->diffForHumans() }}</small>
                                </li>
                            @empty
                                <li class="list-group-item text-center text-muted py-4">Tidak ada IP diblokir.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="dash-section" aria-labelledby="sec-privileged">
            <div class="dash-section-header">
                <span class="dash-section-icon"><i class="ri-shield-user-line"></i></span>
                <h6 class="dash-section-title" id="sec-privileged">Aksi istimewa</h6>
                <span class="dash-section-line"></span>
                <a class="btn btn-sm btn-soft-primary" href="{{ route('user.sa.audit-logs.index', ['userId' => $userId]) }}">
                    Audit Log lengkap <i class="ri-arrow-right-line align-middle"></i>
                </a>
            </div>
            @if ($privilegedCounts !== [])
                <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Jumlah aksi istimewa {{ $windowDays }} hari">
                    @foreach ($privilegedCounts as $action => $total)
                        <span class="badge bg-light text-body border fs-12 fw-normal">{{ $actionLabels[$action] ?? $action }} <strong class="ms-1">{{ $total }}</strong></span>
                    @endforeach
                </div>
            @endif
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Rincian</th><th>IP</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($privilegedActions as $log)
                                <tr data-audit-action="{{ $log->action }}">
                                    <td class="text-nowrap"><small>{{ $log->created_at?->format('d/m/Y H:i') ?? '–' }}</small></td>
                                    <td class="text-nowrap">{{ $log->user?->name ?? 'Sistem' }}</td>
                                    <td class="text-nowrap">{{ $actionLabels[$log->action] ?? $log->action }}</td>
                                    <td style="min-width: 14rem;"><small class="text-muted">{{ \Illuminate\Support\Str::limit($describeMeta($log->metadata), 160) ?: '–' }}</small></td>
                                    <td><small><code>{{ $log->ip_address ?? '–' }}</code></small></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada aksi istimewa tercatat.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="dash-section" aria-labelledby="sec-totp">
            <div class="dash-section-header">
                <span class="dash-section-icon"><i class="ri-smartphone-line"></i></span>
                <h6 class="dash-section-title" id="sec-totp">Admin belum memakai aplikasi autentikator</h6>
                <span class="dash-section-line"></span>
            </div>
            <p class="text-muted fs-13 mb-2">Kode verifikasi tetap dikirim lewat email/WhatsApp. Aplikasi autentikator (TOTP) lebih aman untuk akun admin. Aktifkan dari menu Keamanan Akun masing-masing.</p>
            <div class="card">
                <ul class="list-group list-group-flush">
                    @forelse ($adminsWithoutTotp as $admin)
                        <li class="list-group-item d-flex justify-content-between gap-2" data-admin-without-totp="{{ $admin->id }}">
                            <div style="min-width: 0;">
                                <p class="mb-0 fw-medium text-truncate">{{ $admin->name }}</p>
                                <small class="text-muted">{{ $admin->email }}</small>
                            </div>
                            <small class="text-muted flex-shrink-0">login terakhir {{ $admin->last_login_at ? \Illuminate\Support\Carbon::parse($admin->last_login_at)->diffForHumans() : '–' }}</small>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-success py-4"><i class="ri-check-double-line me-1"></i>Semua admin sudah memakai autentikator.</li>
                    @endforelse
                </ul>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ URL::asset('build/libs/apexcharts/apexcharts.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var el = document.getElementById('chart-security-trend');
            if (!el || !window.ApexCharts) return;
            var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            new ApexCharts(el, {
                series: JSON.parse(el.dataset.series),
                chart: { type: 'line', height: 300, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: !reduceMotion } },
                stroke: { curve: 'smooth', width: [3, 3, 2], dashArray: [0, 0, 4] },
                xaxis: { categories: JSON.parse(el.dataset.categories || '[]') },
                yaxis: { min: 0, forceNiceScale: true, labels: { formatter: function (v) { return Math.round(v); } } },
                colors: ['#0ab39c', '#f06548', '#f7b84b'],
                dataLabels: { enabled: false },
                legend: { position: 'top', horizontalAlign: 'left' },
                grid: { borderColor: '#f1f1f1' }
            }).render();
        });
    </script>
@endpush

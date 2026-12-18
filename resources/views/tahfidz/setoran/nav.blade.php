@php
    $setoranParams = ['userId' => $userId, 'group_id' => $navigationGroup ?: null];
    $setoranTabs = [
        'user.tahfidz.setoran-bulk.index' => ['Input Harian', 'ri-file-add-line'],
        'user.tahfidz.setoran.index' => ['Riwayat Setoran', 'ri-history-line'],
        'user.tahfidz.monitoring.sheet' => ['Lembar Monitoring', 'ri-file-chart-line'],
    ];
@endphp
@include('tahfidz.partials.navigation', [
    'label' => 'Setoran hafalan',
    'params' => $setoranParams,
    'tabs' => $setoranTabs,
])

@include('tahfidz.partials.navigation', [
    'label' => 'Progres dan target hafalan',
    'params' => ['userId' => $userId] + request()->only('group_id', 'student_id'),
    'tabs' => [
        'user.tahfidz.progress.index' => ['Progres Hafalan', 'ri-line-chart-line'],
        'user.tahfidz.targets.index' => ['Target Hafalan', 'ri-focus-3-line'],
    ],
])

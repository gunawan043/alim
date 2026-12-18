@if($group)
    <span class="badge bg-info-subtle text-info"><i class="ri-team-line me-1"></i>{{ $group->name }}</span>
    @if($classNames->isNotEmpty())
        <span class="badge bg-secondary-subtle text-secondary text-wrap">Rombel {{ $classNames->join(', ') }}</span>
    @endif
@elseif($isRosterMode)
    <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas {{ $adminBook->studyGroup?->name ?? '—' }}</span>
@endif

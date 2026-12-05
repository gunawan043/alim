@extends('layouts.master')
@section('title') Presensi Halaqah @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Admin Guru @endslot
        @slot('li_3') Presensi Halaqah @endslot
        @slot('title') Presensi Halaqah @endslot
    @endcomponent

    @if($isArsip ?? false)
        <div class="alert alert-secondary d-flex align-items-center gap-2 mb-3">
            <i class="ri-archive-line fs-5"></i>
            <div class="small">
                <strong>Buku arsip (tahun ajaran {{ $book['adminBook']->academicYear->name ?? 'lalu' }}).</strong>
                Nilai hanya dapat dilihat. Perubahan sudah tidak dapat disimpan karena tahun ajarannya
                telah berakhir.
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @php
        $statusMeta = [
            'hadir' => ['H', 'primary', 'Hadir'],
            'terlambat' => ['T', 'warning', 'Terlambat'],
            'sakit' => ['S', 'secondary', 'Sakit'],
            'izin' => ['I', 'success', 'Izin'],
            'alpa' => ['A', 'danger', 'Alpa'],
            'belum_setor' => ['BS', 'dark', 'Belum Setor'],
            'belum_siap' => ['BSP', 'info', 'Belum Siap'],
        ];
    @endphp

    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Presensi Halaqah</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $book['adminBook']->subject->name ?? '-' }}</span>
                        <span class="badge bg-secondary-subtle text-secondary"><i class="ri-team-line me-1"></i>Kelas - {{ $book['adminBook']->studyGroup->name }}</span>
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($book['adminBook']->semester) }}</span>
                        @if($group)
                            <span class="badge bg-info-subtle text-info"><i class="ri-team-line me-1"></i>Halaqah {{ $group->name }}</span>
                        @endif
                    </div>
                    <p class="text-muted small mb-0 mt-2">
                        <i class="ri-link me-1"></i>Data yang sama dengan menu <strong>Absensi Halaqah</strong> —
                        isian di sini langsung tampil di sana, dan sebaliknya.
                    </p>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $b->id, 'guru' => $guruKoordinator ?? null]) }}" {{ $b->id == $book['adminBook']->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card-header border-bottom-dashed py-2 mb-3">
        <div class="d-flex gap-1 flex-wrap">
            <a href="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null, 'group_id' => $group?->id, 'attendance_date' => $selectedDate]) }}" class="btn btn-primary">Presensi Halaqah</a>
            <a href="{{ route('user.schools.guru-mapel.w2', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null]) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
            <a href="{{ route('user.schools.guru-mapel.w3', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null, 'group_id' => $group?->id]) }}" class="btn btn-outline-secondary">Nilai Tahfidz</a>
            <a href="{{ route('user.schools.guru-mapel.w5', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null]) }}" class="btn btn-outline-secondary">Penghargaan Akademik</a>
            <a href="{{ route('user.schools.guru-mapel.w6', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null]) }}" class="btn btn-outline-secondary">Catatan Guru</a>
        </div>
    </div>

    @if($isRosterMode)
        <div class="alert alert-light border d-flex gap-2 align-items-start mb-3">
            <i class="ri-information-line fs-5 text-primary"></i>
            <div class="small">
                <div class="fw-semibold">Absensi per rombel.</div>
                Rombel ini belum memiliki halaqah, sehingga absensi disimpan sebagai presensi rombel
                sesuai SK mengajar. Enam status tahfidz tetap tersedia.
            </div>
        </div>
    @endif

    @if($isRosterMode || $group)
        <form method="GET" action="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null]) }}" class="card mb-3">
            <div class="card-body py-2">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small"><i class="ri-team-line text-primary me-1"></i>Halaqah</label>
                        <select name="group_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">{{ $isRosterMode ? 'Per rombel (tanpa halaqah)' : '— Pilih halaqah —' }}</option>
                            @foreach($groups as $row)
                                <option value="{{ $row['group']->id }}" {{ $group && $group->id === $row['group']->id ? 'selected' : '' }}>
                                    {{ $row['group']->name }} ({{ $row['member_count'] }} santri rombel ini)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small"><i class="ri-calendar-event-line text-primary me-1"></i>Tanggal</label>
                        <input type="date" name="attendance_date" class="form-control form-control-sm"
                               value="{{ $selectedDate }}" onchange="this.form.submit()">
                    </div>
                    <div class="col-md-5">
                        <p class="text-muted small mb-2">
                            <i class="ri-group-line me-1"></i>{{ $students->count() }} santri rombel
                            @if($isRosterMode)
                                &bull; presensi rombel
                            @else
                                &bull; {{ $history->count() }} catatan absensi halaqah ini
                            @endif
                        </p>
                    </div>
                </div>
            </div>
        </form>

        <form method="POST" action="{{ route('user.schools.guru-mapel.w1.store', ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator ?? null]) }}">
            @csrf
            <input type="hidden" name="tahfidz_group_id" value="{{ $group?->id }}">
            <input type="hidden" name="attendance_date" value="{{ $selectedDate }}">

            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0">{{ $group?->name ?? $book['adminBook']->studyGroup->name }} &middot; {{ \Carbon\Carbon::parse($selectedDate)->translatedFormat('l, d F Y') }}</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:50px">No</th>
                                <th style="width:110px">NIS</th>
                                <th>Nama</th>
                                <th style="width:420px">Presensi</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($students as $i => $s)
                                @php
                                    $sid = $s->student_id;
                                    $saved = $presensiMap->get($sid);
                                    $cur = $saved?->status ?? 'hadir';
                                @endphp
                                <tr>
                                    <td class="text-center text-muted">{{ $i + 1 }}</td>
                                    <td class="text-muted"><code>{{ $s->student->nis ?? '-' }}</code></td>
                                    <td class="fw-medium">{{ $s->student->name }}</td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach($statusMeta as $st => [$letter, $color, $label])
                                                <button type="button"
                                                        class="btn btn-sm {{ $cur === $st ? 'btn-'.$color : 'btn-soft-'.$color }}"
                                                        data-status="{{ $st }}"
                                                        onclick="w1PickStatus('{{ $sid }}', '{{ $st }}', this)"
                                                        title="{{ $label }}">{{ $letter }}</button>
                                            @endforeach
                                        </div>
                                        <input type="hidden" name="status[{{ $sid }}]" id="w1-status-{{ $sid }}" value="{{ $cur }}">
                                    </td>
                                    <td>
                                        <input type="text" name="notes[{{ $sid }}]" class="form-control form-control-sm"
                                               value="{{ $saved?->notes }}" maxlength="255"
                                               placeholder="Opsional">
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-5">Belum ada santri aktif di rombel ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($students->isNotEmpty())
                    <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex flex-wrap gap-1">
                            @foreach(['hadir', 'terlambat', 'sakit', 'izin', 'alpa'] as $st)
                                <button type="button" class="btn btn-sm btn-soft-{{ $statusMeta[$st][1] }}"
                                        onclick="w1SetAll('{{ $st }}')">Semua {{ $statusMeta[$st][2] }}</button>
                            @endforeach
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="ri-save-line me-1"></i>Simpan Absensi
                        </button>
                    </div>
                @endif
            </div>
        </form>
    @endif

    <script>
        function w1PickStatus(sid, status, btn) {
            document.getElementById('w1-status-' + sid).value = status;

            var group = btn.parentElement;
            group.querySelectorAll('button[data-status]').forEach(function (b) {
                var st = b.getAttribute('data-status');
                var color = @json(collect($statusMeta)->map(fn ($m) => $m[1]));
                b.className = 'btn btn-sm ' + (st === status ? 'btn-' + color[st] : 'btn-soft-' + color[st]);
            });
        }

        function w1SetAll(status) {
            document.querySelectorAll('button[data-status]').forEach(function (b) {
                if (b.getAttribute('data-status') === status) {
                    b.click();
                }
            });
        }
    </script>
@endsection

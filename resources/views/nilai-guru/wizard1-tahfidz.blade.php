@extends('layouts.master')
@section('title') Presensi Halaqah @endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1') Akademik @endslot
        @slot('li_2') Buku Nilai @endslot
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

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @php
        $routeParams = ['userId' => $userId, 'adminBookId' => $book['adminBook']->id, 'guru' => $guruKoordinator];
    @endphp
    <div class="card border-primary-subtle mb-3">
        <div class="card-body py-3">
            <div class="row align-items-center g-3">
                <div class="col-md">
                    <h5 class="card-title mb-2"><i class="ri-article-line me-1 text-primary"></i>Buku Nilai — Presensi Halaqah</h5>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge bg-primary-subtle text-primary"><i class="ri-book-2-line me-1"></i>{{ $book['adminBook']->subject->name ?? '-' }}</span>
                        @include('nilai-guru.partials.identitas-halaqah', ['adminBook' => $book['adminBook']])
                        <span class="badge bg-dark-subtle text-dark"><i class="ri-calendar-line me-1"></i>Semester {{ ucfirst($book['adminBook']->semester) }}</span>
                    </div>
                    <p class="text-muted small mb-0 mt-2">
                        @if($group)
                            Presensi seluruh anggota aktif halaqah.
                        @else
                            Presensi {{ $book['adminBook']->studyGroup->name }}.
                        @endif
                    </p>
                </div>
                <div class="col-md-auto d-flex justify-content-md-end align-items-center gap-2 flex-wrap">
                    <a class="btn btn-sm btn-light border" href="{{ route('user.schools.guru-mapel.index', ['userId' => $userId]) }}">
                        <i class="ri-book-open-line me-1"></i>Semua buku
                    </a>
                    @if(! $group && $books->count() > 1 && ! ($book['departmentBook'] ?? false))
                    <select aria-label="Ganti buku" class="form-select form-select-sm" style="width:auto;max-width:100%;" onchange="location.href=this.value">
                        @foreach($books as $b)
                            <option value="{{ route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $b->id, 'guru' => $guruKoordinator ?? null]) }}" {{ $b->id == $book['adminBook']->id ? 'selected' : '' }}>
                                {{ $b->subject->name ?? '-' }} | {{ $b->studyGroup->name }}
                            </option>
                        @endforeach
                    </select>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card-header border-bottom-dashed py-2 mb-3">
        <div class="d-flex gap-1 flex-wrap">
            <a href="{{ route('user.schools.guru-mapel.w1', $routeParams + ['group_id' => $group?->id, 'attendance_date' => $selectedDate, 'session_type' => $attendanceData['sessionType'] ?? null]) }}" class="btn btn-primary">Presensi Halaqah</a>
            @unless($book['departmentBook'] ?? false)
                <a href="{{ route('user.schools.guru-mapel.w2', $routeParams) }}" class="btn btn-outline-secondary">Jurnal Pembelajaran</a>
            @endunless
            <a href="{{ route('user.schools.guru-mapel.w3', $routeParams + ['group_id' => $group?->id]) }}" class="btn btn-outline-secondary">Nilai Tahfidz</a>
            @unless($book['departmentBook'] ?? false)
                <a href="{{ route('user.schools.guru-mapel.w5', $routeParams) }}" class="btn btn-outline-secondary">Penghargaan Akademik</a>
                <a href="{{ route('user.schools.guru-mapel.w6', $routeParams) }}" class="btn btn-outline-secondary">Catatan Guru</a>
            @endunless
        </div>
    </div>

    @if(! $isRosterMode && ! $group)
        <div class="alert alert-info">Anda belum ditugaskan pada halaqah untuk kelas ini. Periksa penugasan bersama koordinator Tahfidz.</div>
    @endif
    @if($group)
        @if($groups->count() > 1)
            <div class="d-flex align-items-center gap-2 mb-3">
                <label class="form-label mb-0" for="switchHalaqah">Halaqah</label>
                <select id="switchHalaqah" class="form-select form-select-sm w-auto mw-100" onchange="location.href=this.value">
                    @foreach($groups as $row)
                        @php
                            $url = route('user.schools.guru-mapel.w1', $routeParams + [
                                'group_id' => $row['group']->id,
                                'date' => $selectedDate,
                                'session_type' => $attendanceData['sessionType'],
                                'month' => $attendanceData['month'],
                                'tab' => $attendanceData['tab'],
                            ]);
                        @endphp
                        <option value="{{ $url }}" @selected($group->id === $row['group']->id)>
                            {{ $row['group']->name }} ({{ $row['member_count'] }} santri)
                        </option>
                    @endforeach
                </select>
            </div>
        @endif
        @include('tahfidz.attendance.panel', $attendanceData + [
            'attendanceRoute' => 'user.schools.guru-mapel.w1',
            'attendanceStore' => 'user.schools.guru-mapel.w1.store',
            'routeParams' => $routeParams,
        ])
    @elseif($isRosterMode)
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

        <div class="alert alert-light border d-flex gap-2 align-items-start mb-3">
            <i class="ri-information-line fs-5 text-primary"></i>
            <div class="small">
                <div class="fw-semibold">Absensi per rombel.</div>
                Rombel ini belum memiliki halaqah, sehingga absensi disimpan sebagai presensi rombel
                sesuai SK mengajar.
            </div>
        </div>

        <form method="GET" action="{{ route('user.schools.guru-mapel.w1', $routeParams) }}" class="card mb-3">
            <div class="card-body py-2">
                <div class="row g-2 align-items-end">
                    @if($guruKoordinator)
                        <input type="hidden" name="guru" value="{{ $guruKoordinator }}">
                    @endif
                    <div class="col-md-3">
                        <label class="form-label small"><i class="ri-calendar-event-line text-primary me-1"></i>Tanggal</label>
                        <input type="date" name="attendance_date" class="form-control form-control-sm"
                               value="{{ $selectedDate }}" onchange="this.form.submit()">
                    </div>
                    <div class="col-md-5">
                        <p class="text-muted small mb-2">
                            <i class="ri-group-line me-1"></i>{{ $students->count() }} santri
                            &bull; presensi rombel
                        </p>
                    </div>
                </div>
            </div>
        </form>

        <form method="POST" action="{{ route('user.schools.guru-mapel.w1.store', $routeParams) }}">
            @csrf
            <input type="hidden" name="attendance_date" value="{{ $selectedDate }}">

            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0">{{ $book['adminBook']->studyGroup->name }} &middot; {{ \Carbon\Carbon::parse($selectedDate)->translatedFormat('l, d F Y') }}</h5>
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
                                    <td class="fw-medium">{{ $s->student->name }}
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach($statusMeta as $st => [$letter, $color, $label])
                                                <button type="button"
                                                        class="btn btn-sm {{ $cur === $st ? 'btn-'.$color : 'btn-soft-'.$color }}"
                                                        @disabled($readOnly) data-status="{{ $st }}"
                                                        onclick="w1PickStatus('{{ $sid }}', '{{ $st }}', this)"
                                                        title="{{ $label }}">{{ $letter }}</button>
                                            @endforeach
                                        </div>
                                        <input type="hidden" name="status[{{ $sid }}]" id="w1-status-{{ $sid }}" value="{{ $cur }}">
                                    </td>
                                    <td>
                                        <input type="text" name="notes[{{ $sid }}]" class="form-control form-control-sm"
                                               value="{{ $saved?->notes }}" maxlength="255"
                                               @disabled($readOnly) placeholder="Opsional">
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-5">Belum ada santri aktif.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($students->isNotEmpty() && ! $readOnly)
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
    @endif
@endsection

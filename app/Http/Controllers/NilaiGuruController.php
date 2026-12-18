<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AdminCatatanGuru;
use App\Models\AdminJurnalPembelajaran;
use App\Models\AdminPresensiMapel;
use App\Models\AdminPresensiSiswa;
use App\Models\AlurTujuanPembelajaran;
use App\Models\NilaiBookBackup;
use App\Models\NilaiFormatif;
use App\Models\NilaiSumatif;
use App\Models\PaketSoal;
use App\Models\PekanEfektif;
use App\Models\PenghargaanAkademik;
use App\Models\PerangkatPembelajaran;
use App\Models\Prosem;
use App\Models\ProsemItem;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TahfidzGradebook;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Models\TujuanPembelajaran;
use App\Services\AcademicPeriodService;
use App\Services\CoordinatorGradebookService;
use App\Services\GuardianGradeColumnService;
use App\Services\NilaiBookBackupService;
use App\Services\NilaiPublishNotificationService;
use App\Services\SumatifHarianService;
use App\Services\SumatifKomponenService;
use App\Services\Tahfidz\HalaqahAttendance;
use App\Services\TahfidzAccess;
use App\Services\TahfidzGradebookService;
use App\Services\TahfidzSubjectResolver;
use Maatwebsite\Excel\Facades\Excel;
use App\Support\HaditsSubject;
use App\Support\NilaiMurniRule;
use App\Support\NilaiRounding;
use App\Support\NilaiTurunanLock;
use App\Support\StudentOrder;
use App\Support\TransaksiKunci;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class NilaiGuruController extends Controller
{
    // ══════════════════════════════════════════════════════════════════
    // MENU UTAMA — index guru mapel
    // ══════════════════════════════════════════════════════════════════

    public function index(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        // Guru tahfidz memakai buku HALAQAH, bukan buku mapel per rombel.
        // Daftarnya dipisah total agar tidak tercampur format mapel umum.
        $tahfidzRows = app(TahfidzGradebookService::class)
            ->bookRowsForTeacher(auth()->id(), $schoolId);

        // Menu Guru selalu bekerja pada lingkup pribadi: hanya buku untuk
        // mapel/rombel tempat guru ini ditugaskan. Akses lintas guru ada di
        // menu jabatan (Data Nilai / Leger), bukan di sini.
        //
        // Buku bertanda `is_active = false` (buku ganda warisan data lama)
        // TIDAK ditampilkan di daftar utama agar guru tidak melihat dua buku
        // untuk mapel+rombel yang sama. Bukunya tetap dapat dibuka lewat tab
        // Buku Nilai Lampau, jadi nilainya tidak hilang.
        //
        // Periode aktif = tahun ajaran aktif + semester aktif. Tahun ajaran
        // saja tidak cukup: satu TA bisa punya buku ganjil dan genap, dan
        // hanya semester yang sedang berjalan yang boleh muncul di menu.
        $periods = app(AcademicPeriodService::class);
        $activeYear = $periods->activeAcademicYear();
        $activeSemester = $activeYear ? $periods->activeSemester() : null;

        $baseQuery = $this->applyTeacherBookScope(
            TeacherAdminBook::with(['subject', 'studyGroup', 'studyGroup.gradeLevel'])
                ->where('is_active', true)
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->when($activeSemester, fn ($q) => $q->where('semester', $activeSemester))
                ->orderBy('semester')
        );

        $adminBooks = $this->dedupeBooks((clone $baseQuery)->get())->groupBy('semester');

        $allBooks = $adminBooks->flatten();
        $subjects = $allBooks->pluck('subject')->filter()->unique('id')->sortBy('name')->values();

        $tahfidzRows = $this->linkTahfidzBooks($tahfidzRows, $allBooks, $activeYear, $activeSemester);
        $linkedIds = $tahfidzRows->flatMap(fn ($row) => $row['adminBooks']->pluck('id'));
        $classBooks = $allBooks->reject(fn ($b) => $linkedIds->contains($b->id))->values();

        // Koordinator rumpun (tahfidz/agama/bahasa/umum) mendapat tab sendiri:
        // buku guru rumpunnya dipisah dari Buku Nilai Saya.
        $coordinatorGroups = app(CoordinatorGradebookService::class)
            ->groupsFor(auth()->user(), $schoolId);
        $isCoordinatorRumpun = $coordinatorGroups->isNotEmpty();

        // Tab Buku Nilai Lampau: buku periode lain (TA/semester tidak aktif).
        // Buku periode aktif tetap hanya di tab utama.
        $arsipBooks = $this->lampauBooks((string) auth()->id(), $schoolId);
        $isArsipView = $request->boolean('arsip');

        return view('nilai-guru.index', compact(
            'userId', 'adminBooks', 'subjects', 'tahfidzRows', 'isCoordinatorRumpun', 'coordinatorGroups',
            'arsipBooks', 'isArsipView', 'classBooks', 'activeYear', 'activeSemester'
        ));
    }

    /**
     * Buku nilai yang hanya boleh DIBACA dari tab Buku Nilai Lampau.
     *
     * Dua kelompok:
     *  1. periode lain (TA lain, atau semester lain pada TA aktif);
     *  2. buku ganda warisan data lama (`is_active = false`) pada periode
     *     aktif — tetap milik guru dan berisi nilai, tetapi tidak ditampilkan
     *     di daftar utama agar tidak ada dua buku untuk mapel+rombel sama.
     *
     * Hanya untuk DIBACA: risiko tulis sudah ditolak middleware periode dan
     * loadAdminBook(), sehingga halaman wizard bisa dibuka tanpa izin ubah.
     *
     * @return \Illuminate\Support\Collection<int, array{periode: string, tahun: string, semester: string, books: \Illuminate\Support\Collection}>
     */
    private function lampauBooks(string $teacherId, ?string $schoolId)
    {
        $activeYear = app(AcademicPeriodService::class)->activeAcademicYear();

        if (! $activeYear) {
            return collect();
        }

        // Scope pribadi mencocokkan buku pada TA penugasan yang masih aktif,
        // sehingga buku TA lampau selalu tersaring habis. Untuk arsip, patokannya
        // kepemilikan guru + mapel/rombel pada TA buku itu (penugasan sudah
        // tidak berlaku setelah tahun ajaran berganti).
        $books = TeacherAdminBook::with(['subject', 'studyGroup', 'academicYear'])
            ->where('teacher_id', $teacherId)
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            // Lampau = TA lain, semester lain pada TA aktif, ATAU buku ganda
            // lama yang sudah ditandai nonaktif. Buku semester genap pada TA
            // yang sedang ganjil tidak boleh muncul di daftar utama, tetapi
            // tetap bisa dibaca lewat tab arsip.
            ->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', '!=', $activeYear->id)
                    ->orWhere(function ($qq) use ($activeYear) {
                        $qq->where('academic_year_id', $activeYear->id)
                            ->where(function ($sem) use ($activeYear) {
                                $sem->where('semester', '!=', $activeYear->semester)
                                    ->orWhereNull('semester');
                            });
                    })
                    ->orWhere('is_active', false);
            })
            ->get();

        return $this->dedupeBooks($books)
            ->sortByDesc(fn (TeacherAdminBook $book) => [
                optional($book->academicYear?->start_date)->timestamp ?? 0,
                $book->semester === 'genap' ? 1 : 0,
            ])
            ->groupBy(fn (TeacherAdminBook $book) => ($book->academicYear->name ?? '—').'|'.$book->semester)
            ->map(function ($rows) {
                $first = $rows->first();
                $tahun = $first->academicYear->name ?? '—';

                return [
                    'periode' => $tahun.'|'.$first->semester,
                    'tahun' => $tahun,
                    'semester' => $first->semester ?? '—',
                    'books' => $rows->sortBy(fn (TeacherAdminBook $b) => ($b->studyGroup->name ?? '').'|'.($b->subject->name ?? ''))->values(),
                ];
            })
            ->values();
    }

    /**
     * Buku semester/tahun ajaran lampau hanya boleh DIBACA dari halaman wizard:
     * server tetap menolak semua POST lewat middleware `period.book`.
     */
    private function isBookArsip(?TeacherAdminBook $book): bool
    {
        if (! $book) {
            return false;
        }

        $activeYearId = AcademicYear::where('is_active', true)->value('id');

        return $activeYearId && (string) $book->academic_year_id !== (string) $activeYearId;
    }

    /**
     * Urutan daftar santri adalah setelan SATUAN PENDIDIKAN, jadi hanya
     * pengelola nilai (TU/Waka/KSP) yang boleh mengubahnya. Guru mapel dan
     * wali kelas hanya memakai pilihan tampilan `?sort=`.
     */
    public static function canManageStudentOrder(string $userId): bool
    {
        return NilaiKelasController::canManageNilaiSettings($userId);
    }

    /**
     * Tab Buku Nilai Koordinator — hanya buku guru rumpun yang ia koordinasikan.
     */
    public function coordinatorIndex(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $service = app(CoordinatorGradebookService::class);
        $groups = $service->groupsFor(auth()->user(), $schoolId);

        abort_if($groups->isEmpty(), 404);

        $academicYear = AcademicYear::where('is_active', true)->first();

        return view('nilai-guru.koordinator', [
            'userId' => $userId,
            'coordinatorGroups' => $groups,
            'rowsByGroup' => $service->rowsByGroup(auth()->user(), $schoolId, $academicYear?->id, $academicYear?->semester),
            'academicYear' => $academicYear,
        ]);
    }

    /**
     * Parameter `guru` dari halaman koordinator (null untuk Menu Guru biasa).
     */
    private function guruKoordinator(Request $request): ?string
    {
        $guruId = $request->query('guru');

        return is_string($guruId) && $guruId !== '' ? $guruId : null;
    }

    /**
     * Wizard boleh DIBUKA koordinator untuk buku guru rumpunnya. Tanpa
     * parameter koordinator, scope pribadi loadAdminBook() sudah menjadi
     * pagarnya (buku guru lain → 404).
     */
    private function assertBolehBacaBuku(string $userId, ?string $guruId): void
    {
        if (! $guruId || (string) $guruId === (string) auth()->id()) {
            return;
        }

        $boleh = app(CoordinatorGradebookService::class)->coordinatorMayViewBooks(
            auth()->user(),
            $guruId,
            request()->attributes->get('schoolContextId'),
        );

        abort_unless($boleh, 403, 'Buku nilai ini bukan bagian dari rumpun yang Anda koordinasikan.');
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD HUB — halaman utama per buku-admin (buka ke wizard mana saja)
    // ══════════════════════════════════════════════════════════════════

    public function wizard(Request $request, string $userId, string $adminBookId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        // Auto-redirect to first book if no valid book selected
        if ($adminBookId === 'none' || ! is_string($adminBookId)) {
            $activeSemester = app(AcademicPeriodService::class)->activeSemester();

            $firstBook = $this->dedupeBooks(
                $this->applyTeacherBookScope(
                    TeacherAdminBook::with(['subject', 'studyGroup'])
                        ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                        ->when($activeSemester, fn ($q) => $q->where('semester', $activeSemester))
                )->orderBy('semester')->get()
            )->first();

            if ($firstBook) {
                return redirect()->route('user.schools.guru-mapel.w1', [
                    'userId' => $userId, 'adminBookId' => $firstBook->id,
                ], 301);
            }
            abort(404, 'Belum ada Buku Admin Guru.');
        }

        return redirect()->route('user.schools.guru-mapel.w1', [
            'userId' => $userId, 'adminBookId' => $adminBookId,
        ], 301);
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD 1 — PRESENSI SISWA (per pertemuan)
    // ══════════════════════════════════════════════════════════════════

    public function wizard1(Request $request, string $userId, string $adminBookId)
    {
        // `guru` diisi saat koordinator membuka buku guru rumpunnya.
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);
        $schoolId = $request->attributes->get('schoolContextId');

        // Buku bertanda tahfidz diabsen per halaqah, bukan per pertemuan
        // mapel — tabelnya sama dengan menu Absensi Halaqah.
        if ($this->isTahfidzBook($book['adminBook'])) {
            return $this->wizard1Tahfidz($request, $userId, $book, $guruId);
        }

        // Admin book selector (untuk switch mapel/kelas)
        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        // Students di kelas ini
        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $book['adminBook']->study_group_id)
            ->where('academic_year_id', $book['adminBook']->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book['adminBook']->study_group_id)->get();

        // Filter tanggal dari request (untuk load data existing saat pilih tanggal)
        $selectedDate = $request->input('attendance_date', now()->toDateString());

        // Semua pertemuan
        $meetingsQuery = AdminPresensiMapel::where('admin_book_id', $book['adminBook']->id)
            ->orderBy('attendance_date', 'desc');

        // Filter berdasarkan tanggal jika ada
        if ($request->has('search_date') && $request->search_date) {
            $meetingsQuery->where('attendance_date', $request->search_date);
        }

        $meetings = $meetingsQuery->get();

        // Ambil meeting yang sesuai tanggal yang dipilih (untuk pre-select radio button)
        $currentMeeting = AdminPresensiMapel::where('admin_book_id', $book['adminBook']->id)
            ->where('attendance_date', $selectedDate)
            ->first();

        // Data presensi siswa — filter hanya untuk meeting yang aktif/dipilih
        if ($currentMeeting) {
            $presensiMap = AdminPresensiSiswa::where('presensi_mapel_id', $currentMeeting->id)
                ->get()
                ->keyBy('student_id');
        } else {
            $presensiMap = collect();
        }

        // Rekap per bulan (ringkasan, tetap ada)
        $recapPerMonth = AdminPresensiMapel::where('admin_book_id', $book['adminBook']->id)
            ->with(['presensiSiswa'])
            ->get()
            ->groupBy(fn ($m) => Carbon::parse($m->attendance_date)->format('Y-m'))
            ->map(fn ($group, $key) => [
                'month' => $key,
                'label' => Carbon::parse($key.'-01')->translatedFormat('F Y'),
                'total_meetings' => $group->count(),
                'hadir' => $group->flatMap(fn ($m) => $m->presensiSiswa)->where('status', 'hadir')->count(),
                'izin' => $group->flatMap(fn ($m) => $m->presensiSiswa)->where('status', 'izin')->count(),
                'sakit' => $group->flatMap(fn ($m) => $m->presensiSiswa)->where('status', 'sakit')->count(),
                'alpa' => $group->flatMap(fn ($m) => $m->presensiSiswa)->where('status', 'alpa')->count(),
            ])
            ->sortByDesc('month')
            ->values();

        // ── Rekap per siswa per bulan (untuk tab rekap bulanan) ──────────────
        $rekapSelectedMonth = null;
        $rekapStudentData = collect();

        $rekapMonth = $request->input('rekap_month', $recapPerMonth->first()['month'] ?? null);

        if ($rekapMonth) {
            $rekapMonthObj = Carbon::parse($rekapMonth.'-01');

            // Semua meeting di bulan tsb, diurutkan berdasarkan tanggal
            $rekapMeetings = AdminPresensiMapel::where('admin_book_id', $book['adminBook']->id)
                ->whereYear('attendance_date', $rekapMonthObj->year)
                ->whereMonth('attendance_date', $rekapMonthObj->month)
                ->orderBy('attendance_date')
                ->with('presensiSiswa')
                ->get();

            // Map: presensi_mapel_id -> {student_id -> status}
            $statusMap = [];
            foreach ($rekapMeetings as $meeting) {
                foreach ($meeting->presensiSiswa as $ps) {
                    $statusMap[$meeting->id][$ps->student_id] = $ps->status;
                }
            }

            // Bangun data per siswa
            $rekapStudentData = $students->map(function ($s) use ($rekapMeetings, $statusMap) {
                $hadir = 0;
                $izin = 0;
                $sakit = 0;
                $alpa = 0;
                $perMeeting = [];

                foreach ($rekapMeetings as $meeting) {
                    $st = $statusMap[$meeting->id][$s->student_id] ?? null;
                    $short = match ($st) {
                        'hadir' => 'H',
                        'izin' => 'I',
                        'sakit' => 'S',
                        'alpa' => 'A',
                        default => '–',
                    };
                    $perMeeting[] = [
                        'label' => 'P-'.$meeting->attendance_date->format('d'),
                        'status' => $short,
                        'raw' => $st,
                    ];
                    if ($st === 'hadir') {
                        $hadir++;
                    } elseif ($st === 'izin') {
                        $izin++;
                    } elseif ($st === 'sakit') {
                        $sakit++;
                    } elseif ($st === 'alpa') {
                        $alpa++;
                    }
                }

                $totalMeetings = $rekapMeetings->count();
                $kehadiran = $totalMeetings > 0
                    ? round((($hadir + $izin + $sakit) / $totalMeetings) * 100, 1)
                    : 0;

                return (object) [
                    'student' => $s->student,
                    'attendance_number' => $s->attendance_number,
                    'per_meeting' => $perMeeting,
                    'total_meetings' => $totalMeetings,
                    'hadir' => $hadir,
                    'izin' => $izin,
                    'sakit' => $sakit,
                    'alpa' => $alpa,
                    'kehadiran' => $kehadiran,
                ];
            });

            $rekapSelectedMonth = [
                'value' => $rekapMonth,
                'label' => $rekapMonthObj->translatedFormat('F Y'),
            ];
        }

        $guruKoordinator = $guruId;
        $isArsip = $this->isBookArsip($book['adminBook'] ?? null);
        return view('nilai-guru.wizard1', compact(
            'userId', 'book', 'books', 'students', 'meetings', 'presensiMap',
            'selectedDate', 'recapPerMonth', 'rekapStudentData', 'rekapSelectedMonth',
            'rekapMonth', 'guruKoordinator', 'isArsip'
        ));
    }

    /**
     * W1 format tahfidz — presensi halaqah, dibaca dari tabel yang sama
     * dengan menu Absensi Halaqah (tahfidz_group_attendances), sehingga
     * isian di salah satu tempat langsung terlihat di tempat lain.
     */
    private function wizard1Tahfidz(Request $request, string $userId, array $book, ?string $guruId = null)
    {
        $adminBook = $book['adminBook'];

        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($request->attributes->get('schoolContextId'), fn ($q, $sid) => $q->where('school_id', $sid)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $candidates = $this->tahfidzHalaqahForBook($adminBook, $guruId);
        $group = $this->selectedTahfidzGroup($candidates, $request->input('group_id'));
        $isRosterMode = ! $group && ! $this->classHasHalaqah($adminBook);
        $isArsip = $this->isBookArsip($adminBook);
        $readOnly = $isArsip || $adminBook->isLocked() || ($guruId && $guruId !== auth()->id());
        $attendanceData = $group ? app(HalaqahAttendance::class)->forGroup($request, $group, $readOnly) : [];
        $students = $attendanceData['members'] ?? collect();
        if ($isRosterMode) {
            $students = StudentClassHistory::with('student')
                ->where('study_group_id', $adminBook->study_group_id)
                ->where('academic_year_id', $adminBook->academic_year_id)
                ->where('is_active', true)
                ->orderedByStudentOfGroup($adminBook->study_group_id)->get();
        }

        $dateString = $attendanceData['dateString'] ?? now()->toDateString();
        $presensiMap = $attendanceData['attendance'] ?? collect();
        $history = $attendanceData['allRecords'] ?? collect();

        if ($isRosterMode) {
            try {
                $dateString = Carbon::parse($request->input('attendance_date', $dateString))->toDateString();
            } catch (\Throwable) {
                $dateString = now()->toDateString();
            }

            $meeting = AdminPresensiMapel::where('admin_book_id', $adminBook->id)
                ->whereDate('attendance_date', $dateString)
                ->first();

            if ($meeting) {
                $presensiMap = AdminPresensiSiswa::where('presensi_mapel_id', $meeting->id)
                    ->get()
                    ->keyBy('student_id');
            }

            $history = AdminPresensiMapel::where('admin_book_id', $adminBook->id)
                ->with('presensiSiswa:id,presensi_mapel_id,student_id,status')
                ->get();
        }

        return view('nilai-guru.wizard1-tahfidz', [
            'userId' => $userId,
            'book' => $book,
            'books' => $books,
            'guruKoordinator' => $guruId,
            'isArsip' => $isArsip,
            'students' => $students,
            'attendanceData' => $attendanceData,
            'readOnly' => $readOnly,
            'classNames' => $attendanceData['classNames'] ?? collect(),
            'group' => $group,
            'groups' => $candidates,
            'presensiMap' => $presensiMap,
            'history' => $history,
            'selectedDate' => $dateString,
            'isRosterMode' => $isRosterMode,
            'isTahfidz' => true,
        ]);
    }

    public function wizard1Store(Request $request, string $userId, string $adminBookId)
    {
        // Presensi buku tahfidz ditulis ke absensi halaqah, dengan enam
        // status yang sama seperti menu Absensi Halaqah.
        $book = $this->loadAdminBook($userId, $adminBookId, true);
        if ($this->isTahfidzBook($book['adminBook'])) {
            return $this->wizard1StoreTahfidz($request, $userId, $book['adminBook']);
        }

        $request->validate([
            'attendance_date' => 'required|date',
            'status' => 'required|array',
            'status.*' => 'in:hadir,terlambat,izin,sakit,alpa',
        ]);

        $semester = $book['adminBook']->semester;

        TransaksiKunci::jalankan(function () use ($request, $book, $semester) {
            // Tanggal presensi lama tersimpan sebagai DATETIME
            // ('2026-12-01 00:00:00') walau kolomnya date dan model punya cast
            // date. updateOrCreate dengan kunci 'attendance_date' = 'Y-m-d'
            // karena itu tidak pernah menemukan baris lama → INSERT baru →
            // UNIQUE (admin_book_id, attendance_date) → 500 tiap simpan ulang
            // tanggal yang sama. Cari lewat whereDate seperti wizard1StoreRoster.
            $presensiMapel = AdminPresensiMapel::where('admin_book_id', $book['adminBook']->id)
                ->whereDate('attendance_date', $request->attendance_date)
                ->first();

            if ($presensiMapel) {
                $presensiMapel->update([
                    'semester' => $semester,
                    'academic_year_id' => $book['adminBook']->academic_year_id,
                    'status' => 'hadir',
                ]);
            } else {
                $presensiMapel = AdminPresensiMapel::create([
                    'admin_book_id' => $book['adminBook']->id,
                    'attendance_date' => $request->attendance_date,
                    'semester' => $semester,
                    'academic_year_id' => $book['adminBook']->academic_year_id,
                    'status' => 'hadir',
                ]);
            }

            // Save presensi per siswa
            foreach ($request->status as $studentId => $status) {
                AdminPresensiSiswa::updateOrCreate(
                    [
                        'presensi_mapel_id' => $presensiMapel->id,
                        'student_id' => $studentId,
                    ],
                    [
                        'status' => $status,
                        'notes' => $request->notes[$studentId] ?? null,
                    ]
                );
            }
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'saved' => true,
                'message' => 'Presensi tersimpan.',
            ]);
        }

        return redirect()->back()->with('success', 'Presensi berhasil disimpan.')
            ->with('_tab', 'input');
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD 2 — JURNAL KEGIATAN PEMBELAJARAN
    // ══════════════════════════════════════════════════════════════════

    public function wizard2(Request $request, string $userId, string $adminBookId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);
        $schoolId = $request->attributes->get('schoolContextId');
        $adminBook = $book['adminBook'];

        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $journals = AdminJurnalPembelajaran::with([
            'tujuanPembelajaran:id,kode_tp,deskripsi',
            'perangkat:id,judul',
            'prosemItem:id,mulai_minggu_ke,selesai_minggu_ke',
        ])
            ->where('admin_book_id', $adminBook->id)
            ->orderBy('meeting_number', 'asc')
            ->get();

        // Konteks rencana: ATP/TP, PROSEM, RPM, pekan efektif (satu sumber).
        $plan = $this->planContextForBook($adminBook);

        $realizedTpIds = $journals->pluck('tujuan_pembelajaran_id')->filter()->unique()->values();
        $plannedTpCount = $plan['tps']->count();
        $realizedCount = $realizedTpIds->count();
        $progress = $plannedTpCount > 0 ? (int) round($realizedCount / $plannedTpCount * 100) : 0;

        $formatifCount = NilaiFormatif::where('admin_book_id', $adminBook->id)->count();
        $sumatifCount = NilaiSumatif::where('admin_book_id', $adminBook->id)->count();

        return view('nilai-guru.wizard2', compact(
            'userId',
            'book',
            'books',
            'journals',
            'plan',
            'progress',
            'realizedCount',
            'plannedTpCount',
            'formatifCount',
            'sumatifCount'
        ));
    }

    /** Presensi mengikuti anggota aktif halaqah lintas rombel dan jenis sesi yang dipilih. */
    private function wizard1StoreTahfidz(Request $request, string $userId, TeacherAdminBook $adminBook)
    {
        $request->validate(['tahfidz_group_id' => 'nullable|string|exists:tahfidz_groups,id']);
        $group = $this->writableTahfidzGroup($adminBook, $request->input('tahfidz_group_id'));
        if (! $group) {
            $validated = $request->validate([
                'attendance_date' => 'required|date',
                'status' => 'required|array',
                'status.*' => 'required|in:hadir,terlambat,izin,sakit,alpa,belum_setor,belum_siap',
                'notes' => 'nullable|array',
                'notes.*' => 'nullable|string|max:255',
            ]);

            return $this->wizard1StoreRoster($request, $userId, $adminBook, $validated);
        }

        // Formulir W1 lama mengirim status[] tanpa jenis sesi.
        $request->mergeIfMissing(['statuses' => $request->input('status'), 'session_type' => 'setoran']);
        $result = app(HalaqahAttendance::class)->save($request, $group);
        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return redirect()->route('user.schools.guru-mapel.w1', [
            'userId' => $userId,
            'adminBookId' => $adminBook->id,
            'group_id' => $group->id,
            'date' => $result['date'],
            'session_type' => $result['session_type'],
        ])->with('success', $result['message']);
    }

    /**
     * Simpan presensi rombel untuk buku tahfidz yang belum punya halaqah.
     *
     * Memakai presensi mapel biasa (admin_presensi_mapel + admin_presensi_siswa)
     * supaya guru tetap bisa mengabsen santri rombel sesuai SK-nya. Enam
     * status tahfidz diterima karena kolom status hanya varchar.
     *
     * @param  array<string, mixed>  $validated
     */
    private function wizard1StoreRoster(Request $request, string $userId, TeacherAdminBook $adminBook, array $validated)
    {
        $rosterIds = StudentClassHistory::query()
            ->where('study_group_id', $adminBook->study_group_id)
            ->where('academic_year_id', $adminBook->academic_year_id)
            ->where('is_active', true)
            ->pluck('student_id')
            ->all();

        $saved = 0;

        TransaksiKunci::jalankan(function () use ($validated, $adminBook, $rosterIds, &$saved) {
            // Tanggal tersimpan sebagai datetime, jadi dicocokkan lewat
            // whereDate — updateOrCreate pada kunci mentah akan memicu
            // bentrok unik (admin_book_id, attendance_date).
            $meeting = AdminPresensiMapel::where('admin_book_id', $adminBook->id)
                ->whereDate('attendance_date', $validated['attendance_date'])
                ->first();

            if ($meeting) {
                $meeting->update([
                    'academic_year_id' => $adminBook->academic_year_id,
                    'semester' => $adminBook->semester,
                    'status' => 'hadir',
                ]);
            } else {
                $meeting = AdminPresensiMapel::create([
                    'admin_book_id' => $adminBook->id,
                    'academic_year_id' => $adminBook->academic_year_id,
                    'semester' => $adminBook->semester,
                    'attendance_date' => $validated['attendance_date'],
                    'status' => 'hadir',
                ]);
            }

            foreach ($validated['status'] as $studentId => $status) {
                if (! in_array($studentId, $rosterIds, true)) {
                    continue;
                }

                AdminPresensiSiswa::updateOrCreate(
                    [
                        'presensi_mapel_id' => $meeting->id,
                        'student_id' => $studentId,
                    ],
                    [
                        'status' => $status,
                        'notes' => $validated['notes'][$studentId] ?? null,
                    ]
                );

                $saved++;
            }
        });

        return redirect()
            ->route('user.schools.guru-mapel.w1', [
                'userId' => $userId,
                'adminBookId' => $adminBook->id,
                'attendance_date' => $validated['attendance_date'],
            ])
            ->with('success', "Absensi rombel tersimpan untuk {$saved} santri.");
    }

    public function wizard2Store(Request $request, string $userId, string $adminBookId)
    {
        $request->validate([
            'meeting_number' => 'required|integer|min:1',
            'meeting_date' => 'required|date',
            'time_in' => 'nullable',
            'time_out' => 'nullable',
            'material' => 'nullable|string|max:5000',
            'prosem_item_id' => 'nullable|exists:prosem_items,id',
            'perangkat_pembelajaran_id' => 'nullable|exists:perangkat_pembelajaran,id',
            'tujuan_pembelajaran_id' => 'nullable|exists:tujuan_pembelajaran,id',
        ]);

        $book = $this->loadAdminBook($userId, $adminBookId, true);
        $adminBook = $book['adminBook'];
        $semester = $adminBook->semester;

        $tpId = $request->tujuan_pembelajaran_id;
        $prosemItemId = $request->prosem_item_id;

        // Konsistensi rencana dengan buku administrasi (mapel/TA/semester).
        if ($prosemItemId) {
            $prosemItem = ProsemItem::with('prosem')->find($prosemItemId);

            if (! $prosemItem || ! $prosemItem->prosem
                || $prosemItem->prosem->subject_id !== $adminBook->subject_id
                || $prosemItem->prosem->academic_year_id !== $adminBook->academic_year_id
                || $prosemItem->prosem->semester !== $semester) {
                return back()->withInput()->with('error', 'Rencana PROSEM yang dipilih bukan untuk mapel/tahun ajaran ini.');
            }

            $tpId = $tpId ?: $prosemItem->tujuan_pembelajaran_id;
        }

        if ($tpId) {
            $tp = TujuanPembelajaran::find($tpId);

            if (! $tp
                || $tp->subject_id !== $adminBook->subject_id
                || $tp->academic_year_id !== $adminBook->academic_year_id
                || $tp->semester !== $semester) {
                return back()->withInput()->with('error', 'TP yang dipilih bukan untuk mapel/tahun ajaran/semester ini.');
            }
        }

        if ($request->perangkat_pembelajaran_id) {
            $rpm = PerangkatPembelajaran::find($request->perangkat_pembelajaran_id);

            if (! $rpm
                || $rpm->subject_id !== $adminBook->subject_id
                || $rpm->academic_year_id !== $adminBook->academic_year_id
                || $rpm->semester !== $semester) {
                return back()->withInput()->with('error', 'RPM yang dipilih bukan untuk mapel/tahun ajaran/semester ini.');
            }
        }

        AdminJurnalPembelajaran::updateOrCreate(
            [
                'admin_book_id' => $adminBook->id,
                'meeting_number' => (int) $request->meeting_number,
                'semester' => $semester,
            ],
            [
                'academic_year_id' => $adminBook->academic_year_id,
                'meeting_date' => $request->meeting_date,
                'time_in' => $request->time_in ?? null,
                'time_out' => $request->time_out ?? null,
                'material' => $request->material ?? null,
                'prosem_item_id' => $prosemItemId ?: null,
                'perangkat_pembelajaran_id' => $request->perangkat_pembelajaran_id ?: null,
                'tujuan_pembelajaran_id' => $tpId ?: null,
                'teacher_signature' => $request->teacher_signature ? 'Terverifikasi' : null,
            ]
        );

        return redirect()->back()->with('success', 'Jurnal berhasil disimpan.');
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD 3 — INPUT NILAI SUMATIF
    // ══════════════════════════════════════════════════════════════════

    public function wizard3(Request $request, string $userId, string $adminBookId, bool $allowLegerRead = false)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId, $allowLegerRead);
        $schoolId = $request->attributes->get('schoolContextId');

        // Mapel bertanda tahfidz memakai kolom buku halaqah (NPT, Ziyadah,
        // Rabt, Tikrar, STS, SAS), bukan Sumatif Harian mapel umum. Nilainya
        // disimpan ke tahfidz_gradebook_scores agar rapor dan leger membaca
        // angka yang sama.
        if ($this->isTahfidzBook($book['adminBook'])) {
            return $this->wizard3Tahfidz($request, $userId, $book, $guruId);
        }

        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $book['adminBook']->study_group_id)
            ->where('academic_year_id', $book['adminBook']->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book['adminBook']->study_group_id)->get();

        $sumatifMap = NilaiSumatif::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get()
            ->keyBy('student_id');

        // Kolom Sumatif Harian (legacy S1–S6 + kolom dinamis) — satu sumber aturan.
        $sumatifService = app(SumatifHarianService::class);
        $columns = $sumatifService->columnsFor($book['adminBook']);

        $shMap = $sumatifMap->map(
            fn (NilaiSumatif $row) => $sumatifService->valuesFor($row, $columns)
        );

        // Paket soal final (approved + dipublikasikan) untuk asesmen sumatif final.
        $paketOptions = PaketSoal::query()
            ->where('is_published', true)
            ->whereIn('workflow_status', [PaketSoal::WORKFLOW_APPROVED, PaketSoal::WORKFLOW_PUBLISHED])
            ->whereHas('kisiKisi', function ($q) use ($book) {
                $q->where('subject_id', $book['adminBook']->subject_id)
                    ->where('academic_year_id', $book['adminBook']->academic_year_id)
                    ->where('semester', $book['adminBook']->semester);
            })
            ->orderBy('kode_paket')
            ->get(['id', 'judul', 'kode_paket']);

        $selectedPaketId = NilaiSumatif::query()
            ->where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->whereNotNull('paket_soal_id')
            ->value('paket_soal_id');

        $formatifMap = NilaiFormatif::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get()
            ->keyBy('student_id');

        $guardianColumns = GuardianGradeColumnService::options();
        $guardianVisibleColumns = $book['adminBook']->guardianVisibleColumns()
            ?? GuardianGradeColumnService::keys();

        // Komponen STS/SAS per buku (mis. Praktik & Tulis). Kosong = fitur mati.
        $komponenService = app(SumatifKomponenService::class);
        $stsColumns = $komponenService->columnsFor($book['adminBook'], 'sts');
        $sasColumns = $komponenService->columnsFor($book['adminBook'], 'sas');
        $stsComponentMap = $sumatifMap->map(
            fn (NilaiSumatif $row) => $komponenService->valuesFor($row, $stsColumns, 'sts')
        );
        $sasComponentMap = $sumatifMap->map(
            fn (NilaiSumatif $row) => $komponenService->valuesFor($row, $sasColumns, 'sas')
        );

        $adminBook = $book['adminBook'];
        $studyGroup = $adminBook->studyGroup;

        // Mapel tertentu (Tahfidz, Hadits, Bahasa Inggris kelas 1–3 SD) tidak
        // mewajibkan Nilai Murni sebagai gerbang pengisian STS/SAS.
        $murniOptional = NilaiMurniRule::optionalFor(
            $adminBook->subject?->name,
            $studyGroup?->school?->school_level,
            $studyGroup?->gradeLevel?->level ?? (int) ($studyGroup?->name ?? 0),
        );

        $guruKoordinator = $guruId;
        $isArsip = $this->isBookArsip($adminBook);
        $nilaiRounding = NilaiRounding::forSchool($adminBook->school_id ?? $schoolId);
        // Kolom "Jumlah Hafalan" hanya untuk mapel Hadits.
        $isHadits = HaditsSubject::isForBook($adminBook);

        // Urutan santri: pilihan `?sort=`, lalu bawaan sekolah rombel buku.
        $studentOrder = StudentOrder::resolveFor($request, $adminBook->studyGroup?->school_id);
        $canManageStudentOrder = self::canManageStudentOrder($userId);
        // Kunci RSA & NR Murni berlaku satu sekolah untuk semua buku.
        $nilaiTurunanLocked = NilaiTurunanLock::forSchool($adminBook->school_id);

        return view('nilai-guru.wizard3', compact(
            'userId', 'book', 'books', 'students', 'sumatifMap', 'columns', 'shMap', 'paketOptions', 'selectedPaketId', 'formatifMap',
            'guardianColumns', 'guardianVisibleColumns', 'murniOptional', 'isHadits',
            'stsColumns', 'sasColumns', 'stsComponentMap', 'sasComponentMap', 'guruKoordinator', 'isArsip', 'nilaiRounding',
            'studentOrder', 'canManageStudentOrder', 'nilaiTurunanLocked',
        ));
    }

    /**
     * Rekap nilai tahfidz untuk halaman w3.
     *
     * Halaman w3 adalah SATU tempat untuk semua nilai tahfidz: kolom isian
     * (NPT, Ziyadah, Rabt, Tikrar, STS, SAS) dan tujuh tabel rekap di bawahnya
     * (Nilai Ziadah, Rabt, Tikrar, NPT STS, Rapor STS, NPT SAS, Rapor SAS).
     * Santri & nilai diambil dari jalur yang sama dengan tabel isian.
     *
     * @return array<string, mixed>
     */
    private function tahfidzLegerRecap(TeacherAdminBook $adminBook, Collection $rows, array $weights, ?float $kkm, ?TahfidzGroup $selectedGroup): array
    {
        $studentMeta = [];
        $scores = [];
        foreach ($rows as $row) {
            $sid = $row['member']['student_id'];
            $studentMeta[$sid] = [
                'name' => $row['member']['name'],
                'nis' => $row['member']['nis'],
                'class' => $row['member']['study_group_name'],
            ];
            $score = $row['score'];
            $scores[$sid] = [
                'npt' => $score?->npt,
                'ziyadah' => $score?->ziyadah,
                'rabt' => $score?->rabt,
                'tikrar' => $score?->tikrar,
                'sts' => $score?->sts,
                'sas' => $score?->sas,
                'total_hafalan' => $score?->total_hafalan,
            ];
        }

        // Halaqah pengampu per santri — kolom "Pengampu" di rekap.
        $pengampu = [];
        $groupNames = \App\Models\TahfidzGroupMember::query()
            ->with('group:id,name,teacher_id')
            ->whereIn('student_id', array_keys($studentMeta))
            ->when($selectedGroup, fn ($q) => $q->where('tahfidz_group_id', $selectedGroup->id))
            ->whereIn('status', TahfidzGradebookService::ACTIVE_MEMBER_STATUSES)
            ->whereHas('group', fn ($q) => $q
                ->where('academic_year_id', $adminBook->academic_year_id)
                ->where('school_id', $adminBook->school_id))
            ->get()
            ->groupBy('student_id');
        foreach ($groupNames as $studentId => $members) {
            $group = $members->first()?->group;
            $pengampu[$studentId] = $group
                ? $group->name.($group->teacher ? ' · '.$group->teacher->name : '')
                : null;
        }

        $rekap = app(\App\Services\Tahfidz\TahfidzLegerRecap::class)->recapFor(
            $adminBook->academicYear,
            $adminBook->semester ?: 'ganjil',
            array_keys($studentMeta),
            $studentMeta,
            $scores,
            $weights,
            $kkm,
            $pengampu,
            $selectedGroup ? null : $adminBook->studyGroup?->name,
        );

        return [
            'rekap' => $rekap,
            'legerWeights' => $weights,
            'legerKkm' => $kkm,
        ];
    }

    private function wizard3Tahfidz(Request $request, string $userId, array $book, ?string $guruId = null)
    {
        $adminBook = $book['adminBook'];
        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($request->attributes->get('schoolContextId'), fn ($q, $sid) => $q->where('school_id', $sid)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $candidates = $this->tahfidzHalaqahForBook($adminBook, $guruId);
        $group = $this->selectedTahfidzGroup($candidates, $request->input('group_id'));
        $isRosterMode = ! $group && ! $this->classHasHalaqah($adminBook);

        $rows = collect();
        $weights = [];
        $weightError = null;
        $gradebook = null;

        // Tanpa halaqah, nilai tetap bisa diisi per rombel: semua santri rombel
        // pada SK guru ini ditampilkan, dan nilainya disimpan ke tabel skor
        // yang sama tanpa buku halaqah (tahfidz_gradebook_id kosong).
        if ($group) {
            $gradebook = $this->tahfidzGradebookFor($adminBook, $group);
        }

        if ($gradebook) {
            $members = app(TahfidzGradebookService::class)
                ->activeMembers($group, $adminBook->academic_year_id, $adminBook->school_id);

            $scores = app(TahfidzGradebookService::class)->existingScores($gradebook);

            // NPT & Tikrar bersumber otomatis (target halaman & setoran).
            $auto = app(\App\Services\TahfidzLegerColumns::class);
            $auto->forPeriod($adminBook->academicYear, $adminBook->semester);

            $rows = $members->map(function ($member) use ($scores, $auto, $group) {
                $score = $scores->get($member['student_id']);
                $sid = $member['student_id'];

                return [
                    'member' => $member,
                    'score' => $score,
                    'auto' => [
                        'npt' => $score?->npt !== null ? (float) $score->npt : $auto->npt($sid),
                        'tikrar' => $score?->tikrar !== null
                            ? (float) $score->tikrar
                            : $auto->tikrarAverage($sid, $group->id),
                    ],
                ];
            });

            $weights = $gradebook->weights();
        } elseif ($isRosterMode) {
            // Jalur rombel: seluruh santri aktif rombel, nilai per rombel.
            $students = StudentClassHistory::with('student')
                ->where('study_group_id', $adminBook->study_group_id)
                ->where('academic_year_id', $adminBook->academic_year_id)
                ->where('is_active', true)
                ->orderedByStudentOfGroup($adminBook->study_group_id)->get();

            $scores = TahfidzGradebook::rosterScores($adminBook);

            $rows = $students->map(function ($history) use ($scores, $adminBook) {
                return [
                    'member' => [
                        'student_id' => $history->student_id,
                        'name' => $history->student?->name ?? '—',
                        'nis' => $history->student?->nis,
                        'study_group_id' => $history->study_group_id,
                        'study_group_name' => $adminBook->studyGroup?->name,
                        'attendance_number' => $history->attendance_number,
                    ],
                    'score' => $scores->get($history->student_id),
                    'auto' => ['npt' => null, 'tikrar' => null],
                ];
            });

            $weights = $this->tahfidzRosterWeights($adminBook);
        }

        if (($isRosterMode || $group) && array_sum($weights) <= 0) {
            $weightError = 'Bobot format tahfidz belum diatur — nilai akhir tidak dapat dihitung.';
        }

        // KKM mapel untuk kolom status Lulus / Tidak Lulus. Guru melihat angka
        // yang dipakai, bukan menghitung sendiri.
        $kkm = $this->tahfidzKkmFor($adminBook);

        $isArsip = $this->isBookArsip($adminBook);
        $canEditScores = ! $isArsip && ! $adminBook->isLocked()
            && (! $guruId || $guruId === auth()->id())
            && ($isRosterMode || ($group && app(TahfidzAccess::class)->canInputSetoran($request->user(), $group)));
        $leger = ($isRosterMode || $group) ? $this->tahfidzLegerRecap($adminBook, $rows, $weights, $kkm, $group) : null;

        return view('nilai-guru.wizard3-tahfidz', [
            'rekap' => $leger['rekap'] ?? null,
            'legerWeights' => $leger['legerWeights'] ?? $weights,
            'legerKkm' => $leger['legerKkm'] ?? $kkm,
            'nilaiRounding' => NilaiRounding::forSchool($adminBook->school_id),
            'userId' => $userId,
            'book' => $book,
            'books' => $books,
            'group' => $group,
            'groups' => $candidates,
            'gradebook' => $gradebook,
            'classNames' => $rows->pluck('member.study_group_name')->filter()->unique()->sort(SORT_NATURAL)->values(),
            'rows' => $rows,
            'autosaveUrl' => route('user.schools.guru-mapel.autosave', ['userId' => $userId, 'adminBookId' => $adminBook->id]),
            'weights' => $weights,
            'weightError' => $weightError,
            'kkm' => $kkm,
            'isRosterMode' => $isRosterMode,
            'guruKoordinator' => $guruId,
            'isTahfidz' => true,
            'isArsip' => $isArsip,
            'canEditScores' => $canEditScores,
            'studentOrder' => StudentOrder::resolveFor($request, $adminBook->studyGroup?->school_id),
            'canManageStudentOrder' => self::canManageStudentOrder($userId),
        ]);
    }

    /**
     * Bobot format tahfidz untuk jalur rombel (tanpa buku halaqah).
     *
     * Memakai setelan Departemen Tahfidz sekolah bila ada, selain itu bobot
     * bawaan semester — sumber yang sama dengan buku halaqah, sehingga nilai
     * rombel dan halaqah sebanding.
     *
     * @return array<string, float>
     */
    private function tahfidzRosterWeights(TeacherAdminBook $book): array
    {
        return app(\App\Services\TahfidzWeightService::class)->forSchool(
            $book->school_id,
            $book->academic_year_id,
            $book->semester,
        );
    }

    /**
     * KKM mapel tahfidz untuk kolom status Lulus / Tidak Lulus.
     *
     * Sumbernya sama dengan leger & rapor: `subject_kktp` per sekolah, tingkat
     * kelas, tahun ajaran, dan semester. Bila tidak ada yang cocok persis,
     * dicoba tanpa semester lalu tanpa tingkat kelas, dan terakhir KKM mana
     * pun milik mapel itu di sekolah tersebut — lebih baik guru melihat angka
     * nyata daripada kolom status kosong tanpa sebab.
     */
    private function tahfidzKkmFor(TeacherAdminBook $book, ?string $semester = null): ?float
    {
        $semester = $semester ?: $book->semester;
        $gradeLevelId = $book->studyGroup?->grade_level_id;

        $base = \App\Models\SubjectKktp::query()
            ->where('subject_id', $book->subject_id)
            ->where('school_id', $book->school_id)
            ->where('academic_year_id', $book->academic_year_id);

        $candidates = [
            (clone $base)->where('semester', $semester)->when($gradeLevelId, fn ($q) => $q->where('grade_level_id', $gradeLevelId)),
            (clone $base)->when($gradeLevelId, fn ($q) => $q->where('grade_level_id', $gradeLevelId)),
            (clone $base)->where('semester', $semester),
            (clone $base),
        ];

        foreach ($candidates as $query) {
            $kkm = $query->orderByDesc('updated_at')->value('kkm_score');

            if ($kkm !== null) {
                return round((float) $kkm, 2);
            }
        }

        return null;
    }

    /**
     * Simpan nilai format tahfidz dari w3.
     *
     * Dua jalur:
     *  - halaqah : nilai ditulis ke buku halaqah (tahfidz_gradebook_scores).
     *  - rombel  : tanpa halaqah, nilai ditulis ke tabel skor yang sama
     *              dengan study_group_id rombel dan tanpa buku halaqah.
     * Rapor membaca keduanya lewat tabel yang sama.
     */
    private function wizard3StoreTahfidz(Request $request, string $userId, array $book)
    {
        $adminBook = $book['adminBook'];

        $validated = $request->validate([
            'tahfidz_group_id' => 'nullable|string|exists:tahfidz_groups,id',
            'scores' => 'required|array',
            'scores.*.npt' => 'nullable|numeric|min:0|max:100',
            'scores.*.ziyadah' => 'nullable|numeric|min:0|max:100',
            'scores.*.rabt' => 'nullable|numeric|min:0|max:100',
            'scores.*.tikrar' => 'nullable|numeric|min:0|max:100',
            'scores.*.sts' => 'nullable|numeric|min:0|max:100',
            'scores.*.sas' => 'nullable|numeric|min:0|max:100',
            'scores.*.total_hafalan' => 'nullable|numeric|min:0|max:100000',
        ]);

        $group = $this->writableTahfidzGroup($adminBook, $validated['tahfidz_group_id'] ?? null);
        if ($group) {
            $gradebook = $this->tahfidzGradebookFor($adminBook, $group);

            abort_unless($gradebook, 422, 'Buku nilai halaqah belum tersedia.');
            $members = app(TahfidzGradebookService::class)
                ->activeMembers($group, $adminBook->academic_year_id, $adminBook->school_id);

            $saved = app(TahfidzGradebookService::class)->saveScores($gradebook, $validated['scores'], $members);

            return redirect()
                ->route('user.schools.guru-mapel.w3', [
                    'userId' => $userId,
                    'adminBookId' => $adminBook->id,
                    'group_id' => $group->id,
                ])
                ->with('success', "Nilai tahfidz tersimpan untuk {$saved} santri.");
        }

        $saved = $this->saveTahfidzRosterScores($adminBook, $validated['scores'], $this->tahfidzRoster($adminBook));

        return redirect()
            ->route('user.schools.guru-mapel.w3', [
                'userId' => $userId,
                'adminBookId' => $adminBook->id,
            ])
            ->with('success', "Nilai tahfidz tersimpan untuk {$saved} santri rombel.");
    }

    /**
     * Autosave nilai tahfidz (dipanggil dari w3 lewat endpoint autosave).
     *
     * Memakai jalur simpan yang sama dengan wizard3StoreTahfidz — halaqah
     * ditulis ke buku halaqah, rombel tanpa halaqah ke tabel skor rombel —
     * sehingga nilai autosave dan tombol Simpan tidak pernah berbeda.
     */
    private function autoSaveTahfidz(Request $request, array $book)
    {
        $adminBook = $book['adminBook'];

        $validated = $request->validate([
            'tahfidz_group_id' => 'nullable|string|exists:tahfidz_groups,id',
            'scores' => 'array',
            'scores.*.npt' => 'nullable|numeric|min:0|max:100',
            'scores.*.ziyadah' => 'nullable|numeric|min:0|max:100',
            'scores.*.rabt' => 'nullable|numeric|min:0|max:100',
            'scores.*.tikrar' => 'nullable|numeric|min:0|max:100',
            'scores.*.sts' => 'nullable|numeric|min:0|max:100',
            'scores.*.sas' => 'nullable|numeric|min:0|max:100',
            'scores.*.total_hafalan' => 'nullable|numeric|min:0|max:100000',
        ]);

        $scores = $validated['scores'] ?? [];

        if ($scores === []) {
            return response()->json(['saved' => true, 'skipped' => true]);
        }

        $group = $this->writableTahfidzGroup($adminBook, $validated['tahfidz_group_id'] ?? null);
        if ($group) {
            $gradebook = $this->tahfidzGradebookFor($adminBook, $group);

            abort_unless($gradebook, 422, 'Buku nilai halaqah belum tersedia.');
            $members = app(TahfidzGradebookService::class)
                ->activeMembers($group, $adminBook->academic_year_id, $adminBook->school_id);

            $scores = array_intersect_key($scores, $members->keyBy('student_id')->all());
            $saved = app(TahfidzGradebookService::class)->saveScores($gradebook, $scores, $members);
        } else {
            $roster = $this->tahfidzRoster($adminBook);
            $scores = array_intersect_key($scores, $roster->all());
            $saved = $this->saveTahfidzRosterScores($adminBook, $scores, $roster);
        }

        return response()->json([
            'saved' => true,
            'saved_count' => $saved,
            'saved_rows' => $this->tahfidzSavedRows($adminBook, $group, array_keys($scores)),
        ]);
    }

    /**
     * Baris nilai tahfidz terkini untuk respons autosave (nr_final per santri).
     *
     * @param  array<int, string>  $studentIds
     * @return array<int, array{student_id: string, nr_final: ?float}>
     */
    private function tahfidzSavedRows(TeacherAdminBook $book, ?TahfidzGroup $group, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $query = \App\Models\TahfidzGradebookScore::query()
            ->whereIn('student_id', $studentIds);

        if ($group) {
            $query->where('tahfidz_gradebook_id', $this->tahfidzGradebookFor($book, $group)?->id);
        } else {
            $query->whereNull('tahfidz_gradebook_id')
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $book->academic_year_id);
        }

        return $query->get()
            ->map(fn ($row) => [
                'student_id' => (string) $row->student_id,
                'nr_final' => $row->nr_final !== null ? (float) $row->nr_final : null,
                'rapor_sts' => $row->rapor_sts !== null ? (float) $row->rapor_sts : null,
                'rapor_sas' => $row->rapor_sas !== null ? (float) $row->rapor_sas : null,
                'total_hafalan' => $row->total_hafalan !== null ? (float) $row->total_hafalan : null,
                'kkm' => $row->kkm !== null ? (float) $row->kkm : null,
                'status_lulus' => $row->status_lulus,
            ])
            ->values()
            ->all();
    }

    /**
     * Simpan nilai tahfidz per rombel (tanpa buku halaqah).
     *
     * Baris ditulis ke tahfidz_gradebook_scores dengan study_group_id rombel
     * dan tahfidz_gradebook_id kosong, lalu NR Final dihitung dengan aturan
     * yang sama seperti buku halaqah.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<string, StudentClassHistory>  $roster
     */
    private function saveTahfidzRosterScores(TeacherAdminBook $book, array $rows, $roster): int
    {
        $calculator = app(\App\Services\TahfidzGradebookCalculator::class);
        // Bobot bersandi komponen harus dipetakan ke kolom weight_* — tanpa
        // itu forceFill mengabaikannya dan nilai memakai bobot bawaan.
        $weightService = app(\App\Services\TahfidzWeightService::class);
        $template = (new TahfidzGradebook)->forceFill(
            $weightService->toBookColumns($this->tahfidzRosterWeights($book))
        );
        $kkm = $this->tahfidzKkmFor($book);
        $saved = 0;

        TransaksiKunci::jalankan(function () use ($rows, $roster, $book, $template, $kkm, $calculator, &$saved) {
            foreach ($rows as $studentId => $row) {
                // Siswa di luar rombel buku ini diabaikan, bukan ditolak massal.
                if (! $roster->has($studentId)) {
                    continue;
                }

                $values = [];
                foreach (['npt', 'ziyadah', 'rabt', 'tikrar', 'sts', 'sas'] as $key) {
                    $raw = $row[$key] ?? null;
                    $values[$key] = ($raw === null || $raw === '' || ! is_numeric($raw))
                        ? null
                        : round((float) $raw, 2);
                }

                $score = \App\Models\TahfidzGradebookScore::query()
                    ->whereNull('tahfidz_gradebook_id')
                    ->where('student_id', $studentId)
                    ->where('study_group_id', $book->study_group_id)
                    ->where('academic_year_id', $book->academic_year_id)
                    ->first();

                $hasValue = collect($values)->contains(fn ($v) => $v !== null);

                if (! $hasValue && ! $score) {
                    continue;
                }

                $score ??= new \App\Models\TahfidzGradebookScore([
                    'student_id' => $studentId,
                    'study_group_id' => $book->study_group_id,
                    'academic_year_id' => $book->academic_year_id,
                ]);

                $score->fill($values);
                $score->study_group_id = $book->study_group_id;
                $score->academic_year_id = $book->academic_year_id;
                $score->kkm = $kkm;
                // nr_final, rapor STS/SAS, dan status KKM dihitung oleh
                // kalkulator yang sama dengan buku halaqah.
                $manualNrFinal = $score->nr_final_manual ? $score->nr_final : null;
                $calculator->apply($score, $template);
                if ($manualNrFinal !== null) {
                    $score->nr_final = (float) $manualNrFinal;
                    $score->rapor_sas = (float) $manualNrFinal;
                }

                // Total hafalan (halaman ziyadah) boleh diisi guru; bila
                // dikosongkan, angka yang ada dipertahankan.
                $hafalan = $row['total_hafalan'] ?? null;
                if ($hafalan !== null && $hafalan !== '' && is_numeric($hafalan)) {
                    $score->total_hafalan = round((float) $hafalan, 2);
                }

                $score->save();

                $saved++;
            }
        });

        return $saved;
    }

    /**
     * Simpan definisi kolom Sumatif Harian (tambah/rename/hapus/urutkan).
     * Kolom legacy S1–S6 tidak dapat dihapus.
     */
    public function wizard3Columns(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $this->catatCadanganSebelum($book['adminBook']);

        $request->validate([
            'columns' => 'required|array|min:1',
            'columns.*.id' => 'required|string|max:64',
            'columns.*.label' => 'required|string|max:60',
        ]);

        $columns = app(SumatifHarianService::class)->saveColumns(
            $book['adminBook'],
            $request->input('columns', [])
        );

        // Menghapus kolom membuang nilainya dari semua siswa: catat sesudahnya
        // agar isi sebelum penghapusan bisa dikembalikan.
        $this->catatCadanganSesudah($book['adminBook']);

        return response()->json([
            'success' => true,
            'columns' => $columns,
            'message' => 'Kolom Sumatif Harian berhasil disimpan.',
        ]);
    }

    /**
     * Simpan komponen STS/SAS per buku (mis. Praktik & Tulis).
     * Kolom kosong = matikan fitur, kembali ke input tunggal STS/SAS.
     */
    public function wizard3Components(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $this->catatCadanganSebelum($book['adminBook']);

        $validated = $request->validate([
            'jenis' => 'required|in:sts,sas',
            'columns' => 'nullable|array',
            'columns.*.id' => 'required|string|max:64',
            'columns.*.label' => 'required|string|max:60',
            'columns.*.bobot' => 'nullable|numeric|min:0|max:100',
        ]);

        $columns = app(SumatifKomponenService::class)->saveColumns(
            $book['adminBook'],
            $validated['jenis'],
            $validated['columns'] ?? [],
        );

        $this->catatCadanganSesudah($book['adminBook']);

        return response()->json([
            'success' => true,
            'jenis' => $validated['jenis'],
            'columns' => $columns,
            'message' => $columns === []
                ? 'Komponen dimatikan; kolom tunggal '.strtoupper($validated['jenis']).' dipakai kembali.'
                : 'Komponen '.strtoupper($validated['jenis']).' berhasil disimpan.',
        ]);
    }

    /**
     * Simpan kolom nilai yang boleh dilihat wali/API untuk buku mapel ini.
     */
    public function wizard3Visibility(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $request->validate([
            'columns' => 'nullable|array',
            'columns.*' => 'string',
        ]);

        $selected = collect((array) $request->input('columns', []))
            ->filter(fn ($key) => in_array($key, GuardianGradeColumnService::keys(), true))
            ->unique()
            ->values()
            ->all();

        $book['adminBook']->update(['guardian_visible_columns' => $selected]);

        return response()->json([
            'success' => true,
            'columns' => $selected,
            'message' => 'Kolom untuk wali dan API berhasil disimpan.',
        ]);
    }

    /**
     * Atur mode publikasi buku: otomatis (default) atau manual.
     */
    public function wizard3PublishMode(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $validated = $request->validate([
            'auto_publish' => 'required|boolean',
        ]);

        $auto = (bool) $validated['auto_publish'];

        $wasPublished = $book['adminBook']->published_at !== null;
        $hasGrades = $this->bookHasAnyNilai($book['adminBook']);
        $publishNow = $auto && ($wasPublished || $hasGrades);

        $book['adminBook']->update([
            'auto_publish' => $auto,
            'published_at' => $publishNow ? ($book['adminBook']->published_at ?? now()) : null,
            'published_by' => $publishNow ? ($book['adminBook']->published_by ?? auth()->id()) : null,
        ]);

        if ($auto && ! $wasPublished && $hasGrades) {
            try {
                app(NilaiPublishNotificationService::class)->notifyBookPublished($book['adminBook']);
            } catch (\Throwable $e) {
                Log::warning('Notifikasi aktivasi auto publish gagal: '.$e->getMessage(), [
                    'admin_book_id' => $book['adminBook']->id,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'auto_publish' => $auto,
            'message' => $auto
                ? 'Mode otomatis aktif. Nilai yang disimpan langsung terbaca wali.'
                : 'Mode manual aktif. Nilai hanya terbaca wali setelah dipublikasikan.',
        ]);
    }

    public function wizard3Store(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $this->catatCadanganSebelum($book['adminBook']);

        // Format tahfidz menyimpan ke buku halaqah, bukan nilai_sumatif.
        if ($this->isTahfidzBook($book['adminBook'])) {
            $response = $this->wizard3StoreTahfidz($request, $userId, $book);
        } else {
            $response = $this->simpanSumatif($request, $userId, $book);
        }

        $this->catatCadanganSesudah($book['adminBook']);

        return $response;
    }

    private function simpanSumatif(Request $request, string $userId, array $book)
    {
        $request->validate([
            'sumatif' => 'required|array',
            'sumatif.*.sh' => 'nullable|array',
            'sumatif.*.sh.*' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.sts_murni' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.sas_murni' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.sts' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.sas' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.sts_components' => 'nullable|array',
            'sumatif.*.sts_components.*' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.sas_components' => 'nullable|array',
            'sumatif.*.sas_components.*' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.raport_sts' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.rsa' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.nr_murni' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.nr_final' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.jumlah_hafalan' => 'nullable|string|max:100',
            // Kompatibilitas form lama (tanpa sh[])
            'sumatif.*.s1' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.s2' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.s3' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.s4' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.s5' => 'nullable|numeric|min:0|max:100',
            'sumatif.*.s6' => 'nullable|numeric|min:0|max:100',
        ]);

        // Aturan: Nilai Murni STS/SAS (hasil ujian) WAJIB diisi sebelum kolom STS/SAS diisi.
        // Pengecualian: Tahfidz, Hadits, dan Bahasa Inggris kelas 1–3 SD.
        $murniOptional = NilaiMurniRule::optionalForAdminBook($book['adminBook']);
        $isHadits = HaditsSubject::isForBook($book['adminBook']);
        // RSA & NR Murni terkunci per sekolah: kiriman manual diabaikan agar
        // nilainya tetap hasil hitungan otomatis.
        $turunanLocked = NilaiTurunanLock::forSchool($book['adminBook']->school_id);

        $policyErrors = [];
        $existingMurni = NilaiSumatif::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get(['student_id', 'sts_murni', 'sas_murni'])
            ->keyBy('student_id');

        foreach ((array) $request->input('sumatif', []) as $studentId => $row) {
            $hasSts = isset($row['sts']) && $row['sts'] !== '' && $row['sts'] !== null;
            $hasSas = isset($row['sas']) && $row['sas'] !== '' && $row['sas'] !== null;

            // Komponen (Praktik/Tulis) menggantikan input tunggal STS/SAS.
            foreach ((array) ($row['sts_components'] ?? []) as $value) {
                if ($value !== '' && $value !== null) {
                    $hasSts = true;
                    break;
                }
            }
            foreach ((array) ($row['sas_components'] ?? []) as $value) {
                if ($value !== '' && $value !== null) {
                    $hasSas = true;
                    break;
                }
            }

            // Murni dianggap ada bila dikirim form ATAU sudah tersimpan pada
            // baris itu — sama dengan autosave, supaya kedua jalur tidak bentrok.
            $lama = $existingMurni->get($studentId);
            $hasStsMurni = (isset($row['sts_murni']) && $row['sts_murni'] !== '' && $row['sts_murni'] !== null)
                || ($lama?->sts_murni !== null);
            $hasSasMurni = (isset($row['sas_murni']) && $row['sas_murni'] !== '' && $row['sas_murni'] !== null)
                || ($lama?->sas_murni !== null);

            if (! $murniOptional && $hasSts && ! $hasStsMurni) {
                $policyErrors["sumatif.{$studentId}.sts"] = 'Isi Nilai Murni STS (hasil ujian) terlebih dahulu sebelum mengisi kolom STS.';
            }
            if (! $murniOptional && $hasSas && ! $hasSasMurni) {
                $policyErrors["sumatif.{$studentId}.sas"] = 'Isi Nilai Murni SAS (hasil ujian) terlebih dahulu sebelum mengisi kolom SAS.';
            }
        }

        if (! empty($policyErrors)) {
            throw ValidationException::withMessages($policyErrors);
        }

        $service = app(SumatifHarianService::class);

        // Paket soal final (jika dipilih) — hanya paket approved+published yang sahih.
        $paketId = $request->input('paket_soal_id');
        if ($paketId) {
            $paket = PaketSoal::with('kisiKisi')->find($paketId);
            $isValid = $paket && $paket->isFinal()
                && $paket->kisiKisi
                && $paket->kisiKisi->subject_id === $book['adminBook']->subject_id
                && $paket->kisiKisi->semester === $book['adminBook']->semester;

            if (! $isValid) {
                return back()->with('error', 'Paket soal tidak valid — hanya paket final (approved + dipublikasikan) yang boleh dipakai untuk asesmen final.');
            }
        }

        foreach ($request->sumatif as $studentId => $data) {
            $input = [
                'ket' => $data['ket'] ?? null,
            ];

            // Nilai murni, nilai akhir STS/SAS, dan fallback kolom legacy
            // hanya diubah bila memang dikirim form. Key yang tidak ada
            // berarti "jangan diubah".
            foreach (['sts_murni', 'sts', 'sas_murni', 'sas', 'raport_sts', 's1', 's2', 's3', 's4', 's5', 's6'] as $field) {
                if (array_key_exists($field, $data)) {
                    $input[$field] = $data[$field];
                }
            }

            if (array_key_exists('sh', $data) && is_array($data['sh'])) {
                $input['sh'] = $data['sh'];
            }

            if (array_key_exists('sts_components', $data) && is_array($data['sts_components'])) {
                $input['sts_components'] = $data['sts_components'];
            }
            if (array_key_exists('sas_components', $data) && is_array($data['sas_components'])) {
                $input['sas_components'] = $data['sas_components'];
            }

            // RSA selalu otomatis — isian dari halaman tidak diteruskan.

            // NR Murni manual (boleh dikosongkan → kembali otomatis).
            if (! $turunanLocked && array_key_exists('nr_murni', $data)) {
                $input['nr_murni'] = $data['nr_murni'];
            }

            // NR Final manual (boleh dikosongkan → kembali otomatis).
            if (array_key_exists('nr_final', $data)) {
                $input['nr_final'] = $data['nr_final'];
            }

            // Jumlah hafalan — hanya untuk mapel Hadits.
            if ($isHadits && array_key_exists('jumlah_hafalan', $data)) {
                $input['jumlah_hafalan'] = $data['jumlah_hafalan'];
            }

            // S6 otomatis = rata-rata Penilaian Asesmen Formatif (wizard 4).
            $formatifRow = NilaiFormatif::where('admin_book_id', $book['adminBook']->id)
                ->where('student_id', $studentId)
                ->where('semester', $book['adminBook']->semester)
                ->first();
            if ($formatifRow && $formatifRow->nr_final !== null) {
                $fmtS6 = (float) $formatifRow->nr_final;
                $input['s6'] = $fmtS6;
                if (isset($input['sh']) && is_array($input['sh'])) {
                    $input['sh']['s6'] = $fmtS6;
                }
            } else {
                // Tidak ada formatif → jangan hapus S6 yang sudah tersimpan.
                $existingS6 = NilaiSumatif::where('admin_book_id', $book['adminBook']->id)
                    ->where('student_id', $studentId)
                    ->where('semester', $book['adminBook']->semester)
                    ->value('s6');
                if ($existingS6 !== null) {
                    $input['s6'] = (float) $existingS6;
                    if (isset($input['sh']) && is_array($input['sh'])) {
                        $input['sh']['s6'] = (float) $existingS6;
                    }
                }
            }

            $service->upsertSumatif($book['adminBook'], (string) $studentId, $input);
        }

        if ($paketId) {
            NilaiSumatif::query()
                ->where('admin_book_id', $book['adminBook']->id)
                ->where('semester', $book['adminBook']->semester)
                ->update(['paket_soal_id' => $paketId]);
        }

        $this->autoPublishBook($book['adminBook']);

        return redirect()->back()->with('success', 'Nilai Sumatif berhasil disimpan.');
    }

    public function wizard3Bobot(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $validated = $request->validate([
            'nr_final_weight_rs' => 'required|numeric|min:0|max:100',
            'nr_final_weight_sts' => 'required|numeric|min:0|max:100',
            'nr_final_weight_sas' => 'required|numeric|min:0|max:100',
        ]);

        $total = ($validated['nr_final_weight_rs'] ?? 0)
               + ($validated['nr_final_weight_sts'] ?? 0)
               + ($validated['nr_final_weight_sas'] ?? 0);

        if (abs($total - 100) > 0.01) {
            return response()->json(['success' => false, 'message' => 'Total bobot harus 100%'], 422);
        }

        $this->catatCadanganSebelum($book['adminBook']);

        $book['adminBook']->update([
            'nr_final_weight_rs' => (float) $validated['nr_final_weight_rs'],
            'nr_final_weight_sts' => (float) $validated['nr_final_weight_sts'],
            'nr_final_weight_sas' => (float) $validated['nr_final_weight_sas'],
        ]);

        $updated = 0;
        if (abs($total - 100) < 0.01) {
            $updated = NilaiSumatif::recalcNrFinalByBook(
                $book['adminBook']->id,
                (float) $validated['nr_final_weight_rs'],
                (float) $validated['nr_final_weight_sts'],
                (float) $validated['nr_final_weight_sas'],
            );
        }

        $this->catatCadanganSesudah($book['adminBook']);

        return response()->json([
            'success' => true,
            'weights' => [
                'rs' => $validated['nr_final_weight_rs'],
                'sts' => $validated['nr_final_weight_sts'],
                'sas' => $validated['nr_final_weight_sas'],
            ],
            'nr_final_recalculated' => $updated,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD 4 — DAFTAR NILAI ASESMEN FORMATIF
    // ══════════════════════════════════════════════════════════════════

    public function wizard4(Request $request, string $userId, string $adminBookId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);

        // Asesmen formatif (LKPD, diskusi, kuis) tidak dipakai format
        // tahfidz — nilainya dinilai per halaqah di w3.
        abort_if($this->isTahfidzBook($book['adminBook']), 404);

        $schoolId = $request->attributes->get('schoolContextId');

        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $book['adminBook']->study_group_id)
            ->where('academic_year_id', $book['adminBook']->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book['adminBook']->study_group_id)->get();

        $formatifMap = NilaiFormatif::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get()
            ->keyBy('student_id');

        $formatifColumns = array_merge([
            'lkpd' => ['1', '2', '3', '4'],
            'diskusi' => ['1', '2', '3', '4'],
            'kuis' => ['1', '2', '3', '4'],
            'antarteman' => ['1', '2', '3', '4'],
        ], array_filter((array) ($book['adminBook']->formatif_columns ?? []), fn ($v) => is_array($v) && count($v) > 0));

        // Pembagi per aspek, sama untuk semua santri. Tampilan dan penyimpanan
        // memakai angka yang sama agar tidak ada selisih.
        $formatifDivisors = $this->formatifDivisors($book['adminBook']->id, $book['adminBook']->semester);

        $isArsip = $this->isBookArsip($book['adminBook']);
        $nilaiRounding = NilaiRounding::forSchool($book['adminBook']->school_id);
        $studentOrder = StudentOrder::resolveFor($request, $book['adminBook']->studyGroup?->school_id);
        $canManageStudentOrder = self::canManageStudentOrder($userId);

        return view('nilai-guru.wizard4', compact('userId', 'book', 'books', 'students', 'formatifMap', 'formatifColumns', 'formatifDivisors', 'isArsip', 'nilaiRounding', 'studentOrder', 'canManageStudentOrder'));
    }

    /**
     * Export Excel Buku Nilai: setiap tab menjadi satu sheet.
     *
     * Sheet Leger dan Mapel hanya disertakan bila akun ini memang punya akses
     * leger untuk rombel buku tersebut — guru mapel biasa tetap mendapat
     * sheet wizard-nya.
     */
    public function exportExcel(Request $request, string $userId, string $adminBookId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);

        $adminBook = $book['adminBook'];
        $studyGroup = $adminBook->studyGroup;

        $service = app(\App\Services\Nilai\BukuNilaiDatasetService::class);
        $dataset = $service->forBook($adminBook, $request, $userId);

        $nilaiRounding = $dataset['nilaiRounding'];

        $info = [
            'subject' => $adminBook->subject?->name ?? '',
            'studyGroup' => $studyGroup?->name ?? '',
            'teacher' => $adminBook->teacher?->name ?? '',
            'semester' => ucfirst((string) $adminBook->semester),
            'academicYear' => $adminBook->academicYear?->name ?? '',
            'school' => $studyGroup?->school?->name ?? '',
            'studentCount' => count($dataset['penghargaan']['students'] ?? []),
            'isTahfidz' => $dataset['isTahfidz'],
            'nilaiRounding' => $nilaiRounding,
        ];

        $info['lines'] = [
            ['Sekolah:', $info['school'], 'Mapel:', $info['subject']],
            ['Guru:', $info['teacher'], 'Kelas:', $info['studyGroup']],
            ['Semester:', $info['semester'], 'TA:', $info['academicYear']],
            ['Jumlah Santri:', $info['studentCount'], 'Diunduh:', now()->format('d/m/Y H:i')],
        ];

        $leger = null;
        $mapel = [];

        if ($studyGroup && NilaiKelasController::legerAccessFor($userId, $studyGroup) !== 'none') {
            $schoolId = $request->attributes->get('schoolContextId');
            $legerService = app(\App\Services\Nilai\LegerDatasetService::class);

            $group = StudyGroup::with('gradeLevel', 'homeroomTeacher', 'school')->find($studyGroup->id);

            if ($group) {
                $leger = [
                    'sts' => $legerService->forGroup($group, $adminBook->academic_year_id, $adminBook->semester, 'sts', 'semua', $schoolId),
                    'sas' => $legerService->forGroup($group, $adminBook->academic_year_id, $adminBook->semester, 'sas', 'semua', $schoolId),
                ];
            }

            $mapel = $this->mapelSheets($adminBook, $request, $userId);
        }

        $filename = 'Buku-Nilai-'
            .Str::slug($adminBook->subject?->name ?? 'mapel').'-'
            .Str::slug($studyGroup?->name ?? '').'-'
            .strtoupper((string) $adminBook->semester).'-'
            .str_replace(['/', ' '], '-', $adminBook->academicYear?->name ?? '')
            .'.xlsx';

        return Excel::download(new \App\Exports\BukuNilai\BukuNilaiExport([
            'wizard' => $dataset + ['info' => $info],
            'leger' => $leger,
            'mapel' => $mapel,
        ]), $filename);
    }

    /**
     * Satu entri sheet per mapel pada rombel ini, mengikuti tab Mapel.
     *
     * @return list<array{data: array<string, mixed>, title: string}>
     */
    private function mapelSheets(TeacherAdminBook $adminBook, Request $request, string $userId): array
    {
        $service = app(\App\Services\Nilai\BukuNilaiDatasetService::class);

        $books = TeacherAdminBook::with(['subject', 'studyGroup', 'academicYear'])
            ->where('study_group_id', $adminBook->study_group_id)
            ->where('academic_year_id', $adminBook->academic_year_id)
            ->where('semester', $adminBook->semester)
            ->get()
            ->sortBy(fn ($b) => mb_strtolower((string) $b->subject?->name))
            ->values();

        $rows = [];
        $used = [];

        foreach ($books as $index => $row) {
            $name = trim((string) ($row->subject?->name ?? 'Mapel'));
            $title = 'Mapel '.($index + 1).' '.$name;

            // Excel menolak nama sheet kembar — beri sufiks urut.
            $base = $title;
            $suffix = 2;
            while (in_array(mb_strtolower($title), $used, true)) {
                $title = $base.' ('.$suffix++ .')';
            }
            $used[] = mb_strtolower($title);

            $data = $service->mapelForBook($row, $request, $userId);
            $data['isHadits'] = HaditsSubject::isForBook($row);
            $data['bobot'] = (float) (app(\App\Services\RaporSubjectOrderService::class)
                ->bobotForGradeLevel(
                    $adminBook->studyGroup?->grade_level_id,
                    $adminBook->academic_year_id,
                    [$row->subject_id],
                )[$row->subject_id] ?? 0);

            if ($service->isTahfidz($row)) {
                $data['tahfidzMap'] = $this->tahfidzRowsFor($row, $data);
            } else {
                $data['penghargaanMap'] = PenghargaanAkademik::where('admin_book_id', $row->id)
                    ->where('semester', $row->semester)
                    ->get()
                    ->keyBy('student_id');
            }

            $rows[] = ['data' => $data, 'title' => $title];
        }

        return $rows;
    }

    /**
     * Baris nilai tahfidz per santri untuk sheet Mapel.
     *
     * @return array<string, array<string, mixed>>
     */
    private function tahfidzRowsFor(TeacherAdminBook $book, array $data): array
    {
        $map = [];

        foreach ($data['rows'] ?? [] as $row) {
            $member = $row['member'] ?? [];
            $sid = $member['id'] ?? $member['student_id'] ?? null;

            if (! $sid) {
                continue;
            }

            $score = $row['score'] ?? null;
            $auto = $row['auto'] ?? [];

            $map[$sid] = [
                'npt' => $score?->npt ?? ($auto['npt'] ?? null),
                'ziyadah' => $score?->ziyadah,
                'rabt' => $score?->rabt,
                'tikrar' => $score?->tikrar ?? ($auto['tikrar'] ?? null),
                'sts' => $score?->sts,
                'sas' => $score?->sas,
                'nr_final' => $score?->nr_final,
                'ket' => $score?->ket,
            ];
        }

        return $map;
    }

    public function wizard4Store(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        abort_if($this->isTahfidzBook($book['adminBook']), 404);

        $this->catatCadanganSebelum($book['adminBook']);

        $request->validate([
            'formatif' => 'required|array',
            'formatif.*.skor_lkpd' => 'nullable|numeric|min:0|max:100',
            'formatif.*.skor_diskusi' => 'nullable|numeric|min:0|max:100',
            'formatif.*.skor_kuis' => 'nullable|numeric|min:0|max:100',
            'formatif.*.skor_antarteman' => 'nullable|numeric|min:0|max:100',
            'formatif.*.nr_final' => 'nullable|numeric|min:0|max:100',
            'formatif.*.lkpd_scores' => 'array',
            'formatif.*.lkpd_scores.*' => 'nullable|numeric|min:0|max:100',
            'formatif.*.diskusi_scores' => 'array',
            'formatif.*.diskusi_scores.*' => 'nullable|numeric|min:0|max:100',
            'formatif.*.kuis_scores' => 'array',
            'formatif.*.kuis_scores.*' => 'nullable|numeric|min:0|max:100',
            'formatif.*.antarteman_scores' => 'array',
            'formatif.*.antarteman_scores.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $this->saveFormatifRows($book, $this->orderedFormatifInput($request));
        $this->catatCadanganSesudah($book['adminBook']);
        $this->autoPublishBook($book['adminBook']);

        return redirect()->back()->with('success', 'Nilai Formatif berhasil disimpan.');
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD 5 — PENGHARGAAN AKADEMIK
    // ══════════════════════════════════════════════════════════════════

    protected function isEmptyColumnList(array $list): bool
    {
        foreach ($list as $v) {
            if ($v !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ubah formatif[siswa][aspek_scores] menjadi daftar berurutan per kolom.
     * Indeks array ikut posisi kolom — menyimpan skor 80 di kolom ke-3 sebagai
     * [null, null, 80] agar kolom kosong tidak menggeser skor.
     */
    protected function orderedFormatifInput(Request $request): array
    {
        $columns = (array) $request->input('formatif_columns', []);
        $out = [];

        foreach ((array) $request->input('formatif', []) as $studentId => $data) {
            if (! is_array($data)) {
                continue;
            }

            $row = $data;

            foreach (['lkpd', 'diskusi', 'kuis', 'antarteman'] as $aspect) {
                $list = array_values(array_map(
                    fn ($v) => is_numeric($v) ? (float) $v : null,
                    (array) ($data[$aspect.'_scores'] ?? [])
                ));

                // Buang input kosong di ujung kanan; kosong di tengah tetap null
                // supaya posisinya sama dengan kolom di layar.
                while ($list !== [] && end($list) === null) {
                    array_pop($list);
                }

                $expected = max(4, count(array_filter((array) ($columns[$aspect] ?? []), fn ($v) => $v !== null && $v !== '')));
                $list = array_pad($list, $expected, null);

                $row[$aspect.'_scores'] = $list;
            }

            $out[$studentId] = $row;
        }

        return $out;
    }

    /**
     * Pembagi rata-rata formatif PER ASPEK, sama untuk semua santri.
     *
     * Patokannya santri yang paling sedikit terisi di aspek itu:
     *  - ada santri LKPD hanya 2 kolom terisi → semua santri LKPD dibagi 2
     *  - ada santri Kuis hanya 3 kolom terisi → semua santri Kuis dibagi 3
     * Kolom kosong (null) tidak dihitung sebagai kolom terisi.
     *
     * @param  array<int, array<string, mixed>>  $incoming  data yang sedang dikirim (ikut dihitung)
     * @return array<string, int>
     */
    protected function formatifDivisors(string $adminBookId, string $semester, array $incoming = []): array
    {
        $aspects = ['lkpd', 'diskusi', 'kuis', 'antarteman'];
        $counts = array_fill_keys($aspects, []);

        $tally = function (array $scores, string $aspect) use (&$counts) {
            $counts[$aspect][] = count(array_filter(
                array_values($scores),
                fn ($v) => $v !== null && $v !== '' && is_numeric($v)
            ));
        };

        foreach ($incoming as $data) {
            if (is_array($data)) {
                foreach ($aspects as $aspect) {
                    $tally((array) ($data[$aspect.'_scores'] ?? []), $aspect);
                }
            }
        }

        NilaiFormatif::where('admin_book_id', $adminBookId)
            ->where('semester', $semester)
            ->get(['student_id', 'lkpd_scores', 'diskusi_scores', 'kuis_scores', 'antarteman_scores'])
            ->each(function (NilaiFormatif $row) use ($aspects, $tally, $incoming) {
                // Baris yang dikirim ulang sudah dihitung dari data kiriman —
                // jangan dihitung dua kali dengan versi lamanya.
                if (array_key_exists((string) $row->student_id, $incoming)) {
                    return;
                }

                foreach ($aspects as $aspect) {
                    $tally((array) ($row->{$aspect.'_scores'} ?? []), $aspect);
                }
            });

        $divisors = [];
        foreach ($aspects as $aspect) {
            // Pembagi = kolom terisi TERBANYAK pada aspek ini, sama untuk semua
            // santri. Kalau ada santri mengisi 3 kolom LKPD → semua dibagi 3.
            $counts[$aspect] = $counts[$aspect] === [] ? [0] : $counts[$aspect];
            $divisors[$aspect] = max(1, (int) max($counts[$aspect]));
        }

        return $divisors;
    }

    /**
     * Simpan baris-baris Penilaian Asesmen Formatif (dipakai store & autosave).
     * Pembagi per aspek, sama untuk semua santri (lihat formatifDivisors).
     * Mengembalikan saved_rows untuk respons JSON autosave.
     */
    protected function saveFormatifRows(array $book, array $formatifData): array
    {
        $aspects = ['lkpd', 'diskusi', 'kuis', 'antarteman'];
        $savedRows = [];

        $divisors = $this->formatifDivisors(
            $book['adminBook']->id,
            $book['adminBook']->semester,
            $formatifData
        );

        foreach ($formatifData as $studentId => $data) {
            if (! is_array($data)) {
                continue;
            }

            $columns = [];
            $averages = [];

            foreach ($aspects as $aspect) {
                $raw = $data[$aspect.'_scores'] ?? null;
                $scores = is_array($raw)
                    ? array_values(array_filter(array_map(
                        fn ($v) => is_numeric($v) ? (float) $v : null,
                        $raw
                    ), fn ($v) => $v !== null))
                    : [];

                // Kompatibilitas format lama (skor tunggal per aspek).
                if (empty($scores) && is_numeric($data['skor_'.$aspect] ?? null)) {
                    $scores = [(float) $data['skor_'.$aspect]];
                }

                // Simpan apa adanya (termasuk null = kolom belum diisi),
                // nilai hanya dari skor yang benar-benar terisi.
                $columns[$aspect] = is_array($raw) ? array_map(
                    fn ($v) => is_numeric($v) ? (float) $v : null,
                    array_values($raw)
                ) : $scores;
                // Pembagi aspek ini, sama untuk semua santri.
                $avgDiv = max(1, $divisors[$aspect]);

                $averages[$aspect] = count($scores) > 0
                    ? round(array_sum($scores) / $avgDiv, 2)
                    : null;
            }

            $filled = array_values(array_filter($averages, fn ($v) => $v !== null));
            $computedNrFinal = count($filled) > 0 ? round(array_sum($filled) / count($filled), 2) : null;
            $manualNrFinal = is_numeric($data['nr_final'] ?? null)
                ? round((float) $data['nr_final'], 2)
                : null;
            $nrFinal = $manualNrFinal ?? $computedNrFinal;

            NilaiFormatif::updateOrCreate(
                [
                    'admin_book_id' => $book['adminBook']->id,
                    'student_id' => $studentId,
                    'semester' => $book['adminBook']->semester,
                ],
                [
                    'academic_year_id' => $book['adminBook']->academic_year_id,
                    'skor_lkpd' => $averages['lkpd'],
                    'skor_diskusi' => $averages['diskusi'],
                    'skor_kuis' => $averages['kuis'],
                    'skor_antarteman' => $averages['antarteman'],
                    'lkpd_scores' => $this->isEmptyColumnList($columns['lkpd']) ? null : $columns['lkpd'],
                    'diskusi_scores' => $this->isEmptyColumnList($columns['diskusi']) ? null : $columns['diskusi'],
                    'kuis_scores' => $this->isEmptyColumnList($columns['kuis']) ? null : $columns['kuis'],
                    'antarteman_scores' => $this->isEmptyColumnList($columns['antarteman']) ? null : $columns['antarteman'],
                    'nr_final' => $nrFinal,
                    'nr_final_manual' => $manualNrFinal !== null,
                    'ket' => $data['ket'] ?? null,
                ]
            );

            // Sinkronkan S6 (rata-rata formatif) ke NilaiSumatif + hitung ulang
            // RS/RSA/NR. Nilai kosong ikut dikosongkan agar penghapusan formatif
            // tidak menyisakan S6 lama.
            app(SumatifHarianService::class)->upsertSumatif(
                $book['adminBook'],
                (string) $studentId,
                ['s6' => $nrFinal],
            );

            $savedRows[] = [
                'student_id' => (string) $studentId,
                'nr_final' => $nrFinal,
                'skor_lkpd' => $averages['lkpd'],
                'skor_diskusi' => $averages['diskusi'],
                'skor_kuis' => $averages['kuis'],
                'skor_antarteman' => $averages['antarteman'],
            ];
        }

        return $savedRows;
    }

    /**
     * Kelola kolom Penilaian Asesmen Formatif (label sub-kolom per aspek) — ala Nilai Sumatif.
     */
    public function wizard4Columns(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $validated = $request->validate([
            'columns' => 'required|array',
            'columns.lkpd' => 'array|max:12',
            'columns.lkpd.*' => 'nullable|string|max:20',
            'columns.diskusi' => 'array|max:12',
            'columns.diskusi.*' => 'nullable|string|max:20',
            'columns.kuis' => 'array|max:12',
            'columns.kuis.*' => 'nullable|string|max:20',
            'columns.antarteman' => 'array|max:12',
            'columns.antarteman.*' => 'nullable|string|max:20',
        ]);

        $clean = [];
        foreach (['lkpd', 'diskusi', 'kuis', 'antarteman'] as $aspect) {
            $vals = array_values(array_map(
                fn ($v) => trim((string) $v),
                $validated['columns'][$aspect] ?? []
            ));

            // Penomoran otomatis: label kosong/angka dinomori ulang berurutan; label custom dipertahankan.
            $seq = 0;
            $clean[$aspect] = array_map(function ($v) use (&$seq) {
                if ($v === '' || ctype_digit($v)) {
                    $seq++;

                    return (string) $seq;
                }

                return $v;
            }, $vals);

            if (empty($clean[$aspect])) {
                $clean[$aspect] = ['1', '2', '3', '4'];
            }
        }

        $book['adminBook']->update(['formatif_columns' => $clean]);

        return response()->json(['success' => true, 'columns' => $clean, 'message' => 'Kolom formatif disimpan.']);
    }

    public function wizard5(Request $request, string $userId, string $adminBookId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);
        $schoolId = $request->attributes->get('schoolContextId');

        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $book['adminBook']->study_group_id)
            ->where('academic_year_id', $book['adminBook']->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book['adminBook']->study_group_id)->get();

        $penghargaanMap = PenghargaanAkademik::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get()
            ->keyBy('student_id');

        $isArsip = $this->isBookArsip($book['adminBook']);
        $studentOrder = StudentOrder::resolveFor($request, $book['adminBook']->studyGroup?->school_id);
        $canManageStudentOrder = self::canManageStudentOrder($userId);
        $nilaiRounding = NilaiRounding::forSchool($book['adminBook']->school_id);

        return view('nilai-guru.wizard5', compact('userId', 'book', 'books', 'students', 'penghargaanMap', 'isArsip', 'studentOrder', 'canManageStudentOrder', 'nilaiRounding'));
    }

    public function wizard5Store(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $request->validate([
            'penghargaan' => 'required|array',
            'penghargaan.*.jujur' => 'nullable|integer|min:0|max:100',
            'penghargaan.*.disiplin' => 'nullable|integer|min:0|max:100',
            'penghargaan.*.peduli' => 'nullable|integer|min:0|max:100',
            'penghargaan.*.adab' => 'nullable|integer|min:0|max:100',
            'penghargaan.*.kehadiran' => 'nullable|integer|min:0|max:100',
            'penghargaan.*.keaktifan' => 'nullable|integer|min:0|max:100',
            'penghargaan.*.nr_final' => 'nullable|numeric|min:0|max:100',
        ]);

        $this->catatCadanganSebelum($book['adminBook']);

        foreach ($request->penghargaan as $studentId => $data) {
            $scores = collect(['jujur', 'disiplin', 'peduli', 'adab', 'kehadiran', 'keaktifan'])
                ->map(fn ($k) => $data[$k] ?? null)
                ->filter(fn ($v) => is_numeric($v))
                ->values()
                ->toArray();
            $computedNrFinal = count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : null;
            $manualNrFinal = is_numeric($data['nr_final'] ?? null)
                ? round((float) $data['nr_final'], 2)
                : null;
            $nrFinal = $manualNrFinal ?? $computedNrFinal;

            PenghargaanAkademik::updateOrCreate(
                [
                    'admin_book_id' => $book['adminBook']->id,
                    'student_id' => $studentId,
                    'semester' => $book['adminBook']->semester,
                ],
                [
                    'academic_year_id' => $book['adminBook']->academic_year_id,
                    'jujur' => $data['jujur'] ?? null,
                    'disiplin' => $data['disiplin'] ?? null,
                    'peduli' => $data['peduli'] ?? null,
                    'adab' => $data['adab'] ?? null,
                    'kehadiran' => $data['kehadiran'] ?? null,
                    'keaktifan' => $data['keaktifan'] ?? null,
                    'nr_final' => $nrFinal,
                    'nr_final_manual' => $manualNrFinal !== null,
                    'ket' => $data['ket'] ?? null,
                ]
            );
        }

        $this->catatCadanganSesudah($book['adminBook']);
        $this->autoPublishBook($book['adminBook']);

        return redirect()->back()->with('success', 'Penghargaan Akademik berhasil disimpan.');
    }

    // ══════════════════════════════════════════════════════════════════
    // WIZARD 6 — CATATAN GURU
    // ══════════════════════════════════════════════════════════════════

    public function wizard6(Request $request, string $userId, string $adminBookId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);
        $schoolId = $request->attributes->get('schoolContextId');

        $books = $this->dedupeBooks(
            $this->applyTeacherBookScope(
                TeacherAdminBook::with(['subject', 'studyGroup'])
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
                false,
                $guruId
            )->orderBy('semester')->get()
        );

        $catatan = AdminCatatanGuru::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->orderBy('note_date', 'desc')
            ->get();

        $isArsip = $this->isBookArsip($book['adminBook']);
        return view('nilai-guru.wizard6', compact('userId', 'book', 'books', 'catatan', 'isArsip'));
    }

    public function wizard6Store(Request $request, string $userId, string $adminBookId)
    {
        $request->validate([
            'note_date' => 'required|date',
            'student_note' => 'nullable|string',
            'learning_note' => 'nullable|string',
        ]);

        $book = $this->loadAdminBook($userId, $adminBookId, true);

        AdminCatatanGuru::updateOrCreate(
            [
                'admin_book_id' => $book['adminBook']->id,
                'semester' => $book['adminBook']->semester,
                'note_date' => $request->note_date,
            ],
            [
                'academic_year_id' => $book['adminBook']->academic_year_id,
                'student_note' => $request->student_note ?? null,
                'learning_note' => $request->learning_note ?? null,
            ]
        );

        return redirect()->back()->with('success', 'Catatan Guru berhasil disimpan.');
    }

    // ══════════════════════════════════════════════════════════════════
    // AUTO-SAVE — debounced per-cell AJAX save
    // ══════════════════════════════════════════════════════════════════

    public function autoSave(Request $request, string $userId, string $adminBookId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);

        $shouldAutoPublish = $book['adminBook']->auto_publish
            && in_array($request->input('type'), ['sumatif', 'formatif', 'penghargaan'], true);
        $saved = false;

        $semester = $book['adminBook']->semester;
        $academicYearId = $book['adminBook']->academic_year_id;
        $data = $request->all();

        Log::info('autoSave called', [
            'type' => $request->input('type'),
            'sumatif' => $data['sumatif'] ?? null,
        ]);

        // Cadangan "sebelum" dicatat lebih dulu: autosave adalah jalur tulis
        // utama, dan sel yang tidak dikirim akan ditulis kosong.
        $this->catatCadanganSebelum($book['adminBook']);

        try {
            switch ($request->input('type')) {
                case 'tahfidz':
                    return $this->autoSaveTahfidz($request, $book);

                case 'formatif':
                    $savedRows = $this->saveFormatifRows($book, $this->orderedFormatifInput($request));
                    $saved = $savedRows !== [];

                    return response()->json([
                        'saved' => true,
                        'skipped' => false,
                        'saved_rows' => $savedRows,
                    ]);

                case 'sumatif':
                    $service = app(SumatifHarianService::class);
                    $savedRows = [];
                    // Baris yang sengaja dilewati karena melanggar aturan Nilai Murni.
                    $ditolak = [];
                    // Pengecualian: Tahfidz, Hadits, dan Bahasa Inggris kelas 1–3 SD.
                    $murniOptional = NilaiMurniRule::optionalForAdminBook($book['adminBook']);
                    // Kolom Jumlah Hafalan hanya berlaku untuk mapel Hadits.
                    $isHadits = HaditsSubject::isForBook($book['adminBook']);
                    // RSA & NR Murni terkunci per sekolah (lihat wizard3Store).
                    $turunanLocked = NilaiTurunanLock::forSchool($book['adminBook']->school_id);

                    foreach ($data['sumatif'] ?? [] as $sid => $flds) {
                        $existingRow = NilaiSumatif::where('admin_book_id', $book['adminBook']->id)
                            ->where('student_id', $sid)
                            ->where('semester', $book['adminBook']->semester)
                            ->first();

                        $hasAny = collect($flds)->filter(fn ($v) => ! is_array($v) && $v !== '' && is_numeric(trim((string) $v)))->isNotEmpty()
                            || collect($flds['sh'] ?? [])->filter(fn ($v) => $v !== '' && is_numeric($v))->isNotEmpty();

                        // Baris yang sudah ada tetap diproses walau semua isian
                        // dikosongkan, agar penghapusan benar-benar tersimpan.
                        if (! $hasAny && ! $existingRow) {
                            continue;
                        }

                        $input = [
                            'ket' => $flds['ket'] ?? null,
                        ];

                        // Nilai murni, nilai akhir STS/SAS, dan fallback kolom
                        // legacy hanya diubah bila memang dikirim form. Key
                        // yang tidak ada = jangan diubah.
                        foreach (['sts_murni', 'sts', 'sas_murni', 'sas', 'raport_sts', 's1', 's2', 's3', 's4', 's5', 's6'] as $field) {
                            if (array_key_exists($field, $flds)) {
                                $input[$field] = $flds[$field];
                            }
                        }

                        // Aturan: Nilai Murni STS/SAS wajib ada sebelum kolom STS/SAS
                        // terisi. "Ada" berarti dikirim form ATAU sudah tersimpan —
                        // kalau hanya nilai lama yang dihitung, menghapus satu sel
                        // Murni tidak lagi menggagalkan seluruh simpanan.
                        $hasSts = isset($flds['sts']) && $flds['sts'] !== '' && $flds['sts'] !== null;
                        $hasSas = isset($flds['sas']) && $flds['sas'] !== '' && $flds['sas'] !== null;

                        foreach ((array) ($flds['sts_components'] ?? []) as $value) {
                            if ($value !== '' && $value !== null) {
                                $hasSts = true;
                                break;
                            }
                        }
                        foreach ((array) ($flds['sas_components'] ?? []) as $value) {
                            if ($value !== '' && $value !== null) {
                                $hasSas = true;
                                break;
                            }
                        }

                        $hasStsMurni = (isset($flds['sts_murni']) && $flds['sts_murni'] !== '' && $flds['sts_murni'] !== null)
                            || ($existingRow?->sts_murni !== null);
                        $hasSasMurni = (isset($flds['sas_murni']) && $flds['sas_murni'] !== '' && $flds['sas_murni'] !== null)
                            || ($existingRow?->sas_murni !== null);

                        // Satu baris yang melanggar tidak boleh membatalkan baris
                        // lain: lewati baris ini, simpan sisanya, lalu laporkan.
                        if (! $murniOptional && (($hasSts && ! $hasStsMurni) || ($hasSas && ! $hasSasMurni))) {
                            $ditolak[] = [
                                'student_id' => (string) $sid,
                                'message' => ($hasSts && ! $hasStsMurni)
                                    ? 'Nilai Murni STS kosong — isi dulu kolom N. Murni STS.'
                                    : 'Nilai Murni SAS kosong — isi dulu kolom N. Murni SAS.',
                            ];

                            continue;
                        }

                        if (array_key_exists('sh', $flds) && is_array($flds['sh'])) {
                            $input['sh'] = $flds['sh'];
                        }

                        // Komponen STS/SAS (Praktik, Tulis, …) menentukan nilai
                        // akhir STS/SAS lewat bobotnya — wajib ikut tersimpan.
                        foreach (['sts_components', 'sas_components'] as $key) {
                            if (array_key_exists($key, $flds) && is_array($flds[$key])) {
                                $input[$key] = $flds[$key];
                            }
                        }


                        // NR Murni manual (boleh dikosongkan → kembali otomatis).
                        // Angka yang hanya dikirim balik sama persis dengan hasil
                        // hitungan server bukan koreksi guru: halaman lama ikut
                        // mengirim angka otomatis, dan tanpa aturan ini semua
                        // baris terkunci sebagai manual sehingga tidak pernah
                        // dihitung ulang ketika nilai lain berubah.
                        if (! $turunanLocked && array_key_exists('nr_murni', $flds)) {
                            $kirimMurni = $this->nilaiManualSaja($flds['nr_murni'], $existingRow?->nr_murni, $existingRow?->nr_murni_manual);
                            if ($kirimMurni !== null || $existingRow?->nr_murni_manual) {
                                $input['nr_murni'] = $kirimMurni;
                            }
                        }

                        // NR Final manual (boleh dikosongkan → kembali otomatis).
                        if (array_key_exists('nr_final', $flds)) {
                            $kirimFinal = $this->nilaiManualSaja($flds['nr_final'], $existingRow?->nr_final, $existingRow?->nr_final_manual);
                            if ($kirimFinal !== null || $existingRow?->nr_final_manual) {
                                $input['nr_final'] = $kirimFinal;
                            }
                        }

                        // Jumlah hafalan — hanya untuk mapel Hadits.
                        if ($isHadits && array_key_exists('jumlah_hafalan', $flds)) {
                            $input['jumlah_hafalan'] = $flds['jumlah_hafalan'];
                        }

                        // Pertahankan S6 otomatis (rata-rata formatif) agar tidak terhapus saat autosave SH.
                        $formatifRow = NilaiFormatif::where('admin_book_id', $book['adminBook']->id)
                            ->where('student_id', $sid)
                            ->where('semester', $book['adminBook']->semester)
                            ->first();
                        $s6Keep = ($formatifRow && $formatifRow->nr_final !== null)
                            ? (float) $formatifRow->nr_final
                            : ($existingRow?->s6 !== null ? (float) $existingRow->s6 : null);

                        if ($s6Keep !== null) {
                            $input['s6'] = $s6Keep;
                            if (isset($input['sh']) && is_array($input['sh'])) {
                                $input['sh']['s6'] = $s6Keep;
                            }
                        }

                        $row = $service->upsertSumatif($book['adminBook'], (string) $sid, $input);

                        $savedRows[] = [
                            'student_id' => (string) $sid,
                            'rs' => $row->rs !== null ? (float) $row->rs : null,
                            'sts' => $row->sts !== null ? (float) $row->sts : null,
                            'sas' => $row->sas !== null ? (float) $row->sas : null,
                            'rsa' => $row->rsa !== null ? (float) $row->rsa : null,
                            'nr_murni' => $row->nr_murni !== null ? (float) $row->nr_murni : null,
                            'raport_sts' => $row->raport_sts !== null ? (float) $row->raport_sts : null,
                            'nr_final' => $row->nr_final !== null ? (float) $row->nr_final : null,
                        ];
                    }

                    // Semua baris ditolak: laporkan sebagai gagal agar guru tahu
                    // tidak ada yang tersimpan, bukan diam-diam "berhasil".
                    if (empty($savedRows) && ! empty($ditolak)) {
                        return response()->json([
                            'saved' => false,
                            'skipped' => true,
                            'rejected' => $ditolak,
                            'message' => $ditolak[0]['message'],
                        ], 422);
                    }

                    if (empty($savedRows)) {
                        return response()->json(['saved' => true, 'skipped' => true]);
                    }

                    $saved = true;

                    return response()->json([
                        'saved' => true,
                        'saved_rows' => $savedRows,
                        // Sebagian baris tersimpan; sisanya perlu diisi murninya.
                        'rejected' => $ditolak,
                    ]);

                case 'formatif':
                    $savedRows = [];
                    foreach ($data['formatif'] ?? [] as $sid => $flds) {
                        $hasAny = collect($flds)->filter(fn ($v) => $v !== '' && is_numeric(trim((string) $v)))->isNotEmpty();
                        if (! $hasAny) {
                            continue;
                        }

                        // NR Final = rata-rata skor yang terisi
                        $scores = collect(['skor_lkpd', 'skor_diskusi', 'skor_kuis', 'skor_antarteman'])
                            ->map(fn ($k) => $flds[$k] ?? null)
                            ->filter(fn ($v) => is_numeric($v))
                            ->values()
                            ->toArray();
                        $nrFinal = count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : null;

                        NilaiFormatif::updateOrCreate(
                            ['admin_book_id' => $book['adminBook']->id, 'student_id' => $sid, 'semester' => $semester],
                            [
                                'academic_year_id' => $academicYearId,
                                'skor_lkpd' => $flds['skor_lkpd'] ?? null,
                                'skor_diskusi' => $flds['skor_diskusi'] ?? null,
                                'skor_kuis' => $flds['skor_kuis'] ?? null,
                                'skor_antarteman' => $flds['skor_antarteman'] ?? null,
                                'nr_final' => $nrFinal,
                                'ket' => $flds['ket'] ?? null,
                            ]
                        );
                        $savedRows[] = ['student_id' => $sid, 'nr_final' => $nrFinal];
                    }
                    if (empty($savedRows)) {
                        return response()->json(['saved' => true, 'skipped' => true]);
                    }

                    $saved = true;

                    return response()->json(['saved' => true, 'saved_rows' => $savedRows]);

                case 'penghargaan':
                    $savedRows = [];
                    foreach ($data['penghargaan'] ?? [] as $sid => $flds) {
                        $existing = PenghargaanAkademik::where('admin_book_id', $book['adminBook']->id)
                            ->where('student_id', $sid)
                            ->where('semester', $semester)
                            ->first();

                        $hasAny = collect($flds)->filter(fn ($v) => $v !== '' && is_numeric(trim((string) $v)))->isNotEmpty();

                        // Baris lama tetap diproses walau semua nilai dikosongkan.
                        if (! $hasAny && ! $existing) {
                            continue;
                        }

                        // NR Final = rata-rata komponen yang terisi, kecuali
                        // guru mengetik angka manual.
                        $scores = collect(['jujur', 'disiplin', 'peduli', 'adab', 'kehadiran', 'keaktifan'])
                            ->map(fn ($k) => $flds[$k] ?? null)
                            ->filter(fn ($v) => is_numeric($v))
                            ->values()
                            ->toArray();
                        $computedNrFinal = count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : null;
                        $manualNrFinal = is_numeric($flds['nr_final'] ?? null)
                            ? round((float) $flds['nr_final'], 2)
                            : null;
                        $nrFinal = $manualNrFinal ?? $computedNrFinal;

                        PenghargaanAkademik::updateOrCreate(
                            ['admin_book_id' => $book['adminBook']->id, 'student_id' => $sid, 'semester' => $semester],
                            [
                                'academic_year_id' => $academicYearId,
                                'jujur' => $flds['jujur'] ?? null,
                                'disiplin' => $flds['disiplin'] ?? null,
                                'peduli' => $flds['peduli'] ?? null,
                                'adab' => $flds['adab'] ?? null,
                                'kehadiran' => $flds['kehadiran'] ?? null,
                                'keaktifan' => $flds['keaktifan'] ?? null,
                                'nr_final' => $nrFinal,
                                'nr_final_manual' => $manualNrFinal !== null,
                                'ket' => $flds['ket'] ?? null,
                            ]
                        );
                        $savedRows[] = ['student_id' => $sid, 'nr_final' => $nrFinal];
                    }
                    if (empty($savedRows)) {
                        return response()->json(['saved' => true, 'skipped' => true]);
                    }

                    $saved = true;

                    return response()->json(['saved' => true, 'saved_rows' => $savedRows]);

                default:
                    return response()->json(['saved' => false, 'error' => 'Unknown type'], 400);
            }
        } finally {
            if ($saved) {
                $this->catatCadanganSesudah($book['adminBook']);
            }

            if ($saved && $shouldAutoPublish) {
                $this->autoPublishBook($book['adminBook']);
            }
        }
    }

    /**
     * Nilai yang perlu dianggap koreksi manual dari isian form.
     *
     * Mengembalikan null bila isian bukan koreksi guru: dikirim kosong
     * (kembali otomatis), atau sama persis dengan angka yang tersimpan —
     * angka itu hanya dikirim balik oleh halaman, baik yang sudah manual
     * maupun yang masih hasil hitungan otomatis.
     */
    private function nilaiManualSaja(mixed $dikirim, mixed $tersimpan, mixed $tersimpanManual): mixed
    {
        $teks = trim((string) ($dikirim ?? ''));

        if ($teks === '' || ! is_numeric($teks)) {
            return null;
        }

        if ($tersimpan !== null && is_numeric($tersimpan)
            && abs((float) $teks - (float) $tersimpan) < 0.005) {
            // Sudah manual: kiriman ulang yang sama tetap dipertahankan.
            return $tersimpanManual ? $teks : null;
        }

        return $teks;
    }

    // ══════════════════════════════════════════════════════════════════
    // CADANGAN NILAI
    // ══════════════════════════════════════════════════════════════════

    /**
     * Daftar cadangan isi buku nilai. Baca saja: pengampu dan koordinator
     * rumpun (lewat ?guru=) boleh melihat, seperti halaman wizard.
     */
    public function backups(Request $request, string $userId, string $adminBookId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);

        // ── Filter ────────────────────────────────────────────────────
        // Tanggal edit (YYYY-MM-DD), jenis cadangan, dan kata kunci nama guru
        // pembuat. Semua opsional; kosong berarti semua cadangan.
        $filterTanggal = $this->tanggalValid($request->query('tanggal'));
        $filterJenis = (string) $request->query('jenis', '');
        $filterCari = trim((string) $request->query('cari', ''));

        $jenisTersedia = [
            'sebelum-perubahan' => 'Sebelum perubahan',
            'setelah-perubahan' => 'Setelah perubahan',
            'sebelum-pulihkan' => 'Sebelum pulihkan',
            'setelah-pulihkan' => 'Setelah pulihkan',
        ];

        $query = NilaiBookBackup::with('creator:id,name')
            ->where('admin_book_id', $book['adminBook']->id)
            ->when($filterTanggal, fn ($q) => $q->whereDate('created_at', $filterTanggal))
            ->when(isset($jenisTersedia[$filterJenis]), fn ($q) => $q->where('source', $filterJenis))
            ->when($filterCari !== '', fn ($q) => $q->whereHas(
                'creator',
                fn ($c) => $c->where('name', 'like', '%'.$filterCari.'%')
            ));

        // Daftar tanggal yang punya cadangan — untuk pilihan filter cepat.
        $tanggalTersedia = NilaiBookBackup::where('admin_book_id', $book['adminBook']->id)
            ->selectRaw('DATE(created_at) as tgl')
            ->groupBy('tgl')
            ->orderByDesc('tgl')
            ->pluck('tgl')
            ->filter()
            ->values();

        $backups = (clone $query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        // Cadangan sebelum & sesudah satu simpanan adalah keadaan yang sama —
        // isi "setelah" simpanan ke-N sama dengan isi "sebelum" simpanan ke-N+1.
        // Menampilkan keduanya menggandakan daftar, jadi hanya fase "sesudah"
        // (atau "sebelum" bila simpanan terakhir belum punya pasangan) yang
        // ditampilkan, lalu dikelompokkan per hari dan per sesi edit.
        $perHari = $this->kelompokkanCadangan($backups);

        // Jumlah seluruh cadangan (tanpa filter) agar guru tahu ada berapa.
        $totalCadangan = NilaiBookBackup::where('admin_book_id', $book['adminBook']->id)->count();

        return view('nilai-guru.cadangan', [
            'userId' => $userId,
            'book' => $book['adminBook'],
            'backups' => $backups,
            'perHari' => $perHari,
            'totalCadangan' => $totalCadangan,
            'filterTanggal' => $filterTanggal,
            'filterJenis' => isset($jenisTersedia[$filterJenis]) ? $filterJenis : '',
            'filterCari' => $filterCari,
            'jenisTersedia' => $jenisTersedia,
            'tanggalTersedia' => $tanggalTersedia,
            'guruKoordinator' => $guruId,
            'isArsip' => $this->isBookArsip($book['adminBook']),
        ]);
    }

    /** Tanggal query string yang sah, atau null bila kosong/tidak valid. */
    private function tanggalValid(mixed $nilai): ?string
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $nilai));

        return checkdate($m, $d, $y) ? $nilai : null;
    }

    /**
     * Kelompokkan cadangan per hari, lalu per sesi edit di dalam hari itu.
     *
     * Satu sesi edit = simpanan yang jaraknya tidak lebih dari 15 menit dari
     * simpanan sebelumnya. Pada tiap sesi dihitung berapa santri yang
     * nilainya berubah dibandingkan simpanan sebelumnya, supaya guru melihat
     * "sesi ini mengubah 5 santri" tanpa membuka satu per satu.
     *
     * @param  \Illuminate\Support\Collection<int, NilaiBookBackup>  $backups  terurut terbaru dulu
     * @return array<int, array{tanggal: string, label: string, sesi: array<int, array{awal: \Carbon\Carbon, akhir: \Carbon\Carbon, durasi: string, backups: array<int, NilaiBookBackup>, diubah: ?int, oleh: array<int, string>}>}>
     */
    private function kelompokkanCadangan($backups): array
    {
        $urutLama = $backups->sortBy(fn ($b) => $b->created_at?->getTimestamp() ?? 0)->values();

        // Santri yang nilainya berbeda antara cadangan ini dan sebelumnya.
        $perubahan = [];
        $sebelumnya = null;
        foreach ($urutLama as $backup) {
            $perubahan[$backup->id] = $sebelumnya === null
                ? null
                : $this->hitungSantriBerubah($sebelumnya, $backup);
            $sebelumnya = $backup;
        }

        $perHari = [];
        $sesi = null;

        foreach ($urutLama as $backup) {
            $waktu = $backup->created_at;

            if (! $waktu) {
                continue;
            }

            $tanggal = $waktu->format('Y-m-d');

            if ($sesi === null || $sesi['tanggal'] !== $tanggal
                || $waktu->diffInMinutes($sesi['akhir']) > 15) {
                if ($sesi !== null) {
                    $perHari[$sesi['tanggal']]['sesi'][] = $this->ringkasSesi($sesi);
                }

                $sesi = [
                    'tanggal' => $tanggal,
                    'awal' => $waktu->copy(),
                    'akhir' => $waktu->copy(),
                    'backups' => [],
                    'diubah' => null,
                    'oleh' => [],
                ];
            }

            $sesi['akhir'] = $waktu->copy();
            $sesi['backups'][] = $backup;

            if (($perubahan[$backup->id] ?? null) !== null) {
                $sesi['diubah'] = (int) ($sesi['diubah'] ?? 0) + $perubahan[$backup->id];
            }

            $nama = $backup->creator?->name;
            if ($nama && ! in_array($nama, $sesi['oleh'], true)) {
                $sesi['oleh'][] = $nama;
            }

            $perHari[$tanggal] ??= ['tanggal' => $tanggal, 'label' => $waktu->locale('id')->translatedFormat('l, d F Y'), 'sesi' => []];
        }

        if ($sesi !== null) {
            $perHari[$sesi['tanggal']]['sesi'][] = $this->ringkasSesi($sesi);
        }

        // Terbaru dulu, begitu pula sesi di dalamnya.
        krsort($perHari);

        foreach ($perHari as &$hari) {
            usort($hari['sesi'], fn ($a, $b) => $b['akhir']->getTimestamp() <=> $a['akhir']->getTimestamp());
            $hari['jumlah_simpan'] = array_sum(array_map(fn ($s) => count($s['backups']), $hari['sesi']));
        }
        unset($hari);

        return array_values($perHari);
    }

    /**
     * @param  array<string, mixed>  $sesi
     * @return array<string, mixed>
     */
    private function ringkasSesi(array $sesi): array
    {
        $menit = $sesi['awal']->diffInMinutes($sesi['akhir']);

        return [
            'awal' => $sesi['awal'],
            'akhir' => $sesi['akhir'],
            'menit' => (int) $menit,
            'backups' => array_reverse($sesi['backups']),
            'diubah' => $sesi['diubah'],
            'oleh' => $sesi['oleh'],
        ];
    }

    /**
     * Jumlah santri yang nilai sumatifnya berbeda antara dua cadangan.
     * Hanya sumatif: formatif dan tahfidz adalah pelengkap yang jarang dipakai
     * untuk menilai kehilangan, dan membandingkan semuanya memperlambat daftar.
     */
    private function hitungSantriBerubah(NilaiBookBackup $lama, NilaiBookBackup $baru): int
    {
        $a = collect($lama->payloadArray()['sumatif'])->keyBy('student_id');
        $b = collect($baru->payloadArray()['sumatif'])->keyBy('student_id');

        $kolom = ['rs', 'sts', 'sts_murni', 'sas', 'sas_murni', 'nr_final', 'sumatif_harian'];

        $berubah = 0;

        foreach ($b->keys()->merge($a->keys())->unique() as $id) {
            $ra = $a->get($id, []);
            $rb = $b->get($id, []);

            foreach ($kolom as $k) {
                if (json_encode($ra[$k] ?? null) !== json_encode($rb[$k] ?? null)) {
                    $berubah++;

                    continue 2;
                }
            }
        }

        return $berubah;
    }

    /**
     * Preview isi satu cadangan, disandingkan dengan nilai yang tersimpan
     * sekarang. Tujuannya agar guru tahu cadangan mana yang benar-benar
     * mengembalikan nilai yang hilang, bukan menebak dari jumlah baris.
     *
     * Baca saja: tidak mengubah apa pun.
     */
    public function previewBackup(Request $request, string $userId, string $adminBookId, string $backupId)
    {
        $guruId = $this->guruKoordinator($request);
        $this->assertBolehBacaBuku($userId, $guruId);
        $book = $this->loadAdminBook($userId, $adminBookId, false, $guruId);

        $backup = NilaiBookBackup::where('admin_book_id', $book['adminBook']->id)->findOrFail($backupId);

        // Nilai sekarang — sumber pembanding.
        $sekarang = NilaiSumatif::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get()
            ->keyBy('student_id');

        $formatifSekarang = NilaiFormatif::where('admin_book_id', $book['adminBook']->id)
            ->where('semester', $book['adminBook']->semester)
            ->get()
            ->keyBy('student_id');

        $payload = $backup->payloadArray();
        $cadanganSumatif = collect($payload['sumatif'])->keyBy('student_id');
        $cadanganFormatif = collect($payload['formatif'])->keyBy('student_id');
        $cadanganTahfidz = collect($payload['tahfidz']['scores'] ?? [])->keyBy('student_id');

        // Kolom pembanding ditentukan dari APA YANG TERISI di buku ini, bukan
        // daftar tetap: kolom standar yang pernah diisi, kolom Sumatif Harian
        // dinamis, komponen STS/SAS, penilaian formatif, dan tahfidz.
        $kolom = $this->kolomPembanding(
            $book['adminBook'],
            $payload,
            $sekarang->values(),
            $formatifSekarang->values(),
            $cadanganTahfidz->isNotEmpty(),
        );

        // Siswa diambil dari rombel buku, ditambah siswa yang hanya muncul di
        // salah satu sisi agar baris yang hilang tetap terlihat.
        $siswaRombel = StudentClassHistory::with('student')
            ->where('study_group_id', $book['adminBook']->study_group_id)
            ->where('academic_year_id', $book['adminBook']->academic_year_id)
            ->where('is_active', true)
            ->orderedByStudentOfGroup($book['adminBook']->study_group_id)
            ->get()
            ->pluck('student')
            ->filter()
            ->keyBy('id');

        $idsLain = $cadanganSumatif->keys()
            ->merge($sekarang->keys())
            ->unique()
            ->reject(fn ($id) => $siswaRombel->has($id));

        $namaLain = \App\Models\Student::withoutGlobalScope('school_context')
            ->whereIn('id', $idsLain->all())
            ->pluck('name', 'id');

        $baris = [];
        $ringkasan = ['beda' => 0, 'cadangan_lebih_lengkap' => 0, 'sekarang_lebih_lengkap' => 0, 'hilang' => 0];

        $bandingkan = function (string $id, string $nama) use (&$baris, &$ringkasan, $kolom, $cadanganSumatif, $sekarang, $cadanganFormatif, $formatifSekarang, $cadanganTahfidz) {
            $baris[] = $this->bandingkanBaris(
                $id,
                $nama,
                [
                    'sumatif' => $cadanganSumatif->get($id),
                    'formatif' => $cadanganFormatif->get($id),
                    'tahfidz' => $cadanganTahfidz->get($id),
                ],
                [
                    'sumatif' => $sekarang->get($id),
                    'formatif' => $formatifSekarang->get($id),
                    'tahfidz' => null,
                ],
                $kolom,
                $ringkasan
            );
        };

        foreach ($siswaRombel as $id => $siswa) {
            $bandingkan((string) $id, $siswa->name);
        }

        foreach ($idsLain as $id) {
            $bandingkan((string) $id, $namaLain[$id] ?? 'Siswa tidak dikenal');
        }

        // Perubahan bobot/kolom juga menentukan arti nilai, jadi ikut diringkas.
        $configBeda = [];
        foreach (['nr_final_weight_rs', 'nr_final_weight_sts', 'nr_final_weight_sas', 'sumatif_columns', 'sts_columns', 'sas_columns'] as $field) {
            $lama = $payload['config'][$field] ?? null;
            $baru = $book['adminBook']->{$field} ?? null;
            if (json_encode($lama) !== json_encode($baru)) {
                $configBeda[] = $field;
            }
        }

        return view('nilai-guru.cadangan-preview', [
            'userId' => $userId,
            'book' => $book['adminBook'],
            'backup' => $backup,
            'baris' => $baris,
            'kolom' => $kolom,
            'ringkasan' => $ringkasan,
            'configBeda' => $configBeda,
            'guruKoordinator' => $guruId,
            'isArsip' => $this->isBookArsip($book['adminBook']),
            'jumlahFormatifCadangan' => $cadanganFormatif->count(),
            'jumlahFormatifSekarang' => $formatifSekarang->count(),
        ]);
    }

    /**
     * Susun daftar kolom pembanding dari isi buku, bukan daftar tetap.
     *
     * Kolom hanya ditampilkan bila ada angka di cadangan ATAU di data
     * sekarang. Dengan begitu buku tahfidz menampilkan Ziyadah/Rabt/Tikrar,
     * buku dengan Sumatif Harian menampilkan tiap tugasnya, dan buku yang
     * hanya memakai STS tidak diberi kolom SAS kosong.
     *
     * @param  \Illuminate\Support\Collection<int, mixed>  $sumatifSekarang
     * @param  \Illuminate\Support\Collection<int, mixed>  $formatifSekarang
     * @return array<string, array{label: string, grup: string}>
     */
    private function kolomPembanding(TeacherAdminBook $book, array $payload, $sumatifSekarang, $formatifSekarang, bool $adaTahfidzCadangan): array
    {
        $sumatifCadangan = $payload['sumatif'] ?? [];
        $formatifCadangan = $payload['formatif'] ?? [];
        $config = $payload['config'] ?? [];

        // Semua baris dari kedua sisi, untuk menebak kolom mana yang terpakai.
        $semuaSumatif = collect($sumatifCadangan)->concat($sumatifSekarang);
        $semuaFormatif = collect($formatifCadangan)->concat($formatifSekarang);

        $adaIsi = function (string $field) use ($semuaSumatif): bool {
            return $semuaSumatif->contains(function ($row) use ($field) {
                $nilai = is_array($row) ? ($row[$field] ?? null) : ($row->{$field} ?? null);

                return is_numeric($nilai) && (float) $nilai > 0;
            });
        };

        $adaIsiFormatif = function (string $field) use ($semuaFormatif): bool {
            return $semuaFormatif->contains(function ($row) use ($field) {
                $nilai = is_array($row) ? ($row[$field] ?? null) : ($row->{$field} ?? null);

                return is_numeric($nilai) && (float) $nilai > 0;
            });
        };

        // Kolom dinamis dari JSON: cukup satu siswa yang punya angka.
        $adaDiJson = function (string $field) use ($semuaSumatif): bool {
            return $semuaSumatif->contains(function ($row) use ($field) {
                $json = is_array($row) ? ($row[$field] ?? null) : ($row->{$field} ?? null);
                if (is_string($json)) {
                    $json = json_decode($json, true);
                }

                return is_array($json) && collect($json)->contains(fn ($v) => is_numeric($v) && (float) $v > 0);
            });
        };

        $kolom = [];
        $tambah = function (string $field, string $label, string $grup, ?string $sub = null, ?string $bobot = null) use (&$kolom) {
            $kolom[$field] = ['label' => $label, 'grup' => $grup, 'sub' => $sub, 'bobot' => $bobot];
        };

        // 1. Sumatif Harian: kolom S1–S6 dan kolom tambahan SESUAI definisi
        //    buku ini (kolom yang sudah dihapus tidak ikut), ditambah kolom
        //    dinamis yang masih menyimpan nilai di cadangan.
        $definisiHarian = [];
        foreach ((array) ($config['sumatif_columns'] ?? []) as $def) {
            $id = is_array($def) ? ($def['id'] ?? null) : null;
            if ($id) {
                $definisiHarian[$id] = is_array($def) && ! empty($def['label']) ? $def['label'] : strtoupper($id);
            }
        }

        // Buku lama tanpa definisi kolom memakai S1–S6. Bila buku SUDAH punya
        // definisi, hanya kolom yang didefinisikan (atau masih menyimpan nilai
        // di cadangan) yang ditampilkan — sama dengan tabel isiannya.
        $didefinisikan = $definisiHarian !== [];
        $kolomHarian = [];
        foreach (['s1', 's2', 's3', 's4', 's5', 's6'] as $i => $field) {
            if (! $didefinisikan || isset($definisiHarian[$field]) || $adaIsi($field)) {
                $kolomHarian[$field] = $definisiHarian[$field] ?? 'Sumatif '.($i + 1);
            }
        }
        foreach ($definisiHarian as $id => $label) {
            if (! isset($kolomHarian[$id])) {
                $kolomHarian[$id] = $label;
            }
        }

        foreach ($kolomHarian as $id => $label) {
            $adaAngkaDiJson = $adaDiJson('sumatif_harian') || $adaDiJson($id);

            // S1–S6 selalu tampil untuk buku tanpa definisi kolom, seperti di
            // tabel isian, walaupun nilainya masih kosong.
            if ($adaIsi($id) || $adaAngkaDiJson || ! $didefinisikan) {
                $tambah($id, $label, 'Sumatif Harian');
            }
        }

        // Kolom tambahan yang hanya ada di JSON cadangan (definisinya sudah
        // berubah) tetap ditampilkan agar nilai lamanya bisa dilihat.
        foreach ($definisiHarian as $id => $label) {
            if (! isset($kolom[$id]) && ! isset($kolomHarian[$id]) && $adaDiJson('sumatif_harian')) {
                $tambah('sh.'.$id, $label, 'Sumatif Harian');
            }
        }

        // RS (rata-rata Sumatif Harian) dengan bobotnya.
        $tambah('rs', 'RS', 'Sumatif Harian', $this->persen($config['nr_final_weight_rs'] ?? null));

        // 2. STS & SAS: Nilai Murni dan nilai akhir, mengikuti tabel isian.
        foreach (['sts' => 'STS', 'sas' => 'SAS'] as $prefix => $label) {
            $bobot = $this->persen($config['nr_final_weight_'.$prefix] ?? null);

            $tambah($prefix.'_murni', 'Nilai Murni', $label, null, $bobot);
            foreach ((array) ($config[$prefix.'_columns'] ?? []) as $def) {
                $id = is_array($def) ? ($def['id'] ?? null) : null;
                if ($id) {
                    $tambah($prefix.'_components.'.$id, is_array($def) && ! empty($def['label']) ? $def['label'] : $id, $label, null, $bobot);
                }
            }
            if ($adaIsi($prefix) || $adaDiJson($prefix.'_components')) {
                $tambah($prefix, $label, $label, null, $bobot);
            }
        }

        // 3. Nilai turunan, sama dengan kolom di tabel isian nilai.
        foreach ([
            'rsa' => ['RSA', ''],
            'nr_murni' => ['NR Murni', ''],
            'raport_sts' => ['Raport STS', ''],
            'nr_final' => ['NR Final', ''],
        ] as $field => [$label, $grup]) {
            if ($adaIsi($field)) {
                $tambah($field, $label, $grup);
            }
        }

        // 4. Penilaian formatif — hanya bila buku ini memakai formatif.
        $formatifDef = [
            'skor_lkpd' => 'LKPD',
            'skor_diskusi' => 'Diskusi',
            'skor_kuis' => 'Kuis',
            'skor_antarteman' => 'Antarteman',
        ];
        foreach ($formatifDef as $field => $label) {
            if ($adaIsiFormatif($field)) {
                $tambah('fmt.'.$field, $label, 'Formatif');
            }
        }
        if ($adaIsiFormatif('nr_final')) {
            $tambah('fmt.nr_final', 'NR Formatif', 'Formatif');
        }

        // 5. Tahfidz: buku halaqah menyimpan nilai di tabel tersendiri.
        if ($adaTahfidzCadangan) {
            foreach (['npt' => 'NPT', 'ziyadah' => 'Ziyadah', 'rabt' => 'Rabt', 'tikrar' => 'Tikrar', 'sts' => 'STS Tahfidz', 'sas' => 'SAS Tahfidz'] as $field => $label) {
                $tambah('thf.'.$field, $label, 'Tahfidz');
            }
            $tambah('thf.nr_final', 'NR Tahfidz', 'Tahfidz');
        }

        // Cadangan kosong dan buku belum pernah diisi: tetap tampilkan kolom
        // inti agar tabel tidak kehilangan arti.
        if ($kolom === []) {
            $tambah('nr_final', 'NR Final', '');
        }

        return $kolom;
    }

    /** Bobot persen untuk label kolom, mis. "50%". */
    private function persen(mixed $nilai): ?string
    {
        if ($nilai === null || $nilai === '' || ! is_numeric($nilai)) {
            return null;
        }

        $n = (float) $nilai;

        return rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',').'%';
    }

    /**
     * Ambil satu angka dari baris yang bentuknya berbeda-beda:
     * model Eloquent, array cadangan, atau JSON kolom dinamis.
     */
    private function ambilNilai(mixed $row, string $field): mixed
    {
        if ($row === null) {
            return null;
        }

        // Kolom dinamis: "sh.tugas1", "sts_components.k1", "fmt.skor_lkpd".
        if (str_contains($field, '.')) {
            [$awalan, $kunci] = explode('.', $field, 2);

            [$sumber, $kolomJson] = match ($awalan) {
                'sh' => ['sumatif', 'sumatif_harian'],
                'sts_components' => ['sumatif', 'sts_components'],
                'sas_components' => ['sumatif', 'sas_components'],
                'fmt' => ['formatif', $kunci],
                'thf' => ['tahfidz', $kunci],
                default => [null, null],
            };

            if ($sumber === null) {
                return null;
            }

            // Formatif & tahfidz memakai kolom langsung, bukan JSON.
            if (in_array($awalan, ['fmt', 'thf'], true)) {
                return is_array($row) ? ($row[$kolomJson] ?? null) : ($row->{$kolomJson} ?? null);
            }

            $json = is_array($row) ? ($row[$kolomJson] ?? null) : ($row->{$kolomJson} ?? null);
            if (is_string($json)) {
                $json = json_decode($json, true);
            }

            return is_array($json) ? ($json[$kunci] ?? null) : null;
        }

        return is_array($row) ? ($row[$field] ?? null) : ($row->{$field} ?? null);
    }

    /**
     * Bandingkan satu siswa: nilai di cadangan vs nilai sekarang.
     *
     * @param  array{sumatif: mixed, formatif: mixed, tahfidz: mixed}  $cadangan
     * @param  array{sumatif: mixed, formatif: mixed, tahfidz: mixed}  $sekarang
     * @param  array<string, array{label: string, grup: string}>  $kolom
     * @param  array<string, int>  $ringkasan
     */
    private function bandingkanBaris(string $studentId, ?string $nama, array $cadangan, array $sekarang, array $kolom, array &$ringkasan): array
    {
        $sel = [];
        $adaBeda = false;
        $cadanganKosongSekarangAda = false;
        $cadanganAdaSekarangKosong = false;

        // Awalan field menentukan sumber datanya.
        $sumber = fn (string $field) => match (true) {
            str_starts_with($field, 'fmt.') => 'formatif',
            str_starts_with($field, 'thf.') => 'tahfidz',
            default => 'sumatif',
        };

        foreach ($kolom as $field => $meta) {
            $grupSumber = $sumber($field);
            $nilaiCadangan = $this->angkaOrNull($this->ambilNilai($cadangan[$grupSumber] ?? null, $field));
            $nilaiSekarang = $this->angkaOrNull($this->ambilNilai($sekarang[$grupSumber] ?? null, $field));

            $status = 'sama';
            if ($nilaiCadangan !== $nilaiSekarang) {
                $adaBeda = true;
                $status = ($nilaiCadangan === null) ? 'cadangan-kosong' : 'beda';

                if ($nilaiCadangan === null && $nilaiSekarang !== null) {
                    $cadanganKosongSekarangAda = true;
                }
                if ($nilaiCadangan !== null && $nilaiSekarang === null) {
                    $cadanganAdaSekarangKosong = true;
                }
            }

            $sel[$field] = [
                'label' => $meta['label'] ?? $field,
                'grup' => $meta['grup'] ?? '',
                'sub' => $meta['sub'] ?? null,
                'bobot' => $meta['bobot'] ?? null,
                'cadangan' => $nilaiCadangan,
                'sekarang' => $nilaiSekarang,
                'status' => $status,
            ];
        }

        $kondisi = 'sama';
        if ($cadanganAdaSekarangKosong) {
            // Cadangan menyelamatkan nilai yang sekarang hilang — inilah yang dicari guru.
            $kondisi = 'memulihkan';
            $ringkasan['hilang']++;
        } elseif ($cadanganKosongSekarangAda) {
            $kondisi = 'cadangan-kosong';
            $ringkasan['sekarang_lebih_lengkap']++;
        } elseif ($adaBeda) {
            $kondisi = 'beda';
            $ringkasan['cadangan_lebih_lengkap']++;
        }

        if ($adaBeda) {
            $ringkasan['beda']++;
        }

        return [
            'student_id' => $studentId,
            'nama' => $nama ?? 'Siswa tidak dikenal',
            'sel' => $sel,
            'kondisi' => $kondisi,
            'ada_beda' => $adaBeda,
        ];
    }

    /** Nilai numerik dari payload (string "90.00") atau model, atau null. */
    private function angkaOrNull(mixed $nilai): ?float
    {
        if ($nilai === null || $nilai === '' || ! is_numeric($nilai)) {
            return null;
        }

        return (float) $nilai;
    }

    /**
     * Pulihkan isi buku dari cadangan. Hanya pengampu buku yang boleh —
     * koordinator rumpun hanya membaca.
     */
    public function restoreBackup(Request $request, string $userId, string $adminBookId, string $backupId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);
        $backup = NilaiBookBackup::where('admin_book_id', $book['adminBook']->id)->findOrFail($backupId);

        try {
            $result = app(NilaiBookBackupService::class)->restore($book['adminBook'], $backup);

            Log::info('Nilai buku dipulihkan dari cadangan', [
                'admin_book_id' => $book['adminBook']->id,
                'backup_id' => $backup->id,
                'backup_created_at' => optional($backup->created_at)->toIso8601String(),
                'user_id' => auth()->id(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Nilai book restore failed', [
                'admin_book_id' => $book['adminBook']->id,
                'backup_id' => $backupId,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', TransaksiKunci::pesanGagal($e, 'memulihkan cadangan nilai'));
        }

        return redirect()->route('user.schools.guru-mapel.cadangan', [
            'userId' => $userId,
            'adminBookId' => $book['adminBook']->id,
        ])->with('success', sprintf(
            'Cadangan dipulihkan: %d baris sumatif, %d baris formatif, %d baris tahfidz.',
            $result['sumatif'],
            $result['formatif'],
            $result['tahfidz'],
        ));
    }

    /**
     * Pulihkan nilai SANTRI TERPILIH dari cadangan. Santri lain tidak
     * disentuh, sehingga guru bisa memulihkan satu anak tanpa menimpa
     * pekerjaan yang sudah benar pada anak lain. Hanya pengampu buku.
     */
    public function restoreBackupStudents(Request $request, string $userId, string $adminBookId, string $backupId)
    {
        $book = $this->loadAdminBook($userId, $adminBookId, true);
        $backup = NilaiBookBackup::where('admin_book_id', $book['adminBook']->id)->findOrFail($backupId);

        $studentIds = array_values(array_filter((array) $request->input('student_ids', []), fn ($v) => is_string($v) && $v !== ''));

        if ($studentIds === []) {
            return back()->with('error', 'Pilih minimal satu santri yang ingin dipulihkan.');
        }

        try {
            $result = app(NilaiBookBackupService::class)
                ->restoreStudents($book['adminBook'], $backup, $studentIds);

            Log::info('Nilai buku dipulihkan per santri', [
                'admin_book_id' => $book['adminBook']->id,
                'backup_id' => $backup->id,
                'student_ids' => $studentIds,
                'result' => $result,
                'user_id' => auth()->id(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Nilai book partial restore failed', [
                'admin_book_id' => $book['adminBook']->id,
                'backup_id' => $backupId,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', TransaksiKunci::pesanGagal($e, 'memulihkan nilai santri terpilih'));
        }

        $pesan = sprintf(
            '%d santri dipulihkan: %d baris sumatif, %d baris formatif, %d baris tahfidz.',
            count($studentIds) - ($result['dilewati'] ?? 0),
            $result['sumatif'],
            $result['formatif'],
            $result['tahfidz'],
        );

        if (! empty($result['dikosongkan'])) {
            $pesan .= sprintf(' %d baris dikosongkan karena pada cadangan tersebut nilainya kosong.', $result['dikosongkan']);
        }

        if (! empty($result['dilewati'])) {
            $pesan .= sprintf(' %d santri dilewati karena tidak ada di cadangan ini.', $result['dilewati']);
        }

        return redirect()->route('user.schools.guru-mapel.cadangan.preview', [
            'userId' => $userId,
            'adminBookId' => $book['adminBook']->id,
            'backupId' => $backup->id,
        ])->with('success', $pesan);
    }

    private function catatLogPulihkan(TeacherAdminBook $book, NilaiBookBackup $backup): void
    {
        Log::info('Nilai buku dipulihkan dari cadangan', [
            'admin_book_id' => $book->id,
            'backup_id' => $backup->id,
            'backup_created_at' => optional($backup->created_at)->toIso8601String(),
            'user_id' => auth()->id(),
        ]);
    }

    /** Cadangan isi buku sesaat sebelum nilai diubah. */
    private function catatCadanganSebelum(TeacherAdminBook $book): void
    {
        $this->catatCadangan($book, 'sebelum-perubahan');
    }

    /** Cadangan isi buku sesudah nilai diubah. */
    private function catatCadanganSesudah(TeacherAdminBook $book): void
    {
        $this->catatCadangan($book->fresh(), 'setelah-perubahan');
    }

    /**
     * Kegagalan membuat cadangan tidak boleh menggagalkan penyimpanan nilai,
     * tetapi dicatat agar bisa ditelusuri.
     */
    private function catatCadangan(TeacherAdminBook $book, string $source): void
    {
        try {
            app(NilaiBookBackupService::class)->storeIfChanged($book, $source);
        } catch (\Throwable $e) {
            Log::warning('Cadangan nilai gagal dibuat', [
                'admin_book_id' => $book->id,
                'source' => $source,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ══════════════════════════════════════════════════════════════════
    // HELPER — load admin book
    // ══════════════════════════════════════════════════════════════════

    /**
     * Konteks rencana pembelajaran untuk satu buku administrasi:
     * ATP/TP, PROSEM (distribusi pekan), RPM, dan pekan efektif.
     * Semua dari sumber data yang sama (Kalender → Pekan Efektif → ATP → PROSEM → RPM).
     *
     * @return array<string, mixed>
     */
    private function planContextForBook(TeacherAdminBook $adminBook): array
    {
        $semester = $adminBook->semester === 'genap' ? 'genap' : 'ganjil';
        $gradeLevelId = $adminBook->studyGroup?->grade_level_id;

        $atp = AlurTujuanPembelajaran::query()
            ->where('school_id', $adminBook->school_id)
            ->where('academic_year_id', $adminBook->academic_year_id)
            ->where('semester', $semester)
            ->where('subject_id', $adminBook->subject_id)
            ->when($gradeLevelId, fn ($q) => $q->where('grade_level_id', $gradeLevelId), fn ($q) => $q->whereNull('grade_level_id'))
            ->first();

        $tps = collect();

        if ($atp) {
            $tps = $atp->items()->with('tujuanPembelajaran')->get()
                ->map->tujuanPembelajaran->filter()->values();
        }

        if ($tps->isEmpty()) {
            $tps = TujuanPembelajaran::query()
                ->active()
                ->bySchool($adminBook->school_id)
                ->byAcademicYear($adminBook->academic_year_id)
                ->bySemester($semester)
                ->where('subject_id', $adminBook->subject_id)
                ->when($gradeLevelId, function ($q) use ($gradeLevelId) {
                    $q->where(function ($q2) use ($gradeLevelId) {
                        $q2->where('grade_level_id', $gradeLevelId)->orWhereNull('grade_level_id');
                    });
                })
                ->orderBy('urutan')
                ->orderBy('kode_tp')
                ->get();
        }

        $prosem = Prosem::query()
            ->where('school_id', $adminBook->school_id)
            ->where('academic_year_id', $adminBook->academic_year_id)
            ->where('semester', $semester)
            ->where('subject_id', $adminBook->subject_id)
            ->when($gradeLevelId, fn ($q) => $q->where('grade_level_id', $gradeLevelId), fn ($q) => $q->whereNull('grade_level_id'))
            ->first();

        $prosemItems = $prosem
            ? $prosem->items()->with('tujuanPembelajaran:id,kode_tp,deskripsi')->orderBy('urutan')->get()
            : collect();

        // Pekan efektif (hari efektif > 0) — untuk saran pekan berdasarkan tanggal.
        $semesterInt = $semester === 'genap' ? 2 : 1;
        $weeks = PekanEfektif::query()
            ->bySchool($adminBook->school_id)
            ->byAcademicYear($adminBook->academic_year_id)
            ->bySemester($semesterInt)
            ->where('jumlah_hari', '>', 0)
            ->orderBy('minggu_ke')
            ->get(['minggu_ke', 'tanggal_mulai', 'tanggal_selesai', 'jenis', 'jumlah_hari']);

        $rpmOptions = PerangkatPembelajaran::query()
            ->where('school_id', $adminBook->school_id)
            ->where('academic_year_id', $adminBook->academic_year_id)
            ->where('semester', $semester)
            ->where('subject_id', $adminBook->subject_id)
            ->when($gradeLevelId, function ($q) use ($gradeLevelId) {
                $q->where(function ($q2) use ($gradeLevelId) {
                    $q2->where('grade_level_id', $gradeLevelId)->orWhereNull('grade_level_id');
                });
            })
            ->orderBy('judul')
            ->get(['id', 'judul', 'tipe', 'teacher_id']);

        return compact('atp', 'tps', 'prosem', 'prosemItems', 'weeks', 'rpmOptions');
    }

    /**
     * Scope buku untuk guru: buku sendiri + buku KONTEKS tempat ia mengajar
     * (co-teacher) — kebijakan satu buku per mapel+rombel+TA+semester.
     *
     * Tidak ada bypass jabatan: Waka/Kepala yang membuka Menu Guru tetap
     * melihat buku yang ia ampu saja.
     */
    /**
     * Batas buku untuk Menu Guru.
     *
     * `$includeArchive` dipakai saat guru membuka buku TA/semester lampau
     * lewat tautan arsip: filter TA aktif dilewati, tetapi lingkup
     * kepemilikan (SK atau jejak guru di buku) tetap berlaku.
     */
    private function applyTeacherBookScope($query, bool $includeArchive = false, ?string $teacherId = null)
    {
        // Menu Guru selalu lingkup pribadi: hanya buku yang mapel + rombelnya
        // tercantum di SK penugasan aktif guru itu. Jabatan (koordinator,
        // waka, KSP, TU) TIDAK membuka buku guru lain di sini — koordinator
        // memakai halaman Buku Nilai Koordinator yang terpisah.
        // `$teacherId` hanya diisi saat koordinator membaca buku guru rumpunnya;
        // hak tulis tetap diperiksa canManageBook() atas nama pengguna login.
        $query = $query->forTeacherWorkspace($teacherId ?: auth()->id());

        // Menu Guru hanya menampilkan buku periode aktif. Tanpa filter ini,
        // buku TA/semester lampau (mis. Genap 2025/2026) ikut tampil dan
        // terbuka kosong karena riwayat kelasnya sudah tidak aktif.
        if (! $includeArchive && ($activeYearId = AcademicYear::where('is_active', true)->value('id'))) {
            $query->where('academic_year_id', $activeYearId);
        }

        return $query;
    }

    /**
     * Siapa yang boleh MENGUBAH isi buku:
     *  - guru yang tercatat sebagai pemilik buku (`teacher_id`), atau
     *  - guru yang masih punya penugasan mengajar aktif pada konteks buku.
     *
     * Kepemilikan (`teacher_id`) berlaku tanpa syarat SK: buku yang tercatat
     * atas nama guru tetap bisa ia isi walau SK-nya berubah atau dicabut,
     * supaya nilai yang belum lengkap tidak terkunci permanen.
     *
     * Pimpinan TIDAK termasuk: mereka hanya membaca.
     */
    /**
     * Departemen Tahfidz boleh mengisi buku nilai tahfidz lintas sekolah.
     *
     * Dibatasi pada buku yang mapelnya bertanda tahfidz; buku mapel umum
     * tetap hanya boleh diubah guru pengampunya.
     */
    private static function departmentTahfidzMayWrite(TeacherAdminBook $book, $user): bool
    {
        if (! $user) {
            return false;
        }

        $access = app(TahfidzAccess::class);

        if (! $access->isDepartment($user) || $access->isSuperAdmin($user)) {
            return false;
        }

        return app(TahfidzSubjectResolver::class)->isTahfidz($book->subject);
    }

    private static function canManageBook(TeacherAdminBook $book, $user): bool
    {
        if (! $user) {
            return false;
        }

        if ((string) $book->teacher_id === (string) $user->id) {
            return true;
        }

        return \App\Models\TeachingAssignment::query()
            ->where('teacher_id', $user->id)
            ->where('subject_id', $book->subject_id)
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('status', 'active')
            ->exists();
    }

    /** Satu konteks = satu buku (dedupe tampilan bila data lama duplikat). */
    private function dedupeBooks($books)
    {
        return $books
            ->unique(fn ($b) => $b->subject_id.'|'.$b->study_group_id.'|'.$b->academic_year_id.'|'.$b->semester)
            ->values();
    }

    private function bookHasAnyNilai(TeacherAdminBook $book): bool
    {
        return NilaiSumatif::where('admin_book_id', $book->id)->exists()
            || NilaiFormatif::where('admin_book_id', $book->id)->exists()
            || PenghargaanAkademik::where('admin_book_id', $book->id)->exists();
    }

    /**
     * Publikasikan buku otomatis bila mode auto_publish aktif.
     */
    private function autoPublishBook(TeacherAdminBook $book): void
    {
        if (! $book->auto_publish) {
            return;
        }

        $wasPublished = $book->published_at !== null;

        if (! $wasPublished) {
            $book->forceFill([
                'published_at' => now(),
                'published_by' => auth()->id(),
            ])->save();
        }

        try {
            $notifier = app(NilaiPublishNotificationService::class);

            if ($wasPublished) {
                $notifier->notifyBookUpdated($book);
            } else {
                $notifier->notifyBookPublished($book);
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi perubahan nilai gagal: '.$e->getMessage(), [
                'admin_book_id' => $book->id,
            ]);
        }
    }

    private function loadAdminBook(string $userId, string $adminBookId, bool $forWrite = false, ?string $teacherId = null, bool $allowLegerRead = false): array
    {
        $schoolId = request()->attributes->get('schoolContextId');

        // Koordinator boleh MEMBACA buku guru rumpunnya lewat parameter `guru`.
        if ($teacherId && (string) $teacherId !== (string) auth()->id()) {
            $boleh = app(CoordinatorGradebookService::class)
                ->coordinatorMayViewBooks(auth()->user(), $teacherId, $schoolId);

            abort_unless($boleh, 403, 'Buku nilai ini bukan bagian dari rumpun yang Anda koordinasikan.');
        } else {
            $teacherId = null;
        }

        // Cast integer adminBookId
        $bookId = is_numeric($adminBookId) ? (int) $adminBookId : $adminBookId;

        // Buku harus berada dalam lingkup penugasan guru ini — jabatan tidak
        // membuka akses ke buku guru lain di Menu Guru.
        //
        // Saat membaca, arsip (TA lampau) ikut dibuka supaya guru bisa
        // melihat nilai yang pernah ia isi. Saat menulis, arsip sengaja
        // dibiarkan lolos scope lalu ditolak penjaga "buku tahun ajaran lalu
        // bersifat arsip" di bawah, agar pesannya jelas bukan "tidak ada".
        $adminBook = $this->applyTeacherBookScope(
            TeacherAdminBook::with(['subject', 'studyGroup', 'studyGroup.gradeLevel', 'academicYear', 'teacher'])
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId)),
            ! $forWrite,
            $teacherId
        )
            ->where('id', $bookId)
            ->first();

        // Buku TA lampau tidak cocok dengan scope penugasan aktif (penugasan
        // tahun itu sudah tidak berlaku), padahal tab Buku Nilai Lampau
        // menautkannya untuk dibaca. Saat membaca, patokannya kepemilikan
        // guru + mapel/rombel pada TA buku ini. Saat menulis tetap 404 agar
        // tidak ada jalur ubah ke arsip.
        if (! $adminBook && ! $forWrite && ! $teacherId) {
            $adminBook = TeacherAdminBook::with(['subject', 'studyGroup', 'studyGroup.gradeLevel', 'academicYear', 'teacher'])
                ->where('teacher_id', auth()->id())
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('academic_year_id', '!=', AcademicYear::where('is_active', true)->value('id'))
                ->where('id', $bookId)
                ->first();
        }

        // Export Buku Nilai untuk wali/TU/waka/kepsek membaca seluruh mapel
        // dalam rombel, termasuk buku milik guru lain (lewat hak baca leger).
        // Jangan longgarkan scope wizard biasa: hanya jalur ini yang memakai
        // izin leger, dan buku harus benar-benar berada di rombel yang boleh
        // dibaca pengguna.
        if (! $adminBook && ! $forWrite && $allowLegerRead) {
            $adminBook = TeacherAdminBook::with(['subject', 'studyGroup', 'studyGroup.gradeLevel', 'academicYear', 'teacher'])
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('id', $bookId)
                ->first();

            if ($adminBook
                && NilaiKelasController::legerAccessFor($userId, $adminBook->studyGroup) === 'none') {
                $adminBook = null;
            }
        }

        $departmentBook = false;
        // Akses lintas guru Departemen terbatas pada presensi dan nilai
        // halaqah aktif. Jangan gunakan pengecualian ini untuk tab umum.
        if (! $adminBook && ! $teacherId && app(TahfidzAccess::class)->isDepartment(auth()->user())
            && (request()->routeIs('user.schools.guru-mapel.w1', 'user.schools.guru-mapel.w1.store',
                'user.schools.guru-mapel.w3', 'user.schools.guru-mapel.w3.store')
                || (request()->routeIs('user.schools.guru-mapel.autosave') && request('type') === 'tahfidz'))) {
            $year = app(AcademicPeriodService::class)->activeAcademicYear();
            abort_unless($year, 403);
            $adminBook = TeacherAdminBook::with(['subject', 'studyGroup.gradeLevel', 'academicYear', 'teacher'])
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('academic_year_id', $year->id)->where('semester', $year->semester)
                ->where('is_active', true)->findOrFail($bookId);
            $departmentBook = true;
            $groupId = request($forWrite ? 'tahfidz_group_id' : 'group_id');
            abort_unless(self::departmentTahfidzMayWrite($adminBook, auth()->user())
                && is_string($groupId) && $groupId !== ''
                && $this->classHalaqahQuery($adminBook)->whereKey($groupId)->exists(), 403);
        }

        abort_if(! $adminBook, 404);

        // Hak tulis: hanya pemilik buku / guru yang masih memegang konteks.
        // Pimpinan boleh membuka (karena scope di atas) tetapi tidak mengubah.
        // Departemen Tahfidz dikecualikan untuk buku mapel tahfidz saja.
        if ($forWrite && ! self::canManageBook($adminBook, auth()->user())
            && ! self::departmentTahfidzMayWrite($adminBook, auth()->user())) {
            abort(403, 'Buku nilai ini hanya dapat diubah oleh guru pengampunya.');
        }

        if ($forWrite && $adminBook->isLocked()) {
            abort(403, 'Buku nilai sudah dikunci final — hubungi tim kurikulum untuk membuka.');
        }

        // Kebijakan: buku tahun ajaran lampau bersifat arsip permanen
        // (santri sudah naik kelas); guru/kelas berikutnya memakai buku baru.
        // Buku tetap dapat diubah bila TA-nya TA aktif ATAU TA operasional
        // (TA terbaru yang memiliki penugasan mengajar aktif di sekolah tsb).
        if ($forWrite) {
            $activeYearId = AcademicYear::where('is_active', true)->value('id');
            $bookYearId = (string) $adminBook->academic_year_id;

            $operationalYearId = TeachingAssignment::query()
                ->where('school_id', $adminBook->school_id)
                ->where('status', 'active')
                ->join('academic_years as ay', 'ay.id', '=', 'teaching_assignments.academic_year_id')
                ->orderByDesc('ay.start_date')
                ->value('teaching_assignments.academic_year_id');

            $writable = ($activeYearId && $bookYearId === (string) $activeYearId)
                || ($operationalYearId && $bookYearId === (string) $operationalYearId);

            if (! $writable) {
                abort(403, 'Buku tahun ajaran lalu bersifat arsip — data tidak dapat diubah.');
            }
        }

        return [
            'departmentBook' => $departmentBook,
            'adminBook' => $adminBook,
            'userId' => $userId,
        ];
    }

    /**
     * Apakah buku ini memakai format penilaian tahfidz?
     *
     * Satu penentu untuk w1/w3/w4 dan halaman pemilih wizard, supaya
     * seluruh buku bertanda `penilaian_format = tahfidz` memakai kolom
     * Ziyadah/Rabt/Tikrar/STS/SAS di semua satuan pendidikan.
     */
    private function isTahfidzBook(TeacherAdminBook $book): bool
    {
        return app(TahfidzSubjectResolver::class)->isTahfidz($book->subject);
    }

    /** Cocokkan seluruh kartu sekaligus. Hanya halaqah yang sudah diizinkan yang mendapat tautan. */
    private function linkTahfidzBooks(Collection $rows, Collection $books, ?AcademicYear $year, ?string $semester): Collection
    {
        if (! $year || $rows->isEmpty()) {
            return $rows;
        }

        if (app(TahfidzAccess::class)->isDepartment(auth()->user())) {
            $books = $books->concat(TeacherAdminBook::query()
                ->whereIn('school_id', $rows->pluck('group.school_id')->unique())
                ->whereIn('subject_id', $rows->pluck('book.subject_id')->unique())
                ->where('academic_year_id', $year->id)->where('semester', $semester)
                ->where('is_active', true)->orderBy('id')->get())->unique('id');
        }

        $bySubject = $books->groupBy('subject_id');
        $classesByGroup = TahfidzGroupMember::query()
            ->join('student_class_histories as h', 'h.student_id', '=', 'tahfidz_group_members.student_id')
            ->whereIn('tahfidz_group_id', $rows->pluck('group.id')->unique())
            ->where('tahfidz_group_members.academic_year_id', $year->id)
            ->whereIn('tahfidz_group_members.status', TahfidzGradebookService::ACTIVE_MEMBER_STATUSES)
            ->where('h.academic_year_id', $year->id)->where('h.is_active', true)
            ->join('study_groups as sg', 'sg.id', '=', 'h.study_group_id')
            ->toBase()->distinct()->get(['tahfidz_group_id', 'sg.id', 'sg.name', 'sg.school_id'])
            ->groupBy('tahfidz_group_id');

        $personal = ! app(TahfidzAccess::class)->canViewAllSchools(auth()->user());

        return $rows->map(function ($row) use ($bySubject, $classesByGroup, $personal) {
            $group = $row['group'];
            $classes = $classesByGroup->get($group->id, collect())->where('school_id', $group->school_id);
            $row['memberClasses'] = $classes->sortBy('name', SORT_NATURAL)->values();
            $classesForBook = $classes->pluck('id')->push($group->study_group_id)->filter()->unique();
            $candidates = $bySubject->get($row['book']->subject_id, collect())->where('school_id', $group->school_id);
            $matches = $candidates->whereIn('study_group_id', $classesForBook);
            // Halaqah per tingkat dapat berisi nol anggota dari rombel buku guru.
            if ($personal && $matches->isEmpty() && $group->grade_level_id) {
                $matches = $candidates->where('studyGroup.grade_level_id', $group->grade_level_id);
            }
            $row['adminBooks'] = $matches->values();

            return $row;
        });
    }

    private function tahfidzRoster(TeacherAdminBook $book): Collection
    {
        return StudentClassHistory::query()
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('is_active', true)
            ->get(['student_id', 'study_group_id'])->keyBy('student_id');
    }

    // Buku dapat mewakili halaqah satu tingkat meski tidak ada anggota
    // dari rombel buku. Pilihan ini hanya untuk pengampu yang ditugaskan.
    private function classHalaqahQuery(TeacherAdminBook $book, bool $includeGrade = false)
    {
        $roster = StudentClassHistory::query()->select('student_id')
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('is_active', true);

        return TahfidzGroup::query()
            ->where('school_id', $book->school_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('study_group_id', $book->study_group_id)
                ->when($includeGrade && $book->studyGroup?->grade_level_id,
                    fn ($q) => $q->orWhere('grade_level_id', $book->studyGroup->grade_level_id))
                ->orWhereHas('members', fn ($m) => $m->whereIn('student_id', $roster)
                    ->where('academic_year_id', $book->academic_year_id)
                    ->whereIn('status', TahfidzGradebookService::ACTIVE_MEMBER_STATUSES)));
    }

    private function classHasHalaqah(TeacherAdminBook $book): bool
    {
        return $this->classHalaqahQuery($book)->exists();
    }

    private function tahfidzHalaqahForBook(TeacherAdminBook $book, ?string $teacherId = null): Collection
    {
        $teacherId ??= auth()->id();
        $personal = $teacherId !== auth()->id() || ! app(TahfidzAccess::class)->canViewAllSchools(auth()->user());
        $query = $this->classHalaqahQuery($book, $personal);
        if ($personal) {
            $query->where(fn ($q) => $q->where('teacher_id', $teacherId)
                ->orWhereHas('teachers', fn ($t) => $t->where('user_id', $teacherId)->where('is_active', true)));
        }

        return $query->withCount(['members' => fn ($q) => $q
            ->where('academic_year_id', $book->academic_year_id)
            ->whereIn('status', TahfidzGradebookService::ACTIVE_MEMBER_STATUSES)])
            ->orderBy('name')->orderBy('id')->get()
            ->map(fn ($group) => ['group' => $group, 'member_count' => $group->members_count]);
    }

    private function selectedTahfidzGroup(Collection $candidates, mixed $id): ?TahfidzGroup
    {
        abort_unless($id === null || is_string($id), 422);
        if (! $id) {
            return $candidates->first()['group'] ?? null;
        }

        $group = $candidates->pluck('group')->firstWhere('id', '===', $id);
        abort_unless($group, 403, 'Halaqah tidak tersedia untuk buku ini.');

        return $group;
    }

    private function writableTahfidzGroup(TeacherAdminBook $book, ?string $id): ?TahfidzGroup
    {
        if (! $id) {
            abort_if($this->classHasHalaqah($book) || $this->tahfidzHalaqahForBook($book)->isNotEmpty(), 403, 'Pilih halaqah yang Anda ampu.');

            return null;
        }

        $group = $this->selectedTahfidzGroup($this->tahfidzHalaqahForBook($book), $id);
        abort_unless(app(TahfidzAccess::class)->canInputSetoran(auth()->user(), $group), 403);

        return $group;
    }

    /**
     * Buku nilai halaqah untuk satu halaqah + mapel tahfidz buku ini.
     * Dibuat otomatis bila belum ada, sama seperti halaman penilaian tahfidz.
     */
    private function tahfidzGradebookFor(TeacherAdminBook $book, TahfidzGroup $group): ?TahfidzGradebook
    {
        $service = app(TahfidzGradebookService::class);
        $service->ensureBooks($group, (string) $group->academic_year_id, $book->semester);

        return TahfidzGradebook::query()
            ->where('tahfidz_group_id', $group->id)
            ->where('subject_id', $book->subject_id)
            ->where('academic_year_id', $group->academic_year_id)
            ->where('semester', $book->semester)
            ->first();
    }
}

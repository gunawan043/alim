<?php

namespace App\Http\Controllers\Tahfidz;

use App\Support\TransaksiKunci;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzSetoran;
use App\Models\TahfidzStudentTarget;
use App\Models\TahfidzSurahMaster;
use App\Services\QuranPositionService;
use App\Services\TahfidzAccess;
use App\Services\TahfidzProgressService;
use App\Services\TahfidzSetoranTarget;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Input setoran harian satu halaqah dalam satu layar.
 *
 * Semua santri aktif tampil sebagai baris. Guru memilih Ziyadah atau Rabt
 * per baris, mengisi materi dan nilai tikrar, lalu menyimpan sekali untuk
 * seluruh halaqah. Rabt memakai setoran_type 'robet' (data lama tetap utuh).
 */
class TahfidzSetoranBulkController extends Controller
{
    /** Setoran yang boleh dipilih per baris: kunci internal → label tampilan. */
    private const KEGIATAN = [
        'ziyadah' => 'Ziyadah',
        'robet' => 'Rabt',
    ];

    private const ROBET_STATUS = ['siap', 'belum_siap', 'perlu_diulang'];

    private const STATUS_SETORAN = ['lulus', 'ulang', 'ditunda'];

    public function __construct(
        private readonly TahfidzAccess $access,
        private readonly TahfidzProgressService $progress,
    ) {}

    public function index(Request $request, string $userId)
    {
        $groups = $this->accessibleGroups($request);

        if ($groups->isEmpty()) {
            return view('tahfidz.setoran.bulk', [
                'userId' => $userId,
                'groups' => $groups,
                'group' => null,
                'rows' => collect(),
                'surahs' => collect(),
                'date' => null,
                'search' => '',
                'kegiatan' => self::KEGIATAN,
                'santri' => null,
                'selectedRow' => null,
                'lastSetoran' => null,
                'target' => null,
                'pekanOtomatis' => null,
                'modalEdit' => null,
            ]);
        }

        $groupId = $request->input('group_id', $groups->first()->id);
        $group = $groups->firstWhere('id', $groupId) ?? $groups->first();
        $date = $this->safeDate($request->input('date'));
        $search = trim((string) $request->input('q', ''));

        $rows = $this->setoranRows($group, $date);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function ($row) use ($needle) {
                $student = $row['student'];

                return str_contains(mb_strtolower((string) $student?->name), $needle)
                    || str_contains(mb_strtolower((string) $student?->nis), $needle);
            })->values();
        }

        // Modal setoran inline di halaman setoran-harian: santri dipilih lewat
        // query dibuka_* (bkn POST) — halaman tetap di setoran-harian, tanpa
        // pindah ke halaman detail input-hafalan.
        $modalStudentId = $request->input('modal_student_id');
        $modalJenis = $request->input('modal_jenis') === 'robet' ? 'robet' : 'ziyadah';
        $selectedRow = $modalStudentId
            ? $rows->first(fn ($row) => (string) $row['student']?->id === (string) $modalStudentId)
            : null;

        $santri = $selectedRow['student'] ?? null;
        $lastSetoran = null;
        $target = null;
        $pekanOtomatis = null;
        $modalEdit = null;

        if ($santri) {
            $academicYear = AcademicYear::where('is_active', true)->first()
                ?? AcademicYear::orderByDesc('start_date')->first();

            $lastSetoran = TahfidzSetoran::query()
                ->where('student_id', $santri->id)
                ->where('tahfidz_group_id', $group->id)
                ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
                ->orderByDesc('setoran_date')
                ->orderByDesc('created_at')
                ->first();

            if ($academicYear) {
                $target = TahfidzStudentTarget::where('student_id', $santri->id)
                    ->where('tahfidz_group_id', $group->id)
                    ->where('academic_year_id', $academicYear->id)
                    ->orderByDesc('target_bulan')
                    ->first();

                $pekanOtomatis = app(TahfidzSetoranTarget::class)->pekanSetoranBaru(
                    $santri->id,
                    $group->id,
                    $academicYear->id,
                    $santri->school_id ?? $group->school_id,
                    $date,
                );
            }

            // Mode ubah inline: setoran yang dipilih lewat tombol Edit Ziyadah/Rabt
            // pada baris santri yang sama. Setoran terverifikasi manual terkunci.
            $modalEditKey = $request->input('modal_edit');
            if ($modalEditKey) {
                $ubah = TahfidzSetoran::whereKey($modalEditKey)
                    ->where('student_id', $santri->id)
                    ->first();
                if ($ubah && (! $this->isLocked($ubah))) {
                    $modalEdit = $ubah;
                    $modalJenis = $ubah->setoran_type === 'robet' ? 'robet' : 'ziyadah';
                }
            } elseif ($modalJenis === 'robet' && $selectedRow['rabt'] ?? null) {
                $modalEdit = $selectedRow['rabt'];
            } elseif ($modalJenis === 'ziyadah' && $selectedRow['ziyadah'] ?? null) {
                $modalEdit = $selectedRow['ziyadah'];
            }
        }

        return view('tahfidz.setoran.bulk', [
            'userId' => $userId,
            'groups' => $groups,
            'group' => $group,
            'rows' => $rows,
            'surahs' => TahfidzSurahMaster::orderBy('number')->get(['number', 'name_latin', 'name_arabic']),
            'date' => $date,
            'search' => $search,
            'kegiatan' => self::KEGIATAN,
            'santri' => $santri,
            'selectedRow' => $selectedRow,
            'lastSetoran' => $lastSetoran,
            'target' => $target,
            'pekanOtomatis' => $pekanOtomatis,
            'modalEdit' => $modalEdit,
            'modalJenis' => $modalJenis,
        ]);
    }

    /**
     * Tombol Ziyadah/Rabt di daftar halaqah membuka halaman input santri
     * yang sudah ada (input-hafalan). Halaman ini hanya pengalih agar satu
     * form dipakai di semua tempat, bukan dua yang harus dirawat bersama.
     */
    public function entry(Request $request, string $userId, string $studentId)
    {
        // Halaqah tidak lagi disyaratkan: guru pengganti dapat membuka form
        // input untuk santri tanpa halaqah. Bila halaqah tidak dipilih, form
        // memakai halaqah yang menaungi santri (lihat input-hafalan).
        abort_unless(
            Student::whereKey($studentId)->exists(),
            404,
            'Santri tidak ditemukan.'
        );

        $jenis = $request->input('jenis') === 'robet' ? 'robet' : 'ziyadah';

        return redirect()
            ->route('user.tahfidz.input.index', ['userId' => $userId, 'student_id' => $studentId])
            ->with('input_jenis', $jenis);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function setoranRows(TahfidzGroup $group, string $date)
    {
        $members = $this->activeMembers($group);

        $studentIds = $members->pluck('student_id')->all();

        $existingToday = TahfidzSetoran::query()
            ->whereIn('student_id', $studentIds)
            ->where('tahfidz_group_id', $group->id)
            ->whereDate('setoran_date', $date)
            ->whereIn('setoran_type', array_keys(self::KEGIATAN))
            ->get()
            ->groupBy('student_id');

        $lastByStudent = $this->lastSetoranByStudent($studentIds, $group);

        return $members->map(function ($member) use ($existingToday, $lastByStudent) {
            $studentId = $member->student_id;
            $today = $existingToday->get($studentId, collect());
            $last = $lastByStudent->get($studentId);

            $lastPosition = $last ? [
                'juz' => $last->juz,
                'surah_start_name' => $last->surah_end_name ?: $last->surah_start_name,
                'ayat_start' => $last->ayat_end ? ((int) $last->ayat_end + 1) : $last->ayat_start,
                'halaman_start' => $last->halaman_end ? ((float) $last->halaman_end + 1) : $last->halaman_start,
            ] : null;

            return [
                'student' => $member->student,
                'ziyadah' => $today->firstWhere('setoran_type', 'ziyadah'),
                'rabt' => $today->firstWhere('setoran_type', 'robet'),
                'last' => $lastPosition,
            ];
        });
    }

    private function activeMembers(TahfidzGroup $group)
    {
        return TahfidzGroupMember::with('student:id,name,nis')
            ->where('tahfidz_group_id', $group->id)
            ->where('status', 'aktif')
            ->get()
            ->filter(fn ($member) => $member->student)
            ->sortBy(fn ($member) => $member->student->name)
            ->values();
    }

    public function store(Request $request, string $userId)
    {
        // Aturan per-field hanya untuk field yang nilainya diskalakan di sini.
        // Laravel membuang kunci yang tidak punya aturan, dan menamai ulang
        // kunci bernama 'rabt' sebagai entri array di validasi wildcard. Form
        // memakai nama wire 'robet' agar entri terkirim utuh.
        $validated = $request->validate([
            'tahfidz_group_id' => 'required|exists:tahfidz_groups,id',
            'setoran_date' => 'required|date',
            'entries' => 'required|array',
            'entries.*.student_id' => 'required|exists:students,id',
            'entries.*.ziyadah.hasil_hafalan' => 'nullable|numeric|min:0|max:100',
            'entries.*.ziyadah.juz' => 'nullable|integer|min:1|max:30',
            'entries.*.ziyadah.status' => 'nullable|in:lulus,ulang,ditunda',
        ]);

        $entries = $request->input('entries', []);

        $group = TahfidzGroup::findOrFail($validated['tahfidz_group_id']);
        abort_unless($this->access->canInputSetoran($request->user(), $group), 403, 'Anda tidak berwenang mencatat setoran halaqah ini.');

        $setoranDate = $validated['setoran_date'];
        $autoVerify = (bool) config('tahfidz.auto_verify_setoran', true);
        $saved = 0;
        $touchedStudents = [];

        TransaksiKunci::jalankan(function () use ($entries, $group, $request, $setoranDate, $autoVerify, &$saved, &$touchedStudents) {
            foreach ($entries as $entry) {
                $studentId = $entry['student_id'];

                foreach (self::KEGIATAN as $type => $__label) {
                    $row = $entry[$type] ?? null;

                    if (! is_array($row)) {
                        continue;
                    }

                    // Baris dianggap kosong bila materi hafalan belum diisi.
                    $materiKosong = blank($row['surah_start_name'] ?? null)
                        && blank($row['ayat_start'] ?? null)
                        && blank($row['juz'] ?? null)
                        && blank($row['halaman_start'] ?? null);

                    if ($materiKosong) {
                        continue;
                    }

                    // Halaqah hasil: milik santri bila ia anggotanya. Santri
                    // dari halaqah lain disimpan tanpa halaqah, tidak
                    // dimasukkan ke halaqah tempat grid ini dibuka.
                    $target = app(TahfidzSetoranTarget::class)->lengkapi(
                        ['tahfidz_group_id' => $group->id],
                        $studentId,
                        $group->academic_year_id,
                    );
                    $groupEfektif = $target['tahfidz_group_id'];

                    $payload = $this->buildPayload($row, $type, $group, $setoranDate, $request);

                    $existing = TahfidzSetoran::query()
                        ->where('student_id', $studentId)
                        ->where('setoran_type', $type)
                        ->whereDate('setoran_date', $setoranDate)
                        ->when(
                            $groupEfektif,
                            fn ($q) => $q->where('tahfidz_group_id', $groupEfektif),
                            fn ($q) => $q->whereNull('tahfidz_group_id'),
                        )
                        ->first();

                    if ($existing) {
                        if ($this->isLocked($existing)) {
                            continue;
                        }
                        $existing->update($payload);
                        $setoran = $existing;
                    } else {
                        $setoran = TahfidzSetoran::create(array_merge($payload, [
                            'student_id' => $studentId,
                            'tahfidz_group_id' => $groupEfektif,
                        ]));
                    }

                    if ($autoVerify) {
                        $this->progress->recalculateForSetoran($setoran, $groupEfektif ? null : $group->id);
                    }

                    $touchedStudents[$studentId] = true;
                    $saved++;
                }
            }
        });

        $message = $saved > 0
            ? $saved.' setoran tersimpan untuk '.count($touchedStudents).' santri.'
            : 'Tidak ada baris yang diisi, tidak ada setoran tersimpan.';

        return redirect()
            ->route('user.tahfidz.setoran-bulk.index', [
                'userId' => $userId,
                'group_id' => $group->id,
                'date' => $setoranDate,
            ])
            ->with($saved > 0 ? 'success' : 'error', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(array $row, string $type, TahfidzGroup $group, string $date, Request $request): array
    {
        $surahStart = $this->surahNumber($row['surah_start_name'] ?? null);
        $surahEnd = $this->surahNumber($row['surah_end_name'] ?? null);
        $ayatStart = $this->nullIfBlank($row['ayat_start'] ?? null);
        $ayatEnd = $this->nullIfBlank($row['ayat_end'] ?? null);

        $position = ($surahStart && $ayatStart)
            ? app(QuranPositionService::class)->range($surahStart, (int) $ayatStart, $surahEnd, $ayatEnd ? (int) $ayatEnd : null)
            : null;

        $pageStart = $position['page_start'] ?? $this->nullIfBlank($row['halaman_start'] ?? null);
        $pageEnd = $position['page_end'] ?? $pageStart;
        $lineStart = $position['line_start'] ?? $this->nullIfBlank($row['baris_start'] ?? null);
        $lineEnd = $position['line_end'] ?? $lineStart;

        $pages = ($pageStart !== null && $pageEnd !== null)
            ? max(0, (float) $pageEnd - (float) $pageStart + 1)
            : null;

        $nilaiHafalan = $this->nullIfBlank($row['hasil_hafalan'] ?? null);
        $nilaiTikrar = $this->nullIfBlank($row['nilai_tikrar'] ?? null);
        $nilaiRabt = $this->nullIfBlank($row['nilai_rabt'] ?? null);

        // Nilai tikrar disimpan di kolomnya sendiri dan dipakai di kedua jenis.
        $nilaiSetoran = $type === 'ziyadah' ? $nilaiHafalan : $nilaiRabt;

        $robetStatus = in_array($row['robet_status'] ?? null, self::ROBET_STATUS, true) ? $row['robet_status'] : null;
        $status = in_array($row['status'] ?? null, self::STATUS_SETORAN, true) ? $row['status'] : 'lulus';
        $catatan = $row['catatan_guru'] ?? null;

        return [
            'teacher_id' => $request->user()?->id,
            'academic_year_id' => $group->academic_year_id,
            'setoran_date' => $date,
            'setoran_type' => $type,
            'juz' => $this->nullIfBlank($row['juz'] ?? null),
            'surah_start_name' => $this->nullIfBlank($row['surah_start_name'] ?? null),
            'ayat_start' => $ayatStart,
            'surah_end_name' => $this->nullIfBlank($row['surah_end_name'] ?? null),
            'ayat_end' => $ayatEnd,
            'halaman_start' => $pageStart,
            'baris_start' => $lineStart,
            'halaman_end' => $pageEnd,
            'baris_end' => $lineEnd,
            'jumlah_halaman' => $pages,
            'hasil_hafalan' => $type === 'ziyadah' ? $nilaiHafalan : null,
            'nilai_setoran' => $nilaiSetoran,
            'nilai_tikrar' => $nilaiTikrar,
            'robet_status' => $type === 'robet' ? $robetStatus : null,
            'status' => $status,
            'catatan_guru' => is_string($catatan) ? mb_substr($catatan, 0, 3000) : null,
        ];
    }

    private function lastSetoranByStudent(array $studentIds, TahfidzGroup $group)
    {
        return TahfidzSetoran::query()
            ->whereIn('student_id', $studentIds)
            ->where('tahfidz_group_id', $group->id)
            ->where('academic_year_id', $group->academic_year_id)
            ->where('setoran_type', 'ziyadah')
            ->orderByDesc('setoran_date')
            ->orderByDesc('created_at')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');
    }

    private function accessibleGroups(Request $request)
    {
        $user = $request->user();
        $schoolId = $this->schoolId($request);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = TahfidzGroup::query()
            ->with(['school:id,name'])
            ->where('is_active', true)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id));

        if (! $this->access->canViewAllSchools($user)) {
            if ($this->access->isSchoolCoordinator($user, $schoolId) || $this->access->isSchoolLeader($user)) {
                $query->where('school_id', $schoolId);
            } else {
                $query->where(function ($q) use ($user) {
                    $q->where('teacher_id', $user->id)
                        ->orWhere('coordinator_id', $user->id)
                        ->orWhereHas('teachers', fn ($t) => $t->where('user_id', $user->id)->where('is_active', true));
                });
            }
        }

        return $query->orderBy('name')->get();
    }

    private function surahNumber(?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $number = TahfidzSurahMaster::query()->where('name_latin', $name)->value('number');

        return $number ? (int) $number : null;
    }

    private function nullIfBlank(mixed $value): mixed
    {
        return $value === '' || $value === null ? null : $value;
    }

    private function isLocked(TahfidzSetoran $setoran): bool
    {
        return $setoran->verification_status === 'verified'
            && $setoran->verification_notes !== 'auto-verified';
    }

    private function safeDate(?string $value): string
    {
        try {
            return $value ? Carbon::parse($value)->toDateString() : now()->toDateString();
        } catch (\Throwable) {
            return now()->toDateString();
        }
    }

    private function schoolId(Request $request): ?string
    {
        return $request->attributes->get('schoolContextId') ?: $request->user()?->employment?->school_id;
    }
}

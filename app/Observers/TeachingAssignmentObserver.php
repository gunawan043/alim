<?php

namespace App\Observers;

use App\Events\SubjectAssignedToStudyGroup;
use App\Events\TeachingAssignmentChanged;
use App\Models\StudyGroup;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Services\NotificationUniversalService;
use App\Support\PenugasanMassal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TeachingAssignmentObserver
{
    /** Mode senyap: tidak mengirim notifikasi (dipakai seeding penugasan massal). */
    public static bool $silent = false;

    /** Aktifkan provisioning buku nilai dari observer (dimatikan saat seeding massal). */
    public static bool $provision = true;

    public function created(TeachingAssignment $assignment): void
    {
        $this->dispatchChanged($assignment, 'created');

        if (self::$provision) {
            $this->dispatchSubjectAssigned($assignment, 'created');
        }

        $this->syncBookOwnership($assignment);
        $this->notifyTeacher($assignment, 'created');
    }

    public function updated(TeachingAssignment $assignment): void
    {
        $this->dispatchChanged($assignment, 'updated');

        if (self::$provision) {
            $this->dispatchSubjectAssigned($assignment, 'updated');
        }

        // Ganti guru di tengah tahun: buku nilai BERPINDAH kepemilikan (data nilai tidak direset).
        $this->syncBookOwnership($assignment);

        if ($assignment->wasChanged(['teacher_id', 'subject_id', 'study_group_id', 'weekly_hours', 'status'])) {
            $this->notifyTeacher($assignment, 'updated');
        }
    }

    public function deleted(TeachingAssignment $assignment): void
    {
        // Kirim null — SerializesModels tidak dapat fetch ulang model yang sudah terhapus.
        $this->dispatchChanged($assignment, 'deleted');

        if (self::$provision) {
            $this->dispatchSubjectAssigned($assignment, 'deleted');
        }

        $this->transferBooksAfterRemoval($assignment);
    }

    /**
     * Kirim pemicu perubahan penugasan, kecuali saat penyimpanan massal.
     *
     * Simpanan SK menyentuh ratusan baris sekaligus; pemicu per baris
     * menjalankan analisis beban kerja seluruh sekolah dan membuat server
     * jenuh. Dalam mode massal analisis dijalankan sekali di akhir
     * (lihat App\Support\PenugasanMassal).
     */
    private function dispatchChanged(TeachingAssignment $assignment, string $changeType): void
    {
        if (PenugasanMassal::aktif()) {
            PenugasanMassal::catatPerubahan($assignment);

            return;
        }

        TeachingAssignmentChanged::dispatch(
            $changeType === 'deleted' ? null : $assignment,
            $changeType,
            $assignment->school_id,
            $assignment->academic_year_id,
            $assignment->teacher_id,
            $assignment->subject_id,
            $assignment->study_group_id,
        );
    }

    /**
     * Pastikan buku nilai dimiliki guru yang masih aktif pada konteks ini.
     * Buku TIDAK pernah direset dan TIDAK pernah dinonaktifkan — hanya
     * teacher_id yang berpindah.
     *
     * Satu konteks (mapel + rombel + TA + semester) hanya punya satu buku.
     * Bila buku konteks ini masih milik guru yang diganti, kepemilikannya
     * dipindahkan ke guru pengganti agar nilainya tetap dapat dibuka yang
     * berhak, tanpa membuat buku baru.
     */
    private function syncBookOwnership(TeachingAssignment $assignment): void
    {
        if (! $assignment->subject_id || ! $assignment->study_group_id || ! $assignment->academic_year_id) {
            return;
        }

        $outgoingTeacherId = $assignment->getOriginal('teacher_id') ?: $assignment->teacher_id;
        $incomingTeacherId = $assignment->teacher_id;

        // Tidak ada pergantian guru — kepemilikan buku tidak perlu disentuh.
        if ((string) $outgoingTeacherId === (string) $incomingTeacherId) {
            return;
        }

        // Guru lama ternyata masih mengajar konteks ini (multi-guru/tahfidz): biarkan.
        $outgoingStillActive = TeachingAssignment::query()
            ->where('teacher_id', $outgoingTeacherId)
            ->where('subject_id', $assignment->subject_id)
            ->where('study_group_id', $assignment->study_group_id)
            ->where('academic_year_id', $assignment->academic_year_id)
            ->where('status', 'active')
            ->exists();

        if ($outgoingStillActive) {
            return;
        }

        // Pindahkan hanya buku konteks ini. Buku guru lain pada konteks yang
        // sama (buku ganda warisan data lama) TIDAK disentuh dan TIDAK
        // dinonaktifkan — nilai di dalamnya tetap dapat dibuka pemiliknya.
        // Buku ganda lama dirapikan terpisah lewat `books:merge-contexts`.
        $semester = $assignment->academicYear?->semester
            ?? \App\Models\AcademicYear::whereKey($assignment->academic_year_id)->value('semester');

        $books = TeacherAdminBook::query()
            ->where('teacher_id', $outgoingTeacherId)
            ->where('subject_id', $assignment->subject_id)
            ->where('study_group_id', $assignment->study_group_id)
            ->where('academic_year_id', $assignment->academic_year_id)
            ->when($semester, fn ($q) => $q->where('semester', $semester))
            ->get();

        foreach ($books as $book) {
            // Guru pengganti sudah punya buku pada konteks ini. Buku guru lama
            // tidak boleh ikut dipindah: itu menyalahi aturan unik warisan
            // `unique_admin_book_per_teacher`. Buku kosong cukup ditandai
            // nonaktif; buku yang sudah berisi nilai DIBIARKAN aktif agar
            // nilainya tetap tampil di Buku Nilai Saya pemiliknya.
            if ($this->hasBookFor($incomingTeacherId, $book, $book->id)) {
                if ($book->is_active && ! $this->hasNilai($book)) {
                    $book->forceFill(['is_active' => false])->save();
                }

                continue;
            }

            // Catatan: kolom teaching_id punya FK legacy ke tabel `teachings`
            // (bukan teaching_assignments) — jangan diisi dengan id penugasan.
            $book->forceFill([
                'teacher_id' => $incomingTeacherId,
                'is_active' => true,
            ])->save();
        }
    }

    /**
     * Apakah buku ini sudah berisi nilai yang diisi guru. Buku berisi nilai
     * tidak boleh ditandai nonaktif — nilainya harus tetap terlihat.
     */
    private function hasNilai(TeacherAdminBook $book): bool
    {
        return DB::table('admin_nilai_sumatif')->where('admin_book_id', $book->id)->exists()
            || DB::table('admin_nilai_formatif')->where('admin_book_id', $book->id)->exists()
            || DB::table('admin_catatan_guru')->where('admin_book_id', $book->id)->exists()
            || DB::table('penghargaan_akademik')->where('admin_book_id', $book->id)->exists();
    }

    /**
     * Apakah guru ini sudah memiliki buku lain (selain $except) pada konteks
     * buku yang diberikan (mapel + rombel + TA + semester).
     */
    private function hasBookFor(string $teacherId, TeacherAdminBook $book, ?string $exceptId = null): bool
    {
        return TeacherAdminBook::query()
            ->where('teacher_id', $teacherId)
            ->where('subject_id', $book->subject_id)
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('semester', $book->semester)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * Saat penugasan dihapus/dinonaktifkan:
     *  - bila masih ada guru pengganti aktif, kepemilikan buku KONTEKS itu
     *    dipindahkan ke pengganti (nilai tidak berubah);
     *  - bila tidak ada pengganti, buku dibiarkan apa adanya milik guru lama.
     *
     * Buku TIDAK pernah dinonaktifkan di sini. Guru lama tetap dapat membuka
     * dan membetulkan nilainya walau SK-nya sudah dicabut.
     */
    private function transferBooksAfterRemoval(TeachingAssignment $assignment): void
    {
        if (! $assignment->subject_id || ! $assignment->study_group_id || ! $assignment->academic_year_id) {
            return;
        }

        $replacement = TeachingAssignment::query()
            ->where('subject_id', $assignment->subject_id)
            ->where('study_group_id', $assignment->study_group_id)
            ->where('academic_year_id', $assignment->academic_year_id)
            ->where('status', 'active')
            ->where('teacher_id', '!=', $assignment->teacher_id)
            ->first();

        if (! $replacement) {
            return;
        }

        $semester = \App\Models\AcademicYear::whereKey($assignment->academic_year_id)->value('semester');

        TeacherAdminBook::query()
            ->where('subject_id', $assignment->subject_id)
            ->where('study_group_id', $assignment->study_group_id)
            ->where('academic_year_id', $assignment->academic_year_id)
            ->where('teacher_id', $assignment->teacher_id)
            ->when($semester, fn ($q) => $q->where('semester', $semester))
            ->get()
            ->each(function (TeacherAdminBook $book) use ($replacement) {
                // Buku ganda warisan data lama: jangan disentuh sama sekali agar
                // tidak ada nilai yang berpindah atau tertutup.
                if ($this->hasBookFor($replacement->teacher_id, $book, $book->id)) {
                    return;
                }

                $book->forceFill(['teacher_id' => $replacement->teacher_id])->save();
            });
    }

    /**
     * Notifikasi individu ke guru saat penugasan mengajar dibuat/diubah.
     */
    private function notifyTeacher(TeachingAssignment $assignment, string $event): void
    {
        try {
            if (self::$silent) {
                return;
            }

            if (! $assignment->teacher_id || auth()->id() === $assignment->teacher_id) {
                return;
            }

            $subject = $assignment->subject?->name ?? 'Mata pelajaran';
            $group = $assignment->studyGroup?->name ?? 'rombel';
            $ay = $assignment->academicYear?->name;

            app(NotificationUniversalService::class)->send($assignment->teacher_id, [
                'module' => 'kurikulum',
                'reference_type' => TeachingAssignment::class,
                'reference_id' => $assignment->id,
                'type' => 'info',
                'action' => 'teaching_assignment_'.$event,
                'priority' => 'medium',
                'title' => $event === 'created' ? 'Penugasan Mengajar Baru' : 'Penugasan Mengajar Diperbarui',
                'message' => "Anda mengajar {$subject} di {$group}".($ay ? " ({$ay})" : '')." — {$assignment->weekly_hours} JP/pekan.",
                'work_unit_id' => $assignment->school?->work_unit_id,
                'action_url' => route('user.schools.guru-mapel.index', ['userId' => $assignment->teacher_id]),
                'action_text' => 'Buka Buku Nilai',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Notif penugasan mengajar gagal: '.$e->getMessage());
        }
    }

    /**
     * Mirror the StudyGroupSubjectObserver cascade: dispatch
     * SubjectAssignedToStudyGroup so the nilai provisioning job runs.
     */
    private function dispatchSubjectAssigned(TeachingAssignment $assignment, string $changeType): void
    {
        $gradeLevelId = $this->resolveGradeLevelId($assignment);

        // Penyimpanan massal: provisioning per baris membaca ratusan baris
        // nilai placeholder berulang untuk konteks yang sama. Tampung per
        // konteks (mapel + rombel + TA) dan jalankan sekali setelah blok.
        if (PenugasanMassal::aktif()) {
            PenugasanMassal::tandaiProvision(
                $assignment->id,
                (string) $assignment->study_group_id,
                (string) $assignment->subject_id,
                $assignment->teacher_id,
                $assignment->school_id,
                $assignment->academic_year_id,
                $gradeLevelId,
                $changeType,
            );

            return;
        }

        SubjectAssignedToStudyGroup::dispatch(
            $assignment->id,
            $assignment->study_group_id,
            $assignment->subject_id,
            $assignment->teacher_id,
            $assignment->school_id,
            $assignment->academic_year_id,
            $gradeLevelId,
            $changeType,
        );
    }

    private function resolveGradeLevelId(TeachingAssignment $assignment): ?string
    {
        if (! $assignment->study_group_id) {
            return null;
        }

        $sg = StudyGroup::find($assignment->study_group_id);

        return $sg?->grade_level_id;
    }
}

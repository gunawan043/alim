<?php

namespace App\Support;

use App\Authorization\Jobs\BuildSnapshotJob;
use App\Jobs\ProvisionStudyGroupSubjectAcademicStructureJob;
use App\Models\TeachingAssignment;

/**
 * Mode senyap untuk penyimpanan penugasan massal.
 *
 * Setiap baris penugasan yang dibuat/diubah/dihapus memicu pekerjaan berat
 * yang berjalan seketika karena antrean masih sync:
 *  - PermissionRebuildObserver -> BuildSnapshotJob (rebuild snapshot izin);
 *  - SubjectAssignedToStudyGroup -> provisioning buku nilai & placeholder.
 * Satu simpanan SK dengan 441 baris memicunya ratusan kali sehingga
 * ±238.000 query dan server jenuh.
 *
 * Di dalam mode ini pemicu per baris ditampung; di akhir blok snapshot izin
 * dibangun ulang SEKALI per guru dan provisioning dijalankan SEKALI per
 * konteks mapel-rombel.
 *
 * Analisis beban kerja TIDAK dijalankan dari sini. Analisis bersifat
 * laporan (tidak mengubah data) dan berat, sehingga hanya berjalan saat
 * diminta dari halaman Analisis Beban Kerja.
 */
class PenugasanMassal
{
    private static int $kedalaman = 0;

    /** @var array<string, true> Guru yang snapshot izinnya perlu dibangun ulang. */
    private static array $guruSnapshot = [];

    /** @var array<string, array> Konteks mapel-rombel yang perlu di-provision, dikunci. */
    private static array $konteksProvision = [];

    /**
     * Jalankan $kerja di dalam mode massal. Setelah blok selesai (termasuk
     * saat exception), pekerjaan tertunda dijalankan sekali.
     */
    public static function jalankan(callable $kerja): mixed
    {
        self::$kedalaman++;
        if (self::$kedalaman === 1) {
            self::$guruSnapshot = [];
            self::$konteksProvision = [];
        }

        try {
            return $kerja();
        } finally {
            self::$kedalaman--;

            if (self::$kedalaman === 0) {
                self::jadwalkanSnapshotIzin();
                self::jadwalkanProvision();
            }
        }
    }

    public static function aktif(): bool
    {
        return self::$kedalaman > 0;
    }

    /**
     * Penugasan berubah di dalam blok massal. Di luar mode massal tidak
     * melakukan apa pun: pemicu per baris tetap berjalan seperti biasa.
     */
    public static function catatPerubahan(TeachingAssignment $assignment): void
    {
        // Analisis beban kerja tidak dijalankan otomatis. Metode ini
        // dipertahankan sebagai titik penanda perubahan penugasan.
    }

    /**
     * Tampung guru yang snapshot izinnya basi selama blok massal. Setelah
     * blok selesai, satu job per guru dikirim (bukan satu job per baris).
     */
    public static function tandaiSnapshotIzin(?string $userId): void
    {
        if (! self::aktif() || ! $userId) {
            return;
        }

        self::$guruSnapshot[(string) $userId] = true;
    }

    private static function jadwalkanSnapshotIzin(): void
    {
        $guru = array_keys(self::$guruSnapshot);
        self::$guruSnapshot = [];

        foreach ($guru as $userId) {
            BuildSnapshotJob::dispatch($userId)
                ->onQueue(config('authorization.rebuild_queue.name', 'authorization-rebuild'))
                ->afterCommit();
        }
    }

    /**
     * Tampung konteks mapel-rombel yang strukturnya perlu disiapkan
     * (buku nilai, KKTP, placeholder nilai). Kunci = konteks akademik, jadi
     * guru dan mapel yang berbeda pada rombel yang sama cukup sekali.
     */
    public static function tandaiProvision(string $studyGroupSubjectId, string $studyGroupId, string $subjectId, ?string $teacherId, ?string $schoolId, ?string $academicYearId, ?string $gradeLevelId, string $changeType): void
    {
        if (! self::aktif()) {
            return;
        }

        $kunci = $studyGroupId.'|'.$subjectId.'|'.$academicYearId;
        self::$konteksProvision[$kunci] ??= [
            $studyGroupSubjectId,
            $studyGroupId,
            $subjectId,
            $teacherId,
            $schoolId,
            $academicYearId,
            $gradeLevelId,
            $changeType,
        ];
    }

    private static function jadwalkanProvision(): void
    {
        $konteks = array_values(self::$konteksProvision);
        self::$konteksProvision = [];

        foreach ($konteks as $args) {
            ProvisionStudyGroupSubjectAcademicStructureJob::dispatch(...$args);
        }
    }
}

<?php

namespace App\Services;

use App\Models\AdditionalTaskType;
use App\Models\AdditionalTaskTypeWorkUnitHour;
use App\Models\InstitutionDecree;
use App\Models\OtherTeacherTask;
use App\Models\School;

/**
 * SUMBER TUNGGAL JP tugas tambahan (selain Guru Pendamping).
 *
 * Nilai JP dibaca dari pengaturan per satuan kerja
 * (halaman Satuan Kerja → JP Tugas Tambahan). Tidak ada angka bawaan
 * tertulis di kode: bila satuan kerja belum mengisi, JP dianggap belum
 * ditetapkan (null) sehingga halaman yang memakainya wajib menampilkan
 * jalan keluar ke halaman pengaturan, bukan menebak angka.
 *
 * Guru Pendamping dikecualikan: JP-nya dihitung dari Peta Kurikulum
 * (lihat GuruPendampingHours).
 */
class AdditionalTaskHours
{
    /**
     * Peta jenis tugas (id) → JP untuk satu satuan kerja.
     *
     * @return array<string, float>
     */
    public function forWorkUnit(?string $workUnitId): array
    {
        if (! $workUnitId) {
            return [];
        }

        return AdditionalTaskTypeWorkUnitHour::query()
            ->where('work_unit_id', $workUnitId)
            ->pluck('weekly_hours', 'additional_task_type_id')
            ->map(fn ($hours) => (float) $hours)
            ->all();
    }

    /**
     * JP untuk satu jenis tugas pada satuan kerja.
     *
     * @param  array<string, float>|null  $map  hasil forWorkUnit() bila sudah dimuat
     */
    public function forType(?string $workUnitId, AdditionalTaskType|string|null $type, ?array $map = null): ?float
    {
        $typeId = $type instanceof AdditionalTaskType ? $type->id : $type;

        if (! $typeId) {
            return null;
        }

        $map ??= $this->forWorkUnit($workUnitId);

        return array_key_exists((string) $typeId, $map) ? (float) $map[(string) $typeId] : null;
    }

    /**
     * JP yang harus tampil untuk satu tugas tersimpan.
     *
     * Pengaturan satuan kerja adalah sumber tunggal. Guru Pendamping dan
     * jenis tugas yang belum diatur tetap memakai angka tersimpan, karena
     * keduanya tidak punya angka tetap di pengaturan.
     *
     * @param  array<string, float>  $map  hasil forWorkUnit()
     */
    public function hoursTampil(OtherTeacherTask $task, ?array $map = null): int
    {
        $map ??= $this->forWorkUnit($task->work_unit_id);
        $typeId = (string) $task->additional_task_type_id;

        if ($task->additionalTaskType?->isGuruPendamping() || ! array_key_exists($typeId, $map)) {
            return (int) $task->weekly_hours;
        }

        return (int) round((float) $map[$typeId]);
    }

    /**
     * Selaraskan seluruh satuan pendidikan yang memakai satuan kerja ini.
     * Dipakai saat pengaturan JP disimpan, agar data langsung sinkron tanpa
     * menunggu matriks SK dibuka. SK arsip tidak disentuh.
     *
     * @return int jumlah tugas yang diubah
     */
    public function selaraskanSatuanKerja(string $workUnitId): int
    {
        $total = 0;

        foreach (School::where('work_unit_id', $workUnitId)->where('is_active', true)->get() as $school) {
            InstitutionDecree::where('school_id', $school->id)
                ->where('status', '!=', 'archived')
                ->get()
                ->each(function (InstitutionDecree $decree) use ($school, $workUnitId, &$total) {
                    $total += $this->selaraskan(
                        $school->id,
                        $decree->academic_year_id,
                        $workUnitId,
                        $decree->id,
                    )['diubah'];
                });
        }

        return $total;
    }

    /**
     * Id jenis tugas Guru Pendamping (JP dari Peta Kurikulum, bukan pengaturan).
     */
    public function pendampingTypeIds(): array
    {
        return AdditionalTaskType::query()
            ->where(function ($q) {
                $q->where('kode', 'guru-pendamping')
                    ->orWhere('nama', 'like', '%Pendamping%');
            })
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /**
     * Selaraskan JP tugas tambahan yang tersimpan dengan pengaturan satuan
     * kerja. Dipakai saat matriks SK dibuka/disimpan agar angka lama (mis.
     * wali kelas 12 JP) tidak terus terbawa.
     *
     * @param  string|null  $decreeId  SK yang sedang dibuka; bila diisi, SK arsip tidak disentuh
     * @param  array<string, string>  $labels  type_id => nama (untuk laporan)
     * @return array{diubah:int, tanpa_pengaturan:int, rincian: array<int, array<string, mixed>>}
     */
    public function selaraskan(
        ?string $schoolId,
        ?string $academicYearId,
        ?string $workUnitId,
        ?string $decreeId = null,
        array $labels = [],
    ): array {
        if (! $workUnitId) {
            return ['diubah' => 0, 'tanpa_pengaturan' => 0, 'rincian' => []];
        }

        $map = $this->forWorkUnit($workUnitId);
        $pendampingIds = $this->pendampingTypeIds();

        // Hanya baris yang dipakai matriks SK: milik SK yang sedang dibuka
        // atau tanpa SK. Baris SK arsip dibiarkan apa adanya agar dokumen SK
        // yang sudah ditandatangani tidak ikut berubah.
        $query = OtherTeacherTask::query()
            ->where('work_unit_id', $workUnitId)
            ->where('is_active', true)
            ->whereNotNull('additional_task_type_id')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when(
                $decreeId,
                fn ($q) => $q->where(fn ($w) => $w->where('decree_id', $decreeId)->orWhereNull('decree_id'))
            )
            ->when($pendampingIds !== [], fn ($q) => $q->whereNotIn('additional_task_type_id', $pendampingIds));

        $diubah = 0;
        $tanpa = 0;
        $rincian = [];

        foreach ($query->with('studyGroup:id,name')->get() as $task) {
            $target = $this->forType($workUnitId, $task->additional_task_type_id, $map);

            if ($target === null) {
                $tanpa++;

                continue;
            }

            $sekarang = (int) $task->weekly_hours;
            $baru = (int) round($target);

            if ($sekarang === $baru) {
                continue;
            }

            $task->forceFill(['weekly_hours' => $baru])->save();
            $diubah++;

            $rincian[] = [
                'id' => $task->id,
                'nama' => $labels[(string) $task->additional_task_type_id]
                    ?? $task->task_name
                    ?? (string) $task->additional_task_type_id,
                'rombel' => $task->studyGroup?->name,
                'lama' => $sekarang,
                'baru' => $baru,
            ];
        }

        return ['diubah' => $diubah, 'tanpa_pengaturan' => $tanpa, 'rincian' => $rincian];
    }
}

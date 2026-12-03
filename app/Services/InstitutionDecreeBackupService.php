<?php

namespace App\Services;

use App\Models\AdditionalTaskType;
use App\Models\InstitutionDecree;
use App\Models\InstitutionDecreeBackup;
use App\Models\OtherTeacherTask;
use App\Models\TeachingAssignment;
use App\Support\TransaksiKunci;

/**
 * Cadangan isi SK Pembagian Tugas.
 *
 * Fungsi cadangan (draft) adalah backup: bila data utama kosong, rusak, atau
 * salah tersimpan, isi SK dapat dikembalikan persis seperti saat cadangan
 * dibuat. Cadangan disimpan dalam bentuk yang sama dengan kiriman editor
 * sehingga bisa langsung dipakai ulang saat pemulihan.
 */
class InstitutionDecreeBackupService
{
    /** Batas jumlah cadangan per SK; yang paling lama dibuang. */
    public const MAX_PER_DECREE = 60;

    /**
     * Susun isi SK sekarang dalam bentuk payload editor.
     *
     * @return array{assignments: array<string, array<string, array<string, int>>>, tasks: array<int, array>, positions: array<string, string>}
     */
    public function exportPayload(InstitutionDecree $decree): array
    {
        $assignments = [];

        $rows = TeachingAssignment::query()
            ->where('decree_id', $decree->id)
            ->where('status', 'active')
            ->get(['teacher_id', 'subject_id', 'study_group_id', 'weekly_hours']);

        foreach ($rows as $row) {
            $assignments[(string) $row->teacher_id][(string) $row->subject_id][(string) $row->study_group_id]
                = (int) $row->weekly_hours;
        }

        $tasks = OtherTeacherTask::with(['additionalTaskType:id,nama,kode', 'pendampingSubjects'])
            ->where('decree_id', $decree->id)
            ->where('is_active', true)
            ->get()
            ->map(function (OtherTeacherTask $task) {
                $pendamping = $task->additionalTaskType?->isGuruPendamping()
                    ? $task->pendampingSubjects
                        ->groupBy(fn ($pair) => (string) $pair->subject_id)
                        ->map(fn ($pairs) => [
                            'subject_id' => (string) $pairs->first()->subject_id,
                            'group_ids' => $pairs->map(fn ($p) => (string) $p->study_group_id)->filter()->values()->all(),
                        ])
                        ->values()
                        ->all()
                    : [];

                return [
                    'id' => $task->id,
                    'teacher_id' => (string) $task->teacher_id,
                    'task_name' => $task->additionalTaskType?->nama ?? $task->task_name,
                    'task_code' => $task->additionalTaskType?->kode ?? $task->task_code,
                    'additional_task_type_id' => $task->additional_task_type_id,
                    'weekly_hours' => (int) $task->weekly_hours,
                    'study_group_id' => $task->study_group_id,
                    'pendamping' => $pendamping,
                    'pendamping_replace' => true,
                    'pendamping_shown' => collect($pendamping)
                        ->flatMap(fn ($row) => array_map(fn ($gid) => $row['subject_id'].'|'.$gid, $row['group_ids']))
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();

        // Jabatan disimpan sebagai teks nama; saat dipulihkan dicocokkan ke
        // master jabatan agar FK-nya benar. Isi kosong = jabatan dipegang
        // oleh master (tidak diubah di sini).
        $positions = [];

        return compact('assignments', 'tasks', 'positions');
    }

    /**
     * Ringkasan jumlah baris pada payload.
     *
     * @return array{assignments: int, assignment_rows: int, tasks: int, positions: int}
     */
    public function summarize(array $payload): array
    {
        $assignmentRows = 0;
        foreach (($payload['assignments'] ?? []) as $subjects) {
            foreach ((array) $subjects as $groups) {
                $assignmentRows += count((array) $groups);
            }
        }

        return [
            'assignments' => count($payload['assignments'] ?? []),
            'assignment_rows' => $assignmentRows,
            'tasks' => count($payload['tasks'] ?? []),
            'positions' => count($payload['positions'] ?? []),
        ];
    }

    /**
     * Simpan cadangan. Isi cadangan diambil dari parameter bila diberikan
     * (mis. kiriman editor sebelum disimpan), atau dari data utama sekarang.
     */
    public function store(InstitutionDecree $decree, ?array $payload = null, string $source = 'simpan'): InstitutionDecreeBackup
    {
        $payload ??= $this->exportPayload($decree);
        $summary = $this->summarize($payload);

        $backup = InstitutionDecreeBackup::create([
            'decree_id' => $decree->id,
            'school_id' => $decree->school_id,
            'academic_year_id' => $decree->academic_year_id,
            'source' => $source,
            'assignments' => $summary['assignments'],
            'assignment_rows' => $summary['assignment_rows'],
            'tasks' => $summary['tasks'],
            'positions' => $summary['positions'],
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'metadata' => json_encode($this->metadata($decree), JSON_UNESCAPED_UNICODE),
            'snapshot' => $decree->matrix_snapshot,
            'created_by' => auth()->id(),
        ]);

        $this->prune($decree);

        return $backup;
    }

    /**
     * Simpan cadangan hanya bila isinya berbeda dari cadangan terakhir.
     * Dipakai agar cadangan tidak dipenuhi baris kembar saat simpan berulang.
     */
    public function storeIfChanged(InstitutionDecree $decree, ?array $payload = null, string $source = 'simpan'): ?InstitutionDecreeBackup
    {
        $payload ??= $this->exportPayload($decree);
        $last = $this->latest($decree);

        if ($last && $this->fingerprint($last->payloadArray()) === $this->fingerprint($payload)) {
            return null;
        }

        return $this->store($decree, $payload, $source);
    }

    public function latest(InstitutionDecree $decree): ?InstitutionDecreeBackup
    {
        // created_at hanya presisi detik, sedangkan satu simpanan membuat dua
        // cadangan ("sebelum-perubahan" lalu "setelah-perubahan") dalam detik
        // yang sama. Urutan id tidak bisa dipakai (UUID acak), sehingga
        // cadangan "sebelum" bisa terpilih sebagai terbaru dan pemulihan
        // mengembalikan isi lama. Fase simpanan dijadikan penentu: cadangan
        // sesudah perubahan selalu menang atas yang sebelumnya.
        $fase = "CASE source
            WHEN 'setelah-perubahan' THEN 3
            WHEN 'simpan' THEN 2
            WHEN 'simpan-awal' THEN 1
            WHEN 'sebelum-perubahan' THEN 0
            ELSE 1
        END";

        return InstitutionDecreeBackup::where('decree_id', $decree->id)
            ->orderByDesc('created_at')
            ->orderByRaw($fase.' DESC')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Pulihkan isi SK dari cadangan. Cadangan yang berlaku sebelum pemulihan
     * disimpan lebih dulu, jadi pemulihan bisa dibatalkan.
     */
    public function restore(InstitutionDecree $decree, InstitutionDecreeBackup $backup): array
    {
        if ((string) $backup->decree_id !== (string) $decree->id) {
            throw new \InvalidArgumentException('Cadangan bukan milik SK ini.');
        }

        $payload = $backup->payloadArray();

        $this->store($decree, null, 'sebelum-pulihkan');

        $result = TransaksiKunci::jalankan(function () use ($decree, $payload) {
            $service = app(InstitutionDecreeMatrixService::class);

            $result = $service->sync(
                $decree,
                $payload['assignments'],
                $payload['tasks'],
                $decree->school_id,
                true,
                // Pemulihan sengaja boleh mengosongkan: cadangan itu sendiri
                // adalah rujukan yang sah.
                allowEmpty: true,
            );

            if ($payload['positions'] !== []) {
                app(InstitutionDecreePayloadService::class)->savePositions($payload['positions'], $decree->school_id);
            }

            $service->refreshSnapshot($decree->fresh());

            return $result;
        });

        $this->store($decree, null, 'setelah-pulihkan');

        return $result;
    }

    private function prune(InstitutionDecree $decree): void
    {
        $ids = InstitutionDecreeBackup::where('decree_id', $decree->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(self::MAX_PER_DECREE)
            ->take(1000)
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            InstitutionDecreeBackup::whereIn('id', $ids)->delete();
        }
    }

    private function metadata(InstitutionDecree $decree): array
    {
        return [
            'decree_number' => $decree->decree_number,
            'decree_type' => $decree->decree_type,
            'title' => $decree->title,
            'description' => $decree->description,
            'academic_year_id' => $decree->academic_year_id,
            'school_id' => $decree->school_id,
            'issued_date' => optional($decree->issued_date)->toDateString(),
            'effective_date' => optional($decree->effective_date)->toDateString(),
            'end_date' => optional($decree->end_date)->toDateString(),
            'signed_by' => $decree->signed_by,
            'signed_position' => $decree->signed_position,
            'status' => $decree->status,
        ];
    }

    /**
     * Sidik isi cadangan untuk mendeteksi simpan yang tidak mengubah apa pun.
     */
    private function fingerprint(array $payload): string
    {
        $normalize = function ($value) use (&$normalize) {
            if (! is_array($value)) {
                return $value;
            }

            if (array_is_list($value)) {
                return array_map($normalize, $value);
            }

            ksort($value);

            return array_map($normalize, $value);
        };

        return md5(json_encode([
            $normalize($payload['assignments'] ?? []),
            $normalize($payload['tasks'] ?? []),
            $normalize($payload['positions'] ?? []),
        ], JSON_UNESCAPED_UNICODE));
    }
}

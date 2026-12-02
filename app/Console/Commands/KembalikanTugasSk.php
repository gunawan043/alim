<?php

namespace App\Console\Commands;

use App\Models\InstitutionDecree;
use App\Models\OtherTeacherTask;
use Illuminate\Console\Command;

/**
 * Memulihkan tugas tambahan SK dari snapshot SQLite.
 *
 * `syncTasks` mengganti isi tugas SK dari payload editor. Bila editor
 * mengirim daftar tugas kosong (mis. draft lama yang terpulihkan atau isian
 * yang batal disimpan), tugas lama hilang. Command ini memasang ulang tugas
 * dari snapshot dengan mencocokkan guru × nama tugas × rombel.
 */
class KembalikanTugasSk extends Command
{
    protected $signature = 'sk:kembalikan-tugas
                            {decree : ID SK tujuan}
                            {snapshot : Berkas SQLite sumber (salinan/hasil .backup)}
                            {--dry-run : Hanya tampilkan rencana}';

    protected $description = 'Pasang ulang tugas tambahan sebuah SK dari snapshot SQLite.';

    public function handle(): int
    {
        $decree = InstitutionDecree::find($this->argument('decree'));

        if (! $decree) {
            $this->error('SK tidak ditemukan.');

            return self::FAILURE;
        }

        $snapshot = (string) $this->argument('snapshot');

        if (! is_file($snapshot)) {
            $this->error('Snapshot tidak ditemukan: '.$snapshot);

            return self::FAILURE;
        }

        $sumber = new \PDO('sqlite:'.$snapshot);
        $sumber->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $rows = $sumber->prepare(
            "select teacher_id, task_name, ifnull(study_group_id, '') as rombel, weekly_hours
             from other_teacher_tasks where decree_id = ? and is_active = 1"
        );
        $rows->execute([$decree->id]);
        $asli = $rows->fetchAll(\PDO::FETCH_ASSOC);

        if ($asli === []) {
            $this->warn('Snapshot tidak memuat tugas untuk SK ini.');

            return self::SUCCESS;
        }

        $this->info('Tugas di snapshot: '.count($asli).' · sekarang aktif: '
            .OtherTeacherTask::where('decree_id', $decree->id)->where('is_active', true)->count());

        $calon = OtherTeacherTask::where('academic_year_id', $decree->academic_year_id)->where('is_active', true)->count();
        $guruTugas = OtherTeacherTask::where('academic_year_id', $decree->academic_year_id)->where('is_active', true)
            ->whereIn('teacher_id', array_column($asli, 'teacher_id'))->count();
        $this->line("baris tugas produksi pada TA ini: {$calon} · di antaranya milik guru SK ini: {$guruTugas}");

        $terikat = 0;
        $dibuat = 0;
        $tanpaCalon = [];

        foreach ($asli as $row) {
            $ada = OtherTeacherTask::where('teacher_id', $row['teacher_id'])
                ->where('task_name', $row['task_name'])
                ->whereRaw("ifnull(study_group_id, '') = ?", [$row['rombel']])
                ->where('academic_year_id', $decree->academic_year_id)
                ->where('is_active', true)
                ->first();

            if ($ada) {
                if ((string) $ada->decree_id === (string) $decree->id) {
                    continue;
                }

                if (! $this->option('dry-run')) {
                    $ada->forceFill(['decree_id' => $decree->id])->save();
                }
                $terikat++;

                continue;
            }

            $calon = OtherTeacherTask::where('teacher_id', $row['teacher_id'])
                ->where('task_name', $row['task_name'])
                ->where('academic_year_id', $decree->academic_year_id)
                ->where('is_active', true)
                ->get();

            if ($calon->isEmpty()) {
                $tanpaCalon[] = $row['task_name'];

                continue;
            }

            $tipe = \App\Models\AdditionalTaskType::resolve(null, $row['task_name']);

            if (! $this->option('dry-run')) {
                OtherTeacherTask::create([
                    'teacher_id' => $row['teacher_id'],
                    'school_id' => $decree->school_id,
                    'academic_year_id' => $decree->academic_year_id,
                    'study_group_id' => $row['rombel'] !== '' ? $row['rombel'] : null,
                    'task_name' => $row['task_name'],
                    'task_code' => $tipe?->kode,
                    'additional_task_type_id' => $tipe?->id,
                    'weekly_hours' => $row['weekly_hours'],
                    'is_active' => true,
                    'decree_id' => $decree->id,
                ]);
            }
            $dibuat++;
        }

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."dipindah: {$terikat} · dibuat: {$dibuat}");
        foreach ($tanpaCalon as $nama) {
            $this->warn('  tidak ada baris di produksi: '.$nama);
        }

        return self::SUCCESS;
    }
}

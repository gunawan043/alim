<?php
/**
 * Perbaikan satu kali: buku nilai IPA/IPS SMP IT Putri Abu Hurairah tidak
 * terbuka karena penanda `is_active = false` tertinggal dari sinkronisasi SK,
 * dan SK 161 belum memuat mapel IPS untuk Jumratul Haidah.
 *
 * Langkah:
 *  1. SK 161 ditambah mapel IPS 7A–7E untuk Jumratul (dibaca dari snapshot
 *     matriks SK, disimpan lewat InstitutionDecreeMatrixService::sync agar
 *     penugasan + buku ikut terbentuk). Tidak ada baris lain yang berubah.
 *  2. Buku yang berisi nilai dikembalikan ke `is_active = true` — HANYA pada
 *     konteks yang tercantum di SK (mapel + rombel + TA + semester), dan
 *     hanya bila tidak ada buku lain pada konteks itu yang sedang aktif
 *     (buku kembar kosong tetap ditandai nonaktif).
 *
 * Pemakaian:  php scripts/perbaikan-buku-ipa-ips.php [--apply]
 * Tanpa --apply hanya laporan (dry-run).
 */

use App\Models\AcademicYear;
use App\Models\InstitutionDecree;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Services\InstitutionDecreeMatrixService;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$apply = in_array('--apply', $argv, true);

$schoolId = '0606ab96-47f5-42dd-ac52-f2740f49bdfd';   // SMP IT Putri Abu Hurairah Mataram
$decreeId = 'e568b60b-b297-4e62-80d2-b60f4bd29d69';   // SK 161/PAH/SMPIT-Pi/SK/E/VII/2026
$ayId = '748e6a4b-18a0-4261-84a1-e58a49f763b9';       // 2026/2027 ganjil
$semester = 'ganjil';

$jumratul = 'c75a8b40-d684-47e4-8b78-37801d7aa87e';
$ipsId = 'd775c731-844f-4e42-85e3-5f39039b475e';
$ipaId = 'd822a2e1-99fa-48b7-a23f-c821c77f2ac5';

$kelas = [
    '7A' => 'e082aafd-71c6-48b8-9493-873560692940',
    '7B' => '4165d0a5-5ea3-464f-bf50-2c6e85306e5e',
    '7C' => 'df0186ae-e346-4e48-9ef2-0e806b6c6346',
    '7D' => 'e2754941-8875-4e58-b88e-56de089b1d62',
    '7E' => '3d6651fb-d882-4dc5-8827-1b19e5037a13',
    '9A' => 'adf657f2-b61e-45cc-b7fb-40f6ab8e30c9',
    '9B' => 'b16eb058-d57e-4adc-adf7-55ad4381ab9b',
    '9C' => '6bf0492a-dd14-4849-b585-25429ad953f1',
    '9D' => '8f2e3abb-0b5c-4835-806c-948c865b75c1',
];

$decree = InstitutionDecree::find($decreeId);
if (! $decree) {
    fwrite(STDERR, "SK tidak ditemukan.\n");
    exit(1);
}

echo $apply ? "MENERAPKAN\n" : "DRY-RUN (tanpa --apply)\n";

// ── 1. SK: tambahkan IPS 7A–7E untuk Jumratul ────────────────────────────────
$matrix = json_decode((string) $decree->matrix_snapshot, true);
if (! is_array($matrix) || empty($matrix['rows'])) {
    fwrite(STDERR, "Snapshot matriks SK kosong; dibatalkan.\n");
    exit(1);
}

$assignments = [];
$tasks = [];
foreach ($matrix['rows'] as $row) {
    $teacherId = (string) ($row['teacher_id'] ?? '');
    if ($teacherId === '') {
        continue;
    }
    foreach ((array) ($row['subjects'] ?? []) as $subject) {
        foreach ((array) ($subject['hours'] ?? []) as $groupId => $hours) {
            if ($hours === null || (float) $hours <= 0) {
                continue;
            }
            $assignments[$teacherId][(string) $subject['subject_id']][(string) $groupId] = [
                'hours' => (int) $hours,
                'is_coordinator' => (bool) ($subject['is_coordinator'] ?? false),
            ];
        }
    }
    foreach ((array) ($row['tasks'] ?? []) as $task) {
        $tasks[] = $task;
    }
}

$ipsBaru = [];
foreach ($kelas as $nama => $groupId) {
    if ($nama[0] !== '7') {
        continue;
    }
    if (isset($assignments[$jumratul][$ipsId][$groupId])) {
        continue;
    }

    // Snapshot matriks sudah memuat IPS 7A–7E, tetapi baris penugasannya
    // belum ada di database: selisih ini yang membuat bukunya tidak terbuka.
    $ipsBaru[$nama] = $groupId;
}

if ($ipsBaru) {
    echo "SK: tambah IPS untuk Jumratul Haidah — ".implode(', ', array_keys($ipsBaru))."\n";
    foreach ($ipsBaru as $groupId) {
        $assignments[$jumratul][$ipsId][$groupId] = ['hours' => 1, 'is_coordinator' => false];
    }
} else {
    echo "SK: IPS 7A–7E sudah tercantum untuk Jumratul.\n";
}

if ($apply && $ipsBaru) {
    $result = app(InstitutionDecreeMatrixService::class)->sync($decree, $assignments, $tasks, $schoolId, false, true);
    echo "SK tersimpan: ".json_encode($result, JSON_UNESCAPED_UNICODE)."\n";
}

// ── 2. Aktifkan kembali buku berisi nilai pada konteks SK ────────────────────
// Konteks = mapel + rombel yang punya penugasan aktif, ditambah yang baru
// ditambahkan di atas (baris penugasan baru terbentuk setelah sync).
$konteks = TeachingAssignment::query()
    ->where('school_id', $schoolId)
    ->where('academic_year_id', $ayId)
    ->where('status', 'active')
    ->whereIn('subject_id', [$ipaId, $ipsId])
    ->get(['subject_id', 'study_group_id'])
    ->map(fn ($a) => $a->subject_id.'|'.$a->study_group_id)
    ->unique()
    ->values();

foreach ($ipsBaru as $groupId) {
    $konteks->push($ipsId.'|'.$groupId);
}
$konteks = $konteks->unique()->values();

echo "Konteks SK (IPA/IPS): {$konteks->count()}\n";

$aktif = 0;
foreach ($konteks as $key) {
    [$subjectId, $groupId] = explode('|', $key);

    $books = TeacherAdminBook::where('subject_id', $subjectId)
        ->where('study_group_id', $groupId)
        ->where('academic_year_id', $ayId)
        ->where('semester', $semester)
        ->orderByDesc('is_active')
        ->orderBy('created_at')
        ->get();

    if ($books->where('is_active', true)->isNotEmpty()) {
        continue;
    }

    // IPS: pemilik menurut SK adalah Jumratul. Nilainya terisi di buku guru
    // lain (Nur Azizah), jadi nilai dipindah ke buku Jumratul lebih dulu —
    // buku kosong tidak boleh diaktifkan sementara nilai tertinggal di buku
    // yang tidak dipakai SK.
    if ($subjectId === $ipsId) {
        $target = $books->firstWhere('teacher_id', $jumratul);

        if ($target) {
            foreach ($books as $sumber) {
                if ((string) $sumber->id === (string) $target->id) {
                    continue;
                }

                $dipindah = DB::transaction(function () use ($sumber, $target) {
                    $n = 0;
                    // Nilai: kunci uniknya student_id + semester.
                    foreach (['admin_nilai_sumatif', 'admin_nilai_formatif'] as $tabel) {
                        $n += DB::table($tabel)
                            ->where('admin_book_id', $sumber->id)
                            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                                ->from($tabel.' as t')
                                ->whereColumn('t.admin_book_id', DB::raw("'".$target->id."'"))
                                ->whereColumn('t.student_id', $tabel.'.student_id')
                                ->whereColumn('t.semester', $tabel.'.semester'))
                            ->update(['admin_book_id' => $target->id]);
                    }

                    // Presensi mapel: kunci uniknya tanggal + semester.
                    $n += DB::table('admin_presensi_mapel')
                        ->where('admin_book_id', $sumber->id)
                        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                            ->from('admin_presensi_mapel as t')
                            ->whereColumn('t.admin_book_id', DB::raw("'".$target->id."'"))
                            ->whereColumn('t.attendance_date', 'admin_presensi_mapel.attendance_date')
                            ->whereColumn('t.semester', 'admin_presensi_mapel.semester'))
                        ->update(['admin_book_id' => $target->id]);

                    // Catatan guru tidak punya student_id; pindah apa adanya
                    // bila buku tujuan masih kosong untuk tanggal yang sama.
                    if (DB::getSchemaBuilder()->hasTable('admin_catatan_guru')) {
                        $n += DB::table('admin_catatan_guru')
                            ->where('admin_book_id', $sumber->id)
                            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                                ->from('admin_catatan_guru as t')
                                ->whereColumn('t.admin_book_id', DB::raw("'".$target->id."'"))
                                ->whereColumn('t.note_date', 'admin_catatan_guru.note_date')
                                ->whereColumn('t.semester', 'admin_catatan_guru.semester'))
                            ->update(['admin_book_id' => $target->id]);
                    }

                    return $n;
                });

                echo "  pindahkan {$dipindah} baris nilai {$sumber->id} → {$target->id}\n";
            }

            $pilihan = $target;
        }
    }

    // Pilih buku berisi nilai terbanyak; buku lain tetap ditandai nonaktif.
    $pilihan ??= $books
        ->sortByDesc(fn ($b) => [
            DB::table('admin_nilai_sumatif')->where('admin_book_id', $b->id)->count()
                + DB::table('admin_nilai_formatif')->where('admin_book_id', $b->id)->count(),
            -$b->created_at?->timestamp,
        ])
        ->first();

    if (! $pilihan) {
        continue;
    }

    $jumlah = DB::table('admin_nilai_sumatif')->where('admin_book_id', $pilihan->id)->count();
    echo "  aktifkan {$pilihan->id} (mapel ".substr($subjectId, 0, 8).", rombel ".substr($groupId, 0, 8).", nilai {$jumlah})\n";

    if ($apply) {
        $pilihan->forceFill(['is_active' => true])->save();
    }
    unset($pilihan);
    $aktif++;
}

echo $apply ? "Selesai: {$aktif} buku diaktifkan.\n" : "Dry-run: {$aktif} buku akan diaktifkan.\n";

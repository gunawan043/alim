<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Master jurusan per sekolah (Kelas 11 & 12).
 *
 * Sebelumnya pilihan jurusan terkunci pada ipa/ips/bahasa di kode program.
 * Sekarang daftar jurusan disimpan sebagai data master agar sekolah bisa
 * menambah jurusan sendiri (mis. Tahfidz, Bahasa Arab).
 *
 * `code` adalah nilai yang disimpan pada study_groups.peminatan dan
 * grade_level_subjects.track — data lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tracks')) {
            Schema::create('tracks', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('school_id');
                $table->string('name', 60);
                $table->string('code', 40);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['school_id', 'code']);
                $table->index(['school_id', 'is_active']);
            });
        }

        $this->seedDefaults();
    }

    public function down(): void
    {
        Schema::dropIfExists('tracks');
    }

    /**
     * Jurusan dasar untuk sekolah yang sudah memakai penjurusan, ditambah
     * kode apa pun yang sudah terlanjur dipakai pada rombel/mapel.
     */
    private function seedDefaults(): void
    {
        $now = now();

        $schoolIds = collect()
            ->merge(DB::table('study_groups')->whereNotNull('peminatan')->where('peminatan', '!=', '')->pluck('school_id'))
            ->merge(DB::table('grade_level_subjects')->whereNotNull('track')->where('track', '!=', '')->join('grade_levels', 'grade_levels.id', '=', 'grade_level_subjects.grade_level_id')->pluck('grade_levels.school_id'))
            ->filter()
            ->unique()
            ->values();

        if ($schoolIds->isEmpty()) {
            return;
        }

        $defaults = [
            'ipa' => 'IPA',
            'ips' => 'IPS',
            'bahasa' => 'Bahasa',
        ];

        foreach ($schoolIds as $schoolId) {
            $usedCodes = collect()
                ->merge(DB::table('study_groups')->where('school_id', $schoolId)->whereNotNull('peminatan')->pluck('peminatan'))
                ->merge(
                    DB::table('grade_level_subjects')
                        ->whereNotNull('track')
                        ->where('track', '!=', '')
                        ->whereIn('grade_level_id', DB::table('grade_levels')->where('school_id', $schoolId)->select('id'))
                        ->pluck('track')
                )
                ->map(fn ($code) => Str::lower(Str::slug((string) $code, '_')))
                ->filter()
                ->unique()
                ->values();

            if ($usedCodes->isEmpty()) {
                continue;
            }

            $sort = 0;

            foreach ($usedCodes as $code) {
                $exists = DB::table('tracks')->where('school_id', $schoolId)->where('code', $code)->exists();

                if ($exists) {
                    continue;
                }

                DB::table('tracks')->insert([
                    'id' => (string) Str::uuid(),
                    'school_id' => $schoolId,
                    'name' => $defaults[$code] ?? Str::headline(str_replace('_', ' ', $code)),
                    'code' => $code,
                    'sort_order' => $sort++,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Kode yang dipakai data lama tetapi belum terbaca di atas
            // (mis. spasi) tetap ditampilkan apa adanya.
            $legacy = DB::table('study_groups')
                ->where('school_id', $schoolId)
                ->whereNotNull('peminatan')
                ->where('peminatan', '!=', '')
                ->distinct()
                ->pluck('peminatan');

            foreach ($legacy as $code) {
                $normalized = Str::lower(Str::slug((string) $code, '_'));

                if ($normalized === '' || $normalized === (string) $code) {
                    continue;
                }

                if (! DB::table('tracks')->where('school_id', $schoolId)->where('code', $normalized)->exists()) {
                    continue;
                }

                // Samakan nilai lama agar cocok dengan kode master.
                DB::table('study_groups')->where('school_id', $schoolId)->where('peminatan', $code)->update(['peminatan' => $normalized]);
            }
        }
    }
};

<?php

namespace App\Support;

use App\Models\TeacherAdminBook;

/**
 * Penanda mapel Hadits.
 *
 * Mapel Hadits punya kolom tambahan "Jumlah Hafalan" di buku nilai dan
 * leger. Pencocokan memakai kata utuh agar mapel lain yang hanya memuat
 * kata "hadits" di dalam nama panjangnya (mis. "Hafalan Hadits") tetap
 * dibedakan bila perlu, dan toleran terhadap ejaan Hadits/Hadis/Hadist.
 */
class HaditsSubject
{
    public static function is(?string $subjectName): bool
    {
        $name = mb_strtolower(trim((string) $subjectName));

        if ($name === '') {
            return false;
        }

        // Seragamkan tanda baca agar pencocokan kata tidak meleset.
        $name = str_replace(['’', "'", '`', '-', '_', '/'], ' ', $name);
        $name = (string) preg_replace('/\s+/', ' ', $name);

        return (bool) preg_match('/\bha(?:di|dhi)(?:ts|st|s)\b/', $name);
    }

    public static function isForBook(?TeacherAdminBook $book): bool
    {
        return self::is($book?->subject?->name);
    }
}

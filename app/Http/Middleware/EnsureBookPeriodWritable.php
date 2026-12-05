<?php

namespace App\Http\Middleware;

use App\Models\AcademicYear;
use App\Models\TeacherAdminBook;
use App\Services\AcademicPeriodService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ARSIP PERIODE: blokir perubahan buku nilai (guru mapel) yang periode
 * tahun ajarannya sudah ditutup (terkunci), bukan TA aktif, atau berada
 * pada semester yang tidak sedang berjalan.
 */
class EnsureBookPeriodWritable
{
    public function __construct(private readonly AcademicPeriodService $periods) {}

    public function handle(Request $request, Closure $next): Response
    {
        $bookId = $request->route('adminBookId');

        if ($bookId) {
            $book = TeacherAdminBook::query()->find($bookId);

            if ($book) {
                $this->periods->assertWritable($book->academic_year_id, 'Buku nilai');

                // Tahun ajaran bisa punya dua semester. Buku semester genap
                // pada TA yang sedang ganjil bukan periode aktif: jangan
                // sampai tautan langsung dipakai untuk menulis nilai baru.
                $activeYear = AcademicYear::query()->where('is_active', true)->first();
                $activeSemester = $activeYear?->semester ?: 'ganjil';

                if ($activeYear
                    && (string) $book->academic_year_id === (string) $activeYear->id
                    && (string) $book->semester !== (string) $activeSemester) {
                    abort(
                        403,
                        'Buku nilai semester '.ucfirst((string) $book->semester)
                        .' bukan periode aktif (semester '.ucfirst($activeSemester).'). '
                        .'Buku ini hanya dapat dibaca.'
                    );
                }
            }
        }

        return $next($request);
    }
}

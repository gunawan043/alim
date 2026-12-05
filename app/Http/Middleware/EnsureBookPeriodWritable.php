<?php

namespace App\Http\Middleware;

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
        // Jalur guru mapel memakai route param; jalur leger/wali mengirim
        // admin_book_id lewat body. Keduanya harus melewati gerbang yang sama.
        $bookId = $request->route('adminBookId') ?: $request->input('admin_book_id');

        if ($bookId) {
            $book = TeacherAdminBook::query()->find($bookId);

            if ($book) {
                $this->periods->assertBookWritable($book, 'Buku nilai');
            }
        }

        return $next($request);
    }
}

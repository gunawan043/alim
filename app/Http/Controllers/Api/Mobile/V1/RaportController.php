<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\NilaiSumatif;
use App\Models\PembiasaanPagi;
use App\Models\RaportRegistration;
use App\Models\StudentHealthCheckup;
use App\Models\WaliSantri;
use App\Services\GuardianGradeColumnService;
use App\Services\SumatifHarianService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RaportController extends Controller
{
    // ── GET /api/mobile/v1/raport/status ───────────────────────────────

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $schoolId = $request->attributes->get('schoolContextId');

        $studentIds = WaliSantri::where('user_id', $user->id)
            ->operational()
            ->pluck('student_id');

        $query = RaportRegistration::whereIn('student_id', $studentIds)
            ->where('is_published', true);

        if ($schoolId) {
            // academic_years tidak lagi memiliki school_id — scope lewat santri.
            $query->whereHas('student', fn ($q) => $q->where('school_id', $schoolId));
        }

        $registrations = $query->orderByDesc('created_at')
            ->take(10)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'student_id' => $r->student_id,
                'student_name' => $r->student?->name,
                'study_group' => $r->studyGroup?->name,
                'semester' => $r->semester,
                'tahun_ajaran' => $r->academicYear?->name ?? '',
                'status' => $r->status,
                'status_label' => $this->raportStatusLabel($r->status),
                'is_published' => $r->isPublished(),
                'pipeline_status' => $r->pipeline_status,
                'published_at' => $r->published_at?->toIso8601String(),
                'finalized_at' => $r->finalized_at?->toIso8601String(),
            ]);

        $anyPublished = $registrations->isNotEmpty();

        return response()->json([
            'success' => true,
            'data' => [
                'registrations' => $registrations,
                'is_published' => $anyPublished,
                'tahun_ajaran' => AcademicYear::orderByDesc('start_date')->first()?->name,
            ],
        ]);
    }

    // ── GET /api/mobile/v1/raport/{student_id} ────────────────────────

    public function show(Request $request, string $studentId): JsonResponse
    {
        $user = $request->user();
        $schoolId = $request->attributes->get('schoolContextId');

        $waliLink = WaliSantri::where('user_id', $user->id)
            ->where('student_id', $studentId)
            ->operational()
            ->first();

        if (! $waliLink) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'STUDENT_NOT_FOUND',
                    'message' => 'Santri tidak ditemukan dalam daftar wali.',
                ],
            ], 403);
        }

        $query = RaportRegistration::where('student_id', $studentId)->forWaliPeriod($request->query());

        if ($schoolId) {
            $query->whereHas('student', fn ($q) => $q->where('school_id', $schoolId));
        }

        // Hanya rapor yang sudah dipublikasikan yang boleh dilihat wali.
        $reg = (clone $query)->where('is_published', true)->latest('created_at')->orderByDesc('id')->first();

        if (! $reg) {
            $hasRegistration = (clone $query)->exists();

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => $hasRegistration ? 'RAPORT_NOT_PUBLISHED' : 'RAPORT_NOT_FOUND',
                    'message' => $hasRegistration
                        ? 'Rapor belum dipublikasikan oleh sekolah.'
                        : 'Belum ada data raport untuk santri ini.',
                ],
            ], $hasRegistration ? 403 : 404);
        }

        $regWithRelations = $reg->loadMissing(['academicYear', 'student']);

        // Fetch NilaiSumatif entries — tabel: admin_nilai_sumatif, mapel via admin book.
        $sumatifService = app(SumatifHarianService::class);

        $nilai = NilaiSumatif::with('adminBook.subject')
            ->where('student_id', $studentId)
            ->where('academic_year_id', $reg->academic_year_id)
            ->where('semester', $reg->semester)
            ->whereHas('adminBook', fn ($q) => $q->whereNotNull('published_at'))
            ->get()
            ->map(function ($row) use ($sumatifService) {
                $payload = [
                    'id' => $row->id,
                    'subject_name' => $row->adminBook?->subject?->name,
                    's1' => $row->s1,
                    's2' => $row->s2,
                    's3' => $row->s3,
                    's4' => $row->s4,
                    's5' => $row->s5,
                    's6' => $row->s6,
                    'sumatif_harian' => $row->sumatif_harian,
                    'kolom_sumatif' => $sumatifService->columnsFor($row->adminBook),
                    'rs' => $row->rs,
                    'sts_murni' => $row->sts_murni,
                    'sts' => $row->sts,
                    'raport_sts' => $row->raport_sts,
                    'sas_murni' => $row->sas_murni,
                    'sas' => $row->sas,
                    'rsa' => $row->rsa,
                    'nr_murni' => $row->nr_murni,
                    'nr_final' => $row->nr_final,
                    'ket' => $row->ket,
                ];

                return $row->adminBook
                    ? GuardianGradeColumnService::filterPayload($payload, $row->adminBook)
                    : $payload;
            });

        // Get Pembiasaan data
        $pembiasaan = PembiasaanPagi::where('student_id', $studentId)
            ->where('academic_year_id', $reg->academic_year_id)
            ->where('semester', $reg->semester)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'skor_doa' => $p->skor_doa,
                'skor_hiwar' => $p->skor_hiwar,
                'skor_conversation' => $p->skor_conversation,
            ]);

        // Get Health data
        $health = StudentHealthCheckup::where('student_id', $studentId)
            ->where('academic_year_id', $reg->academic_year_id)
            ->orderByDesc('checkup_date')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'registrasi' => [
                    'id' => $reg->id,
                    'student_id' => $reg->student_id,
                    'student_name' => $regWithRelations->student?->name,
                    'study_group' => $regWithRelations->studyGroup?->name,
                    'semester' => $reg->semester,
                    'tahun_ajaran' => $regWithRelations->academicYear?->name ?? '',
                    'status' => $reg->status,
                    'status_label' => $this->raportStatusLabel($reg->status),
                    'is_published' => $reg->isPublished(),
                    'pipeline_status' => $reg->pipeline_status,
                    'published_at' => $reg->published_at?->toIso8601String(),
                    'final_score' => $reg->final_score,
                    'predicate' => $reg->predicate,
                    'class_rank' => $reg->class_rank,
                    'catatan_wali' => $reg->homeroom_note,
                    'finalized_at' => $reg->finalized_at?->toIso8601String(),
                ],
                'nilai' => $nilai,
                'pembiasaan' => $pembiasaan,
                'health_check' => $health ? [
                    'checkup_date' => $health->checkup_date?->toIso8601String(),
                    'checkup_type' => $health->checkup_type,
                    'height_cm' => $health->height_cm,
                    'weight_kg' => $health->weight_kg,
                    'bmi' => $health->bmi,
                    'bmi_category' => $health->bmi_category,
                    'vision_left' => $health->vision_left,
                    'vision_right' => $health->vision_right,
                    'notes' => $health->notes,
                ] : null,
            ],
        ]);
    }

    private function raportStatusLabel(?string $status): string
    {
        return match ($status) {
            'registered' => 'Terdaftar',
            'in_progress' => 'Dalam Proses',
            'completed' => 'Selesai',
            'published' => 'Diterbitkan',
            default => $status ?? 'Unknown',
        };
    }
}

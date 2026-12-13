<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Services\Media\InstagramFeedService;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/mobile/v1/{userId}/wali/instagram — postingan terbaru Instagram
 * resmi pondok untuk Beranda (lihat InstagramFeedService).
 */
class WaliInstagramController extends Controller
{
    public function index(InstagramFeedService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $service->feed(),
        ]);
    }
}

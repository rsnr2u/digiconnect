<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\Geo\GeoMetricsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §21/§33 `GET .../geo`: the website's deterministic, versioned GEO
 * metrics (spec §21's AI Visibility Score/Mention Rate/Citation Rate/
 * Competitor Share/Topic Visibility) computed live from stored
 * `geo_runs` data. See `GeoMetricsService`.
 */
class GeoMetricsController extends Controller
{
    public function show(Request $request, Website $website, GeoMetricsService $metrics): JsonResponse
    {
        $this->authorize('view', $website);

        return ApiResponse::success($metrics->compute($website));
    }
}

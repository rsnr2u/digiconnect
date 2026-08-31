<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\Geo\GeoMetricsService;
use App\Services\Reporting\ReportingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §26 "Reporting" -- three read-only reports assembled from data
 * every earlier phase already computed (see `ReportingService`'s
 * docblock). Any org member can view a report, the same `view` threshold
 * as the website itself and every other read-only website resource
 * (findings/opportunities/analysis) -- a report isn't a management
 * action.
 */
class ReportingController extends Controller
{
    public function overview(Request $request, Website $website, ReportingService $reports, GeoMetricsService $geoMetrics): JsonResponse
    {
        $this->authorize('view', $website);

        return ApiResponse::success($reports->overview($website, $geoMetrics));
    }

    public function seo(Request $request, Website $website, ReportingService $reports): JsonResponse
    {
        $this->authorize('view', $website);

        return ApiResponse::success($reports->seo($website));
    }

    public function aiVisibility(Request $request, Website $website, ReportingService $reports, GeoMetricsService $geoMetrics): JsonResponse
    {
        $this->authorize('view', $website);

        return ApiResponse::success($reports->aiVisibility($website, $geoMetrics));
    }
}

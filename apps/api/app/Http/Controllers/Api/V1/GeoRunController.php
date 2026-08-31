<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Ai\AiQuotaExceededException;
use App\Http\Controllers\Controller;
use App\Jobs\RunGeoQueryJob;
use App\Models\Website;
use App\Services\Ai\AiUsageService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §21/§33 `POST .../geo/run`: runs every active monitored query for
 * this website through the GEO Agent for real (spec §14) -- one
 * `RunGeoQueryJob` per active query, each a real AI call (spec §38
 * cost-controlled, same `ai` queue/quota machinery as content
 * generation). 422 if there's nothing to run.
 */
class GeoRunController extends Controller
{
    public function store(Request $request, Website $website, AiUsageService $usage): JsonResponse
    {
        $this->authorize('manageGeo', $website);

        $activeQueries = $website->geoQueries()->where('is_active', true)->get();

        if ($activeQueries->isEmpty()) {
            return ApiResponse::error(
                'NO_ACTIVE_GEO_QUERIES',
                'Add at least one monitored query before running GEO analysis.',
                status: 422,
            );
        }

        try {
            // Checked for the whole batch up front (spec §38) -- an
            // organization with fewer credits left than active queries
            // never gets a partially-run batch.
            $usage->checkQuota($website->organization, credits: $activeQueries->count());
        } catch (AiQuotaExceededException $e) {
            return ApiResponse::error('AI_QUOTA_EXCEEDED', $e->getMessage(), status: 402);
        }

        foreach ($activeQueries as $geoQuery) {
            RunGeoQueryJob::dispatch($geoQuery->id);
        }

        return ApiResponse::success(['queries_queued' => $activeQueries->count()]);
    }
}

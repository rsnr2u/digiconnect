<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreGeoQueryRequest;
use App\Http\Resources\GeoQueryResource;
use App\Http\Resources\GeoRunResource;
use App\Models\GeoQuery;
use App\Models\Website;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §21 GEO monitored-query CRUD. Manual entry only, like Phase 8's
 * keywords/competitors -- spec §21 gives no automated query-discovery
 * requirement. Running a query (a real AI call) is a separate endpoint
 * (`GeoRunController`), same "CRUD vs. trigger" split as the keyword/
 * ranking and competitor/analyze pairs.
 */
class GeoQueryController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $queries = $website->geoQueries()->orderByDesc('created_at')->get();

        return ApiResponse::success(GeoQueryResource::collection($queries));
    }

    public function store(StoreGeoQueryRequest $request, Website $website, FeatureService $features): JsonResponse
    {
        try {
            $features->assertFeatureEnabled($website->organization, 'geo', 'GEO monitored queries');
        } catch (PlanFeatureUnavailableException $e) {
            return ApiResponse::error('PLAN_FEATURE_UNAVAILABLE', $e->getMessage(), status: 402);
        }

        $geoQuery = $website->geoQueries()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
            'is_active' => true,
        ]);

        return ApiResponse::success(new GeoQueryResource($geoQuery), status: 201);
    }

    public function destroy(Request $request, Website $website, GeoQuery $geoQuery): JsonResponse
    {
        $this->authorize('manageGeo', $website);
        abort_if($geoQuery->website_id !== $website->id, 404);

        $geoQuery->delete();

        return ApiResponse::success(['message' => 'Monitored query removed.']);
    }

    public function runs(Request $request, Website $website, GeoQuery $geoQuery): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($geoQuery->website_id !== $website->id, 404);

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $runs = $geoQuery->runs()->with(['mentions', 'citations'])->latest('created_at')->paginate($perPage);

        return ApiResponse::success(GeoRunResource::collection($runs->items()), [
            'current_page' => $runs->currentPage(),
            'last_page' => $runs->lastPage(),
            'total' => $runs->total(),
            'per_page' => $runs->perPage(),
        ]);
    }
}

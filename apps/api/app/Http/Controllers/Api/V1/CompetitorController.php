<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompetitorStatus;
use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreCompetitorRequest;
use App\Http\Resources\CompetitorPageResource;
use App\Http\Resources\CompetitorResource;
use App\Jobs\CrawlCompetitorJob;
use App\Models\Competitor;
use App\Models\Website;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CompetitorController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $competitors = $website->competitors()->withCount('pages')->orderBy('name')->get();

        return ApiResponse::success(CompetitorResource::collection($competitors));
    }

    public function store(StoreCompetitorRequest $request, Website $website, FeatureService $features): JsonResponse
    {
        try {
            $features->assertFeatureEnabled($website->organization, 'competitor_analysis', 'Competitor analysis');
        } catch (PlanFeatureUnavailableException $e) {
            return ApiResponse::error('PLAN_FEATURE_UNAVAILABLE', $e->getMessage(), status: 402);
        }

        $domain = Str::of(parse_url($request->validated('url'), PHP_URL_HOST) ?? '')->lower()->toString();

        // 'status' set explicitly -- see KeywordController::store's
        // comment for why relying on the migration's DB default alone
        // leaves the in-memory model's attribute null until a fresh().
        $competitor = $website->competitors()->create([
            'name' => $request->validated('name'),
            'domain' => $domain,
            'url' => $request->validated('url'),
            'notes' => $request->validated('notes'),
            'created_by' => $request->user()->id,
            'status' => CompetitorStatus::Active,
        ]);

        return ApiResponse::success(new CompetitorResource($competitor), status: 201);
    }

    public function show(Request $request, Website $website, Competitor $competitor): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($competitor->website_id !== $website->id, 404);

        return ApiResponse::success(new CompetitorResource($competitor->loadCount('pages')));
    }

    public function destroy(Request $request, Website $website, Competitor $competitor): JsonResponse
    {
        $this->authorize('manageCompetitors', $website);
        abort_if($competitor->website_id !== $website->id, 404);

        $competitor->delete();

        return ApiResponse::success(['message' => 'Competitor removed.']);
    }

    public function pages(Request $request, Website $website, Competitor $competitor): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($competitor->website_id !== $website->id, 404);

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $pages = $competitor->pages()->orderBy('url')->paginate($perPage);

        return ApiResponse::success(CompetitorPageResource::collection($pages->items()), [
            'current_page' => $pages->currentPage(),
            'last_page' => $pages->lastPage(),
            'total' => $pages->total(),
            'per_page' => $pages->perPage(),
        ]);
    }

    /**
     * Triggers a crawl of the competitor's site + gap analysis against
     * the tenant's own latest crawl (spec §20). 422 if the tenant
     * hasn't crawled their own site yet -- there's nothing to compare
     * against.
     */
    public function analyze(Request $request, Website $website, Competitor $competitor): JsonResponse
    {
        $this->authorize('manageCompetitors', $website);
        abort_if($competitor->website_id !== $website->id, 404);

        if ($website->latestCrawlRun() === null) {
            return ApiResponse::error(
                'WEBSITE_NOT_CRAWLED',
                'Crawl your own website at least once before running a competitor gap analysis.',
                status: 422,
            );
        }

        CrawlCompetitorJob::dispatch($competitor->id);

        return ApiResponse::success(new CompetitorResource($competitor));
    }
}

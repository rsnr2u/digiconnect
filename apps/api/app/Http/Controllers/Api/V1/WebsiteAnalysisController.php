<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CrawlStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreWebsiteAnalysisRequest;
use App\Http\Resources\SeoScoreResource;
use App\Jobs\AnalyzeWebsiteJob;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class WebsiteAnalysisController extends Controller
{
    /**
     * Manually (re)run analysis against the latest completed crawl --
     * usually unnecessary, since a successful crawl already chains into
     * this automatically (`CrawlWebsiteJob`), but useful after a scoring
     * rule change or to retry a failed analysis without re-crawling.
     */
    public function store(StoreWebsiteAnalysisRequest $request, Website $website): JsonResponse
    {
        $latestRun = $website->latestCrawlRun();

        if ($latestRun === null || $latestRun->status !== CrawlStatus::Completed) {
            throw ValidationException::withMessages([
                'website' => 'This website needs a completed crawl before it can be analyzed.',
            ]);
        }

        AnalyzeWebsiteJob::dispatch($latestRun->id);

        return ApiResponse::success(['message' => 'Analysis started.'], status: 202);
    }

    public function show(Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $latestScore = $website->latestSeoScore();

        if ($latestScore === null) {
            return ApiResponse::error('NOT_FOUND', 'This website has not been analyzed yet.', status: 404);
        }

        return ApiResponse::success(new SeoScoreResource($latestScore));
    }
}

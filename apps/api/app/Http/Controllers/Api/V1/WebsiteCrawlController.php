<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CrawlStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreWebsiteCrawlRequest;
use App\Http\Resources\CrawlRunResource;
use App\Jobs\CrawlWebsiteJob;
use App\Models\CrawlRun;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class WebsiteCrawlController extends Controller
{
    public function store(StoreWebsiteCrawlRequest $request, Website $website): JsonResponse
    {
        if (! $website->status->canBeCrawled()) {
            throw ValidationException::withMessages([
                'website' => 'This website must be verified before it can be crawled.',
            ]);
        }

        $hasActiveRun = $website->crawlRuns()
            ->whereIn('status', [CrawlStatus::Queued, CrawlStatus::Running])
            ->exists();

        if ($hasActiveRun) {
            throw ValidationException::withMessages([
                'website' => 'A crawl is already in progress for this website.',
            ]);
        }

        $validated = $request->validated();

        $crawlRun = CrawlRun::create([
            'website_id' => $website->id,
            'triggered_by' => $request->user()->id,
            'status' => CrawlStatus::Queued,
            'max_pages' => $validated['max_pages'] ?? config('crawler.default_max_pages'),
            'max_depth' => $validated['max_depth'] ?? config('crawler.default_max_depth'),
            'crawl_delay_ms' => $validated['crawl_delay_ms'] ?? config('crawler.default_crawl_delay_ms'),
        ]);

        CrawlWebsiteJob::dispatch($crawlRun->id);

        // Refresh: on the `sync` queue connection (local dev without
        // Horizon running, and the default in tests) the job above just
        // ran inline and already moved this row past "queued" -- the
        // in-memory $crawlRun instance predates that. On a real queue
        // this is a no-op (nothing's run yet), so it's correct either way.
        return ApiResponse::success(new CrawlRunResource($crawlRun->refresh()), status: 201);
    }

    public function show(Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $latest = $website->latestCrawlRun();

        if ($latest === null) {
            return ApiResponse::error('NOT_FOUND', 'No crawl has been run for this website yet.', status: 404);
        }

        return ApiResponse::success(new CrawlRunResource($latest));
    }
}

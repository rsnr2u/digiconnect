<?php

namespace App\Jobs;

use App\Models\Competitor;
use App\Models\Opportunity;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs the Competitor Gap engine (spec §20) comparing a competitor's
 * just-crawled pages against the tenant website's own latest crawl.
 * Deterministic, no AI call -- see apps/intelligence's
 * app/competitors/engine.py. Same "bonus layer, never touches
 * websites.status" shape as DiscoverOpportunitiesJob/
 * DiscoverInternalLinksJob.
 *
 * Idempotent per (crawl_run_id, competitor_id) -- re-running this
 * competitor's analysis never duplicates its own gaps and never touches
 * another competitor's.
 */
class DiscoverCompetitorGapsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 120;

    public function __construct(public readonly string $competitorId)
    {
        $this->queue = 'crawl';
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30];
    }

    public function handle(IntelligenceClient $client): void
    {
        $competitor = Competitor::with('website')->findOrFail($this->competitorId);
        $website = $competitor->website;

        $crawlRun = $website->latestCrawlRun();

        if ($crawlRun === null) {
            // Nothing of the tenant's own to compare against yet.
            Log::info('competitor_gap_skipped_no_crawl', ['competitor_id' => $competitor->id]);

            return;
        }

        $competitorPages = $competitor->pages()->get();

        if ($competitorPages->isEmpty()) {
            return;
        }

        $websitePages = $crawlRun->pages()->get()->map(fn ($page) => [
            'url' => $page->url,
            'normalized_url' => $page->normalized_url,
            'title' => $page->title,
            'meta_description' => $page->meta_description,
            'headings' => (object) ($page->headings ?? []),
            'structured_data' => $page->structured_data ?? [],
            'word_count' => $page->word_count,
        ])->all();

        $competitorPagePayload = $competitorPages->map(fn ($page) => [
            'url' => $page->url,
            'normalized_url' => $page->normalized_url,
            'title' => $page->title,
            'meta_description' => $page->meta_description,
            'headings' => (object) ($page->headings ?? []),
            'structured_data' => $page->structured_data ?? [],
            'word_count' => $page->word_count,
        ])->all();

        $websiteContext = [
            'business_type' => $website->business_type,
            'industry' => $website->industry,
            'target_cities' => $website->target_cities ?? [],
            'main_services' => $website->main_services ?? [],
        ];

        // Not caught here -- same reasoning as every other discovery
        // job: letting CompetitorGapReportRequestFailedException
        // propagate is what makes Laravel's queue retry apply.
        $result = $client->generateCompetitorGapReport(
            $website->url,
            $websiteContext,
            $websitePages,
            $competitor->name,
            $competitor->url,
            $competitorPagePayload,
        );

        DB::transaction(function () use ($competitor, $crawlRun, $website, $result): void {
            Opportunity::where('crawl_run_id', $crawlRun->id)
                ->where('competitor_id', $competitor->id)
                ->delete();

            foreach ($result['opportunities'] ?? [] as $opportunity) {
                Opportunity::create([
                    'website_id' => $website->id,
                    'crawl_run_id' => $crawlRun->id,
                    'competitor_id' => $competitor->id,
                    'type' => $opportunity['type'],
                    'title' => $opportunity['title'],
                    'description' => $opportunity['description'],
                    'evidence' => $opportunity['evidence'] ?? [],
                    'priority' => $opportunity['priority'],
                    'impact' => $opportunity['impact'],
                    'difficulty' => $opportunity['difficulty'],
                    'estimated_effort' => $opportunity['estimated_effort'],
                    'recommended_action' => $opportunity['recommended_action'],
                ]);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('competitor_gap_discovery_failed', [
            'competitor_id' => $this->competitorId,
            'error' => $exception?->getMessage(),
        ]);
    }
}

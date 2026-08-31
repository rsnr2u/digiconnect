<?php

namespace App\Jobs;

use App\Models\CrawlRun;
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
 * Runs the SEO opportunity engine (spec §12) over one crawl_run's
 * already-persisted findings/pages and stores the opportunities. Same
 * background job shape as CrawlWebsiteJob/AnalyzeWebsiteJob (spec §31) --
 * see those classes' docblocks for the reasoning, not repeated here.
 *
 * Unlike the crawl->analyze chain, a failure here never changes the
 * website's status -- see AnalyzeWebsiteJob's dispatch call for why.
 */
class DiscoverOpportunitiesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 300;

    public function __construct(public readonly string $crawlRunId)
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
        $crawlRun = CrawlRun::with('website')->findOrFail($this->crawlRunId);
        $website = $crawlRun->website;

        // Idempotent restart, same reasoning as the crawl/analyze jobs.
        // Known limitation (see docs/opportunity-engine.md): this means
        // a user-set status (in_progress/resolved/dismissed) on an
        // opportunity from a previous analysis of this same crawl_run is
        // lost on a manual re-analysis -- proper cross-run dedup/merge is
        // future work, not attempted here.
        $crawlRun->opportunities()->delete();

        $pages = $crawlRun->pages()->get();
        $findings = $crawlRun->findings()->get();

        if ($pages->isEmpty()) {
            return;
        }

        $pagePayload = $pages->map(fn ($page) => [
            'url' => $page->url,
            'normalized_url' => $page->normalized_url,
            'depth' => $page->depth,
            'status_code' => $page->status_code,
            'word_count' => $page->word_count,
            'is_indexable' => $page->is_indexable,
            'structured_data' => $page->structured_data ?? [],
            // (object) cast, not []: Python's PageSummaryInput types this
            // as dict[str, list[str]] -- same empty-array-vs-empty-object
            // gotcha as AnalyzeWebsiteJob's headings/open_graph payload
            // (see docs/seo-engine.md). Added in Phase 9 for
            // AeoOpportunityDetector's question-heading detection.
            'headings' => (object) ($page->headings ?? []),
        ])->all();

        $findingPayload = $findings->map(fn ($finding) => [
            'category' => $finding->category->value,
            'severity' => $finding->severity->value,
            'page' => $finding->page_url,
            'issue' => $finding->issue,
            'score_impact' => $finding->score_impact,
        ])->all();

        $websitePayload = [
            'business_type' => $website->business_type,
            'industry' => $website->industry,
            'target_cities' => $website->target_cities ?? [],
            // Added in Phase 9: main_services feeds AeoOpportunityDetector's
            // entity-coverage check (spec §22); address/phone/opening_hours/
            // service_areas feed LocalSeoOpportunityDetector's NAP-
            // completeness and local-landing-page checks (spec §23).
            'main_services' => $website->main_services ?? [],
            'address' => $website->address,
            'phone' => $website->phone,
            'opening_hours' => (object) ($website->opening_hours ?? []),
            'service_areas' => $website->service_areas ?? [],
        ];

        // Not caught here -- same reasoning as the crawl/analyze jobs:
        // letting OpportunityDiscoveryRequestFailedException propagate is
        // what makes Laravel's queue retry apply.
        $result = $client->discoverOpportunities($website->url, $websitePayload, $pagePayload, $findingPayload);

        $pageIdByNormalizedUrl = $pages->keyBy('normalized_url')->map(fn ($page) => $page->id);

        DB::transaction(function () use ($crawlRun, $website, $result, $pageIdByNormalizedUrl): void {
            foreach ($result['opportunities'] ?? [] as $opportunity) {
                Opportunity::create([
                    'website_id' => $website->id,
                    'crawl_run_id' => $crawlRun->id,
                    'crawled_page_id' => $pageIdByNormalizedUrl->get($opportunity['page_url'] ?? null),
                    'type' => $opportunity['type'],
                    'title' => $opportunity['title'],
                    'description' => $opportunity['description'],
                    'evidence' => $opportunity['evidence'] ?? [],
                    'priority' => $opportunity['priority'],
                    'impact' => $opportunity['impact'],
                    'difficulty' => $opportunity['difficulty'],
                    'estimated_effort' => $opportunity['estimated_effort'],
                    'recommended_action' => $opportunity['recommended_action'],
                    'page_url' => $opportunity['page_url'] ?? null,
                ]);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        // No website-status fallback here -- see this class's docblock.
        // Just make the failure visible in the logs so it isn't silently
        // lost (CLAUDE.md: automation that can't complete flags why).
        Log::warning('opportunity_discovery_failed', [
            'crawl_run_id' => $this->crawlRunId,
            'error' => $exception?->getMessage(),
        ]);
    }
}

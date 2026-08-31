<?php

namespace App\Jobs;

use App\Models\CrawlRun;
use App\Models\InternalLinkOpportunity;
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
 * Runs the Internal Linking Engine (spec §18) over one crawl_run's
 * already-persisted pages. Deterministic, no AI/LLM call and no AI
 * credit cost -- see apps/intelligence's app/internal_links/engine.py.
 * Same background-job shape as DiscoverOpportunitiesJob (spec §31) --
 * chained after analysis alongside it, and a failure here likewise never
 * changes the website's status (a bonus layer on an already-successful
 * analysis, not part of the core "is this website analyzed" contract).
 */
class DiscoverInternalLinksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 120;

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

        // Idempotent restart, same reasoning as DiscoverOpportunitiesJob.
        $crawlRun->internalLinkOpportunities()->delete();

        $pages = $crawlRun->pages()->where('is_indexable', true)->get();

        if ($pages->count() < 2) {
            // Nothing to link between.
            return;
        }

        $pagePayload = $pages->map(fn ($page) => [
            'url' => $page->url,
            'normalized_url' => $page->normalized_url,
            'title' => $page->title,
            'meta_description' => $page->meta_description,
            'headings' => (object) ($page->headings ?? []),
            'is_indexable' => $page->is_indexable,
        ])->all();

        // Not caught here -- same reasoning as the crawl/analyze/
        // opportunity jobs: letting InternalLinkDiscoveryRequestFailedException
        // propagate is what makes Laravel's queue retry apply.
        $result = $client->discoverInternalLinks($website->url, $pagePayload);

        $pageIdByNormalizedUrl = $pages->keyBy('normalized_url')->map(fn ($page) => $page->id);

        DB::transaction(function () use ($crawlRun, $website, $result, $pageIdByNormalizedUrl): void {
            foreach ($result['suggestions'] ?? [] as $suggestion) {
                $sourcePageId = $pageIdByNormalizedUrl->get($suggestion['source_url']);
                $targetPageId = $pageIdByNormalizedUrl->get($suggestion['target_url']);

                if ($sourcePageId === null || $targetPageId === null) {
                    continue;
                }

                InternalLinkOpportunity::create([
                    'website_id' => $website->id,
                    'crawl_run_id' => $crawlRun->id,
                    'source_crawled_page_id' => $sourcePageId,
                    'target_crawled_page_id' => $targetPageId,
                    'source_url' => $suggestion['source_url'],
                    'target_url' => $suggestion['target_url'],
                    'anchor_text' => $suggestion['anchor_text'],
                    'relevance_score' => $suggestion['relevance_score'],
                    'reason' => $suggestion['reason'],
                ]);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('internal_link_discovery_failed', [
            'crawl_run_id' => $this->crawlRunId,
            'error' => $exception?->getMessage(),
        ]);
    }
}

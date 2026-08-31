<?php

namespace App\Jobs;

use App\Models\Competitor;
use App\Models\CompetitorPage;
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
 * Crawls a competitor's public site (spec §20) to gather the pages the
 * Competitor Gap engine compares against the tenant's own crawled pages.
 * Reuses the SAME stateless `/api/v1/crawl` Python endpoint the tenant's
 * own crawler uses (`IntelligenceClient::crawl()`) -- no new crawling
 * code, no new SSRF surface, same robots.txt compliance (spec §9/§35).
 * Capped at a much smaller page count than a tenant's own crawl (this is
 * competitive analysis, not a full SEO audit of someone else's site).
 */
class CrawlCompetitorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 300;

    private const MAX_PAGES = 15;

    private const MAX_DEPTH = 2;

    private const CRAWL_DELAY_SECONDS = 1.0;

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
        $competitor = Competitor::findOrFail($this->competitorId);

        // Idempotent restart, same reasoning as CrawlWebsiteJob.
        $competitor->pages()->delete();

        // Not caught here -- letting CrawlRequestFailedException
        // propagate is what makes Laravel's queue retry apply.
        $result = $client->crawl($competitor->url, self::MAX_PAGES, self::MAX_DEPTH, self::CRAWL_DELAY_SECONDS);

        DB::transaction(function () use ($competitor, $result): void {
            foreach ($result['pages'] ?? [] as $page) {
                CompetitorPage::create([
                    'competitor_id' => $competitor->id,
                    'url' => mb_substr($page['url'] ?? '', 0, 2048),
                    'normalized_url' => mb_substr($page['normalized_url'] ?? '', 0, 2048),
                    'title' => $page['title'] ?? null,
                    'meta_description' => $page['meta_description'] ?? null,
                    'headings' => $page['headings'] ?? [],
                    'structured_data' => $page['structured_data'] ?? [],
                    'word_count' => $page['word_count'] ?? 0,
                ]);
            }

            $competitor->forceFill(['last_crawled_at' => now()])->save();
        });

        DiscoverCompetitorGapsJob::dispatch($competitor->id);
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('competitor_crawl_failed', [
            'competitor_id' => $this->competitorId,
            'error' => $exception?->getMessage(),
        ]);
    }
}

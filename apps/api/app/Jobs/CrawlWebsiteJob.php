<?php

namespace App\Jobs;

use App\Enums\CrawlStatus;
use App\Enums\WebsiteStatus;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs a website crawl (spec §9) via the intelligence service and
 * persists the result. Background job architecture requirements (spec
 * §31):
 *
 * - retries: default queue retry (`$tries`), each attempt is idempotent
 *   (below) so a retry doesn't duplicate pages.
 * - timeout: `$timeout` + the dedicated `crawl` Horizon supervisor
 *   (`config/horizon.php`) -- a real multi-page crawl can run well past
 *   the default 60s job timeout.
 * - failure state: `failed()` marks the crawl_run Failed with a reason
 *   and puts the website back to a stable status, rather than leaving it
 *   stuck "Crawling" forever.
 * - logging: Horizon's own job logging covers this; nothing bespoke
 *   needed yet.
 * - idempotency: `handle()` clears this run's previously-persisted pages
 *   before writing new ones, so re-running the same `crawl_run_id`
 *   (retry, or a manual replay) never produces duplicates.
 */
class CrawlWebsiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 900;

    public function __construct(public readonly string $crawlRunId)
    {
        // Set here rather than as a property default -- Queueable already
        // declares `public $queue;` with no default, and PHP treats a
        // trait property redeclared with a different default as a fatal
        // conflict.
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

        // Idempotent restart: a retried attempt (or a manual re-dispatch
        // of the same run) starts from a clean slate for this run's
        // pages rather than appending duplicates on top of a partial
        // previous attempt.
        $crawlRun->pages()->delete();

        $crawlRun->forceFill([
            'status' => CrawlStatus::Running,
            'started_at' => $crawlRun->started_at ?? now(),
        ])->save();

        $website->forceFill(['status' => WebsiteStatus::Crawling])->save();

        // Not caught here: a CrawlRequestFailedException (intelligence
        // service unreachable/erroring) propagates so Laravel's normal
        // queue retry takes over. Only once retries are exhausted does
        // failed() below mark the run Failed.
        $result = $client->crawl(
            $website->url,
            $crawlRun->max_pages,
            $crawlRun->max_depth,
            $crawlRun->crawl_delay_ms / 1000,
        );

        DB::transaction(function () use ($crawlRun, $result): void {
            foreach ($result['pages'] ?? [] as $page) {
                CrawledPage::create([
                    'crawl_run_id' => $crawlRun->id,
                    'website_id' => $crawlRun->website_id,
                    'url' => mb_substr($page['url'] ?? '', 0, 2048),
                    'normalized_url' => mb_substr($page['normalized_url'] ?? '', 0, 2048),
                    'depth' => $page['depth'] ?? 0,
                    'status_code' => $page['status_code'] ?? null,
                    'redirect_chain' => $page['redirect_chain'] ?? [],
                    'response_time_ms' => $page['response_time_ms'] ?? null,
                    'content_type' => $page['content_type'] ?? null,
                    'title' => $page['title'] ?? null,
                    'meta_description' => $page['meta_description'] ?? null,
                    'meta_robots' => $page['meta_robots'] ?? null,
                    'x_robots_tag' => $page['x_robots_tag'] ?? null,
                    'canonical_url' => isset($page['canonical_url']) ? mb_substr($page['canonical_url'], 0, 2048) : null,
                    'headings' => $page['headings'] ?? [],
                    'word_count' => $page['word_count'] ?? 0,
                    'images' => $page['images'] ?? [],
                    'links' => $page['links'] ?? [],
                    'structured_data' => $page['structured_data'] ?? [],
                    'open_graph' => $page['open_graph'] ?? [],
                    'hreflang' => $page['hreflang'] ?? [],
                    'is_indexable' => $page['is_indexable'] ?? false,
                    'error' => $page['error'] ?? null,
                ]);
            }

            $crawlRun->forceFill([
                'status' => CrawlStatus::Completed,
                'pages_crawled' => $result['pages_crawled'] ?? count($result['pages'] ?? []),
                'pages_discovered' => $result['pages_discovered'] ?? null,
                'robots_txt_found' => $result['robots_txt_found'] ?? null,
                'robots_txt_disallow_count' => $result['robots_txt_disallow_count'] ?? null,
                'robots_blocked_count' => $result['robots_blocked_count'] ?? null,
                'sitemap_urls' => $result['sitemap_urls'] ?? [],
                'stopped_reason' => $result['stopped_reason'] ?? null,
                'finished_at' => now(),
            ])->save();
        });

        // Chains straight into analysis (spec §10) -- AnalyzeWebsiteJob
        // takes the website through Analyzing -> Ready from here.
        // Website.status is left as Crawling in the moment between
        // dispatch and that job actually picking it up; AnalyzeWebsiteJob
        // sets Analyzing itself as the very first thing it does.
        AnalyzeWebsiteJob::dispatch($crawlRun->id);
    }

    public function failed(?Throwable $exception): void
    {
        $crawlRun = CrawlRun::with('website')->find($this->crawlRunId);

        if ($crawlRun === null) {
            return;
        }

        $crawlRun->forceFill([
            'status' => CrawlStatus::Failed,
            'error' => $exception?->getMessage() ?? 'The crawl failed for an unknown reason.',
            'finished_at' => now(),
        ])->save();

        $crawlRun->website?->forceFill(['status' => WebsiteStatus::Verified])->save();
    }
}

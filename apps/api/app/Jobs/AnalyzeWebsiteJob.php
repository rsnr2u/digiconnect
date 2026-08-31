<?php

namespace App\Jobs;

use App\Enums\CrawlStatus;
use App\Enums\WebsiteStatus;
use App\Models\CrawlRun;
use App\Models\SeoFinding;
use App\Models\SeoScore;
use App\Models\Website;
use App\Services\Geo\GeoMetricsService;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs the SEO analysis engine (spec §10) over one crawl_run's already-
 * persisted pages and stores the findings/score. Same background job
 * shape as CrawlWebsiteJob (spec §31: retries, timeout, failure state,
 * idempotency) -- see that class's docblock for the reasoning, not
 * repeated here.
 */
class AnalyzeWebsiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 300;

    public function __construct(public readonly string $crawlRunId)
    {
        // Same queue as CrawlWebsiteJob -- both call the intelligence
        // service and need the same generous timeout, not the default
        // 60s supervisor. See config/horizon.php.
        $this->queue = 'crawl';
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30];
    }

    public function handle(IntelligenceClient $client, GeoMetricsService $geoMetrics): void
    {
        $crawlRun = CrawlRun::with('website')->findOrFail($this->crawlRunId);
        $website = $crawlRun->website;

        if ($crawlRun->status !== CrawlStatus::Completed) {
            // Nothing to analyze -- e.g. a stale/failed run got queued
            // for analysis some other way. Not an error, just a no-op.
            return;
        }

        // Idempotent restart, same reasoning as CrawlWebsiteJob: a
        // retried attempt starts clean rather than appending duplicates.
        $crawlRun->findings()->delete();
        $crawlRun->score()->delete();

        $website->forceFill(['status' => WebsiteStatus::Analyzing])->save();

        $pages = $crawlRun->pages()->get();

        if ($pages->isEmpty()) {
            // An honest "nothing to analyze" result, not a fabricated
            // perfect score -- see docs/seo-engine.md and
            // CLAUDE.md "no invented precision".
            SeoScore::create([
                'website_id' => $website->id,
                'crawl_run_id' => $crawlRun->id,
                'score_version' => 'none',
                'growth_score' => null,
                'subscores' => [],
            ]);

            $website->forceFill(['status' => WebsiteStatus::Ready])->save();

            return;
        }

        $pagePayload = $pages->map(fn ($page) => [
            'id' => $page->id,
            'url' => $page->url,
            'normalized_url' => $page->normalized_url,
            'depth' => $page->depth,
            'status_code' => $page->status_code,
            'response_time_ms' => $page->response_time_ms,
            'title' => $page->title,
            'meta_description' => $page->meta_description,
            'meta_robots' => $page->meta_robots,
            'x_robots_tag' => $page->x_robots_tag,
            'canonical_url' => $page->canonical_url,
            // (object) here, not []: Python's PageInput types these as
            // dict[str, ...], and PHP's json_encode has no way to tell an
            // empty associative array from an empty list -- an empty []
            // serializes as a JSON array, which Pydantic then rejects
            // ("Input should be a valid dictionary"). Found via a real
            // crawl of a page with no Open Graph tags, not a unit test
            // (which happened to always populate these) -- see
            // docs/seo-engine.md.
            'headings' => (object) ($page->headings ?? []),
            'word_count' => $page->word_count,
            'images' => $page->images ?? [],
            'links' => $page->links ?? [],
            'structured_data' => $page->structured_data ?? [],
            'open_graph' => (object) ($page->open_graph ?? []),
            'is_indexable' => $page->is_indexable,
            'error' => $page->error,
        ])->all();

        // spec §23 Local SEO fields -- feeds apps/intelligence's
        // LocalSeoAnalyzer (the "local_seo" score subscore, Phase 9).
        // (object) casts for the same reason headings/open_graph above
        // need them: PHP's json_encode can't distinguish an empty
        // associative array from an empty list, and Python's
        // WebsiteLocalContext types opening_hours as dict[str, str].
        $websiteLocalPayload = [
            'business_type' => $website->business_type,
            'address' => $website->address,
            'phone' => $website->phone,
            'opening_hours' => (object) ($website->opening_hours ?? []),
            'service_areas' => $website->service_areas ?? [],
        ];

        // Not caught here -- same reasoning as CrawlWebsiteJob: letting
        // AnalysisRequestFailedException propagate is what makes
        // Laravel's queue retry apply. Only failed() marks the run's
        // analysis failed and resets the website's status.
        $result = $client->analyze($website->url, $pagePayload, $websiteLocalPayload);

        $pageIdByNormalizedUrl = $pages->keyBy('normalized_url')->map(fn ($page) => $page->id);

        DB::transaction(function () use ($crawlRun, $website, $result, $pageIdByNormalizedUrl, $geoMetrics): void {
            foreach ($result['findings'] ?? [] as $finding) {
                SeoFinding::create([
                    'website_id' => $website->id,
                    'crawl_run_id' => $crawlRun->id,
                    'crawled_page_id' => $pageIdByNormalizedUrl->get($finding['page'] ?? null),
                    'category' => $finding['category'],
                    'severity' => $finding['severity'],
                    'page_url' => $finding['page'] ?? null,
                    'issue' => $finding['issue'],
                    'recommendation' => $finding['recommendation'],
                    'score_impact' => $finding['score_impact'] ?? 0,
                ]);
            }

            $score = $result['score'] ?? [];
            [$subscores, $growthScore] = $this->enrichWithGeoSubscores(
                $score['subscores'] ?? [],
                $score['growth_score'] ?? null,
                $website,
                $geoMetrics,
            );

            SeoScore::create([
                'website_id' => $website->id,
                'crawl_run_id' => $crawlRun->id,
                'score_version' => $score['score_version'] ?? 'unknown',
                'growth_score' => $growthScore,
                'subscores' => $subscores,
            ]);
        });

        $website->forceFill(['status' => WebsiteStatus::Ready])->save();

        // Chains into the opportunity engine (spec §12) and the internal
        // linking engine (spec §18) -- unlike the crawl->analyze chain, a
        // failure in either does NOT reset the website's status: analysis
        // genuinely succeeded and Ready is still honestly true, both are
        // derived bonus layers on top of it, not part of the core "is
        // this website analyzed" contract. See docs/opportunity-engine.md
        // and docs/ai-content-engine.md.
        DiscoverOpportunitiesJob::dispatch($crawlRun->id);
        DiscoverInternalLinksJob::dispatch($crawlRun->id);
    }

    public function failed(?Throwable $exception): void
    {
        $crawlRun = CrawlRun::with('website')->find($this->crawlRunId);

        if ($crawlRun === null) {
            return;
        }

        // Analysis failing doesn't change the crawl_run's own (already
        // Completed) status -- only the website falls back to the last
        // state that's still actually true. There's no separate
        // "analysis status" field to set; the absence of a SeoScore row
        // for this crawl_run *is* "analysis failed/not run".
        $crawlRun->website?->forceFill(['status' => WebsiteStatus::Verified])->save();
    }

    /**
     * Fills in the "geo" and "ai_visibility" subscores (spec §11) that
     * apps/intelligence's stateless `/analyze` endpoint always returns as
     * unavailable -- it has no access to the historical `geo_runs` data
     * (Phase 9) that only exists in this Postgres database (same
     * "stateless Python, Laravel owns the schema" split used everywhere
     * else in this project, see docs/geo-aeo-engine.md). Stays
     * unavailable/null when no GEO query has ever been run for this
     * website yet -- never a fabricated value, and `$originalGrowthScore`
     * passes through completely untouched in that case (no GEO data
     * means nothing here actually changes, so the mean Python already
     * computed stays authoritative).
     *
     * @param  array<int, array<string, mixed>>  $subscores
     * @return array{0: array<int, array<string, mixed>>, 1: float|null}
     */
    private function enrichWithGeoSubscores(
        array $subscores,
        ?float $originalGrowthScore,
        Website $website,
        GeoMetricsService $geoMetrics,
    ): array {
        $metrics = $geoMetrics->compute($website);

        if ($metrics['queries_run'] === 0) {
            return [$subscores, $originalGrowthScore];
        }

        $subscores = array_map(function (array $subscore) use ($metrics) {
            if ($subscore['key'] === 'geo') {
                return [...$subscore, 'value' => $metrics['ai_visibility_score'], 'available' => true];
            }
            if ($subscore['key'] === 'ai_visibility') {
                return [...$subscore, 'value' => $metrics['mention_rate'], 'available' => true];
            }

            return $subscore;
        }, $subscores);

        $availableValues = array_column(array_filter($subscores, fn (array $s) => $s['available'] ?? false), 'value');
        $growthScore = count($availableValues) > 0 ? round(array_sum($availableValues) / count($availableValues), 1) : null;

        return [$subscores, $growthScore];
    }
}

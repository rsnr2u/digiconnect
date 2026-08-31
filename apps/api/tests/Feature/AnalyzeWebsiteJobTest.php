<?php

namespace Tests\Feature;

use App\Enums\CrawlStatus;
use App\Enums\WebsiteStatus;
use App\Exceptions\AnalysisRequestFailedException;
use App\Jobs\AnalyzeWebsiteJob;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Models\User;
use App\Models\Website;
use App\Services\Geo\GeoMetricsService;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyzeWebsiteJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAnalyzeResult(): array
    {
        return [
            'findings' => [[
                'category' => 'metadata',
                'severity' => 'medium',
                'page' => 'https://acme.com/',
                'issue' => 'Missing meta description.',
                'recommendation' => 'Create a unique meta description.',
                'score_impact' => 4,
            ]],
            'score' => [
                'score_version' => '1.0',
                'growth_score' => 96.0,
                'subscores' => [
                    ['key' => 'technical_seo', 'label' => 'Technical SEO', 'value' => 100.0, 'available' => true],
                    ['key' => 'on_page_seo', 'label' => 'On-Page SEO', 'value' => 96.0, 'available' => true],
                    ['key' => 'local_seo', 'label' => 'Local SEO', 'value' => null, 'available' => false],
                ],
            ],
        ];
    }

    private function completedRunWithPages(): CrawlRun
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create(['url' => 'https://acme.com/', 'normalized_url' => 'https://acme.com/']);

        return $crawlRun;
    }

    public function test_persists_findings_and_a_score_from_a_successful_analysis(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $this->assertSame(1, $crawlRun->findings()->count());
        $score = $crawlRun->score()->first();
        $this->assertSame(96.0, $score->growth_score);
        $this->assertSame('1.0', $score->score_version);
    }

    public function test_growth_score_passes_through_unchanged_when_no_geo_runs_exist(): void
    {
        // No geo_queries/geo_runs exist for this website at all -- the
        // Python-computed growth_score (from the fixture, not internally
        // consistent with a recomputed mean) must pass through exactly
        // as Python returned it, not get silently recomputed.
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $score = $crawlRun->score()->first();
        $this->assertSame(96.0, $score->growth_score);
        $geo = collect($score->subscores)->firstWhere('key', 'local_seo');
        $this->assertFalse($geo['available']);
    }

    public function test_enriches_the_geo_and_ai_visibility_subscores_when_geo_runs_exist(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $website = $crawlRun->website;
        $geoQuery = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoRun::factory()->create(['geo_query_id' => $geoQuery->id, 'website_id' => $website->id, 'business_mentioned' => true]);

        $result = $this->fakeAnalyzeResult();
        $result['score']['subscores'][] = ['key' => 'geo', 'label' => 'GEO', 'value' => null, 'available' => false];
        $result['score']['subscores'][] = ['key' => 'ai_visibility', 'label' => 'AI Visibility', 'value' => null, 'available' => false];
        Http::fake(['*/api/v1/analyze' => Http::response($result)]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $score = $crawlRun->score()->first();
        $geo = collect($score->subscores)->firstWhere('key', 'geo');
        $aiVisibility = collect($score->subscores)->firstWhere('key', 'ai_visibility');
        $this->assertTrue($geo['available']);
        $this->assertEquals(60.0, $geo['value']); // mention_rate=100*0.6 + citation_rate=0*0.4
        $this->assertTrue($aiVisibility['available']);
        $this->assertEquals(100.0, $aiVisibility['value']); // mention_rate
        // growth_score is recomputed from the now-larger available set,
        // not passed through from Python's original (which only knew
        // about 4 available subscores at the time it computed 96.0).
        $this->assertNotSame(96.0, $score->growth_score);
    }

    public function test_sends_the_websites_local_seo_fields_for_the_local_seo_analyzer(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $crawlRun->website->update([
            'business_type' => 'local_business',
            'address' => '123 Main St',
            'phone' => '+1-555-0100',
            'opening_hours' => ['monday' => '9-5'],
            'service_areas' => ['Austin'],
        ]);
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($body, '"business_type":"local_business"')
                && str_contains($body, '"address":"123 Main St"')
                && str_contains($body, '"phone":"+1-555-0100"')
                && str_contains($body, '"service_areas":["Austin"]');
        });
    }

    public function test_sends_empty_dict_shaped_fields_as_json_objects_not_arrays(): void
    {
        // Regression: found via a real crawl of a page with no Open
        // Graph tags -- Python's PageInput types `headings`/`open_graph`
        // as dict[str, ...], and PHP's json_encode can't distinguish an
        // empty associative array from an empty list, so an unguarded
        // `[]` serialized as a JSON array and Pydantic rejected it
        // ("Input should be a valid dictionary"). See docs/seo-engine.md.
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create(['open_graph' => [], 'headings' => []]);
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($body, '"open_graph":{}') && str_contains($body, '"headings":{}');
        });
    }

    public function test_links_a_finding_to_its_crawled_page_when_the_url_matches(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $page = $crawlRun->pages()->first();
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $finding = $crawlRun->findings()->first();
        $this->assertSame($page->id, $finding->crawled_page_id);
    }

    public function test_a_site_wide_finding_with_no_page_has_a_null_crawled_page_id(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $result = $this->fakeAnalyzeResult();
        $result['findings'][0]['page'] = null;
        Http::fake(['*/api/v1/analyze' => Http::response($result)]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $this->assertNull($crawlRun->findings()->first()->crawled_page_id);
    }

    public function test_moves_the_website_to_ready_once_analysis_completes(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $this->assertSame(WebsiteStatus::Ready, $crawlRun->website->fresh()->status);
    }

    public function test_re_running_analysis_for_the_same_crawl_run_does_not_duplicate_findings(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/analyze' => Http::response($this->fakeAnalyzeResult())]);

        $job = new AnalyzeWebsiteJob($crawlRun->id);
        $job->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));
        $job->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $this->assertSame(1, $crawlRun->findings()->count());
        $this->assertSame(1, $crawlRun->score()->count());
    }

    public function test_a_crawl_with_zero_pages_gets_an_honest_unavailable_score_not_a_fabricated_perfect_one(): void
    {
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create(['pages_crawled' => 0]);
        Http::fake(); // the job must not even call the intelligence service

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $score = $crawlRun->score()->first();
        $this->assertNull($score->growth_score);
        Http::assertNothingSent();
    }

    public function test_skips_a_crawl_run_that_never_completed(): void
    {
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->create(['status' => CrawlStatus::Failed]);
        Http::fake();

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));

        $this->assertSame(0, $crawlRun->score()->count());
        Http::assertNothingSent();
    }

    public function test_handle_lets_an_analysis_request_failure_propagate_so_the_queue_can_retry(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/analyze' => Http::response(['detail' => 'boom'], 500)]);

        $this->expectException(AnalysisRequestFailedException::class);

        (new AnalyzeWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class), app(GeoMetricsService::class));
    }

    public function test_failed_resets_the_website_to_verified(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $crawlRun->website->forceFill(['status' => WebsiteStatus::Analyzing])->save();

        (new AnalyzeWebsiteJob($crawlRun->id))->failed(new \RuntimeException('boom'));

        $this->assertSame(WebsiteStatus::Verified, $crawlRun->website->fresh()->status);
    }
}

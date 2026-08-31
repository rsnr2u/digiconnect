<?php

namespace Tests\Unit;

use App\Enums\AiRunStatus;
use App\Models\Competitor;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Models\Website;
use App\Services\Geo\GeoMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoMetricsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_zero_queries_run_and_null_metrics_when_no_query_has_ever_run(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        GeoQuery::factory()->for($website)->create(['is_active' => true]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(1, $metrics['queries_total']);
        $this->assertSame(0, $metrics['queries_run']);
        $this->assertNull($metrics['ai_visibility_score']);
        $this->assertNull($metrics['mention_rate']);
        $this->assertNull($metrics['citation_rate']);
    }

    public function test_ignores_inactive_queries(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        GeoQuery::factory()->for($website)->create(['is_active' => false]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(0, $metrics['queries_total']);
    }

    public function test_ignores_failed_and_unavailable_runs_when_computing_mention_rate(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $geoQuery = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoRun::factory()->create([
            'geo_query_id' => $geoQuery->id, 'website_id' => $website->id,
            'status' => AiRunStatus::Failed, 'business_mentioned' => null,
        ]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(0, $metrics['queries_run']);
    }

    public function test_mention_rate_is_the_percentage_of_queries_where_the_business_was_mentioned(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $mentioned = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        $notMentioned = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoRun::factory()->create(['geo_query_id' => $mentioned->id, 'website_id' => $website->id, 'business_mentioned' => true]);
        GeoRun::factory()->create(['geo_query_id' => $notMentioned->id, 'website_id' => $website->id, 'business_mentioned' => false]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(2, $metrics['queries_run']);
        $this->assertSame(50.0, $metrics['mention_rate']);
    }

    public function test_citation_rate_only_counts_the_websites_own_domain(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $geoQuery = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        $run = GeoRun::factory()->create([
            'geo_query_id' => $geoQuery->id, 'website_id' => $website->id, 'business_mentioned' => false,
        ]);
        $run->citations()->create(['domain' => 'acme.com', 'url' => 'https://acme.com/']);
        $run->citations()->create(['domain' => 'someoneelse.com', 'url' => null]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(100.0, $metrics['citation_rate']);
    }

    public function test_ai_visibility_score_is_a_deterministic_weighted_combination(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $geoQuery = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoRun::factory()->create(['geo_query_id' => $geoQuery->id, 'website_id' => $website->id, 'business_mentioned' => true]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        // mention_rate=100, citation_rate=0 -> 100*0.6 + 0*0.4 = 60.0
        $this->assertSame(60.0, $metrics['ai_visibility_score']);
    }

    public function test_competitor_share_reports_the_percentage_of_queries_mentioning_each_competitor(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $competitor = Competitor::factory()->for($website)->create(['name' => 'Widgetco']);
        $queryA = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        $queryB = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        $runA = GeoRun::factory()->create(['geo_query_id' => $queryA->id, 'website_id' => $website->id, 'business_mentioned' => true]);
        GeoRun::factory()->create(['geo_query_id' => $queryB->id, 'website_id' => $website->id, 'business_mentioned' => true]);
        $runA->mentions()->create(['competitor_id' => $competitor->id, 'competitor_name' => 'Widgetco', 'excerpt' => 'x']);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(50.0, $metrics['competitor_share']['Widgetco']);
    }

    public function test_topic_visibility_groups_by_declared_topic_and_uncategorized_otherwise(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $webDevQuery = GeoQuery::factory()->for($website)->create(['is_active' => true, 'topic' => 'web development']);
        $untaggedQuery = GeoQuery::factory()->for($website)->create(['is_active' => true, 'topic' => null]);
        GeoRun::factory()->create(['geo_query_id' => $webDevQuery->id, 'website_id' => $website->id, 'business_mentioned' => true]);
        GeoRun::factory()->create(['geo_query_id' => $untaggedQuery->id, 'website_id' => $website->id, 'business_mentioned' => false]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(100.0, $metrics['topic_visibility']['web development']);
        $this->assertSame(0.0, $metrics['topic_visibility']['Uncategorized']);
    }

    public function test_uses_only_the_latest_run_per_query_not_the_full_history(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);
        $geoQuery = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoRun::factory()->create([
            'geo_query_id' => $geoQuery->id, 'website_id' => $website->id,
            'business_mentioned' => false, 'created_at' => now()->subDay(),
        ]);
        GeoRun::factory()->create([
            'geo_query_id' => $geoQuery->id, 'website_id' => $website->id,
            'business_mentioned' => true, 'created_at' => now(),
        ]);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(1, $metrics['queries_run']);
        $this->assertSame(100.0, $metrics['mention_rate']);
    }

    public function test_the_computation_is_versioned(): void
    {
        $website = Website::factory()->create(['domain' => 'acme.com']);

        $metrics = app(GeoMetricsService::class)->compute($website);

        $this->assertSame(GeoMetricsService::METRICS_VERSION, $metrics['metrics_version']);
    }
}

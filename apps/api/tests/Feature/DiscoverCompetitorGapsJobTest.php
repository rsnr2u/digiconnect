<?php

namespace Tests\Feature;

use App\Exceptions\CompetitorGapReportRequestFailedException;
use App\Jobs\DiscoverCompetitorGapsJob;
use App\Models\Competitor;
use App\Models\CompetitorPage;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiscoverCompetitorGapsJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGapResult(): array
    {
        return [
            'opportunities' => [[
                'type' => 'competitor_gap',
                'title' => 'Rival Co covers a topic you don\'t: Ecommerce Development',
                'description' => 'Rival Co has a 500-word page on this topic.',
                'evidence' => ['https://rival.com/ecommerce-development'],
                'priority' => 'high',
                'impact' => 'high',
                'difficulty' => 'medium',
                'estimated_effort' => 'medium',
                'recommended_action' => 'Consider a dedicated page.',
                'page_url' => null,
            ]],
        ];
    }

    private function competitorWithCrawledWebsite(): Competitor
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create();

        $competitor = Competitor::factory()->for($website)->create();
        CompetitorPage::factory()->for($competitor)->create();

        return $competitor;
    }

    public function test_persists_discovered_gaps(): void
    {
        $competitor = $this->competitorWithCrawledWebsite();
        Http::fake(['*/api/v1/competitors/gap-report' => Http::response($this->fakeGapResult())]);

        (new DiscoverCompetitorGapsJob($competitor->id))->handle(app(IntelligenceClient::class));

        $opportunities = $competitor->website->opportunities()->where('competitor_id', $competitor->id)->get();
        $this->assertSame(1, $opportunities->count());
        $this->assertSame('competitor_gap', $opportunities->first()->type->value);
    }

    public function test_re_running_does_not_duplicate_or_touch_another_competitors_gaps(): void
    {
        $competitor = $this->competitorWithCrawledWebsite();
        $otherCompetitor = Competitor::factory()->for($competitor->website)->create(['name' => 'Other Rival', 'domain' => 'other-rival.com', 'url' => 'https://other-rival.com']);
        CompetitorPage::factory()->for($otherCompetitor)->create();
        Http::fake(['*/api/v1/competitors/gap-report' => Http::response($this->fakeGapResult())]);

        (new DiscoverCompetitorGapsJob($otherCompetitor->id))->handle(app(IntelligenceClient::class));

        $job = new DiscoverCompetitorGapsJob($competitor->id);
        $job->handle(app(IntelligenceClient::class));
        $job->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $competitor->website->opportunities()->where('competitor_id', $competitor->id)->count());
        $this->assertSame(1, $competitor->website->opportunities()->where('competitor_id', $otherCompetitor->id)->count());
    }

    public function test_skips_when_the_website_has_never_been_crawled(): void
    {
        $website = Website::factory()->verified()->create();
        $competitor = Competitor::factory()->for($website)->create();
        CompetitorPage::factory()->for($competitor)->create();
        Http::fake();

        (new DiscoverCompetitorGapsJob($competitor->id))->handle(app(IntelligenceClient::class));

        Http::assertNothingSent();
    }

    public function test_skips_when_the_competitor_has_no_crawled_pages(): void
    {
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        $competitor = Competitor::factory()->for($website)->create();
        Http::fake();

        (new DiscoverCompetitorGapsJob($competitor->id))->handle(app(IntelligenceClient::class));

        Http::assertNothingSent();
    }

    public function test_handle_lets_a_gap_report_failure_propagate_so_the_queue_can_retry(): void
    {
        $competitor = $this->competitorWithCrawledWebsite();
        Http::fake(['*/api/v1/competitors/gap-report' => Http::response(['detail' => 'boom'], 500)]);

        $this->expectException(CompetitorGapReportRequestFailedException::class);

        (new DiscoverCompetitorGapsJob($competitor->id))->handle(app(IntelligenceClient::class));
    }
}

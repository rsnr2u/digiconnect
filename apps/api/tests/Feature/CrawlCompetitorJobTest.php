<?php

namespace Tests\Feature;

use App\Exceptions\CrawlRequestFailedException;
use App\Jobs\CrawlCompetitorJob;
use App\Jobs\DiscoverCompetitorGapsJob;
use App\Models\Competitor;
use App\Models\Website;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrawlCompetitorJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeCrawlResult(): array
    {
        return [
            'pages' => [[
                'url' => 'https://rival.com/',
                'normalized_url' => 'https://rival.com/',
                'title' => 'Rival Co',
                'meta_description' => 'We build things.',
                'headings' => ['h1' => ['Welcome to Rival Co']],
                'structured_data' => [['@type' => 'Organization']],
                'word_count' => 300,
            ]],
            'pages_crawled' => 1,
        ];
    }

    public function test_persists_crawled_competitor_pages(): void
    {
        Bus::fake([DiscoverCompetitorGapsJob::class]);
        $competitor = Competitor::factory()->for(Website::factory()->verified())->create();
        Http::fake(['*/api/v1/crawl' => Http::response($this->fakeCrawlResult())]);

        (new CrawlCompetitorJob($competitor->id))->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $competitor->pages()->count());
        $page = $competitor->pages()->first();
        $this->assertSame('Rival Co', $page->title);
        $this->assertNotNull($competitor->fresh()->last_crawled_at);
    }

    public function test_dispatches_gap_discovery_on_success(): void
    {
        Bus::fake([DiscoverCompetitorGapsJob::class]);
        $competitor = Competitor::factory()->for(Website::factory()->verified())->create();
        Http::fake(['*/api/v1/crawl' => Http::response($this->fakeCrawlResult())]);

        (new CrawlCompetitorJob($competitor->id))->handle(app(IntelligenceClient::class));

        Bus::assertDispatched(DiscoverCompetitorGapsJob::class, fn ($job) => $job->competitorId === $competitor->id);
    }

    public function test_re_crawling_does_not_duplicate_pages(): void
    {
        Bus::fake([DiscoverCompetitorGapsJob::class]);
        $competitor = Competitor::factory()->for(Website::factory()->verified())->create();
        Http::fake(['*/api/v1/crawl' => Http::response($this->fakeCrawlResult())]);

        $job = new CrawlCompetitorJob($competitor->id);
        $job->handle(app(IntelligenceClient::class));
        $job->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $competitor->pages()->count());
    }

    public function test_handle_lets_a_crawl_failure_propagate_so_the_queue_can_retry(): void
    {
        $competitor = Competitor::factory()->for(Website::factory()->verified())->create();
        Http::fake(['*/api/v1/crawl' => Http::response(['detail' => 'boom'], 500)]);

        $this->expectException(CrawlRequestFailedException::class);

        (new CrawlCompetitorJob($competitor->id))->handle(app(IntelligenceClient::class));
    }
}

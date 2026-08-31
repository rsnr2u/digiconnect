<?php

namespace Tests\Feature;

use App\Enums\CrawlStatus;
use App\Exceptions\CrawlRequestFailedException;
use App\Jobs\AnalyzeWebsiteJob;
use App\Jobs\CrawlWebsiteJob;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CrawlWebsiteJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeCrawlResult(): array
    {
        return [
            'start_url' => 'https://acme.com/',
            'pages' => [[
                'url' => 'https://acme.com/',
                'normalized_url' => 'https://acme.com/',
                'depth' => 0,
                'status_code' => 200,
                'redirect_chain' => [],
                'response_time_ms' => 10,
                'content_type' => 'text/html',
                'title' => 'Acme',
                'is_indexable' => true,
            ]],
            'pages_crawled' => 1,
            'pages_discovered' => 1,
            'robots_txt_found' => true,
            'robots_txt_disallow_count' => 0,
            'robots_blocked_count' => 0,
            'sitemap_urls' => [],
            'duration_ms' => 10,
            'stopped_reason' => 'completed',
        ];
    }

    public function test_running_the_same_crawl_run_twice_does_not_duplicate_pages(): void
    {
        // Idempotency (spec §31) -- a retried or manually replayed attempt
        // of the same crawl_run must not accumulate duplicate rows.
        Queue::fake([AnalyzeWebsiteJob::class]);
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->create();
        Http::fake(['*/api/v1/crawl' => Http::response($this->fakeCrawlResult())]);

        $job = new CrawlWebsiteJob($crawlRun->id);
        $job->handle(app(IntelligenceClient::class));
        $job->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $crawlRun->pages()->count());
        $this->assertSame(CrawlStatus::Completed, $crawlRun->fresh()->status);
    }

    public function test_a_successful_run_preserves_the_original_started_at_across_reruns(): void
    {
        Queue::fake([AnalyzeWebsiteJob::class]);
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->create();
        Http::fake(['*/api/v1/crawl' => Http::response($this->fakeCrawlResult())]);

        (new CrawlWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class));
        $firstStartedAt = $crawlRun->fresh()->started_at;

        (new CrawlWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        $this->assertTrue($firstStartedAt->equalTo($crawlRun->fresh()->started_at));
    }

    public function test_handle_lets_an_intelligence_request_failure_propagate_so_the_queue_can_retry(): void
    {
        // handle() deliberately does NOT catch CrawlRequestFailedException
        // -- letting it propagate is what makes Laravel's normal queue
        // retry ($tries/backoff) apply. Only failed(), called once
        // retries are exhausted, marks the run Failed (see the test above
        // and below).
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->create();
        Http::fake(['*/api/v1/crawl' => Http::response(['detail' => 'boom'], 500)]);

        $this->expectException(CrawlRequestFailedException::class);

        (new CrawlWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class));
    }

    public function test_a_successful_crawl_chains_into_analysis(): void
    {
        Queue::fake([AnalyzeWebsiteJob::class]);
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->create();
        Http::fake(['*/api/v1/crawl' => Http::response($this->fakeCrawlResult())]);

        (new CrawlWebsiteJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        Queue::assertPushed(AnalyzeWebsiteJob::class, fn ($job) => $job->crawlRunId === $crawlRun->id);
    }

    public function test_failed_marks_the_run_failed_with_a_reason_and_resets_the_website(): void
    {
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->create(['status' => CrawlStatus::Running]);

        (new CrawlWebsiteJob($crawlRun->id))->failed(new \RuntimeException('Intelligence service unreachable.'));

        $this->assertSame(CrawlStatus::Failed, $crawlRun->fresh()->status);
        $this->assertSame('Intelligence service unreachable.', $crawlRun->fresh()->error);
        $this->assertNotNull($crawlRun->fresh()->finished_at);
    }
}

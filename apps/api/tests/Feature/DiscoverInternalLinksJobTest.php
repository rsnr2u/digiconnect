<?php

namespace Tests\Feature;

use App\Enums\WebsiteStatus;
use App\Exceptions\InternalLinkDiscoveryRequestFailedException;
use App\Jobs\DiscoverInternalLinksJob;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiscoverInternalLinksJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSuggestionsResult(string $sourceUrl, string $targetUrl): array
    {
        return [
            'suggestions' => [[
                'source_url' => $sourceUrl,
                'target_url' => $targetUrl,
                'anchor_text' => 'Web Development Services',
                'relevance_score' => 0.4,
                'reason' => 'Shares topical terms (development, web) with Web Development Services.',
            ]],
        ];
    }

    private function completedRunWithTwoPages(): array
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        $source = CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create([
            'url' => 'https://acme.com/blog/guide', 'normalized_url' => 'https://acme.com/blog/guide',
        ]);
        $target = CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create([
            'url' => 'https://acme.com/services', 'normalized_url' => 'https://acme.com/services',
        ]);

        return [$crawlRun, $source, $target];
    }

    public function test_persists_discovered_suggestions(): void
    {
        [$crawlRun, $source, $target] = $this->completedRunWithTwoPages();
        Http::fake(['*/api/v1/internal-links' => Http::response($this->fakeSuggestionsResult($source->normalized_url, $target->normalized_url))]);

        (new DiscoverInternalLinksJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $crawlRun->internalLinkOpportunities()->count());
        $suggestion = $crawlRun->internalLinkOpportunities()->first();
        $this->assertSame($source->id, $suggestion->source_crawled_page_id);
        $this->assertSame($target->id, $suggestion->target_crawled_page_id);
        $this->assertSame('open', $suggestion->status->value);
    }

    public function test_re_running_discovery_does_not_duplicate_suggestions(): void
    {
        [$crawlRun, $source, $target] = $this->completedRunWithTwoPages();
        Http::fake(['*/api/v1/internal-links' => Http::response($this->fakeSuggestionsResult($source->normalized_url, $target->normalized_url))]);

        $job = new DiscoverInternalLinksJob($crawlRun->id);
        $job->handle(app(IntelligenceClient::class));
        $job->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $crawlRun->internalLinkOpportunities()->count());
    }

    public function test_a_run_with_fewer_than_two_pages_discovers_nothing(): void
    {
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create();
        Http::fake();

        (new DiscoverInternalLinksJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        Http::assertNothingSent();
        $this->assertSame(0, $crawlRun->internalLinkOpportunities()->count());
    }

    public function test_handle_lets_a_discovery_failure_propagate_so_the_queue_can_retry(): void
    {
        [$crawlRun] = $this->completedRunWithTwoPages();
        Http::fake(['*/api/v1/internal-links' => Http::response(['detail' => 'boom'], 500)]);

        $this->expectException(InternalLinkDiscoveryRequestFailedException::class);

        (new DiscoverInternalLinksJob($crawlRun->id))->handle(app(IntelligenceClient::class));
    }

    public function test_failed_does_not_change_the_website_status(): void
    {
        [$crawlRun] = $this->completedRunWithTwoPages();
        $website = $crawlRun->website;
        $website->forceFill(['status' => WebsiteStatus::Ready])->save();

        (new DiscoverInternalLinksJob($crawlRun->id))->failed(new \RuntimeException('boom'));

        $this->assertSame(WebsiteStatus::Ready, $website->fresh()->status);
    }
}

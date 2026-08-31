<?php

namespace Tests\Feature;

use App\Enums\WebsiteStatus;
use App\Exceptions\OpportunityDiscoveryRequestFailedException;
use App\Jobs\DiscoverOpportunitiesJob;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\SeoFinding;
use App\Models\User;
use App\Models\Website;
use App\Services\Intelligence\IntelligenceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiscoverOpportunitiesJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeOpportunitiesResult(): array
    {
        return [
            'opportunities' => [[
                'type' => 'schema_opportunity',
                'title' => 'Add structured data to https://acme.com/',
                'description' => 'This page has no schema.org structured data.',
                'evidence' => ['No structured data (JSON-LD) found.'],
                'priority' => 'low',
                'impact' => 'low',
                'difficulty' => 'easy',
                'estimated_effort' => 'low',
                'recommended_action' => 'Add relevant schema.org markup.',
                'page_url' => 'https://acme.com/',
            ]],
        ];
    }

    private function completedRunWithPages(): CrawlRun
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com', 'business_type' => 'local_business']);
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($crawlRun, 'crawlRun')->create(['url' => 'https://acme.com/', 'normalized_url' => 'https://acme.com/']);

        return $crawlRun;
    }

    public function test_persists_discovered_opportunities(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $crawlRun->opportunities()->count());
        $opportunity = $crawlRun->opportunities()->first();
        $this->assertSame('schema_opportunity', $opportunity->type->value);
        $this->assertSame('open', $opportunity->status->value);
    }

    public function test_links_an_opportunity_to_its_crawled_page_when_the_url_matches(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $page = $crawlRun->pages()->first();
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        $this->assertSame($page->id, $crawlRun->opportunities()->first()->crawled_page_id);
    }

    public function test_sends_the_websites_own_profile_as_context(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        Http::assertSent(fn ($request) => str_contains($request->body(), '"business_type":"local_business"'));
    }

    public function test_sends_main_services_and_local_seo_fields_for_the_aeo_and_local_seo_detectors(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $crawlRun->website->update([
            'main_services' => ['Web Design'],
            'address' => '123 Main St',
            'phone' => '+1-555-0100',
            'service_areas' => ['Austin'],
        ]);
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($body, '"main_services":["Web Design"]')
                && str_contains($body, '"address":"123 Main St"')
                && str_contains($body, '"service_areas":["Austin"]');
        });
    }

    public function test_sends_page_headings_as_a_json_object_not_an_array_when_empty(): void
    {
        // Same empty-dict-vs-empty-list gotcha as AnalyzeWebsiteJob (see
        // docs/seo-engine.md) -- Python's PageSummaryInput (Phase 9) types
        // headings as dict[str, list[str]].
        $crawlRun = $this->completedRunWithPages();
        $crawlRun->pages()->first()->update(['headings' => []]);
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        Http::assertSent(fn ($request) => str_contains($request->body(), '"headings":{}'));
    }

    public function test_sends_this_runs_findings(): void
    {
        $crawlRun = $this->completedRunWithPages();
        SeoFinding::factory()->for($crawlRun->website)->for($crawlRun, 'crawlRun')->create(['issue' => 'Missing meta description.']);
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        Http::assertSent(fn ($request) => str_contains($request->body(), 'Missing meta description.'));
    }

    public function test_re_running_discovery_for_the_same_crawl_run_does_not_duplicate_opportunities(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/opportunities' => Http::response($this->fakeOpportunitiesResult())]);

        $job = new DiscoverOpportunitiesJob($crawlRun->id);
        $job->handle(app(IntelligenceClient::class));
        $job->handle(app(IntelligenceClient::class));

        $this->assertSame(1, $crawlRun->opportunities()->count());
    }

    public function test_a_crawl_with_zero_pages_discovers_nothing(): void
    {
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        $crawlRun = CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create(['pages_crawled' => 0]);
        Http::fake();

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));

        $this->assertSame(0, $crawlRun->opportunities()->count());
        Http::assertNothingSent();
    }

    public function test_handle_lets_a_discovery_request_failure_propagate_so_the_queue_can_retry(): void
    {
        $crawlRun = $this->completedRunWithPages();
        Http::fake(['*/api/v1/opportunities' => Http::response(['detail' => 'boom'], 500)]);

        $this->expectException(OpportunityDiscoveryRequestFailedException::class);

        (new DiscoverOpportunitiesJob($crawlRun->id))->handle(app(IntelligenceClient::class));
    }

    public function test_failed_does_not_change_the_website_status(): void
    {
        $crawlRun = $this->completedRunWithPages();
        $website = $crawlRun->website;
        $website->forceFill(['status' => WebsiteStatus::Ready])->save();

        (new DiscoverOpportunitiesJob($crawlRun->id))->failed(new \RuntimeException('boom'));

        // Opportunities are a bonus layer -- a failure here must not
        // undo the website's genuinely-successful analysis status.
        $this->assertSame(WebsiteStatus::Ready, $website->fresh()->status);
    }
}

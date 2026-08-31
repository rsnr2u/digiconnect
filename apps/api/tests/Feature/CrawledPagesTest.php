<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrawledPagesTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_lists_pages_from_the_latest_crawl_run(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $olderRun = CrawlRun::factory()->for($website)->for($member, 'triggeredBy')->completed()->create(['created_at' => now()->subDay()]);
        $latestRun = CrawlRun::factory()->for($website)->for($member, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($olderRun, 'crawlRun')->create(['url' => 'https://old.example/stale']);
        CrawledPage::factory()->for($website)->for($latestRun, 'crawlRun')->create(['url' => 'https://acme.com/a']);
        CrawledPage::factory()->for($website)->for($latestRun, 'crawlRun')->create(['url' => 'https://acme.com/b']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/pages");

        $response->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(2, $response->json('meta.total'));
        $urls = collect($response->json('data'))->pluck('url');
        $this->assertFalse($urls->contains('https://old.example/stale'));
    }

    public function test_returns_an_empty_list_when_no_crawl_has_run_yet(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/pages");

        $response->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_filters_to_indexable_only(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->for($member, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($run, 'crawlRun')->create(['is_indexable' => true, 'url' => 'https://acme.com/indexable']);
        CrawledPage::factory()->for($website)->for($run, 'crawlRun')->create(['is_indexable' => false, 'url' => 'https://acme.com/blocked']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/pages?indexable_only=1");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.url', 'https://acme.com/indexable');
    }

    public function test_searches_by_url_or_title(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->for($member, 'triggeredBy')->completed()->create();
        CrawledPage::factory()->for($website)->for($run, 'crawlRun')->create(['url' => 'https://acme.com/pricing', 'title' => 'Pricing']);
        CrawledPage::factory()->for($website)->for($run, 'crawlRun')->create(['url' => 'https://acme.com/about', 'title' => 'About us']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/pages?search=pricing");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Pricing');
    }

    public function test_a_non_member_cannot_list_pages(): void
    {
        $website = Website::factory()->verified()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}/pages");

        $response->assertForbidden();
    }

    public function test_shows_a_single_page(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->for($member, 'triggeredBy')->completed()->create();
        $page = CrawledPage::factory()->for($website)->for($run, 'crawlRun')->create(['title' => 'Homepage']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/pages/{$page->id}");

        $response->assertOk()->assertJsonPath('data.title', 'Homepage');
    }

    public function test_a_page_belonging_to_a_different_website_returns_not_found(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $member = $this->memberFor($websiteA);
        $runB = CrawlRun::factory()->for($websiteB)->create();
        $pageOnB = CrawledPage::factory()->for($websiteB)->for($runB, 'crawlRun')->create();

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$websiteA->id}/pages/{$pageOnB->id}");

        $response->assertNotFound();
    }
}

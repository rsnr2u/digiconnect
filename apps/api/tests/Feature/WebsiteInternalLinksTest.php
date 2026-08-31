<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\CrawlRun;
use App\Models\InternalLinkOpportunity;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteInternalLinksTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_lists_suggestions_from_the_latest_crawl_run(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $olderRun = CrawlRun::factory()->for($website)->completed()->create(['created_at' => now()->subDay()]);
        $latestRun = CrawlRun::factory()->for($website)->completed()->create();
        InternalLinkOpportunity::factory()->for($website)->for($olderRun, 'crawlRun')->create(['anchor_text' => 'Stale']);
        InternalLinkOpportunity::factory()->for($website)->for($latestRun, 'crawlRun')->create(['anchor_text' => 'Fresh']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/internal-links");

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.anchor_text', 'Fresh');
    }

    public function test_returns_an_empty_list_when_no_crawl_has_run_yet(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/internal-links");

        $response->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_manager_can_accept_a_suggestion(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $suggestion = InternalLinkOpportunity::factory()->for($website)->for($run, 'crawlRun')->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/internal-links/{$suggestion->id}", [
            'status' => 'accepted',
        ]);

        $response->assertOk()->assertJsonPath('data.status', 'accepted');
    }

    public function test_a_viewer_cannot_change_a_suggestions_status(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $suggestion = InternalLinkOpportunity::factory()->for($website)->for($run, 'crawlRun')->create();

        $response = $this->actingAs($viewer)->patchJson("/api/v1/websites/{$website->id}/internal-links/{$suggestion->id}", [
            'status' => 'accepted',
        ]);

        $response->assertForbidden();
    }

    public function test_a_suggestion_belonging_to_a_different_website_returns_not_found(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $runB = CrawlRun::factory()->for($websiteB)->create();
        $suggestionOnB = InternalLinkOpportunity::factory()->for($websiteB)->for($runB, 'crawlRun')->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$websiteA->id}/internal-links/{$suggestionOnB->id}", [
            'status' => 'accepted',
        ]);

        $response->assertNotFound();
    }
}

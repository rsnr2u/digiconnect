<?php

namespace Tests\Feature;

use App\Enums\OpportunityPriority;
use App\Enums\OpportunityType;
use App\Enums\OrganizationRole;
use App\Models\CrawlRun;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteOpportunitiesTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_lists_opportunities_from_the_latest_crawl_run(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $olderRun = CrawlRun::factory()->for($website)->completed()->create(['created_at' => now()->subDay()]);
        $latestRun = CrawlRun::factory()->for($website)->completed()->create();
        Opportunity::factory()->for($website)->for($olderRun, 'crawlRun')->create(['title' => 'Stale']);
        Opportunity::factory()->for($website)->for($latestRun, 'crawlRun')->create(['title' => 'Fresh']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/opportunities");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Fresh');
    }

    public function test_orders_by_priority_critical_first(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['priority' => OpportunityPriority::Low, 'title' => 'low one']);
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['priority' => OpportunityPriority::Critical, 'title' => 'critical one']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/opportunities");

        $response->assertOk()->assertJsonPath('data.0.title', 'critical one');
    }

    public function test_filters_by_type(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['type' => OpportunityType::WeakPage, 'title' => 'weak page one']);
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['type' => OpportunityType::SchemaOpportunity, 'title' => 'schema one']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/opportunities?type=weak_page");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'weak page one');
    }

    public function test_returns_an_empty_list_when_no_crawl_has_run_yet(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/opportunities");

        $response->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_non_member_cannot_list_opportunities(): void
    {
        $website = Website::factory()->verified()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}/opportunities");

        $response->assertForbidden();
    }

    public function test_a_manager_can_update_an_opportunitys_status(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $opportunity = Opportunity::factory()->for($website)->for($run, 'crawlRun')->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/opportunities/{$opportunity->id}", [
            'status' => 'resolved',
        ]);

        $response->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertSame('resolved', $opportunity->fresh()->status->value);
    }

    public function test_a_viewer_cannot_update_an_opportunitys_status(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $opportunity = Opportunity::factory()->for($website)->for($run, 'crawlRun')->create();

        $response = $this->actingAs($viewer)->patchJson("/api/v1/websites/{$website->id}/opportunities/{$opportunity->id}", [
            'status' => 'resolved',
        ]);

        $response->assertForbidden();
        $this->assertSame('open', $opportunity->fresh()->status->value);
    }

    public function test_rejects_an_invalid_status(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $opportunity = Opportunity::factory()->for($website)->for($run, 'crawlRun')->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/opportunities/{$opportunity->id}", [
            'status' => 'not-a-real-status',
        ]);

        $this->assertApiValidationError($response, 'status');
    }

    public function test_an_opportunity_belonging_to_a_different_website_returns_not_found(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $runB = CrawlRun::factory()->for($websiteB)->create();
        $opportunityOnB = Opportunity::factory()->for($websiteB)->for($runB, 'crawlRun')->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$websiteA->id}/opportunities/{$opportunityOnB->id}", [
            'status' => 'resolved',
        ]);

        $response->assertNotFound();
    }
}

<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Jobs\CrawlCompetitorJob;
use App\Models\Competitor;
use App\Models\CompetitorPage;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteCompetitorsTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_add_a_competitor(): void
    {
        $website = Website::factory()->verified()->create();
        $this->upgradeToGrowth($website->organization);
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/competitors", [
            'name' => 'Rival Co',
            'url' => 'https://rival.com/agency',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Rival Co')
            ->assertJsonPath('data.domain', 'rival.com');
    }

    public function test_a_viewer_cannot_add_a_competitor(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/competitors", [
            'name' => 'Rival Co', 'url' => 'https://rival.com',
        ]);

        $response->assertForbidden();
    }

    public function test_lists_competitors_with_a_page_count(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $competitor = Competitor::factory()->for($website)->create();
        CompetitorPage::factory()->for($competitor)->create();

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/competitors");

        $response->assertOk()->assertJsonPath('data.0.pages_crawled', 1);
    }

    public function test_analyzing_requires_the_website_to_have_been_crawled_first(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $competitor = Competitor::factory()->for($website)->create();

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/competitors/{$competitor->id}/analyze");

        $response->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_analyzing_dispatches_a_crawl_once_the_website_has_a_crawl_run(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $user = User::factory()->create();
        CrawlRun::factory()->for($website)->for($user, 'triggeredBy')->completed()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $competitor = Competitor::factory()->for($website)->create();

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/competitors/{$competitor->id}/analyze");

        $response->assertOk();
        Queue::assertPushed(CrawlCompetitorJob::class, fn ($job) => $job->competitorId === $competitor->id);
    }

    public function test_a_manager_can_delete_a_competitor(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $competitor = Competitor::factory()->for($website)->create();

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$website->id}/competitors/{$competitor->id}");

        $response->assertOk();
        $this->assertSoftDeleted($competitor);
    }

    public function test_a_competitor_belonging_to_a_different_website_returns_not_found(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $competitorOnB = Competitor::factory()->for($websiteB)->create();

        $response = $this->actingAs($manager)->getJson("/api/v1/websites/{$websiteA->id}/competitors/{$competitorOnB->id}");

        $response->assertNotFound();
    }
}

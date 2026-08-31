<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Jobs\RunGeoQueryJob;
use App\Models\AiUsage;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteGeoTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_track_a_monitored_query(): void
    {
        $website = Website::factory()->verified()->create();
        $this->upgradeToGrowth($website->organization);
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/geo/queries", [
            'query' => 'Best web development companies in Hyderabad',
            'topic' => 'web development',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.query', 'Best web development companies in Hyderabad')
            ->assertJsonPath('data.is_active', true);
    }

    public function test_a_viewer_cannot_track_a_monitored_query(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/geo/queries", [
            'query' => 'Best web development companies in Hyderabad',
        ]);

        $response->assertForbidden();
    }

    public function test_lists_queries_with_their_latest_run(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $geoQuery = GeoQuery::factory()->for($website)->create();
        GeoRun::factory()->create(['geo_query_id' => $geoQuery->id, 'website_id' => $website->id]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/geo/queries");

        $response->assertOk()->assertJsonPath('data.0.latest_run.business_mentioned', true);
    }

    public function test_a_manager_can_remove_a_monitored_query(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $geoQuery = GeoQuery::factory()->for($website)->create();

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$website->id}/geo/queries/{$geoQuery->id}");

        $response->assertOk();
        $this->assertSoftDeleted($geoQuery);
    }

    public function test_a_query_belonging_to_a_different_website_is_not_reachable(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $queryOnB = GeoQuery::factory()->for($websiteB)->create();

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$websiteA->id}/geo/queries/{$queryOnB->id}");

        $response->assertNotFound();
    }

    public function test_running_geo_dispatches_a_job_per_active_query(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoQuery::factory()->for($website)->create(['is_active' => false]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/geo/run");

        $response->assertOk()->assertJsonPath('data.queries_queued', 2);
        Queue::assertPushed(RunGeoQueryJob::class, 2);
    }

    public function test_running_geo_with_no_active_queries_returns_422(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/geo/run");

        $response->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_running_geo_over_quota_returns_402_and_dispatches_nothing(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $website->organization->update(['ai_credit_limit' => 1]);
        AiUsage::create(['organization_id' => $website->organization_id, 'period' => Date::now()->format('Y-m'), 'credits_used' => 1]);
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        GeoQuery::factory()->for($website)->create(['is_active' => true]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/geo/run");

        $response->assertStatus(402)->assertJsonPath('error.code', 'AI_QUOTA_EXCEEDED');
        Queue::assertNothingPushed();
    }

    public function test_lists_a_querys_run_history(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $geoQuery = GeoQuery::factory()->for($website)->create();
        GeoRun::factory()->create(['geo_query_id' => $geoQuery->id, 'website_id' => $website->id]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/geo/queries/{$geoQuery->id}/runs");

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_shows_deterministic_geo_metrics(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $geoQuery = GeoQuery::factory()->for($website)->create(['is_active' => true]);
        GeoRun::factory()->create(['geo_query_id' => $geoQuery->id, 'website_id' => $website->id, 'business_mentioned' => true]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/geo");

        $response->assertOk()
            ->assertJsonPath('data.queries_run', 1)
            ->assertJsonPath('data.mention_rate', 100);
    }

    public function test_metrics_are_unavailable_when_no_queries_have_ever_run(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        GeoQuery::factory()->for($website)->create(['is_active' => true]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/geo");

        $response->assertOk()
            ->assertJsonPath('data.queries_run', 0)
            ->assertJsonPath('data.ai_visibility_score', null)
            ->assertJsonPath('data.mention_rate', null);
    }
}

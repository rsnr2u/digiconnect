<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Keyword;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteKeywordsTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_add_a_keyword(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/keywords", [
            'keyword' => 'web design hyderabad',
            'group' => 'primary',
            'country' => 'IN',
        ]);

        $response->assertCreated()->assertJsonPath('data.keyword', 'web design hyderabad');
        $this->assertDatabaseHas('keywords', ['website_id' => $website->id, 'keyword' => 'web design hyderabad']);
    }

    public function test_a_viewer_cannot_add_a_keyword(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/keywords", [
            'keyword' => 'web design hyderabad',
            'group' => 'primary',
        ]);

        $response->assertForbidden();
    }

    public function test_setting_a_volume_requires_a_data_source(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/keywords", [
            'keyword' => 'web design hyderabad',
            'group' => 'primary',
            'volume' => 1200,
        ]);

        $this->assertApiValidationError($response, 'data_source');
    }

    public function test_a_volume_with_a_data_source_is_accepted(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/keywords", [
            'keyword' => 'web design hyderabad',
            'group' => 'primary',
            'volume' => 1200,
            'data_source' => 'Google Keyword Planner (exported 2026-08-01)',
        ]);

        $response->assertCreated()->assertJsonPath('data.volume', 1200);
    }

    public function test_lists_keywords_filtered_by_group(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        Keyword::factory()->for($website)->create(['keyword' => 'primary term', 'group' => 'primary']);
        Keyword::factory()->for($website)->create(['keyword' => 'branded term', 'group' => 'branded']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/keywords?group=branded");

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.keyword', 'branded term');
    }

    public function test_logging_a_ranking_updates_current_and_previous_rank(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $keyword = Keyword::factory()->for($website)->create();

        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/keywords/{$keyword->id}/rankings", [
            'source' => 'manual', 'rank' => 15,
        ])->assertCreated();

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/keywords/{$keyword->id}/rankings", [
            'source' => 'manual', 'rank' => 9,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.current_rank', 9)
            ->assertJsonPath('data.previous_rank', 15);
    }

    public function test_a_manager_can_delete_a_keyword(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $keyword = Keyword::factory()->for($website)->create();

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$website->id}/keywords/{$keyword->id}");

        $response->assertOk();
        $this->assertSoftDeleted($keyword);
    }

    public function test_a_keyword_belonging_to_a_different_website_returns_not_found(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $keywordOnB = Keyword::factory()->for($websiteB)->create();

        $response = $this->actingAs($manager)->getJson("/api/v1/websites/{$websiteA->id}/keywords/{$keywordOnB->id}");

        $response->assertNotFound();
    }
}

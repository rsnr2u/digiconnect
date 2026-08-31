<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_see_the_organizations_current_ai_usage(): void
    {
        $organization = Organization::factory()->create(['ai_credit_limit' => 50]);
        $member = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($member, ['role' => OrganizationRole::Viewer]);
        app(AiUsageService::class)->recordUsage($organization, 3);

        $response = $this->actingAs($member)->getJson("/api/v1/organizations/{$organization->id}/ai-usage");

        $response->assertOk()
            ->assertJsonPath('data.credits_used', 3)
            ->assertJsonPath('data.credits_limit', 50);
    }

    public function test_a_non_member_cannot_see_ai_usage(): void
    {
        $organization = Organization::factory()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/organizations/{$organization->id}/ai-usage");

        $response->assertForbidden();
    }

    public function test_a_new_organization_has_zero_usage_for_the_current_period(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($member, ['role' => OrganizationRole::Owner]);

        $response = $this->actingAs($member)->getJson("/api/v1/organizations/{$organization->id}/ai-usage");

        $response->assertOk()->assertJsonPath('data.credits_used', 0);
    }
}

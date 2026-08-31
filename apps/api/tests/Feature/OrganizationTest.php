<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_create_an_organization_and_becomes_its_owner(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Acme Growth Co']);

        $response->assertCreated()->assertJson([
            'success' => true,
            'data' => ['name' => 'Acme Growth Co', 'slug' => 'acme-growth-co', 'my_role' => 'owner'],
        ]);
        $this->assertSame(OrganizationRole::Owner, $user->fresh()->roleIn(Organization::first()));
    }

    public function test_creating_the_first_organization_sets_it_as_the_current_one(): void
    {
        $user = User::factory()->create();
        $this->assertNull($user->current_organization_id);

        $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Acme Growth Co'])->assertCreated();

        $this->assertSame(Organization::first()->id, $user->fresh()->current_organization_id);
    }

    public function test_a_second_organization_does_not_override_the_current_one(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'First Co'])->assertCreated();
        $firstOrgId = $user->fresh()->current_organization_id;

        $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Second Co'])->assertCreated();

        $this->assertSame($firstOrgId, $user->fresh()->current_organization_id);
    }

    public function test_duplicate_organization_names_get_a_unique_slug(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Acme Co'])->assertCreated();
        $response = $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Acme Co']);

        $response->assertCreated();
        $this->assertNotSame(
            Organization::where('name', 'Acme Co')->pluck('slug')->first(),
            Organization::where('name', 'Acme Co')->pluck('slug')->last(),
        );
    }

    public function test_a_user_only_sees_organizations_they_belong_to(): void
    {
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->attach($member, ['role' => OrganizationRole::Member]);

        $response = $this->actingAs($stranger)->getJson('/api/v1/organizations');

        $response->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_non_member_cannot_view_an_organization(): void
    {
        $organization = Organization::factory()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/organizations/{$organization->id}");

        $response->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_a_non_member_gets_the_same_forbidden_response_as_a_member_probing_someone_elses_org(): void
    {
        // Tenant isolation (spec §6): being a member of *some* org must not
        // leak into being able to view a *different* org you don't belong to.
        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $memberOfA = User::factory()->create();
        $organizationA->members()->attach($memberOfA, ['role' => OrganizationRole::Owner]);

        $response = $this->actingAs($memberOfA)->getJson("/api/v1/organizations/{$organizationB->id}");

        $response->assertForbidden();
    }

    public function test_a_member_can_view_their_own_organization(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $organization->members()->attach($member, ['role' => OrganizationRole::Viewer]);

        $response = $this->actingAs($member)->getJson("/api/v1/organizations/{$organization->id}");

        $response->assertOk()->assertJsonPath('data.my_role', 'viewer');
    }

    public function test_only_admin_or_above_can_update_the_organization(): void
    {
        $organization = Organization::factory()->create();
        $member = User::factory()->create();
        $organization->members()->attach($member, ['role' => OrganizationRole::Member]);

        $response = $this->actingAs($member)->putJson("/api/v1/organizations/{$organization->id}", ['name' => 'New Name']);

        $response->assertForbidden();
        $this->assertNotSame('New Name', $organization->fresh()->name);
    }

    public function test_admin_can_update_the_organization(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create();
        $organization->members()->attach($admin, ['role' => OrganizationRole::Admin]);

        $response = $this->actingAs($admin)->putJson("/api/v1/organizations/{$organization->id}", ['name' => 'New Name']);

        $response->assertOk();
        $this->assertSame('New Name', $organization->fresh()->name);
    }

    public function test_only_the_owner_can_delete_the_organization(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create();
        $organization->members()->attach($admin, ['role' => OrganizationRole::Admin]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/organizations/{$organization->id}");

        $response->assertForbidden();
        $this->assertNotSoftDeleted($organization);
    }

    public function test_the_owner_can_delete_the_organization(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create();
        $organization->members()->attach($owner, ['role' => OrganizationRole::Owner]);

        $response = $this->actingAs($owner)->deleteJson("/api/v1/organizations/{$organization->id}");

        $response->assertOk();
        $this->assertSoftDeleted($organization);
    }

    public function test_a_member_can_switch_their_current_organization(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        $organization->members()->attach($user, ['role' => OrganizationRole::Member]);

        $response = $this->actingAs($user)->postJson("/api/v1/organizations/{$organization->id}/switch");

        $response->assertOk();
        $this->assertSame($organization->id, $user->fresh()->current_organization_id);
    }

    public function test_a_non_member_cannot_switch_to_an_organization(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($user)->postJson("/api/v1/organizations/{$organization->id}/switch");

        $response->assertForbidden();
        $this->assertNull($user->fresh()->current_organization_id);
    }
}

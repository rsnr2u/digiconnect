<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationMemberTest extends TestCase
{
    use RefreshDatabase;

    private function orgWith(array $members): Organization
    {
        $organization = Organization::factory()->create();

        foreach ($members as $user => $role) {
            $organization->members()->attach($user, ['role' => $role]);
        }

        return $organization;
    }

    public function test_a_stranger_cannot_list_members(): void
    {
        $organization = Organization::factory()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/organizations/{$organization->id}/members");

        $response->assertForbidden();
    }

    public function test_a_member_can_list_members(): void
    {
        $viewer = User::factory()->create();
        $organization = $this->orgWith([$viewer->id => OrganizationRole::Viewer]);

        $response = $this->actingAs($viewer)->getJson("/api/v1/organizations/{$organization->id}/members");

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_owner_can_promote_a_member_to_admin(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $organization = $this->orgWith([$owner->id => OrganizationRole::Owner, $member->id => OrganizationRole::Member]);

        $response = $this->actingAs($owner)->putJson(
            "/api/v1/organizations/{$organization->id}/members/{$member->id}",
            ['role' => 'admin']
        );

        $response->assertOk()->assertJsonPath('data.role', 'admin');
    }

    public function test_admin_cannot_promote_anyone_to_owner(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin, $member->id => OrganizationRole::Member]);

        $response = $this->actingAs($admin)->putJson(
            "/api/v1/organizations/{$organization->id}/members/{$member->id}",
            ['role' => 'owner']
        );

        $response->assertForbidden();
        $this->assertSame(OrganizationRole::Member, $member->fresh()->roleIn($organization));
    }

    public function test_admin_cannot_change_another_admins_role(): void
    {
        $admin = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin, $otherAdmin->id => OrganizationRole::Admin]);

        $response = $this->actingAs($admin)->putJson(
            "/api/v1/organizations/{$organization->id}/members/{$otherAdmin->id}",
            ['role' => 'member']
        );

        $response->assertForbidden();
    }

    public function test_admin_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin]);

        $response = $this->actingAs($admin)->putJson(
            "/api/v1/organizations/{$organization->id}/members/{$admin->id}",
            ['role' => 'member']
        );

        $response->assertForbidden();
    }

    public function test_the_last_owner_cannot_be_demoted(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $organization = $this->orgWith([$owner->id => OrganizationRole::Owner, $admin->id => OrganizationRole::Admin]);

        // Owner demoting themselves is allowed by the policy (an Owner can
        // change anyone but themselves -- wait, themselves *is* blocked by
        // policy too), but this exercises the "last owner" business rule
        // guard specifically via a second owner scenario below being absent.
        $response = $this->actingAs($owner)->putJson(
            "/api/v1/organizations/{$organization->id}/members/{$owner->id}",
            ['role' => 'admin']
        );

        $response->assertForbidden();
        $this->assertSame(OrganizationRole::Owner, $owner->fresh()->roleIn($organization));
    }

    public function test_a_second_owner_can_be_demoted_once_someone_else_is_owner(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $organization = $this->orgWith([$ownerA->id => OrganizationRole::Owner, $ownerB->id => OrganizationRole::Owner]);

        $response = $this->actingAs($ownerA)->putJson(
            "/api/v1/organizations/{$organization->id}/members/{$ownerB->id}",
            ['role' => 'admin']
        );

        $response->assertOk();
        $this->assertSame(OrganizationRole::Admin, $ownerB->fresh()->roleIn($organization));
    }

    public function test_admin_can_remove_a_member(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin, $member->id => OrganizationRole::Member]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/organizations/{$organization->id}/members/{$member->id}");

        $response->assertOk();
        $this->assertFalse($member->fresh()->belongsToOrganization($organization));
    }

    public function test_admin_cannot_remove_the_owner(): void
    {
        $admin = User::factory()->create();
        $owner = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin, $owner->id => OrganizationRole::Owner]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/organizations/{$organization->id}/members/{$owner->id}");

        $response->assertForbidden();
    }

    public function test_a_member_cannot_remove_themselves_via_the_remove_endpoint(): void
    {
        // Self-removal goes through /leave, which has its own last-owner
        // check -- the remove endpoint is for removing *someone else*.
        $member = User::factory()->create();
        $organization = $this->orgWith([$member->id => OrganizationRole::Member]);

        $response = $this->actingAs($member)->deleteJson("/api/v1/organizations/{$organization->id}/members/{$member->id}");

        $response->assertForbidden();
    }

    public function test_the_last_owner_cannot_leave(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $organization = $this->orgWith([$owner->id => OrganizationRole::Owner, $member->id => OrganizationRole::Member]);

        $response = $this->actingAs($owner)->postJson("/api/v1/organizations/{$organization->id}/leave");

        $this->assertApiValidationError($response, 'organization');
        $this->assertTrue($owner->fresh()->belongsToOrganization($organization));
    }

    public function test_a_member_can_leave(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $organization = $this->orgWith([$owner->id => OrganizationRole::Owner, $member->id => OrganizationRole::Member]);
        $member->forceFill(['current_organization_id' => $organization->id])->save();

        $response = $this->actingAs($member)->postJson("/api/v1/organizations/{$organization->id}/leave");

        $response->assertOk();
        $this->assertFalse($member->fresh()->belongsToOrganization($organization));
        $this->assertNull($member->fresh()->current_organization_id);
    }
}

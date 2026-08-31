<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrganizationInvitationTest extends TestCase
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

    public function test_admin_can_invite_a_new_member_by_email(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin]);

        $response = $this->actingAs($admin)->postJson("/api/v1/organizations/{$organization->id}/invitations", [
            'email' => 'newperson@example.com',
            'role' => 'manager',
        ]);

        $response->assertCreated()->assertJsonPath('data.email', 'newperson@example.com');
        $this->assertDatabaseHas('organization_invitations', [
            'organization_id' => $organization->id,
            'email' => 'newperson@example.com',
            'role' => 'manager',
        ]);
        Notification::assertSentOnDemand(OrganizationInvitationNotification::class);
    }

    public function test_a_member_cannot_invite_anyone(): void
    {
        $member = User::factory()->create();
        $organization = $this->orgWith([$member->id => OrganizationRole::Member]);

        $response = $this->actingAs($member)->postJson("/api/v1/organizations/{$organization->id}/invitations", [
            'email' => 'newperson@example.com',
            'role' => 'viewer',
        ]);

        $response->assertForbidden();
    }

    public function test_cannot_invite_someone_who_is_already_a_member(): void
    {
        $admin = User::factory()->create();
        $existing = User::factory()->create(['email' => 'existing@example.com']);
        $organization = $this->orgWith([
            $admin->id => OrganizationRole::Admin,
            $existing->id => OrganizationRole::Member,
        ]);

        $response = $this->actingAs($admin)->postJson("/api/v1/organizations/{$organization->id}/invitations", [
            'email' => 'existing@example.com',
            'role' => 'viewer',
        ]);

        $this->assertApiValidationError($response, 'email');
    }

    public function test_re_inviting_the_same_email_replaces_the_pending_invitation(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin]);

        $this->actingAs($admin)->postJson("/api/v1/organizations/{$organization->id}/invitations", [
            'email' => 'newperson@example.com', 'role' => 'viewer',
        ])->assertCreated();

        $this->actingAs($admin)->postJson("/api/v1/organizations/{$organization->id}/invitations", [
            'email' => 'newperson@example.com', 'role' => 'manager',
        ])->assertCreated();

        $this->assertSame(1, OrganizationInvitation::where('email', 'newperson@example.com')->count());
        $this->assertSame(
            OrganizationRole::Manager,
            OrganizationInvitation::where('email', 'newperson@example.com')->first()->role
        );
    }

    public function test_a_user_can_accept_an_invitation_sent_to_their_email(): void
    {
        $admin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin]);
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);
        $invitation = OrganizationInvitation::factory()->for($organization)->create([
            'email' => 'invitee@example.com',
            'role' => OrganizationRole::Manager,
            'invited_by' => $admin->id,
        ]);

        $response = $this->actingAs($invitee)->postJson("/api/v1/invitations/{$invitation->token}/accept");

        $response->assertOk()->assertJsonPath('data.my_role', 'manager');
        $this->assertSame(OrganizationRole::Manager, $invitee->fresh()->roleIn($organization));
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_a_user_cannot_accept_an_invitation_sent_to_a_different_email(): void
    {
        $organization = Organization::factory()->create();
        $invitation = OrganizationInvitation::factory()->for($organization)->create(['email' => 'someone-else@example.com']);
        $wrongUser = User::factory()->create(['email' => 'me@example.com']);

        $response = $this->actingAs($wrongUser)->postJson("/api/v1/invitations/{$invitation->token}/accept");

        $this->assertApiValidationError($response, 'token');
        $this->assertFalse($wrongUser->fresh()->belongsToOrganization($organization));
    }

    public function test_an_expired_invitation_cannot_be_accepted(): void
    {
        $organization = Organization::factory()->create();
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);
        $invitation = OrganizationInvitation::factory()->for($organization)->expired()->create([
            'email' => 'invitee@example.com',
        ]);

        $response = $this->actingAs($invitee)->postJson("/api/v1/invitations/{$invitation->token}/accept");

        $this->assertApiValidationError($response, 'token');
    }

    public function test_an_already_accepted_invitation_cannot_be_reused(): void
    {
        $organization = Organization::factory()->create();
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);
        $invitation = OrganizationInvitation::factory()->for($organization)->accepted()->create([
            'email' => 'invitee@example.com',
        ]);

        $response = $this->actingAs($invitee)->postJson("/api/v1/invitations/{$invitation->token}/accept");

        $this->assertApiValidationError($response, 'token');
    }

    public function test_admin_can_revoke_a_pending_invitation(): void
    {
        $admin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin]);
        $invitation = OrganizationInvitation::factory()->for($organization)->create();

        $response = $this->actingAs($admin)->deleteJson("/api/v1/organizations/{$organization->id}/invitations/{$invitation->id}");

        $response->assertOk();
        $this->assertModelMissing($invitation);
    }

    public function test_cannot_revoke_an_invitation_belonging_to_a_different_organization(): void
    {
        $admin = User::factory()->create();
        $organization = $this->orgWith([$admin->id => OrganizationRole::Admin]);
        $otherOrgInvitation = OrganizationInvitation::factory()->create();

        $response = $this->actingAs($admin)->deleteJson(
            "/api/v1/organizations/{$organization->id}/invitations/{$otherOrgInvitation->id}"
        );

        $response->assertNotFound();
        $this->assertModelExists($otherOrgInvitation);
    }
}

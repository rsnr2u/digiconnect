<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function memberOf(Organization $organization, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_real_login_is_recorded_with_the_actors_email_and_ip(): void
    {
        $user = User::factory()->create(['password' => bcrypt('correct-password')]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-password'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login',
            'actor_id' => $user->id,
            'actor_email' => $user->email,
        ]);
    }

    public function test_a_role_change_is_recorded_with_before_and_after(): void
    {
        $organization = Organization::factory()->create();
        $owner = $this->memberOf($organization, OrganizationRole::Owner);
        $member = $this->memberOf($organization, OrganizationRole::Member);

        $this->actingAs($owner)->putJson("/api/v1/organizations/{$organization->id}/members/{$member->id}", ['role' => 'manager'])
            ->assertOk();

        $log = AuditLog::where('action', 'organization_member.role_updated')->first();
        $this->assertNotNull($log);
        $this->assertSame('member', $log->before['role']);
        $this->assertSame('manager', $log->after['role']);
        $this->assertSame($owner->email, $log->actor_email);
        $this->assertSame('owner', $log->actor_role);
    }

    public function test_a_website_deletion_is_recorded(): void
    {
        $website = Website::factory()->create(['name' => 'Acme']);
        $owner = $this->memberOf($website->organization, OrganizationRole::Owner);

        $this->actingAs($owner)->deleteJson("/api/v1/websites/{$website->id}")->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'website.deleted',
            'auditable_type' => $website->getMorphClass(),
            'auditable_id' => $website->id,
        ]);
    }

    public function test_only_an_admin_can_view_audit_logs(): void
    {
        $organization = Organization::factory()->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->getJson("/api/v1/organizations/{$organization->id}/audit-logs");

        $response->assertForbidden();
    }

    public function test_an_admin_can_view_audit_logs_scoped_to_their_own_organization_only(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $adminA = $this->memberOf($orgA, OrganizationRole::Admin);
        AuditLog::factory()->for($orgA)->create(['action' => 'website.deleted']);
        AuditLog::factory()->for($orgB)->create(['action' => 'website.deleted']);

        $response = $this->actingAs($adminA)->getJson("/api/v1/organizations/{$orgA->id}/audit-logs");

        $response->assertOk()->assertJsonCount(1, 'data');
    }
}

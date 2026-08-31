<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Enums\WebsiteStatus;
use App\Models\Organization;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    private function memberOf(Organization $organization, OrganizationRole $role): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($user, ['role' => $role]);

        return $user;
    }

    public function test_a_manager_can_create_a_website_in_their_current_organization(): void
    {
        $organization = Organization::factory()->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson('/api/v1/websites', [
            'name' => 'Acme Site',
            'url' => 'https://www.acme-example.com/',
            'business_name' => 'Acme Inc',
            'industry' => 'SaaS',
            'target_countries' => ['US', 'GB'],
            'main_services' => ['Widgets'],
        ]);

        $response->assertCreated()->assertJson([
            'success' => true,
            'data' => [
                'name' => 'Acme Site',
                'url' => 'https://www.acme-example.com/',
                'domain' => 'www.acme-example.com',
                'status' => 'created',
            ],
        ]);
        $this->assertSame($organization->id, Website::first()->organization_id);
    }

    public function test_a_manager_can_declare_local_seo_fields_spec_23(): void
    {
        $organization = Organization::factory()->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson('/api/v1/websites', [
            'name' => 'Acme Local',
            'url' => 'https://acme-local.example.com/',
            'business_type' => 'local_business',
            'address' => '123 Main St, Hyderabad',
            'phone' => '+91-40-1234-5678',
            'opening_hours' => ['monday' => '9:00-17:00'],
            'service_areas' => ['Hyderabad', 'Secunderabad'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.address', '123 Main St, Hyderabad')
            ->assertJsonPath('data.phone', '+91-40-1234-5678')
            ->assertJsonPath('data.opening_hours.monday', '9:00-17:00')
            ->assertJsonPath('data.service_areas', ['Hyderabad', 'Secunderabad']);
    }

    public function test_local_seo_fields_are_never_defaulted_only_left_null_or_empty(): void
    {
        $organization = Organization::factory()->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson('/api/v1/websites', [
            'name' => 'Acme Site',
            'url' => 'https://acme-plain.example.com/',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.service_areas', []);
    }

    public function test_a_viewer_cannot_create_a_website(): void
    {
        $organization = Organization::factory()->create();
        $viewer = $this->memberOf($organization, OrganizationRole::Viewer);

        $response = $this->actingAs($viewer)->postJson('/api/v1/websites', [
            'name' => 'Acme Site',
            'url' => 'https://acme-example.com',
        ]);

        $response->assertForbidden();
        $this->assertSame(0, Website::count());
    }

    public function test_creating_a_website_without_an_active_organization_fails(): void
    {
        $user = User::factory()->create(['current_organization_id' => null]);

        $response = $this->actingAs($user)->postJson('/api/v1/websites', [
            'name' => 'Acme Site',
            'url' => 'https://acme-example.com',
        ]);

        $response->assertForbidden();
    }

    public function test_a_duplicate_domain_in_the_same_workspace_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $this->upgradeToGrowth($organization);
        $manager = $this->memberOf($organization, OrganizationRole::Manager);
        Website::factory()->for($organization)->create(['domain' => 'acme-example.com']);

        $response = $this->actingAs($manager)->postJson('/api/v1/websites', [
            'name' => 'Acme Site Again',
            'url' => 'https://acme-example.com/pricing',
        ]);

        $this->assertApiValidationError($response, 'url');
    }

    public function test_the_same_domain_can_be_tracked_in_two_different_workspaces(): void
    {
        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $managerA = $this->memberOf($organizationA, OrganizationRole::Manager);
        $managerB = $this->memberOf($organizationB, OrganizationRole::Manager);
        Website::factory()->for($organizationA)->create(['domain' => 'shared-example.com']);

        $response = $this->actingAs($managerB)->postJson('/api/v1/websites', [
            'name' => 'Shared Example',
            'url' => 'https://shared-example.com',
        ]);

        $response->assertCreated();
        $this->assertSame(2, Website::count());
    }

    public function test_listing_websites_only_returns_the_current_organizations_websites(): void
    {
        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $user = $this->memberOf($organizationA, OrganizationRole::Owner);
        $organizationB->members()->attach($user, ['role' => OrganizationRole::Owner]);
        Website::factory()->for($organizationA)->create(['name' => 'In current org']);
        Website::factory()->for($organizationB)->create(['name' => 'In other org']);

        $response = $this->actingAs($user)->getJson('/api/v1/websites');

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'In current org');
    }

    public function test_a_non_member_cannot_view_a_website(): void
    {
        $organization = Organization::factory()->create();
        $website = Website::factory()->for($organization)->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}");

        $response->assertForbidden();
    }

    public function test_a_member_of_another_organization_cannot_view_this_websites_organizations_data(): void
    {
        // Tenant isolation (spec §6): belonging to *some* org must not
        // leak into viewing a *different* org's website.
        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $website = Website::factory()->for($organizationB)->create();
        $memberOfA = $this->memberOf($organizationA, OrganizationRole::Owner);

        $response = $this->actingAs($memberOfA)->getJson("/api/v1/websites/{$website->id}");

        $response->assertForbidden();
    }

    public function test_a_viewer_can_view_but_not_update_a_website(): void
    {
        $organization = Organization::factory()->create();
        $website = Website::factory()->for($organization)->create();
        $viewer = $this->memberOf($organization, OrganizationRole::Viewer);

        $this->actingAs($viewer)->getJson("/api/v1/websites/{$website->id}")->assertOk();

        $response = $this->actingAs($viewer)->putJson("/api/v1/websites/{$website->id}", [
            'name' => 'New Name',
            'url' => $website->url,
        ]);

        $response->assertForbidden();
    }

    public function test_a_manager_can_update_a_website(): void
    {
        $organization = Organization::factory()->create();
        $website = Website::factory()->for($organization)->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->putJson("/api/v1/websites/{$website->id}", [
            'name' => 'Updated Name',
            'url' => $website->url,
            'industry' => 'Finance',
        ]);

        $response->assertOk()->assertJsonPath('data.name', 'Updated Name');
        $this->assertSame('Updated Name', $website->fresh()->name);
    }

    public function test_a_manager_cannot_delete_a_website(): void
    {
        $organization = Organization::factory()->create();
        $website = Website::factory()->for($organization)->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$website->id}");

        $response->assertForbidden();
        $this->assertNotSoftDeleted($website);
    }

    public function test_an_admin_can_delete_a_website(): void
    {
        $organization = Organization::factory()->create();
        $website = Website::factory()->for($organization)->create();
        $admin = $this->memberOf($organization, OrganizationRole::Admin);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/websites/{$website->id}");

        $response->assertOk();
        $this->assertSoftDeleted($website);
    }

    public function test_a_new_website_starts_in_the_created_status(): void
    {
        $organization = Organization::factory()->create();
        $website = Website::factory()->for($organization)->create();

        $this->assertSame(WebsiteStatus::Created, $website->status);
    }
}

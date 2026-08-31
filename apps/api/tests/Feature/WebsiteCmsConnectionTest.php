<?php

namespace Tests\Feature;

use App\Contracts\DnsResolverContract;
use App\Enums\CmsConnectionStatus;
use App\Enums\OrganizationRole;
use App\Models\CmsConnection;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class WebsiteCmsConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver);
    }

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_connect_wordpress(): void
    {
        $website = Website::factory()->create();
        $this->upgradeToGrowth($website->organization);
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/cms-connections", [
            'provider' => 'wordpress',
            'site_url' => 'https://acme.com',
            'username' => 'editor',
            'application_password' => 'abcd 1234 efgh 5678',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.provider', 'wordpress')
            ->assertJsonPath('data.status', 'pending');
        $this->assertArrayNotHasKey('application_password', $response->json('data'));
    }

    public function test_a_viewer_cannot_connect_wordpress(): void
    {
        $website = Website::factory()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/cms-connections", [
            'provider' => 'wordpress',
            'site_url' => 'https://acme.com',
            'username' => 'editor',
            'application_password' => 'secret',
        ]);

        $response->assertForbidden();
    }

    public function test_reconnecting_the_same_provider_updates_the_existing_connection_in_place(): void
    {
        $website = Website::factory()->create();
        $this->upgradeToGrowth($website->organization);
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $original = CmsConnection::factory()->connected()->for($website)->create(['username' => 'old-user']);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/cms-connections", [
            'provider' => 'wordpress',
            'site_url' => 'https://acme.com',
            'username' => 'new-user',
            'application_password' => 'new-secret',
        ]);

        $response->assertCreated()->assertJsonPath('data.id', $original->id)->assertJsonPath('data.username', 'new-user');
        $this->assertSame(1, $website->cmsConnections()->count());
        $this->assertSame(CmsConnectionStatus::Pending, $original->fresh()->status);
    }

    public function test_testing_the_connection_marks_it_connected_on_success(): void
    {
        $website = Website::factory()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->for($website)->create(['site_url' => 'https://acme.com']);
        Http::fake(['*/wp-json/wp/v2/users/me' => Http::response(['id' => 1, 'name' => 'Editor'], 200)]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/cms-connections/{$connection->id}/test");

        $response->assertOk()->assertJsonPath('data.status', 'connected');
        $this->assertNotNull($connection->fresh()->last_tested_at);
    }

    public function test_testing_the_connection_marks_it_error_on_failure_with_a_real_message(): void
    {
        $website = Website::factory()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->for($website)->create(['site_url' => 'https://acme.com']);
        Http::fake(['*/wp-json/wp/v2/users/me' => Http::response(['code' => 'rest_forbidden', 'message' => 'Invalid application password.'], 401)]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/cms-connections/{$connection->id}/test");

        $response->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertSame('Invalid application password.', $connection->fresh()->last_error);
    }

    public function test_a_manager_can_update_credentials_which_resets_status_to_pending(): void
    {
        $website = Website::factory()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->connected()->for($website)->create();

        $response = $this->actingAs($manager)->putJson("/api/v1/websites/{$website->id}/cms-connections/{$connection->id}", [
            'site_url' => 'https://acme.com',
            'username' => 'rotated-user',
            'application_password' => 'rotated-secret',
        ]);

        $response->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.username', 'rotated-user');
    }

    public function test_a_manager_can_disconnect(): void
    {
        $website = Website::factory()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->connected()->for($website)->create();

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$website->id}/cms-connections/{$connection->id}");

        $response->assertOk();
        $this->assertSoftDeleted($connection);
    }

    public function test_a_connection_belonging_to_a_different_website_is_not_reachable(): void
    {
        $websiteA = Website::factory()->create();
        $websiteB = Website::factory()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $connectionOnB = CmsConnection::factory()->for($websiteB)->create();

        $response = $this->actingAs($manager)->deleteJson("/api/v1/websites/{$websiteA->id}/cms-connections/{$connectionOnB->id}");

        $response->assertNotFound();
    }
}

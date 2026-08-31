<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function memberOf(Organization $organization, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_shows_the_current_subscription_and_real_usage(): void
    {
        $organization = Organization::factory()->create();
        $member = $this->memberOf($organization);
        Website::factory()->for($organization)->create();

        $response = $this->actingAs($member)->getJson("/api/v1/organizations/{$organization->id}/subscription");

        $response->assertOk()
            ->assertJsonPath('data.subscription.plan.slug', 'starter')
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.usage.websites.used', 1)
            ->assertJsonPath('data.usage.websites.limit', 1);
    }

    public function test_checkout_is_unavailable_when_no_payment_provider_is_configured(): void
    {
        Http::fake();
        $organization = Organization::factory()->create();
        $owner = $this->memberOf($organization, OrganizationRole::Owner);

        $response = $this->actingAs($owner)->postJson("/api/v1/organizations/{$organization->id}/subscription/checkout", [
            'plan_slug' => 'growth',
        ]);

        $response->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');
        Http::assertNothingSent();
    }

    public function test_checkout_refuses_a_plan_with_no_configured_price_even_with_a_key_set(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        Http::fake();
        $organization = Organization::factory()->create();
        $owner = $this->memberOf($organization, OrganizationRole::Owner);

        $response = $this->actingAs($owner)->postJson("/api/v1/organizations/{$organization->id}/subscription/checkout", [
            'plan_slug' => 'growth',
        ]);

        $response->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');
        Http::assertNothingSent();
    }

    public function test_only_an_owner_can_start_checkout(): void
    {
        $organization = Organization::factory()->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/organizations/{$organization->id}/subscription/checkout", [
            'plan_slug' => 'growth',
        ]);

        $response->assertForbidden();
    }

    public function test_canceling_a_free_starter_subscription_never_calls_the_payment_provider(): void
    {
        Http::fake();
        $organization = Organization::factory()->create();
        $owner = $this->memberOf($organization, OrganizationRole::Owner);

        $response = $this->actingAs($owner)->postJson("/api/v1/organizations/{$organization->id}/subscription/cancel");

        $response->assertOk()->assertJsonPath('data.cancel_at_period_end', true);
        Http::assertNothingSent();
        $this->assertSame('canceled', $organization->subscription->fresh()->status->value);
    }

    public function test_only_an_owner_can_cancel(): void
    {
        $organization = Organization::factory()->create();
        $manager = $this->memberOf($organization, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/organizations/{$organization->id}/subscription/cancel");

        $response->assertForbidden();
    }
}

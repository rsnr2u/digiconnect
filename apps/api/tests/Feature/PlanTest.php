<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_the_three_real_plans_with_their_features(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/plans');

        $response->assertOk()->assertJsonCount(3, 'data');
        $slugs = collect($response->json('data'))->pluck('slug');
        $this->assertEqualsCanonicalizing(['starter', 'growth', 'agency'], $slugs->all());

        $starter = collect($response->json('data'))->firstWhere('slug', 'starter');
        $websitesFeature = collect($starter['features'])->firstWhere('key', 'websites');
        $this->assertSame(1, $websitesFeature['limit_value']);

        $aiContentFeature = collect($starter['features'])->firstWhere('key', 'ai_content');
        $this->assertFalse($aiContentFeature['is_enabled']);
    }

    public function test_no_plan_has_a_fabricated_price(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/plans');

        foreach ($response->json('data') as $plan) {
            $this->assertNull($plan['price_cents']);
        }
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        $response = $this->getJson('/api/v1/plans');

        $response->assertUnauthorized();
    }
}

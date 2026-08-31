<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 *
 * Every `Organization` already gets a real Starter subscription
 * automatically (`Organization::booted()`) -- this factory is for tests
 * that need to move an organization onto a *different* real plan, e.g.
 * `Subscription::factory()->for($organization)->create(['plan_id' =>
 * Plan::where('slug', 'growth')->first()->id])` (delete the
 * auto-provisioned one first, since `organization_id` is unique).
 */
class SubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'plan_id' => fn () => Plan::where('slug', 'starter')->first()?->id ?? Plan::factory(),
            'status' => SubscriptionStatus::Active,
            'provider' => null,
            'provider_customer_id' => null,
            'provider_subscription_id' => null,
            'current_period_start' => null,
            'current_period_end' => null,
            'cancel_at_period_end' => false,
            'canceled_at' => null,
        ];
    }
}

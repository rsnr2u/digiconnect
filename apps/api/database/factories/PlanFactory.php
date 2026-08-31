<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 *
 * The three real plans (starter/growth/agency) are seeded directly in
 * the `create_plans_table` migration, not via this factory -- tests
 * that need a specific plan should look it up with
 * `Plan::where('slug', 'growth')->first()` rather than creating a new
 * one. This factory exists for the rare test that needs an arbitrary
 * extra plan.
 */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'description' => null,
            'price_cents' => null,
            'billing_interval' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}

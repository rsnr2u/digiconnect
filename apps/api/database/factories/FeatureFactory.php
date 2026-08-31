<?php

namespace Database\Factories;

use App\Models\Feature;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feature>
 *
 * The real 8 features are seeded in `create_features_table` -- see
 * PlanFactory's docblock for why tests should look up a real one by
 * `key` instead of creating a new one.
 */
class FeatureFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'description' => null,
        ];
    }
}

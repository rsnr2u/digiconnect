<?php

namespace Database\Factories;

use App\Models\GeoQuery;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeoQuery>
 */
class GeoQueryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'created_by' => User::factory(),
            // Unique per row (not a fixed string) -- geo_queries has a
            // unique (website_id, query) constraint, and several tests
            // create multiple queries for the same website.
            'query' => 'Best '.fake()->unique()->words(3, true).' companies in Hyderabad',
            'topic' => 'web development',
            'is_active' => true,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Feature;
use App\Models\FeatureLimit;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeatureLimit>
 *
 * The real 24 (plan, feature) rows are seeded in
 * `create_feature_limits_table` -- a test that needs to change a real
 * plan's limit should update the existing seeded row (e.g.
 * `FeatureLimit::where('plan_id', $growth->id)->where('feature_id',
 * $websites->id)->update(['limit_value' => 2])`) rather than create a
 * duplicate via this factory, since `(plan_id, feature_id)` is unique.
 */
class FeatureLimitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'plan_id' => Plan::factory(),
            'feature_id' => Feature::factory(),
            'limit_value' => null,
            'is_enabled' => true,
        ];
    }
}

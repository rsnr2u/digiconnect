<?php

namespace Database\Factories;

use App\Models\AiUsage;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsage>
 */
class AiUsageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'period' => now()->format('Y-m'),
            'credits_used' => 0,
        ];
    }
}

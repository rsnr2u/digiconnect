<?php

namespace Database\Factories;

use App\Enums\CompetitorStatus;
use App\Models\Competitor;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Competitor>
 */
class CompetitorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'created_by' => User::factory(),
            'name' => 'Rival Co',
            'domain' => 'rival.com',
            'url' => 'https://rival.com',
            'notes' => null,
            'status' => CompetitorStatus::Active,
            'last_crawled_at' => null,
        ];
    }
}

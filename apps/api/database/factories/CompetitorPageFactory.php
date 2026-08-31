<?php

namespace Database\Factories;

use App\Models\Competitor;
use App\Models\CompetitorPage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitorPage>
 */
class CompetitorPageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'url' => 'https://rival.com/ecommerce-development',
            'normalized_url' => 'https://rival.com/ecommerce-development',
            'title' => 'Ecommerce Development Services',
            'meta_description' => 'Rival Co builds ecommerce stores.',
            'headings' => ['h1' => ['Ecommerce Development Services']],
            'structured_data' => [],
            'word_count' => 500,
        ];
    }
}

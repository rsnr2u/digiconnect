<?php

namespace Database\Factories;

use App\Models\Keyword;
use App\Models\KeywordRanking;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KeywordRanking>
 */
class KeywordRankingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'keyword_id' => Keyword::factory(),
            'recorded_by' => null,
            'source' => 'manual',
            'rank' => 8,
            'url_ranking' => null,
            'serp_features' => [],
            'checked_at' => now(),
        ];
    }
}

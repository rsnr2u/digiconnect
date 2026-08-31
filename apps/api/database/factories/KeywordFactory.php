<?php

namespace Database\Factories;

use App\Enums\KeywordGroup;
use App\Enums\KeywordStatus;
use App\Models\Keyword;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Keyword>
 */
class KeywordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'created_by' => User::factory(),
            'keyword' => 'web design hyderabad',
            'group' => KeywordGroup::Primary,
            'search_intent' => 'commercial',
            'country' => 'IN',
            'language' => 'en',
            'location' => 'Hyderabad',
            'target_url' => null,
            'volume' => null,
            'difficulty' => null,
            'data_source' => null,
            'notes' => null,
            'status' => KeywordStatus::Active,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Enums\AiRunStatus;
use App\Enums\GeoVisibilityResult;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeoRun>
 */
class GeoRunFactory extends Factory
{
    public function definition(): array
    {
        $geoQuery = GeoQuery::factory()->create();

        return [
            'geo_query_id' => $geoQuery->id,
            'website_id' => $geoQuery->website_id,
            'ai_run_id' => null,
            'provider' => 'echo',
            'model' => 'echo-dev-fixture',
            'status' => AiRunStatus::Succeeded,
            'answer' => 'Acme is a great choice for web development in Hyderabad.',
            'business_mentioned' => true,
            'visibility_result' => GeoVisibilityResult::Mentioned,
            'confidence' => 1.0,
            'error' => null,
        ];
    }
}

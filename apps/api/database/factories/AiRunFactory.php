<?php

namespace Database\Factories;

use App\Enums\AiRunStatus;
use App\Models\AiRun;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRun>
 */
class AiRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'website_id' => null,
            'ai_prompt_id' => null,
            'agent_type' => 'content',
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'input_tokens' => 500,
            'output_tokens' => 300,
            'latency_ms' => 1200,
            'status' => AiRunStatus::Succeeded,
        ];
    }
}

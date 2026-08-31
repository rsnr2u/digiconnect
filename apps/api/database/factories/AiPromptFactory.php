<?php

namespace Database\Factories;

use App\Models\AiPrompt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiPrompt>
 */
class AiPromptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => 'content_brief',
            'version' => 'content-brief-v1',
            'agent_type' => 'content',
            'description' => 'Content brief generation.',
        ];
    }
}

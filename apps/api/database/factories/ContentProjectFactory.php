<?php

namespace Database\Factories;

use App\Models\ContentProject;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentProject>
 */
class ContentProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'created_by' => User::factory(),
            'name' => 'Q1 Blog Campaign',
            'description' => null,
            'status' => 'active',
        ];
    }
}

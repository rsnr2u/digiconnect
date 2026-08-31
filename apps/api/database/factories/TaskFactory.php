<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 *
 * `organization_id`/`website_id` default to *independent* factory-created
 * rows -- a caller that needs them consistent (the normal real-world
 * case) should create the website/organization once and pass both
 * explicitly, e.g. `Task::factory()->for($organization)->for($website)`.
 */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'website_id' => Website::factory(),
            'opportunity_id' => null,
            'type' => TaskType::GenerateContent,
            'title' => 'Write a new page targeting "web design hyderabad"',
            'description' => null,
            'status' => TaskStatus::Recommended,
            'created_by' => User::factory(),
        ];
    }
}

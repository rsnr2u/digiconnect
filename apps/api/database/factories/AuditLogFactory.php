<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'actor_id' => User::factory(),
            'actor_email' => fake()->safeEmail(),
            'actor_role' => 'admin',
            'action' => 'website.deleted',
            'auditable_type' => null,
            'auditable_id' => null,
            'before' => null,
            'after' => null,
            'ip_address' => '127.0.0.1',
        ];
    }
}

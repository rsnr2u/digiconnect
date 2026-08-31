<?php

namespace Database\Factories;

use App\Enums\CmsConnectionStatus;
use App\Enums\CmsProvider;
use App\Models\CmsConnection;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CmsConnection>
 */
class CmsConnectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'created_by' => User::factory(),
            'provider' => CmsProvider::WordPress,
            'site_url' => 'https://example.com',
            'username' => 'editor',
            'application_password' => 'abcd 1234 efgh 5678',
            'status' => CmsConnectionStatus::Pending,
        ];
    }

    public function connected(): static
    {
        return $this->state(fn () => [
            'status' => CmsConnectionStatus::Connected,
            'last_tested_at' => now(),
        ]);
    }
}

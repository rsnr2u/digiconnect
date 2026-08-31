<?php

namespace Database\Factories;

use App\Enums\WebsiteBusinessType;
use App\Enums\WebsiteCms;
use App\Enums\WebsiteStatus;
use App\Models\Organization;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Website>
 */
class WebsiteFactory extends Factory
{
    public function definition(): array
    {
        $domain = fake()->unique()->domainName();

        return [
            'organization_id' => Organization::factory(),
            'created_by' => User::factory(),
            'name' => fake()->company(),
            'domain' => $domain,
            'url' => "https://{$domain}",
            'business_name' => fake()->company(),
            'industry' => fake()->randomElement(['SaaS', 'E-commerce', 'Healthcare', 'Finance', 'Education']),
            'business_description' => fake()->sentence(12),
            'business_type' => fake()->randomElement(WebsiteBusinessType::values()),
            'cms' => fake()->randomElement(WebsiteCms::values()),
            'target_countries' => ['US', 'GB'],
            'target_cities' => [fake()->city()],
            'target_languages' => ['en'],
            'target_audience' => fake()->sentence(8),
            'main_services' => [fake()->words(2, true), fake()->words(2, true)],
            'competitors' => ["https://{$this->faker->unique()->domainName()}"],
            'google_business_profile' => null,
            'status' => WebsiteStatus::Created,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => ['status' => WebsiteStatus::Verified]);
    }
}

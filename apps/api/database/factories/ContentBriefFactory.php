<?php

namespace Database\Factories;

use App\Enums\ContentBriefStatus;
use App\Models\ContentBrief;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentBrief>
 */
class ContentBriefFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'content_project_id' => null,
            'created_by' => User::factory(),
            'ai_run_id' => null,
            'primary_keyword' => 'web design hyderabad',
            'secondary_keywords' => ['website development hyderabad'],
            'additional_instructions' => null,
            'status' => ContentBriefStatus::Generating,
        ];
    }

    public function ready(): static
    {
        return $this->state(fn () => [
            'search_intent' => 'commercial',
            'target_audience' => 'small business owners in Hyderabad',
            'suggested_title' => 'Web Design in Hyderabad: A Practical Guide',
            'meta_title' => 'Web Design Hyderabad | Acme',
            'meta_description' => 'Acme designs fast, modern websites for Hyderabad businesses.',
            'h1' => 'Web Design in Hyderabad',
            'heading_structure' => [['level' => 'h2', 'text' => 'Why Hire a Local Web Design Agency']],
            'questions_to_answer' => ['How much does web design cost in Hyderabad?'],
            'entities' => ['Hyderabad', 'Acme'],
            'internal_links' => ['/services/web-design'],
            'external_references' => [],
            'cta' => 'Get a free quote',
            'schema_recommendation' => 'LocalBusiness',
            'status' => ContentBriefStatus::Ready,
        ]);
    }
}

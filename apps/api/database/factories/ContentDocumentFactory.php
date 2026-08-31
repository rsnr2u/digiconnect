<?php

namespace Database\Factories;

use App\Enums\ContentDocumentStatus;
use App\Models\ContentDocument;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentDocument>
 */
class ContentDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'content_project_id' => null,
            'content_brief_id' => null,
            'created_by' => User::factory(),
            'ai_run_id' => null,
            'status' => ContentDocumentStatus::Generating,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'title' => 'Web Design in Hyderabad: A Practical Guide',
            'slug' => 'web-design-in-hyderabad',
            'meta_title' => 'Web Design Hyderabad | Acme',
            'meta_description' => 'Acme designs fast, modern websites for Hyderabad businesses.',
            'body' => '<h1>Web Design in Hyderabad</h1><p>Acme builds websites for local businesses.</p>',
            'seo_score' => 65,
            'keyword_usage' => ['primary_keyword_count' => 2, 'primary_keyword_in_title' => true, 'primary_keyword_in_h1' => true, 'word_count' => 180],
            'heading_analysis' => ['h1' => 1, 'h2' => 2, 'h3' => 0],
            'model' => 'gpt-4o-mini',
            'prompt_version' => 'content-draft-v1',
            'status' => ContentDocumentStatus::Draft,
        ]);
    }

    /** Approved -- the minimum status Phase 10's CMS push requires. */
    public function approved(): static
    {
        return $this->draft()->state(fn () => [
            'status' => ContentDocumentStatus::Approved,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'approved_by' => User::factory(),
            'approved_at' => now(),
        ]);
    }
}

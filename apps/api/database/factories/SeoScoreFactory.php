<?php

namespace Database\Factories;

use App\Models\CrawlRun;
use App\Models\SeoScore;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeoScore>
 */
class SeoScoreFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'crawl_run_id' => CrawlRun::factory(),
            'score_version' => '1.0',
            'growth_score' => 92.5,
            'subscores' => [
                ['key' => 'technical_seo', 'label' => 'Technical SEO', 'value' => 95.0, 'available' => true],
                ['key' => 'on_page_seo', 'label' => 'On-Page SEO', 'value' => 90.0, 'available' => true],
                ['key' => 'content', 'label' => 'Content', 'value' => 92.0, 'available' => true],
                ['key' => 'internal_linking', 'label' => 'Internal Linking', 'value' => 100.0, 'available' => true],
                ['key' => 'schema', 'label' => 'Schema', 'value' => 85.5, 'available' => true],
                ['key' => 'local_seo', 'label' => 'Local SEO', 'value' => null, 'available' => false],
                ['key' => 'authority', 'label' => 'Authority', 'value' => null, 'available' => false],
                ['key' => 'keyword_coverage', 'label' => 'Keyword Coverage', 'value' => null, 'available' => false],
                ['key' => 'aeo', 'label' => 'AEO', 'value' => null, 'available' => false],
                ['key' => 'geo', 'label' => 'GEO', 'value' => null, 'available' => false],
                ['key' => 'ai_visibility', 'label' => 'AI Visibility', 'value' => null, 'available' => false],
            ],
        ];
    }
}

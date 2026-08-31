<?php

namespace Database\Factories;

use App\Enums\FindingCategory;
use App\Enums\FindingSeverity;
use App\Models\CrawlRun;
use App\Models\SeoFinding;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeoFinding>
 */
class SeoFindingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'crawl_run_id' => CrawlRun::factory(),
            'crawled_page_id' => null,
            'category' => FindingCategory::Metadata,
            'severity' => FindingSeverity::Medium,
            'page_url' => 'https://acme.com/',
            'issue' => 'Missing meta description.',
            'recommendation' => 'Create a unique meta description.',
            'score_impact' => 4,
        ];
    }
}

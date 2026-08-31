<?php

namespace Database\Factories;

use App\Enums\InternalLinkStatus;
use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\InternalLinkOpportunity;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InternalLinkOpportunity>
 */
class InternalLinkOpportunityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'crawl_run_id' => CrawlRun::factory(),
            'source_crawled_page_id' => CrawledPage::factory(),
            'target_crawled_page_id' => CrawledPage::factory(),
            'source_url' => 'https://acme.com/blog/web-development-guide',
            'target_url' => 'https://acme.com/services/web-development',
            'anchor_text' => 'Professional Web Development Services',
            'relevance_score' => 0.4,
            'reason' => 'Shares topical terms (development, web) with Web Development Services.',
            'status' => InternalLinkStatus::Open,
        ];
    }
}

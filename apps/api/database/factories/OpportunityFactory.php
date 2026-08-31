<?php

namespace Database\Factories;

use App\Enums\OpportunityDifficulty;
use App\Enums\OpportunityEffort;
use App\Enums\OpportunityImpact;
use App\Enums\OpportunityPriority;
use App\Enums\OpportunityStatus;
use App\Enums\OpportunityType;
use App\Models\CrawlRun;
use App\Models\Opportunity;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'crawl_run_id' => CrawlRun::factory(),
            'crawled_page_id' => null,
            'type' => OpportunityType::SchemaOpportunity,
            'title' => 'Add structured data site-wide',
            'description' => '3 of 5 crawled pages have no schema.org structured data.',
            'evidence' => ['https://acme.com/', 'https://acme.com/about'],
            'priority' => OpportunityPriority::Medium,
            'impact' => OpportunityImpact::Medium,
            'difficulty' => OpportunityDifficulty::Medium,
            'estimated_effort' => OpportunityEffort::Medium,
            'recommended_action' => 'Add relevant schema.org markup across templates.',
            'status' => OpportunityStatus::Open,
            'page_url' => null,
        ];
    }
}

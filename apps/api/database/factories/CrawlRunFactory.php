<?php

namespace Database\Factories;

use App\Enums\CrawlStatus;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrawlRun>
 */
class CrawlRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'triggered_by' => User::factory(),
            'status' => CrawlStatus::Queued,
            'max_pages' => 50,
            'max_depth' => 3,
            'crawl_delay_ms' => 500,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => CrawlStatus::Completed,
            'pages_crawled' => 3,
            'pages_discovered' => 3,
            'robots_txt_found' => true,
            'robots_txt_disallow_count' => 0,
            'robots_blocked_count' => 0,
            'sitemap_urls' => [],
            'stopped_reason' => 'completed',
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }
}

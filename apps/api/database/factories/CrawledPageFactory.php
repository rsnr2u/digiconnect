<?php

namespace Database\Factories;

use App\Models\CrawledPage;
use App\Models\CrawlRun;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrawledPage>
 */
class CrawledPageFactory extends Factory
{
    public function definition(): array
    {
        $path = '/'.fake()->slug();
        $domain = fake()->domainName();
        $url = "https://{$domain}{$path}";

        return [
            'crawl_run_id' => CrawlRun::factory(),
            'website_id' => Website::factory(),
            'url' => $url,
            'normalized_url' => $url,
            'depth' => fake()->numberBetween(0, 3),
            'status_code' => 200,
            'redirect_chain' => [],
            'response_time_ms' => fake()->numberBetween(20, 500),
            'content_type' => 'text/html',
            'title' => fake()->sentence(4),
            'meta_description' => fake()->sentence(12),
            'meta_robots' => 'index, follow',
            'x_robots_tag' => null,
            'canonical_url' => $url,
            'headings' => ['h1' => [fake()->sentence(3)], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => []],
            'word_count' => fake()->numberBetween(100, 1200),
            'images' => [],
            'links' => [],
            'structured_data' => [],
            'open_graph' => [],
            'hreflang' => [],
            'is_indexable' => true,
            'error' => null,
        ];
    }
}

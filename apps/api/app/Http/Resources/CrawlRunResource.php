<?php

namespace App\Http\Resources;

use App\Models\CrawlRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrawlRun
 */
class CrawlRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'status' => $this->status->value,
            'max_pages' => $this->max_pages,
            'max_depth' => $this->max_depth,
            'crawl_delay_ms' => $this->crawl_delay_ms,
            'pages_crawled' => $this->pages_crawled,
            'pages_discovered' => $this->pages_discovered,
            'robots_txt_found' => $this->robots_txt_found,
            'robots_txt_disallow_count' => $this->robots_txt_disallow_count,
            'robots_blocked_count' => $this->robots_blocked_count,
            'sitemap_urls' => $this->sitemap_urls ?? [],
            'stopped_reason' => $this->stopped_reason,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'error' => $this->error,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

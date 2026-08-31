<?php

namespace App\Models;

use Database\Factories\CrawledPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'crawl_run_id', 'website_id', 'url', 'normalized_url', 'depth', 'status_code', 'redirect_chain',
    'response_time_ms', 'content_type', 'title', 'meta_description', 'meta_robots', 'x_robots_tag',
    'canonical_url', 'headings', 'word_count', 'images', 'links', 'structured_data', 'open_graph',
    'hreflang', 'is_indexable', 'error',
])]
class CrawledPage extends Model
{
    /** @use HasFactory<CrawledPageFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'redirect_chain' => 'array',
            'headings' => 'array',
            'images' => 'array',
            'links' => 'array',
            'structured_data' => 'array',
            'open_graph' => 'array',
            'hreflang' => 'array',
            'is_indexable' => 'boolean',
        ];
    }

    public function crawlRun(): BelongsTo
    {
        return $this->belongsTo(CrawlRun::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}

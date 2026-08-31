<?php

namespace App\Models;

use App\Enums\InternalLinkStatus;
use Database\Factories\InternalLinkOpportunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'website_id', 'crawl_run_id', 'source_crawled_page_id', 'target_crawled_page_id',
    'source_url', 'target_url', 'anchor_text', 'relevance_score', 'reason', 'status',
])]
class InternalLinkOpportunity extends Model
{
    /** @use HasFactory<InternalLinkOpportunityFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'status' => InternalLinkStatus::class,
            'relevance_score' => 'float',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function crawlRun(): BelongsTo
    {
        return $this->belongsTo(CrawlRun::class);
    }

    public function sourcePage(): BelongsTo
    {
        return $this->belongsTo(CrawledPage::class, 'source_crawled_page_id');
    }

    public function targetPage(): BelongsTo
    {
        return $this->belongsTo(CrawledPage::class, 'target_crawled_page_id');
    }
}

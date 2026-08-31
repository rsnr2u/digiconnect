<?php

namespace App\Models;

use App\Enums\CrawlStatus;
use Database\Factories\CrawlRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'website_id', 'triggered_by', 'status', 'max_pages', 'max_depth', 'crawl_delay_ms',
    'pages_crawled', 'pages_discovered', 'robots_txt_found', 'robots_txt_disallow_count',
    'robots_blocked_count', 'sitemap_urls', 'stopped_reason', 'started_at', 'finished_at', 'error',
])]
class CrawlRun extends Model
{
    /** @use HasFactory<CrawlRunFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CrawlStatus::class,
            'sitemap_urls' => 'array',
            'robots_txt_found' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(CrawledPage::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(SeoFinding::class);
    }

    public function score(): HasOne
    {
        return $this->hasOne(SeoScore::class);
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function internalLinkOpportunities(): HasMany
    {
        return $this->hasMany(InternalLinkOpportunity::class);
    }
}

<?php

namespace App\Models;

use App\Enums\OpportunityDifficulty;
use App\Enums\OpportunityEffort;
use App\Enums\OpportunityImpact;
use App\Enums\OpportunityPriority;
use App\Enums\OpportunityStatus;
use App\Enums\OpportunityType;
use Database\Factories\OpportunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'website_id', 'crawl_run_id', 'crawled_page_id', 'competitor_id', 'type', 'title', 'description', 'evidence',
    'priority', 'impact', 'difficulty', 'estimated_effort', 'recommended_action', 'status', 'page_url',
])]
class Opportunity extends Model
{
    /** @use HasFactory<OpportunityFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OpportunityType::class,
            'evidence' => 'array',
            'priority' => OpportunityPriority::class,
            'impact' => OpportunityImpact::class,
            'difficulty' => OpportunityDifficulty::class,
            'estimated_effort' => OpportunityEffort::class,
            'status' => OpportunityStatus::class,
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

    public function crawledPage(): BelongsTo
    {
        return $this->belongsTo(CrawledPage::class);
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}

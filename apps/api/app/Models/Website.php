<?php

namespace App\Models;

use App\Enums\WebsiteStatus;
use Database\Factories\WebsiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'organization_id', 'created_by', 'name', 'domain', 'url',
    'business_name', 'industry', 'business_description', 'business_type', 'cms',
    'target_countries', 'target_cities', 'target_languages', 'target_audience', 'brand_voice',
    'main_services', 'competitors', 'google_business_profile', 'status',
    'address', 'phone', 'opening_hours', 'service_areas',
])]
class Website extends Model
{
    /** @use HasFactory<WebsiteFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WebsiteStatus::class,
            'target_countries' => 'array',
            'target_cities' => 'array',
            'target_languages' => 'array',
            'main_services' => 'array',
            'competitors' => 'array',
            'google_business_profile' => 'array',
            'opening_hours' => 'array',
            'service_areas' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verification(): HasOne
    {
        return $this->hasOne(WebsiteVerification::class);
    }

    public function crawlRuns(): HasMany
    {
        return $this->hasMany(CrawlRun::class);
    }

    /**
     * A plain query, not `hasOne(...)->latestOfMany()` -- Eloquent's
     * one-of-many always additionally aggregates `MAX(id)` as a
     * tiebreaker regardless of which column you ask it to order by, and
     * Postgres has no MAX() aggregate for the `uuid` type our primary
     * keys use (verified directly against Postgres, not assumed --
     * `SELECT MAX(id) FROM crawl_runs` errors with "function max(uuid)
     * does not exist"). Avoid `latestOfMany()`/`ofMany()` for any
     * UUID-keyed table for the same reason.
     */
    public function latestCrawlRun(): ?CrawlRun
    {
        return $this->crawlRuns()->latest('created_at')->first();
    }

    public function crawledPages(): HasMany
    {
        return $this->hasMany(CrawledPage::class);
    }

    public function seoScores(): HasMany
    {
        return $this->hasMany(SeoScore::class);
    }

    public function seoFindings(): HasMany
    {
        return $this->hasMany(SeoFinding::class);
    }

    /** Plain ordered query, not `latestOfMany()` -- see latestCrawlRun(). */
    public function latestSeoScore(): ?SeoScore
    {
        return $this->seoScores()->latest('created_at')->first();
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function contentProjects(): HasMany
    {
        return $this->hasMany(ContentProject::class);
    }

    public function contentBriefs(): HasMany
    {
        return $this->hasMany(ContentBrief::class);
    }

    public function contentDocuments(): HasMany
    {
        return $this->hasMany(ContentDocument::class);
    }

    public function internalLinkOpportunities(): HasMany
    {
        return $this->hasMany(InternalLinkOpportunity::class);
    }

    public function keywords(): HasMany
    {
        return $this->hasMany(Keyword::class);
    }

    public function competitors(): HasMany
    {
        return $this->hasMany(Competitor::class);
    }

    public function geoQueries(): HasMany
    {
        return $this->hasMany(GeoQuery::class);
    }

    public function geoRuns(): HasMany
    {
        return $this->hasMany(GeoRun::class);
    }

    public function cmsConnections(): HasMany
    {
        return $this->hasMany(CmsConnection::class);
    }

    public function cmsPublications(): HasMany
    {
        return $this->hasMany(CmsPublication::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}

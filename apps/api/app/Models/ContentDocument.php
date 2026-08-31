<?php

namespace App\Models;

use App\Enums\CmsPublicationStatus;
use App\Enums\ContentDocumentStatus;
use Database\Factories\ContentDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'website_id', 'content_project_id', 'content_brief_id', 'created_by', 'ai_run_id',
    'title', 'slug', 'meta_title', 'meta_description', 'body', 'featured_image_url',
    'status', 'error', 'seo_score', 'keyword_usage', 'heading_analysis',
    'model', 'prompt_version',
    'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'published_at',
])]
class ContentDocument extends Model
{
    /** @use HasFactory<ContentDocumentFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => ContentDocumentStatus::class,
            'keyword_usage' => 'array',
            'heading_analysis' => 'array',
            'seo_score' => 'integer',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ContentProject::class, 'content_project_id');
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(ContentBrief::class, 'content_brief_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function aiRun(): BelongsTo
    {
        return $this->belongsTo(AiRun::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ContentVersion::class);
    }

    public function latestVersion(): ?ContentVersion
    {
        return $this->versions()->latest('version')->first();
    }

    public function cmsPublications(): HasMany
    {
        return $this->hasMany(CmsPublication::class);
    }

    /**
     * Plain ordered query, not `latestOfMany()` -- see
     * `Website::latestCrawlRun()`'s docblock for why that's broken on
     * this project's UUID primary keys.
     */
    public function latestCmsPublication(): ?CmsPublication
    {
        return $this->cmsPublications()->latest('created_at')->first();
    }

    /**
     * The most recent *successful* push, per connection -- what
     * `PublishContentToCmsJob` needs to decide create-vs-update
     * (spec §25) and what the editor shows as "already live at ...".
     */
    public function latestSuccessfulCmsPublication(string $cmsConnectionId): ?CmsPublication
    {
        return $this->cmsPublications()
            ->where('cms_connection_id', $cmsConnectionId)
            ->where('status', CmsPublicationStatus::Succeeded)
            ->latest('created_at')
            ->first();
    }
}

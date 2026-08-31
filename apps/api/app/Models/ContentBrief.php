<?php

namespace App\Models;

use App\Enums\ContentBriefStatus;
use Database\Factories\ContentBriefFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'website_id', 'content_project_id', 'created_by', 'ai_run_id',
    'primary_keyword', 'secondary_keywords', 'additional_instructions',
    'search_intent', 'target_audience', 'suggested_title', 'meta_title',
    'meta_description', 'h1', 'heading_structure', 'questions_to_answer',
    'entities', 'internal_links', 'external_references', 'cta',
    'schema_recommendation', 'status', 'error',
])]
class ContentBrief extends Model
{
    /** @use HasFactory<ContentBriefFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'status' => ContentBriefStatus::class,
            'secondary_keywords' => 'array',
            'heading_structure' => 'array',
            'questions_to_answer' => 'array',
            'entities' => 'array',
            'internal_links' => 'array',
            'external_references' => 'array',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function aiRun(): BelongsTo
    {
        return $this->belongsTo(AiRun::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ContentDocument::class);
    }
}

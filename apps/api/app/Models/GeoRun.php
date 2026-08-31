<?php

namespace App\Models;

use App\Enums\AiRunStatus;
use App\Enums\GeoVisibilityResult;
use Database\Factories\GeoRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'geo_query_id', 'website_id', 'ai_run_id', 'provider', 'model', 'status',
    'answer', 'business_mentioned', 'visibility_result', 'confidence', 'error',
])]
class GeoRun extends Model
{
    /** @use HasFactory<GeoRunFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'status' => AiRunStatus::class,
            'visibility_result' => GeoVisibilityResult::class,
            'business_mentioned' => 'boolean',
            'confidence' => 'float',
        ];
    }

    public function geoQuery(): BelongsTo
    {
        return $this->belongsTo(GeoQuery::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function aiRun(): BelongsTo
    {
        return $this->belongsTo(AiRun::class);
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(GeoMention::class);
    }

    public function citations(): HasMany
    {
        return $this->hasMany(GeoCitation::class);
    }
}

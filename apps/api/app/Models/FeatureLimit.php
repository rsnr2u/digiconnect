<?php

namespace App\Models;

use Database\Factories\FeatureLimitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['plan_id', 'feature_id', 'limit_value', 'is_enabled'])]
class FeatureLimit extends Model
{
    /** @use HasFactory<FeatureLimitFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'limit_value' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }
}

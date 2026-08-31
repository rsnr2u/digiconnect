<?php

namespace App\Models;

use Database\Factories\GeoQueryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['website_id', 'created_by', 'query', 'topic', 'is_active'])]
class GeoQuery extends Model
{
    /** @use HasFactory<GeoQueryFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(GeoRun::class);
    }

    /**
     * Plain ordered query, not `hasOne(...)->latestOfMany()` -- see
     * `Website::latestCrawlRun()`'s docblock for why that's broken on
     * this project's UUID primary keys.
     */
    public function latestRun(): ?GeoRun
    {
        return $this->runs()->latest('created_at')->first();
    }
}

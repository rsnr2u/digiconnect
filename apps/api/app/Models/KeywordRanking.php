<?php

namespace App\Models;

use Database\Factories\KeywordRankingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['keyword_id', 'recorded_by', 'source', 'rank', 'url_ranking', 'serp_features', 'checked_at'])]
class KeywordRanking extends Model
{
    /** @use HasFactory<KeywordRankingFactory> */
    use HasFactory, HasUuids;

    // Append-only history row -- no `updated_at`, same reasoning as
    // ContentVersion.
    public $timestamps = false;

    // Eloquent writes date/datetime-cast attributes to the database
    // using $dateFormat (defaulting to the query grammar's format,
    // 'Y-m-d H:i:s' for Postgres -- no microseconds), regardless of the
    // column's own precision. Confirmed directly: `checked_at` is a
    // `timestamp(6)` column, but without this override two rankings
    // logged within the same second landed with an identical truncated
    // value, breaking previousRanking()'s strict "<" ordering. (The
    // `datetime:FORMAT` cast syntax only affects array/JSON
    // serialization, not what's actually written to the row -- doesn't
    // fix this on its own.)
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'serp_features' => 'array',
            'checked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function keyword(): BelongsTo
    {
        return $this->belongsTo(Keyword::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

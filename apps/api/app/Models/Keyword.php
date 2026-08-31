<?php

namespace App\Models;

use App\Enums\KeywordGroup;
use App\Enums\KeywordStatus;
use Database\Factories\KeywordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'website_id', 'created_by', 'keyword', 'group', 'search_intent', 'country', 'language',
    'location', 'target_url', 'volume', 'difficulty', 'data_source', 'notes', 'status',
])]
class Keyword extends Model
{
    /** @use HasFactory<KeywordFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'group' => KeywordGroup::class,
            'status' => KeywordStatus::class,
            'volume' => 'integer',
            'difficulty' => 'integer',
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

    public function rankings(): HasMany
    {
        return $this->hasMany(KeywordRanking::class);
    }

    /**
     * Plain ordered query, not `hasOne(...)->latestOfMany()` -- see
     * `Website::latestCrawlRun()`'s docblock for why that's broken on
     * this project's UUID primary keys.
     */
    public function latestRanking(): ?KeywordRanking
    {
        return $this->rankings()->latest('checked_at')->first();
    }

    public function previousRanking(): ?KeywordRanking
    {
        $latest = $this->latestRanking();

        if ($latest === null) {
            return null;
        }

        return $this->rankings()
            // A bound Carbon value is formatted via the query grammar's
            // own date format (no microseconds) regardless of
            // KeywordRanking::$dateFormat, which silently truncated this
            // comparison and made two rankings logged in the same second
            // compare equal -- format explicitly to match what's
            // actually stored (confirmed directly against the DB).
            ->where('checked_at', '<', $latest->checked_at->format('Y-m-d H:i:s.u'))
            ->where('id', '!=', $latest->id)
            ->latest('checked_at')
            ->first();
    }
}

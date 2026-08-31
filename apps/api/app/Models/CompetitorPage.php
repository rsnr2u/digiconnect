<?php

namespace App\Models;

use Database\Factories\CompetitorPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['competitor_id', 'url', 'normalized_url', 'title', 'meta_description', 'headings', 'structured_data', 'word_count'])]
class CompetitorPage extends Model
{
    /** @use HasFactory<CompetitorPageFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'headings' => 'array',
            'structured_data' => 'array',
            'word_count' => 'integer',
        ];
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}

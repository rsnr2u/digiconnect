<?php

namespace App\Models;

use Database\Factories\GeoMentionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['geo_run_id', 'competitor_id', 'competitor_name', 'excerpt'])]
class GeoMention extends Model
{
    /** @use HasFactory<GeoMentionFactory> */
    use HasFactory, HasUuids;

    public function geoRun(): BelongsTo
    {
        return $this->belongsTo(GeoRun::class);
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}

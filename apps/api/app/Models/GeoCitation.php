<?php

namespace App\Models;

use Database\Factories\GeoCitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['geo_run_id', 'domain', 'url'])]
class GeoCitation extends Model
{
    /** @use HasFactory<GeoCitationFactory> */
    use HasFactory, HasUuids;

    public function geoRun(): BelongsTo
    {
        return $this->belongsTo(GeoRun::class);
    }
}

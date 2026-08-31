<?php

namespace App\Models;

use Database\Factories\ContentProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['website_id', 'created_by', 'name', 'description', 'status'])]
class ContentProject extends Model
{
    /** @use HasFactory<ContentProjectFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function briefs(): HasMany
    {
        return $this->hasMany(ContentBrief::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ContentDocument::class);
    }
}

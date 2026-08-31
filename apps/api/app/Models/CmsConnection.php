<?php

namespace App\Models;

use App\Enums\CmsConnectionStatus;
use App\Enums\CmsProvider;
use Database\Factories\CmsConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * `application_password` is never returned in any API response (`Hidden`,
 * same treatment `User` gives `password`) on top of being encrypted at
 * rest -- see the migration's docblock and docs/cms-integrations.md.
 */
#[Fillable(['website_id', 'created_by', 'provider', 'site_url', 'username', 'application_password', 'status', 'last_tested_at', 'last_error'])]
#[Hidden(['application_password'])]
class CmsConnection extends Model
{
    /** @use HasFactory<CmsConnectionFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'provider' => CmsProvider::class,
            'status' => CmsConnectionStatus::class,
            'application_password' => 'encrypted',
            'last_tested_at' => 'datetime',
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

    public function publications(): HasMany
    {
        return $this->hasMany(CmsPublication::class);
    }
}

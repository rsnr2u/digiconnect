<?php

namespace App\Models;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'created_by', 'method', 'token', 'status', 'attempts', 'last_checked_at', 'verified_at', 'last_error'])]
class WebsiteVerification extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => VerificationMethod::class,
            'status' => VerificationStatus::class,
            'last_checked_at' => 'datetime',
            'verified_at' => 'datetime',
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
}

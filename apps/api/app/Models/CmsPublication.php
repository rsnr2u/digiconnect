<?php

namespace App\Models;

use App\Enums\CmsPublicationAction;
use App\Enums\CmsPublicationStatus;
use Database\Factories\CmsPublicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'website_id', 'content_document_id', 'cms_connection_id', 'requested_by',
    'action', 'status', 'remote_post_id', 'remote_url', 'featured_image_uploaded', 'error',
])]
class CmsPublication extends Model
{
    /** @use HasFactory<CmsPublicationFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'action' => CmsPublicationAction::class,
            'status' => CmsPublicationStatus::class,
            'featured_image_uploaded' => 'boolean',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function contentDocument(): BelongsTo
    {
        return $this->belongsTo(ContentDocument::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(CmsConnection::class, 'cms_connection_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}

<?php

namespace App\Models;

use Database\Factories\ContentVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['content_document_id', 'version', 'title', 'body', 'meta_title', 'meta_description', 'edited_by'])]
class ContentVersion extends Model
{
    /** @use HasFactory<ContentVersionFactory> */
    use HasFactory, HasUuids;

    // Append-only history row -- no `updated_at` (spec-adjacent to
    // CLAUDE.md's ledger "append-only, never edit" rule applied to
    // editorial history).
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ContentDocument::class, 'content_document_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}

<?php

namespace App\Models;

use App\Enums\AiRunStatus;
use Database\Factories\AiRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'organization_id', 'website_id', 'ai_prompt_id', 'agent_type',
    'provider', 'model', 'input_tokens', 'output_tokens', 'latency_ms',
    'cost', 'status', 'error',
])]
class AiRun extends Model
{
    /** @use HasFactory<AiRunFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'status' => AiRunStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'latency_ms' => 'integer',
            'cost' => 'decimal:6',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'ai_prompt_id');
    }
}

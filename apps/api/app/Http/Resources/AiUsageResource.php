<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiUsageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'period' => $this->period,
            'credits_used' => $this->credits_used,
            // The organization's real, effective limit (its plan's
            // limit, spec §39, unless a manual override is set) -- not
            // the raw `ai_credit_limit` column, which is usually null.
            // Set on the model by AiUsageController before this Resource
            // is built (see AiUsageService::effectiveCreditLimit).
            'credits_limit' => $this->effective_credit_limit,
        ];
    }
}

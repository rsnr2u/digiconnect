<?php

namespace App\Http\Resources;

use App\Models\WebsiteVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebsiteVerification
 */
class WebsiteVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'method' => $this->method->value,
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'last_checked_at' => $this->last_checked_at,
            'verified_at' => $this->verified_at,
            'last_error' => $this->last_error,
            // Set explicitly by the controller
            // (WebsiteVerificationService::instructions()) -- not a
            // model attribute, since instructions are computed per
            // method by the verifier, not stored.
            'instructions' => $this->instructions ?? null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

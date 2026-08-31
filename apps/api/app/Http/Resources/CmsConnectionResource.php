<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `application_password` is never included here -- it's also `#[Hidden]`
 * on the model itself (belt-and-suspenders), but this Resource is the
 * one place the API response shape is actually decided.
 */
class CmsConnectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'provider' => $this->provider,
            'site_url' => $this->site_url,
            'username' => $this->username,
            'status' => $this->status,
            'last_tested_at' => $this->last_tested_at,
            'last_error' => $this->last_error,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

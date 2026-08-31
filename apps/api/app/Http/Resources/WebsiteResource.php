<?php

namespace App\Http\Resources;

use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Website
 */
class WebsiteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'domain' => $this->domain,
            'url' => $this->url,
            'business_name' => $this->business_name,
            'industry' => $this->industry,
            'business_description' => $this->business_description,
            'business_type' => $this->business_type,
            'cms' => $this->cms,
            'target_countries' => $this->target_countries ?? [],
            'target_cities' => $this->target_cities ?? [],
            'target_languages' => $this->target_languages ?? [],
            'target_audience' => $this->target_audience,
            'main_services' => $this->main_services ?? [],
            'competitors' => $this->competitors ?? [],
            'address' => $this->address,
            'phone' => $this->phone,
            'opening_hours' => $this->opening_hours ?? (object) [],
            'service_areas' => $this->service_areas ?? [],
            'google_business_profile' => $this->google_business_profile,
            'status' => $this->status->value,
            'verification' => $this->whenLoaded(
                'verification',
                fn () => $this->verification ? new WebsiteVerificationResource($this->verification) : null,
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

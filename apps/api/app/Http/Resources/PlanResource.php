<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'price_cents' => $this->price_cents,
            'billing_interval' => $this->billing_interval,
            'sort_order' => $this->sort_order,
            'features' => $this->whenLoaded('featureLimits', fn () => $this->featureLimits->map(fn ($limit) => [
                'key' => $limit->feature->key,
                'name' => $limit->feature->name,
                'is_enabled' => $limit->is_enabled,
                'limit_value' => $limit->limit_value,
            ])),
        ];
    }
}

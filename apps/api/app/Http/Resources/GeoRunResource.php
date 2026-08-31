<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GeoRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'geo_query_id' => $this->geo_query_id,
            'website_id' => $this->website_id,
            'provider' => $this->provider,
            'model' => $this->model,
            'status' => $this->status->value,
            'answer' => $this->answer,
            'business_mentioned' => $this->business_mentioned,
            'visibility_result' => $this->visibility_result?->value,
            'confidence' => $this->confidence,
            'error' => $this->error,
            'competitor_mentions' => $this->whenLoaded('mentions', fn () => $this->mentions->map(fn ($mention) => [
                'competitor_id' => $mention->competitor_id,
                'name' => $mention->competitor_name,
                'excerpt' => $mention->excerpt,
            ])),
            'citations' => $this->whenLoaded('citations', fn () => $this->citations->map(fn ($citation) => [
                'domain' => $citation->domain,
                'url' => $citation->url,
            ])),
            'created_at' => $this->created_at,
        ];
    }
}

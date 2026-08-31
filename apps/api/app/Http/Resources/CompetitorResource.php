<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetitorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'name' => $this->name,
            'domain' => $this->domain,
            'url' => $this->url,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'pages_crawled' => $this->whenCounted('pages'),
            'last_crawled_at' => $this->last_crawled_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

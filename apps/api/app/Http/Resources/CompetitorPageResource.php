<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetitorPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'competitor_id' => $this->competitor_id,
            'url' => $this->url,
            'title' => $this->title,
            'meta_description' => $this->meta_description,
            'word_count' => $this->word_count,
            'created_at' => $this->created_at,
        ];
    }
}

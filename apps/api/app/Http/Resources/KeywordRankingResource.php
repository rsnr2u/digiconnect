<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KeywordRankingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'keyword_id' => $this->keyword_id,
            'source' => $this->source,
            'rank' => $this->rank,
            'url_ranking' => $this->url_ranking,
            'serp_features' => $this->serp_features ?? [],
            'checked_at' => $this->checked_at,
            'created_at' => $this->created_at,
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KeywordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latest = $this->latestRanking();
        $previous = $latest ? $this->previousRanking() : null;

        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'keyword' => $this->keyword,
            'group' => $this->group->value,
            'search_intent' => $this->search_intent,
            'country' => $this->country,
            'language' => $this->language,
            'location' => $this->location,
            'target_url' => $this->target_url,
            'volume' => $this->volume,
            'difficulty' => $this->difficulty,
            'data_source' => $this->data_source,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'current_rank' => $latest?->rank,
            'previous_rank' => $previous?->rank,
            'last_checked_at' => $latest?->checked_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Models\SeoScore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SeoScore
 */
class SeoScoreResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'crawl_run_id' => $this->crawl_run_id,
            'score_version' => $this->score_version,
            'growth_score' => $this->growth_score,
            'subscores' => $this->subscores ?? [],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

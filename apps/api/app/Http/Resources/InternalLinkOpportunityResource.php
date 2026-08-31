<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InternalLinkOpportunityResource extends JsonResource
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
            'source_url' => $this->source_url,
            'target_url' => $this->target_url,
            'anchor_text' => $this->anchor_text,
            'relevance_score' => $this->relevance_score,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

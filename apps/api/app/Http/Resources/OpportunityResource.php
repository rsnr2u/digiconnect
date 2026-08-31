<?php

namespace App\Http\Resources;

use App\Models\Opportunity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Opportunity
 */
class OpportunityResource extends JsonResource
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
            'crawled_page_id' => $this->crawled_page_id,
            'competitor_id' => $this->competitor_id,
            'type' => $this->type->value,
            'title' => $this->title,
            'description' => $this->description,
            'evidence' => $this->evidence ?? [],
            'priority' => $this->priority->value,
            'impact' => $this->impact->value,
            'difficulty' => $this->difficulty->value,
            'estimated_effort' => $this->estimated_effort->value,
            'recommended_action' => $this->recommended_action,
            'status' => $this->status->value,
            'page_url' => $this->page_url,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

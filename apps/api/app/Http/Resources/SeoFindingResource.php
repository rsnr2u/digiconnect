<?php

namespace App\Http\Resources;

use App\Models\SeoFinding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SeoFinding
 */
class SeoFindingResource extends JsonResource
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
            'category' => $this->category->value,
            'severity' => $this->severity->value,
            'page_url' => $this->page_url,
            'issue' => $this->issue,
            'recommendation' => $this->recommendation,
            'score_impact' => $this->score_impact,
            'created_at' => $this->created_at,
        ];
    }
}

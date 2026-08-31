<?php

namespace App\Http\Resources;

use App\Models\CrawledPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrawledPage
 */
class CrawledPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'crawl_run_id' => $this->crawl_run_id,
            'website_id' => $this->website_id,
            'url' => $this->url,
            'normalized_url' => $this->normalized_url,
            'depth' => $this->depth,
            'status_code' => $this->status_code,
            'redirect_chain' => $this->redirect_chain ?? [],
            'response_time_ms' => $this->response_time_ms,
            'content_type' => $this->content_type,
            'title' => $this->title,
            'meta_description' => $this->meta_description,
            'meta_robots' => $this->meta_robots,
            'x_robots_tag' => $this->x_robots_tag,
            'canonical_url' => $this->canonical_url,
            'headings' => $this->headings ?? [],
            'word_count' => $this->word_count,
            'images' => $this->images ?? [],
            'links' => $this->links ?? [],
            'structured_data' => $this->structured_data ?? [],
            'open_graph' => $this->open_graph ?? [],
            'hreflang' => $this->hreflang ?? [],
            'is_indexable' => $this->is_indexable,
            'error' => $this->error,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

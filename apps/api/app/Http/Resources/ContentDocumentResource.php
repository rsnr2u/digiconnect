<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContentDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'content_project_id' => $this->content_project_id,
            'content_brief_id' => $this->content_brief_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'body' => $this->body,
            'featured_image_url' => $this->featured_image_url,
            'status' => $this->status->value,
            'allowed_status_transitions' => $this->status->allowedTransitions(),
            'error' => $this->error,
            'seo_score' => $this->seo_score,
            'keyword_usage' => $this->keyword_usage,
            'heading_analysis' => $this->heading_analysis,
            'model' => $this->model,
            'prompt_version' => $this->prompt_version,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at,
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

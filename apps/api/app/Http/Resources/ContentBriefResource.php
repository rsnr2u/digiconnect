<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContentBriefResource extends JsonResource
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
            'primary_keyword' => $this->primary_keyword,
            'secondary_keywords' => $this->secondary_keywords,
            'additional_instructions' => $this->additional_instructions,
            'search_intent' => $this->search_intent,
            'target_audience' => $this->target_audience,
            'suggested_title' => $this->suggested_title,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'h1' => $this->h1,
            'heading_structure' => $this->heading_structure,
            'questions_to_answer' => $this->questions_to_answer,
            'entities' => $this->entities,
            'internal_links' => $this->internal_links,
            'external_references' => $this->external_references,
            'cta' => $this->cta,
            'schema_recommendation' => $this->schema_recommendation,
            'status' => $this->status->value,
            'error' => $this->error,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

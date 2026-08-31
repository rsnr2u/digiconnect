<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CmsPublicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'content_document_id' => $this->content_document_id,
            'cms_connection_id' => $this->cms_connection_id,
            'action' => $this->action,
            'status' => $this->status,
            'remote_post_id' => $this->remote_post_id,
            'remote_url' => $this->remote_url,
            'featured_image_uploaded' => $this->featured_image_uploaded,
            'error' => $this->error,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

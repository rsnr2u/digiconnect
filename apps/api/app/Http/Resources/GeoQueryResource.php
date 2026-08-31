<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GeoQueryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestRun = $this->latestRun();

        return [
            'id' => $this->id,
            'website_id' => $this->website_id,
            'query' => $this->query,
            'topic' => $this->topic,
            'is_active' => $this->is_active,
            'latest_run' => $latestRun ? new GeoRunResource($latestRun->loadMissing(['mentions', 'citations'])) : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

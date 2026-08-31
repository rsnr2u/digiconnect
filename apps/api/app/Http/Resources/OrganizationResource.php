<?php

namespace App\Http\Resources;

use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Organization
 */
class OrganizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OrganizationMember|null $pivot */
        $pivot = $this->pivot ?? null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            // From $user->organizations() (pivot-loaded) when listing, or
            // explicitly set by the controller (`$organization->my_role =
            // $role`) when fetched directly by ID -- either way, the
            // caller's own membership role, not a general org property.
            'my_role' => $pivot?->role?->value ?? $this->my_role?->value,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

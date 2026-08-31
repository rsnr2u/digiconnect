<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreOrganizationRequest;
use App\Http\Requests\Organization\UpdateOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizations = $request->user()->organizations()->orderBy('name')->get();

        return ApiResponse::success(OrganizationResource::collection($organizations));
    }

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $organization = DB::transaction(function () use ($user, $validated) {
            $organization = Organization::create([
                'name' => $validated['name'],
                'slug' => $this->uniqueSlug($validated['name']),
                'created_by' => $user->id,
                // `ai_credit_limit` stays null (not the old
                // `config('ai.default_credit_limit')` placeholder) --
                // Phase 12 billing gives every organization a real
                // Starter subscription at creation (Organization::booted()),
                // whose own feature_limits row is the real AI credit
                // limit. Setting an explicit value here would permanently
                // override that plan limit (including after a real
                // upgrade to Growth/Agency), defeating the point of
                // having per-plan limits at all -- see
                // AiUsageService::effectiveCreditLimit().
            ]);

            $organization->members()->attach($user->id, ['role' => OrganizationRole::Owner]);

            // First organization becomes the user's active workspace
            // automatically (spec §2 step 2 leads straight into using it);
            // later ones don't override whatever they're already viewing.
            if ($user->current_organization_id === null) {
                $user->forceFill(['current_organization_id' => $organization->id])->save();
            }

            return $organization;
        });

        $organization->my_role = OrganizationRole::Owner;

        return ApiResponse::success(new OrganizationResource($organization), status: 201);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        $organization->my_role = $request->user()->roleIn($organization);

        return ApiResponse::success(new OrganizationResource($organization));
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization): JsonResponse
    {
        $organization->update($request->validated());
        $organization->my_role = $request->user()->roleIn($organization);

        return ApiResponse::success(new OrganizationResource($organization));
    }

    public function destroy(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('delete', $organization);

        $organization->delete();

        return ApiResponse::success(['message' => 'Organization deleted.']);
    }

    /**
     * Sets which organization's data the user sees (spec §27's workspace
     * switcher). Membership is the only requirement -- any role can view
     * their own workspace context.
     */
    public function switch(Request $request, Organization $organization): JsonResponse
    {
        $user = $request->user();

        if (! $user->belongsToOrganization($organization)) {
            abort(403, 'You are not a member of this organization.');
        }

        $user->forceFill(['current_organization_id' => $organization->id])->save();
        $organization->my_role = $user->roleIn($organization);

        return ApiResponse::success(new OrganizationResource($organization));
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'organization';
        $slug = $base;
        $suffix = 1;

        while (Organization::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-".++$suffix;
        }

        return $slug;
    }
}

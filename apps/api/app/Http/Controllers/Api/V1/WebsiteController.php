<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WebsiteStatus;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreWebsiteRequest;
use App\Http\Requests\Website\UpdateWebsiteRequest;
use App\Http\Resources\WebsiteResource;
use App\Models\Organization;
use App\Models\Website;
use App\Services\Audit\AuditLogService;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WebsiteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organization = $this->currentOrganizationOrFail($request);
        $this->authorize('view', $organization);

        $websites = $organization->websites()->with('verification')->orderBy('name')->get();

        return ApiResponse::success(WebsiteResource::collection($websites));
    }

    public function store(StoreWebsiteRequest $request, FeatureService $features): JsonResponse
    {
        $organization = $request->user()->currentOrganization;

        try {
            $features->assertCanAddWebsite($organization);
        } catch (PlanLimitExceededException $e) {
            return ApiResponse::error('PLAN_LIMIT_EXCEEDED', $e->getMessage(), status: 402);
        }

        $validated = $request->validated();
        $domain = $this->hostFrom($validated['url']);

        $this->guardAgainstDuplicateDomain($organization, $domain);

        $website = Website::create([
            ...$validated,
            'organization_id' => $organization->id,
            'created_by' => $request->user()->id,
            'domain' => $domain,
            'status' => WebsiteStatus::Created,
        ]);

        return ApiResponse::success(new WebsiteResource($website), status: 201);
    }

    public function show(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        return ApiResponse::success(new WebsiteResource($website->load('verification')));
    }

    public function update(UpdateWebsiteRequest $request, Website $website): JsonResponse
    {
        $validated = $request->validated();
        $domain = $this->hostFrom($validated['url']);

        if ($domain !== $website->domain) {
            $this->guardAgainstDuplicateDomain($website->organization, $domain, exceptWebsiteId: $website->id);
        }

        $website->update([
            ...$validated,
            'domain' => $domain,
        ]);

        return ApiResponse::success(new WebsiteResource($website));
    }

    public function destroy(Request $request, Website $website, AuditLogService $auditLog): JsonResponse
    {
        $this->authorize('delete', $website);

        $organization = $website->organization;
        $before = ['name' => $website->name, 'domain' => $website->domain];

        $website->delete();

        $auditLog->record(
            'website.deleted',
            actor: $request->user(),
            organization: $organization,
            auditable: $website,
            before: $before,
            ip: $request->ip(),
        );

        return ApiResponse::success(['message' => 'Website deleted.']);
    }

    /**
     * Websites live under the user's active workspace, not a
     * URL-nested organization ID (spec §33's flat /websites routes) --
     * see docs/architecture.md for why. There's always a policy check on
     * top of this even though current_organization_id can only ever be
     * an organization the user actually belongs to (server-maintained
     * invariant, see OrganizationController/OrganizationMemberController)
     * -- defense in depth for tenant isolation (CLAUDE.md "visibility is
     * not security").
     */
    private function currentOrganizationOrFail(Request $request): Organization
    {
        $organization = $request->user()->currentOrganization;

        if ($organization === null) {
            abort(422, 'Select or create a workspace before managing websites.');
        }

        return $organization;
    }

    private function hostFrom(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * The DB unique constraint on (organization_id, domain) is the real
     * guarantee; this is the user-facing half of it, since a raw
     * constraint violation would otherwise surface as an opaque 500
     * (CLAUDE.md "when automation can't answer deterministically, it
     * halts and flags" -- a duplicate domain is exactly that kind of
     * answerable-but-not-silent case).
     */
    private function guardAgainstDuplicateDomain(Organization $organization, string $domain, ?string $exceptWebsiteId = null): void
    {
        $exists = $organization->websites()
            ->where('domain', $domain)
            ->when($exceptWebsiteId, fn ($query) => $query->whereKeyNot($exceptWebsiteId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'url' => 'This domain is already tracked in this workspace.',
            ]);
        }
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CmsConnectionStatus;
use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreCmsConnectionRequest;
use App\Http\Requests\Website\UpdateCmsConnectionRequest;
use App\Http\Resources\CmsConnectionResource;
use App\Models\CmsConnection;
use App\Models\Website;
use App\Services\Audit\AuditLogService;
use App\Services\Billing\FeatureService;
use App\Services\Cms\CmsPublisherResolver;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §25 "connect WordPress" / "test connection". One connection per
 * (website, provider) -- `store()` on an existing pair updates it in
 * place rather than erroring, the same "connect again with new
 * credentials" flow a user expects from re-submitting a connection form.
 */
class CmsConnectionController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $connections = $website->cmsConnections()->orderByDesc('created_at')->get();

        return ApiResponse::success(CmsConnectionResource::collection($connections));
    }

    public function store(StoreCmsConnectionRequest $request, Website $website, FeatureService $features): JsonResponse
    {
        try {
            $features->assertFeatureEnabled($website->organization, 'integrations', 'CMS integrations');
        } catch (PlanFeatureUnavailableException $e) {
            return ApiResponse::error('PLAN_FEATURE_UNAVAILABLE', $e->getMessage(), status: 402);
        }

        $validated = $request->validated();

        $connection = $website->cmsConnections()->updateOrCreate(
            ['provider' => $validated['provider']],
            [
                'created_by' => $request->user()->id,
                'site_url' => $validated['site_url'],
                'username' => $validated['username'],
                'application_password' => $validated['application_password'],
                'status' => CmsConnectionStatus::Pending,
                'last_tested_at' => null,
                'last_error' => null,
            ],
        );

        return ApiResponse::success(new CmsConnectionResource($connection), status: 201);
    }

    public function update(UpdateCmsConnectionRequest $request, Website $website, CmsConnection $cmsConnection): JsonResponse
    {
        abort_if($cmsConnection->website_id !== $website->id, 404);

        $cmsConnection->update([
            ...$request->validated(),
            'status' => CmsConnectionStatus::Pending,
            'last_tested_at' => null,
            'last_error' => null,
        ]);

        return ApiResponse::success(new CmsConnectionResource($cmsConnection->fresh()));
    }

    /**
     * Actually calls the CMS (spec §25 "test connection") -- never
     * inferred from "credentials were saved successfully" (CLAUDE.md
     * "never claim an integration works without actually testing it").
     */
    public function test(Request $request, Website $website, CmsConnection $cmsConnection, CmsPublisherResolver $resolver): JsonResponse
    {
        $this->authorize('manageCms', $website);
        abort_if($cmsConnection->website_id !== $website->id, 404);

        $result = $resolver->for($cmsConnection)->testConnection($cmsConnection);

        $cmsConnection->update([
            'status' => $result->ok ? CmsConnectionStatus::Connected : CmsConnectionStatus::Error,
            'last_tested_at' => now(),
            'last_error' => $result->error,
        ]);

        return ApiResponse::success(new CmsConnectionResource($cmsConnection->fresh()));
    }

    public function destroy(Request $request, Website $website, CmsConnection $cmsConnection, AuditLogService $auditLog): JsonResponse
    {
        $this->authorize('manageCms', $website);
        abort_if($cmsConnection->website_id !== $website->id, 404);

        $before = ['provider' => $cmsConnection->provider->value, 'site_url' => $cmsConnection->site_url];
        $cmsConnection->delete();

        $auditLog->record(
            'cms_connection.disconnected',
            actor: $request->user(),
            organization: $website->organization,
            auditable: $cmsConnection,
            before: $before,
            ip: $request->ip(),
        );

        return ApiResponse::success(['message' => 'CMS connection removed.']);
    }
}

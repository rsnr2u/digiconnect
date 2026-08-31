<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentBriefStatus;
use App\Exceptions\Ai\AiQuotaExceededException;
use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreContentBriefRequest;
use App\Http\Resources\ContentBriefResource;
use App\Jobs\GenerateContentBriefJob;
use App\Models\ContentBrief;
use App\Models\Website;
use App\Services\Ai\AiUsageService;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentBriefController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $query = $website->contentBriefs()->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $briefs = $query->paginate($perPage);

        return ApiResponse::success(ContentBriefResource::collection($briefs->items()), [
            'current_page' => $briefs->currentPage(),
            'last_page' => $briefs->lastPage(),
            'total' => $briefs->total(),
            'per_page' => $briefs->perPage(),
        ]);
    }

    public function store(StoreContentBriefRequest $request, Website $website, AiUsageService $usage, FeatureService $features): JsonResponse
    {
        $organization = $website->organization;

        try {
            $features->assertFeatureEnabled($organization, 'ai_content', 'AI content generation');
        } catch (PlanFeatureUnavailableException $e) {
            return ApiResponse::error('PLAN_FEATURE_UNAVAILABLE', $e->getMessage(), status: 402);
        }

        try {
            $usage->checkQuota($organization);
        } catch (AiQuotaExceededException $e) {
            return ApiResponse::error('AI_QUOTA_EXCEEDED', $e->getMessage(), status: 402);
        }

        $brief = ContentBrief::create([
            'website_id' => $website->id,
            'content_project_id' => $request->validated('content_project_id'),
            'created_by' => $request->user()->id,
            'primary_keyword' => $request->validated('primary_keyword'),
            'secondary_keywords' => $request->validated('secondary_keywords', []),
            'additional_instructions' => $request->validated('additional_instructions'),
            'status' => ContentBriefStatus::Generating,
        ]);

        GenerateContentBriefJob::dispatch($brief->id);

        return ApiResponse::success(new ContentBriefResource($brief), status: 201);
    }

    public function show(Request $request, Website $website, ContentBrief $contentBrief): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($contentBrief->website_id !== $website->id, 404);

        return ApiResponse::success(new ContentBriefResource($contentBrief));
    }
}

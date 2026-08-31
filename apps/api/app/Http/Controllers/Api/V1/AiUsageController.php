<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AiUsageResource;
use App\Models\Organization;
use App\Services\Ai\AiUsageService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiUsageController extends Controller
{
    /**
     * spec §38's dashboard example ("AI Credits Used: 4,280 / Limit:
     * 10,000") -- the current calendar month's usage for the caller's
     * organization. Any member can view it (their own org's budget,
     * not a management action) -- same `view` threshold as the
     * organization itself.
     */
    public function show(Request $request, Organization $organization, AiUsageService $usage): JsonResponse
    {
        $this->authorize('view', $organization);

        $currentUsage = $usage->currentPeriodUsage($organization);
        $currentUsage->effective_credit_limit = $usage->effectiveCreditLimit($organization);

        return ApiResponse::success(new AiUsageResource($currentUsage));
    }
}

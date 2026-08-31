<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateInternalLinkStatusRequest;
use App\Http\Resources\InternalLinkOpportunityResource;
use App\Models\InternalLinkOpportunity;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InternalLinkOpportunityController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $latestRun = $website->latestCrawlRun();

        if ($latestRun === null) {
            return ApiResponse::success([], ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 0]);
        }

        $query = $latestRun->internalLinkOpportunities()->orderByDesc('relevance_score');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($sourceUrl = $request->query('source_url')) {
            $query->where('source_url', $sourceUrl);
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $suggestions = $query->paginate($perPage);

        return ApiResponse::success(InternalLinkOpportunityResource::collection($suggestions->items()), [
            'current_page' => $suggestions->currentPage(),
            'last_page' => $suggestions->lastPage(),
            'total' => $suggestions->total(),
            'per_page' => $suggestions->perPage(),
        ]);
    }

    public function update(UpdateInternalLinkStatusRequest $request, Website $website, InternalLinkOpportunity $internalLink): JsonResponse
    {
        abort_if($internalLink->website_id !== $website->id, 404);

        $internalLink->update(['status' => $request->validated('status')]);

        return ApiResponse::success(new InternalLinkOpportunityResource($internalLink));
    }
}

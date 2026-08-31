<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreKeywordRankingRequest;
use App\Http\Resources\KeywordRankingResource;
use App\Http\Resources\KeywordResource;
use App\Models\Keyword;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Logs a ranking reading for a keyword (spec §19 "current rank,
 * previous rank"). Manual entry only -- see docs/keyword-competitor-
 * engine.md for why automated SERP checking isn't built in Phase 8.
 */
class KeywordRankingController extends Controller
{
    public function index(Request $request, Website $website, Keyword $keyword): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($keyword->website_id !== $website->id, 404);

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $rankings = $keyword->rankings()->latest('checked_at')->paginate($perPage);

        return ApiResponse::success(KeywordRankingResource::collection($rankings->items()), [
            'current_page' => $rankings->currentPage(),
            'last_page' => $rankings->lastPage(),
            'total' => $rankings->total(),
            'per_page' => $rankings->perPage(),
        ]);
    }

    public function store(StoreKeywordRankingRequest $request, Website $website, Keyword $keyword): JsonResponse
    {
        abort_if($keyword->website_id !== $website->id, 404);

        $keyword->rankings()->create([
            ...$request->validated(),
            'recorded_by' => $request->user()->id,
            'checked_at' => $request->validated('checked_at') ?? now(),
        ]);

        return ApiResponse::success(new KeywordResource($keyword->fresh()), status: 201);
    }
}

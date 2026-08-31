<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SeoFindingResource;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeoFindingController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $latestRun = $website->latestCrawlRun();

        if ($latestRun === null) {
            return ApiResponse::success([], ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 0]);
        }

        $query = $latestRun->findings()->orderByRaw(
            "array_position(ARRAY['critical','high','medium','low'], severity)"
        );

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('issue', 'ilike', "%{$search}%")->orWhere('page_url', 'ilike', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $findings = $query->paginate($perPage);

        return ApiResponse::success(SeoFindingResource::collection($findings->items()), [
            'current_page' => $findings->currentPage(),
            'last_page' => $findings->lastPage(),
            'total' => $findings->total(),
            'per_page' => $findings->perPage(),
        ]);
    }
}

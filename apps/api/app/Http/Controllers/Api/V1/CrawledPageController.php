<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CrawledPageResource;
use App\Models\CrawledPage;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrawledPageController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $latestRun = $website->latestCrawlRun();

        if ($latestRun === null) {
            return ApiResponse::success([], ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 0]);
        }

        $query = $latestRun->pages()->orderBy('url');

        if ($request->boolean('indexable_only')) {
            $query->where('is_indexable', true);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('url', 'ilike', "%{$search}%")->orWhere('title', 'ilike', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $pages = $query->paginate($perPage);

        return ApiResponse::success(CrawledPageResource::collection($pages->items()), [
            'current_page' => $pages->currentPage(),
            'last_page' => $pages->lastPage(),
            'total' => $pages->total(),
            'per_page' => $pages->perPage(),
        ]);
    }

    public function show(Website $website, CrawledPage $crawledPage): JsonResponse
    {
        $this->authorize('view', $website);

        abort_if($crawledPage->website_id !== $website->id, 404);

        return ApiResponse::success(new CrawledPageResource($crawledPage));
    }
}

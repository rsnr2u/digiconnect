<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\KeywordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreKeywordRequest;
use App\Http\Requests\Website\UpdateKeywordRequest;
use App\Http\Resources\KeywordResource;
use App\Models\Keyword;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KeywordController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $query = $website->keywords()->orderBy('keyword');

        if ($group = $request->query('group')) {
            $query->where('group', $group);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where('keyword', 'ilike', "%{$search}%");
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $keywords = $query->paginate($perPage);

        return ApiResponse::success(KeywordResource::collection($keywords->items()), [
            'current_page' => $keywords->currentPage(),
            'last_page' => $keywords->lastPage(),
            'total' => $keywords->total(),
            'per_page' => $keywords->perPage(),
        ]);
    }

    public function store(StoreKeywordRequest $request, Website $website): JsonResponse
    {
        // 'status' set explicitly rather than left to the migration's DB
        // default -- Eloquent doesn't reflect a DB-applied default back
        // onto the in-memory model after create() (confirmed directly:
        // $model->status is null until a fresh() re-read), so the
        // resource below would otherwise crash on $this->status->value.
        $keyword = $website->keywords()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
            'status' => KeywordStatus::Active,
        ]);

        return ApiResponse::success(new KeywordResource($keyword), status: 201);
    }

    public function show(Request $request, Website $website, Keyword $keyword): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($keyword->website_id !== $website->id, 404);

        return ApiResponse::success(new KeywordResource($keyword));
    }

    public function update(UpdateKeywordRequest $request, Website $website, Keyword $keyword): JsonResponse
    {
        abort_if($keyword->website_id !== $website->id, 404);

        $keyword->update($request->validated());

        return ApiResponse::success(new KeywordResource($keyword->fresh()));
    }

    public function destroy(Request $request, Website $website, Keyword $keyword): JsonResponse
    {
        $this->authorize('manageKeywords', $website);
        abort_if($keyword->website_id !== $website->id, 404);

        $keyword->delete();

        return ApiResponse::success(['message' => 'Keyword removed.']);
    }
}

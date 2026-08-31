<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentBriefStatus;
use App\Enums\ContentDocumentStatus;
use App\Exceptions\Ai\AiQuotaExceededException;
use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreContentDocumentRequest;
use App\Http\Requests\Website\UpdateContentDocumentRequest;
use App\Http\Requests\Website\UpdateContentDocumentStatusRequest;
use App\Http\Resources\ContentDocumentResource;
use App\Jobs\GenerateContentDraftJob;
use App\Models\ContentBrief;
use App\Models\ContentDocument;
use App\Models\Website;
use App\Services\Ai\AiUsageService;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContentDocumentController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $query = $website->contentDocuments()->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where('title', 'ilike', "%{$search}%");
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $documents = $query->paginate($perPage);

        return ApiResponse::success(ContentDocumentResource::collection($documents->items()), [
            'current_page' => $documents->currentPage(),
            'last_page' => $documents->lastPage(),
            'total' => $documents->total(),
            'per_page' => $documents->perPage(),
        ]);
    }

    public function store(StoreContentDocumentRequest $request, Website $website, AiUsageService $usage, FeatureService $features): JsonResponse
    {
        $brief = ContentBrief::findOrFail($request->validated('content_brief_id'));

        if ($brief->status !== ContentBriefStatus::Ready) {
            return ApiResponse::error(
                'BRIEF_NOT_READY',
                'This content brief is not ready yet -- wait for it to finish generating (or check its error) before drafting from it.',
                status: 422,
            );
        }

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

        $document = ContentDocument::create([
            'website_id' => $website->id,
            'content_project_id' => $brief->content_project_id,
            'content_brief_id' => $brief->id,
            'created_by' => $request->user()->id,
            'status' => ContentDocumentStatus::Generating,
        ]);

        GenerateContentDraftJob::dispatch($document->id);

        return ApiResponse::success(new ContentDocumentResource($document), status: 201);
    }

    public function show(Request $request, Website $website, ContentDocument $contentDocument): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($contentDocument->website_id !== $website->id, 404);

        return ApiResponse::success(new ContentDocumentResource($contentDocument));
    }

    /**
     * A human edit in the content editor (spec §17) -- always appends a
     * new content_versions row rather than only overwriting the live
     * columns, so editorial history is never lost (CLAUDE.md-adjacent
     * "append-only" reasoning, see the content_versions migration).
     */
    public function update(UpdateContentDocumentRequest $request, Website $website, ContentDocument $contentDocument): JsonResponse
    {
        abort_if($contentDocument->website_id !== $website->id, 404);

        $validated = $request->validated();

        DB::transaction(function () use ($contentDocument, $request, $validated): void {
            $contentDocument->update($validated);

            $nextVersion = ($contentDocument->latestVersion()?->version ?? 0) + 1;
            $contentDocument->versions()->create([
                'version' => $nextVersion,
                'title' => $contentDocument->title,
                'body' => $contentDocument->body,
                'meta_title' => $contentDocument->meta_title,
                'meta_description' => $contentDocument->meta_description,
                'edited_by' => $request->user()->id,
            ]);
        });

        return ApiResponse::success(new ContentDocumentResource($contentDocument->fresh()));
    }

    /**
     * spec §17's Draft -> In Review -> Approved -> Published lifecycle.
     * "Published" is recorded here but does not itself push content
     * live -- see docs/ai-content-engine.md: the real WordPress publish
     * action is Phase 10 (spec §25), a known, disclosed limitation, not a
     * silent no-op the UI pretends is real (CLAUDE.md "display is not a
     * gate" cuts both ways -- an honest label beats a fake action too).
     */
    public function updateStatus(UpdateContentDocumentStatusRequest $request, Website $website, ContentDocument $contentDocument): JsonResponse
    {
        abort_if($contentDocument->website_id !== $website->id, 404);

        $newStatus = ContentDocumentStatus::from($request->validated('status'));
        $current = $contentDocument->status;

        if (! in_array($newStatus->value, $current->allowedTransitions(), true)) {
            return ApiResponse::error(
                'INVALID_STATUS_TRANSITION',
                "Cannot move a {$current->label()} document to {$newStatus->label()}.",
                status: 422,
            );
        }

        $attributes = ['status' => $newStatus];
        $user = $request->user();

        match ($newStatus) {
            ContentDocumentStatus::InReview => $attributes += ['reviewed_by' => $user->id, 'reviewed_at' => now()],
            ContentDocumentStatus::Approved => $attributes += ['approved_by' => $user->id, 'approved_at' => now()],
            ContentDocumentStatus::Published => $attributes += ['published_at' => now()],
            default => null,
        };

        $contentDocument->update($attributes);

        return ApiResponse::success(new ContentDocumentResource($contentDocument->fresh()));
    }
}

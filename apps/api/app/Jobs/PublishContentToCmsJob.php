<?php

namespace App\Jobs;

use App\Enums\CmsPublicationAction;
use App\Enums\CmsPublicationStatus;
use App\Enums\ContentDocumentStatus;
use App\Exceptions\Cms\CmsPublishException;
use App\Models\CmsPublication;
use App\Services\Cms\CmsPublisherResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one already-created `cms_publications` row (spec §25) --
 * create-or-update the post on the CMS (decided by whether an earlier
 * *successful* publication to this connection already recorded a
 * `remote_post_id`, never a user-supplied "create vs update" choice, so
 * a re-push never accidentally creates a duplicate post), then a
 * featured-image upload if the document has one, then a live-publish
 * call if the requested action is `Publish`.
 *
 * `$tries = 1`, deliberately no retry: this makes a real write to a
 * customer's live CMS, and Laravel's normal retry-on-failure would risk
 * silently creating a duplicate post if an earlier attempt actually
 * succeeded on the CMS side but the response was lost before this job
 * could record it (CLAUDE.md "no silent automation with ... physical
 * consequence" -- a duplicate live post is exactly that kind of
 * consequence). A failed push is surfaced with a real error message and
 * the user retries deliberately from the UI, the same "the gate stays,
 * the checker changes" shape CLAUDE.md asks for degrade paths.
 */
class PublishContentToCmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 60;

    public function __construct(public readonly string $cmsPublicationId)
    {
        // Its own queue, same cost/latency-isolation reasoning as
        // `crawl`/`ai` (config/horizon.php) -- a slow or unreachable
        // customer WordPress site shouldn't be able to starve crawl or
        // AI jobs, and vice versa.
        $this->queue = 'cms';
    }

    public function handle(CmsPublisherResolver $resolver): void
    {
        $publication = CmsPublication::with(['connection', 'contentDocument'])->findOrFail($this->cmsPublicationId);

        if ($publication->status !== CmsPublicationStatus::Pending) {
            return;
        }

        $document = $publication->contentDocument;

        if (! in_array($document->status, [ContentDocumentStatus::Approved, ContentDocumentStatus::Published], true)) {
            $this->finalizeFailure($publication, 'This document is no longer Approved or Published -- publish was cancelled.');

            return;
        }

        $connection = $publication->connection;
        $publisher = $resolver->for($connection);

        try {
            $existing = $document->latestSuccessfulCmsPublication($connection->id);
            $postId = $existing?->remote_post_id;

            $result = $postId !== null
                ? $publisher->updatePost($connection, $document, $postId)
                : $publisher->createPost($connection, $document);
            $postId = $result->remotePostId;

            $featuredImageUploaded = false;
            if ($document->featured_image_url !== null) {
                $publisher->uploadFeaturedImage($connection, $postId, $document->featured_image_url);
                $featuredImageUploaded = true;
            }

            if ($publication->action === CmsPublicationAction::Publish) {
                $result = $publisher->publishPost($connection, $postId);
            }

            $publication->update([
                'status' => CmsPublicationStatus::Succeeded,
                'remote_post_id' => $postId,
                'remote_url' => $result->remoteUrl,
                'featured_image_uploaded' => $featuredImageUploaded,
                'error' => null,
            ]);
        } catch (CmsPublishException $e) {
            $this->finalizeFailure($publication, $e->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $publication = CmsPublication::find($this->cmsPublicationId);

        if ($publication === null || $publication->status !== CmsPublicationStatus::Pending) {
            return;
        }

        $this->finalizeFailure($publication, 'Publishing failed unexpectedly.');
        Log::warning('cms_publish_failed_unexpectedly', ['cms_publication_id' => $this->cmsPublicationId, 'error' => $exception?->getMessage()]);
    }

    private function finalizeFailure(CmsPublication $publication, string $message): void
    {
        $publication->update(['status' => CmsPublicationStatus::Failed, 'error' => $message]);
    }
}

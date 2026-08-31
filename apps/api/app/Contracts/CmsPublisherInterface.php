<?php

namespace App\Contracts;

use App\Exceptions\Cms\CmsPublishException;
use App\Models\CmsConnection;
use App\Models\ContentDocument;
use App\Services\Cms\CmsConnectionTestResult;
use App\Services\Cms\CmsPublishResult;

/**
 * spec §25 "CMS Integrations": one interface every CMS provider
 * implements, so the publish pipeline (`PublishContentToCmsJob`) never
 * hardcodes WordPress-specific behavior. `WordPressPublisher` is the
 * only real implementation as of Phase 10 -- Shopify/Webflow are spec's
 * own "Future:" list (see `App\Enums\CmsProvider`'s docblock); adding
 * either later is a new class implementing this interface plus a new
 * `CmsProvider` case, nothing about this interface or the job needs to
 * change.
 *
 * Every method throws `App\Exceptions\Cms\CmsPublishException` on
 * failure (unreachable site, non-2xx response, SSRF refusal) except
 * `testConnection()`, which returns a result object instead -- a failed
 * connection test is an expected outcome the caller displays, not an
 * error condition.
 */
interface CmsPublisherInterface
{
    public function testConnection(CmsConnection $connection): CmsConnectionTestResult;

    /**
     * @throws CmsPublishException
     */
    public function createPost(CmsConnection $connection, ContentDocument $document): CmsPublishResult;

    /**
     * @throws CmsPublishException
     */
    public function updatePost(CmsConnection $connection, ContentDocument $document, string $remotePostId): CmsPublishResult;

    /**
     * @throws CmsPublishException
     */
    public function publishPost(CmsConnection $connection, string $remotePostId): CmsPublishResult;

    /**
     * @throws CmsPublishException
     */
    public function uploadFeaturedImage(CmsConnection $connection, string $remotePostId, string $imageUrl): CmsPublishResult;
}

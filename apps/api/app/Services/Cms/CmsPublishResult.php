<?php

namespace App\Services\Cms;

/**
 * The real, remote result of a create/update/publish/upload-featured-
 * image call -- never fabricated when the CMS doesn't return one (e.g.
 * `remoteUrl` is genuinely null if the CMS response didn't include a
 * permalink).
 */
final readonly class CmsPublishResult
{
    public function __construct(
        public string $remotePostId,
        public ?string $remoteUrl = null,
    ) {}
}

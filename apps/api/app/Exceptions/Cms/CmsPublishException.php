<?php

namespace App\Exceptions\Cms;

use RuntimeException;

/**
 * A CMS publisher call (create/update/publish a post, upload a featured
 * image) failed -- unreachable site, non-2xx REST response, or an SSRF
 * refusal from `SafeUrlFetcher`. Caught by `PublishContentToCmsJob` and
 * recorded as `cms_publications.status = 'failed'` with this message,
 * never left as an unexplained job failure (CLAUDE.md "never fake
 * data" -- the failure itself is the honest result here).
 */
class CmsPublishException extends RuntimeException {}

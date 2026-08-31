<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The call to the intelligence service's crawl endpoint itself failed
 * (unreachable, timed out, non-2xx) -- distinct from a crawl that
 * completed but found nothing/errored on individual pages, which is a
 * normal, successful `CrawlResult` (see `CrawlWebsiteJob`).
 */
class CrawlRequestFailedException extends RuntimeException {}

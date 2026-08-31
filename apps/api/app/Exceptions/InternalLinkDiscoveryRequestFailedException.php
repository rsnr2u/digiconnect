<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The call to the intelligence service's /internal-links endpoint itself
 * failed -- see CrawlRequestFailedException's docblock, same reasoning.
 */
class InternalLinkDiscoveryRequestFailedException extends RuntimeException {}

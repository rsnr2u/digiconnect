<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The call to the intelligence service's opportunities endpoint itself
 * failed -- see CrawlRequestFailedException's docblock, same reasoning,
 * separate class per intelligence-service call so each job's retry/
 * failure handling stays traceable to what actually failed.
 */
class OpportunityDiscoveryRequestFailedException extends RuntimeException {}

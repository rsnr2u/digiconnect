<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The call to the intelligence service's /competitors/gap-report
 * endpoint itself failed -- see CrawlRequestFailedException's docblock,
 * same reasoning.
 */
class CompetitorGapReportRequestFailedException extends RuntimeException {}

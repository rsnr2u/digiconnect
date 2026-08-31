<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The call to the intelligence service's analyze endpoint itself failed
 * (unreachable, timed out, non-2xx) -- see CrawlRequestFailedException's
 * docblock, same reasoning, separate class so each job's own retry/
 * failure handling stays easy to trace to what actually failed.
 */
class AnalysisRequestFailedException extends RuntimeException {}

<?php

namespace App\Exceptions\Ai;

use RuntimeException;

/**
 * The intelligence service answered but reported no AI provider is
 * configured/reachable (HTTP 503 from /content/brief|draft). Distinct
 * from AiGenerationFailedException so callers can record `ai_runs.status
 * = 'unavailable'` rather than `'failed'` -- "the feature is off" and
 * "the feature broke" are different, actionable facts (CLAUDE.md "AI is
 * an accelerator, never load-bearing" -- this is the degrade path, not
 * an error to alert on the same way).
 */
class AiUnavailableException extends RuntimeException {}

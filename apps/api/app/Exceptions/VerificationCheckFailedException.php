<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by a WebsiteVerifierContract when it could not even complete the
 * check (fetch blocked/failed, DNS unreachable) -- distinct from a normal
 * "checked successfully, token not found yet" result, so
 * WebsiteVerificationService can store a specific, actionable
 * `last_error` instead of a generic "not verified" message (CLAUDE.md:
 * automation that can't answer deterministically flags why, not just that).
 */
class VerificationCheckFailedException extends RuntimeException {}

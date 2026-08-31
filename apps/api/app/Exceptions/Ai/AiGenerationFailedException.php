<?php

namespace App\Exceptions\Ai;

use RuntimeException;

/**
 * The AI call itself failed -- a provider error, a network failure, or
 * output that never matched the requested schema even after retry (see
 * apps/intelligence's AIResponseSchemaError). Distinct from
 * AiUnavailableException: this means AI was reachable but the specific
 * generation didn't succeed.
 */
class AiGenerationFailedException extends RuntimeException {}

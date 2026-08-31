<?php

namespace App\Services\Cms;

/**
 * "Test connection" (spec §25) never throws -- a failed test is an
 * expected, common outcome (wrong credentials, site down, REST API
 * disabled) that the UI needs to show as a friendly message, not an
 * unhandled 500.
 */
final readonly class CmsConnectionTestResult
{
    public function __construct(
        public bool $ok,
        public ?string $error = null,
    ) {}
}

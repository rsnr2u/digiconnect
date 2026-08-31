<?php

namespace App\Enums;

/**
 * Severity of a single SEO finding (spec §10's example only shows
 * "high" -- this four-level scale is a documented assumption, matching
 * the Critical/High/Medium/Low scale spec §12 already uses for
 * opportunities, so the two stay consistent once Phase 6 builds on
 * these findings).
 */
enum FindingSeverity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical',
            self::High => 'High',
            self::Medium => 'Medium',
            self::Low => 'Low',
        };
    }
}

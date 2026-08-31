<?php

namespace App\Enums;

/**
 * spec §21's "visibility result" field for a monitored GEO query run.
 * Computed deterministically by apps/intelligence (app/geo/analysis.py)
 * from the AI answer's own text -- never a model self-assessment.
 */
enum GeoVisibilityResult: string
{
    case Mentioned = 'mentioned';
    case Cited = 'cited';
    case NotMentioned = 'not_mentioned';

    public function label(): string
    {
        return match ($this) {
            self::Mentioned => 'Mentioned',
            self::Cited => 'Cited only',
            self::NotMentioned => 'Not mentioned',
        };
    }
}

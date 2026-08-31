<?php

namespace App\Enums;

/**
 * Spec §12 lists "Impact" as a field but doesn't enumerate values --
 * documented assumption, matching §13's own example ("Expected impact:
 * High").
 */
enum OpportunityImpact: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'High',
            self::Medium => 'Medium',
            self::Low => 'Low',
        };
    }
}

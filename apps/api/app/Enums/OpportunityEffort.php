<?php

namespace App\Enums;

/** Spec §12's "Estimated effort" field -- see OpportunityDifficulty's docblock for how the two differ. */
enum OpportunityEffort: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Medium => 'Medium',
            self::High => 'High',
        };
    }
}

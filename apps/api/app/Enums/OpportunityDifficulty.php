<?php

namespace App\Enums;

/**
 * Spec §12 lists "Difficulty" as a field but doesn't enumerate values --
 * documented assumption. Distinct from OpportunityEffort: difficulty is
 * how technically hard the work is, effort is how much of it there is.
 */
enum OpportunityDifficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';

    public function label(): string
    {
        return match ($this) {
            self::Easy => 'Easy',
            self::Medium => 'Medium',
            self::Hard => 'Hard',
        };
    }
}

<?php

namespace App\Enums;

/**
 * Spec §12 lists "Status" as a field but doesn't enumerate values --
 * documented assumption, a standard small task-lifecycle: New until
 * someone starts working it, then InProgress, then a terminal state
 * (Resolved -- actually addressed -- or Dismissed -- consciously not
 * doing it). User-settable via PATCH .../opportunities/{opportunity}.
 */
enum OpportunityStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In Progress',
            self::Resolved => 'Resolved',
            self::Dismissed => 'Dismissed',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}

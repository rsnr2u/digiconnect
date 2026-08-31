<?php

namespace App\Enums;

/** Same shape as OpportunityStatus -- spec §18 lists "status" without
 * enumerating values; this is a small, standard accept/dismiss lifecycle
 * for a suggestion a human reviews. */
enum InternalLinkStatus: string
{
    case Open = 'open';
    case Accepted = 'accepted';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Accepted => 'Accepted',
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

<?php

namespace App\Enums;

/**
 * Organization membership roles (spec §6), ordered from most to least
 * privileged. `level()` gives a simple total order for "is this role at
 * least as privileged as that one" checks in policies -- avoids scattering
 * role-comparison logic across every policy method.
 */
enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Member = 'member';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Manager => 'Manager',
            self::Member => 'Member',
            self::Viewer => 'Viewer',
        };
    }

    /**
     * Lower number = more privileged. Used for "at least as privileged as"
     * comparisons, e.g. `$actor->level() <= $target->level()`.
     */
    public function level(): int
    {
        return match ($this) {
            self::Owner => 0,
            self::Admin => 1,
            self::Manager => 2,
            self::Member => 3,
            self::Viewer => 4,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->level() <= $other->level();
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}

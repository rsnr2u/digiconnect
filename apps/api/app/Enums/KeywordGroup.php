<?php

namespace App\Enums;

/** Spec §19's exact keyword-group list. */
enum KeywordGroup: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';
    case Branded = 'branded';
    case Local = 'local';
    case Commercial = 'commercial';
    case Informational = 'informational';
    case Transactional = 'transactional';

    public function label(): string
    {
        return match ($this) {
            self::Primary => 'Primary',
            self::Secondary => 'Secondary',
            self::Branded => 'Branded',
            self::Local => 'Local',
            self::Commercial => 'Commercial',
            self::Informational => 'Informational',
            self::Transactional => 'Transactional',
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

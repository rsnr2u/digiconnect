<?php

namespace App\Enums;

/**
 * Spec §7 lists "Business type" as a website field but doesn't enumerate
 * values. This set is a documented assumption (CLAUDE.md "disclose
 * assumptions") covering the shapes the rest of the product already
 * references -- Local SEO (§23) and GEO/AEO (§21/§22) both branch on
 * whether a business is local/physical vs. purely online. Revisit if a
 * later phase needs a value this list doesn't cover.
 */
enum WebsiteBusinessType: string
{
    case Ecommerce = 'ecommerce';
    case Saas = 'saas';
    case LocalBusiness = 'local_business';
    case B2bServices = 'b2b_services';
    case B2cServices = 'b2c_services';
    case Marketplace = 'marketplace';
    case Publisher = 'publisher';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Ecommerce => 'E-commerce',
            self::Saas => 'SaaS',
            self::LocalBusiness => 'Local business',
            self::B2bServices => 'B2B services',
            self::B2cServices => 'B2C services',
            self::Marketplace => 'Marketplace',
            self::Publisher => 'Publisher / media',
            self::Other => 'Other',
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

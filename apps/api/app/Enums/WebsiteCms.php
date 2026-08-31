<?php

namespace App\Enums;

/**
 * Spec §7's "CMS" field, restricted to what §25 actually plans CMS
 * integrations for (WordPress today, others as headroom) plus "none"/
 * "other" for everything else. Not a hard constraint the crawler depends
 * on -- just keeps the create-website form from being a free-text field
 * that immediately drifts into inconsistent values.
 */
enum WebsiteCms: string
{
    case WordPress = 'wordpress';
    case Shopify = 'shopify';
    case Webflow = 'webflow';
    case Wix = 'wix';
    case Custom = 'custom';
    case Other = 'other';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::WordPress => 'WordPress',
            self::Shopify => 'Shopify',
            self::Webflow => 'Webflow',
            self::Wix => 'Wix',
            self::Custom => 'Custom-built',
            self::Other => 'Other',
            self::None => 'None / static site',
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

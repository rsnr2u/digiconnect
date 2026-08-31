<?php

namespace App\Enums;

/**
 * spec §25 "CMS Integrations": "Start with: WordPress" -- only
 * WordPress has a real `CmsPublisherInterface` implementation
 * (`App\Services\Cms\WordPressPublisher`) as of Phase 10. Shopify and
 * Webflow are explicitly spec's own "Future:" list, not silently
 * dropped -- adding either later only means a new enum case plus a new
 * `CmsPublisherInterface` implementation bound in `AppServiceProvider`,
 * the interface was designed for exactly that (see docs/cms-integrations.md).
 */
enum CmsProvider: string
{
    case WordPress = 'wordpress';

    public function label(): string
    {
        return match ($this) {
            self::WordPress => 'WordPress',
        };
    }
}

<?php

namespace App\Services\Cms;

use App\Contracts\CmsPublisherInterface;
use App\Enums\CmsProvider;
use App\Models\CmsConnection;
use Illuminate\Contracts\Container\Container;

/**
 * Picks the right `CmsPublisherInterface` implementation for a
 * connection's provider. `App\Contracts\CmsPublisherInterface` isn't
 * bound directly in the container (there's more than one real/eventual
 * implementation, spec §25's Shopify/Webflow "Future:" list) -- this is
 * the one place that decides, so `PublishContentToCmsJob` and the
 * controllers never `match` on provider themselves.
 */
class CmsPublisherResolver
{
    public function __construct(private readonly Container $container) {}

    public function for(CmsConnection $connection): CmsPublisherInterface
    {
        return match ($connection->provider) {
            CmsProvider::WordPress => $this->container->make(WordPressPublisher::class),
        };
    }
}

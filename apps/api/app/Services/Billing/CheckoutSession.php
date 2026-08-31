<?php

namespace App\Services\Billing;

final readonly class CheckoutSession
{
    public function __construct(
        public string $providerSessionId,
        public string $url,
    ) {}
}

<?php

namespace App\Enums;

/**
 * spec §3 "Payments": "Design a payment abstraction supporting Stripe,
 * Razorpay... Use one provider for the initial implementation but keep
 * billing provider logic abstract." Stripe is the only real
 * `PaymentGatewayInterface` implementation as of Phase 12 -- Razorpay is
 * this bullet's own explicit second option, deferred the same way
 * `CmsProvider`/`AiProvider` defer their own "Future:" alternatives:
 * the interface exists so adding it later is a new class, not a
 * redesign.
 */
enum PaymentProvider: string
{
    case Stripe = 'stripe';

    public function label(): string
    {
        return match ($this) {
            self::Stripe => 'Stripe',
        };
    }
}

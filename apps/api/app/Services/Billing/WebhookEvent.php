<?php

namespace App\Services\Billing;

/**
 * A verified, parsed provider webhook event -- `type`/`data` are passed
 * through as-is (Stripe's own event shape) rather than reshaped into a
 * generic abstraction; `StripeWebhookController` is the only place that
 * interprets specific event types, so there's exactly one place that
 * needs to change if Stripe's event shape is ever extended.
 */
final readonly class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $type,
        public array $data,
    ) {}
}

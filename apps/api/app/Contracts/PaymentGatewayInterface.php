<?php

namespace App\Contracts;

use App\Exceptions\Billing\InvalidWebhookSignatureException;
use App\Exceptions\Billing\PaymentGatewayUnavailableException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\CheckoutSession;
use App\Services\Billing\WebhookEvent;

/**
 * spec §3 "Payments": "Design a payment abstraction supporting Stripe,
 * Razorpay... Use one provider for the initial implementation but keep
 * billing provider logic abstract." `StripePaymentGateway` is the only
 * real implementation as of Phase 12 -- see `App\Enums\PaymentProvider`'s
 * docblock for why Razorpay is deferred the same way
 * `CmsPublisherInterface`'s Shopify/Webflow are.
 */
interface PaymentGatewayInterface
{
    /**
     * @throws PaymentGatewayUnavailableException
     */
    public function createCheckoutSession(Organization $organization, Plan $plan, string $successUrl, string $cancelUrl): CheckoutSession;

    /**
     * @throws PaymentGatewayUnavailableException
     */
    public function cancelSubscription(Subscription $subscription): void;

    /**
     * @throws InvalidWebhookSignatureException
     */
    public function verifyWebhook(string $payload, string $signatureHeader): WebhookEvent;
}

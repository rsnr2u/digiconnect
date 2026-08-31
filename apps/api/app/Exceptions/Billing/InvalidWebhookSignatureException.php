<?php

namespace App\Exceptions\Billing;

use RuntimeException;

/**
 * A webhook request's `Stripe-Signature` header didn't verify against
 * the configured `STRIPE_WEBHOOK_SECRET` (spec §35 "signed webhooks") --
 * either a stale/misconfigured secret, a replayed request outside the
 * timestamp tolerance, or a forged request. The webhook controller
 * renders this as HTTP 400, never processes the payload.
 */
class InvalidWebhookSignatureException extends RuntimeException {}

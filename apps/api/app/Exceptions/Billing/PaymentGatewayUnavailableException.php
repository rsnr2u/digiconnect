<?php

namespace App\Exceptions\Billing;

use RuntimeException;

/**
 * No payment provider is configured (no `STRIPE_SECRET` in this dev
 * environment), or the target plan has no `price_cents` set. Same
 * "AI is an accelerator, never load-bearing"-shaped degrade path as
 * `AiUnavailableException` -- checkout is unavailable, never faked.
 */
class PaymentGatewayUnavailableException extends RuntimeException {}

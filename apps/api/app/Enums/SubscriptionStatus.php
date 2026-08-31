<?php

namespace App\Enums;

/**
 * spec §39 "Billing Architecture". `Trialing` is deliberately not a case
 * here -- this project has no real payment processor key configured
 * (same class of gap as spec §7's AI vendor keys), so every organization
 * starts on a real, working, un-timed free `Active` Starter subscription
 * rather than a fake trial the system doesn't actually enforce an
 * expiry for (CLAUDE.md "never fake data"). `Incomplete` is a genuine
 * Stripe checkout state (session started, payment not yet confirmed).
 */
enum SubscriptionStatus: string
{
    case Active = 'active';
    case Incomplete = 'incomplete';
    case PastDue = 'past_due';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Incomplete => 'Incomplete',
            self::PastDue => 'Past Due',
            self::Canceled => 'Canceled',
        };
    }
}

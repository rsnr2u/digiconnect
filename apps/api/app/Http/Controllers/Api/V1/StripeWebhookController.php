<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\SubscriptionStatus;
use App\Exceptions\Billing\InvalidWebhookSignatureException;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * spec §35 "signed webhooks". Public (no session auth -- Stripe calls
 * this directly), authenticated entirely by
 * `PaymentGatewayInterface::verifyWebhook()`'s signature check instead.
 * Handles the events a real subscription lifecycle actually produces;
 * anything else is acknowledged (200) and ignored, matching Stripe's own
 * guidance to return 200 for event types you don't act on rather than
 * erroring (Stripe retries on non-2xx).
 */
class StripeWebhookController extends Controller
{
    public function handle(Request $request, PaymentGatewayInterface $gateway): JsonResponse
    {
        try {
            $event = $gateway->verifyWebhook($request->getContent(), $request->header('Stripe-Signature', ''));
        } catch (InvalidWebhookSignatureException $e) {
            Log::warning('stripe_webhook_signature_invalid', ['error' => $e->getMessage()]);

            return ApiResponse::error('INVALID_WEBHOOK_SIGNATURE', $e->getMessage(), status: 400);
        }

        match ($event->type) {
            'checkout.session.completed' => $this->onCheckoutCompleted($event->data),
            'customer.subscription.updated' => $this->onSubscriptionUpdated($event->data),
            'customer.subscription.deleted' => $this->onSubscriptionDeleted($event->data),
            'invoice.payment_failed' => $this->onPaymentFailed($event->data),
            default => Log::info('stripe_webhook_ignored', ['type' => $event->type]),
        };

        return ApiResponse::success(['received' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function onCheckoutCompleted(array $data): void
    {
        $organizationId = $data['metadata']['organization_id'] ?? $data['client_reference_id'] ?? null;
        $planId = $data['metadata']['plan_id'] ?? null;

        if ($organizationId === null) {
            Log::warning('stripe_checkout_completed_missing_organization', ['session_id' => $data['id'] ?? null]);

            return;
        }

        $subscription = Subscription::where('organization_id', $organizationId)->first();

        if ($subscription === null) {
            Log::warning('stripe_checkout_completed_unknown_organization', ['organization_id' => $organizationId]);

            return;
        }

        $subscription->update([
            'plan_id' => $planId ?? $subscription->plan_id,
            'status' => SubscriptionStatus::Active,
            'provider' => 'stripe',
            'provider_customer_id' => $data['customer'] ?? $subscription->provider_customer_id,
            'provider_subscription_id' => $data['subscription'] ?? $subscription->provider_subscription_id,
            'cancel_at_period_end' => false,
            'canceled_at' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function onSubscriptionUpdated(array $data): void
    {
        $subscription = Subscription::where('provider_subscription_id', $data['id'] ?? null)->first();

        if ($subscription === null) {
            return;
        }

        $subscription->update([
            'status' => $this->mapStripeStatus($data['status'] ?? null),
            'current_period_start' => isset($data['current_period_start']) ? date('Y-m-d H:i:s', $data['current_period_start']) : null,
            'current_period_end' => isset($data['current_period_end']) ? date('Y-m-d H:i:s', $data['current_period_end']) : null,
            'cancel_at_period_end' => (bool) ($data['cancel_at_period_end'] ?? false),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function onSubscriptionDeleted(array $data): void
    {
        $subscription = Subscription::where('provider_subscription_id', $data['id'] ?? null)->first();

        $subscription?->update([
            'status' => SubscriptionStatus::Canceled,
            'canceled_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function onPaymentFailed(array $data): void
    {
        $subscription = Subscription::where('provider_subscription_id', $data['subscription'] ?? null)->first();

        $subscription?->update(['status' => SubscriptionStatus::PastDue]);
    }

    private function mapStripeStatus(?string $stripeStatus): SubscriptionStatus
    {
        return match ($stripeStatus) {
            'active', 'trialing' => SubscriptionStatus::Active,
            'past_due', 'unpaid' => SubscriptionStatus::PastDue,
            'canceled' => SubscriptionStatus::Canceled,
            default => SubscriptionStatus::Incomplete,
        };
    }
}

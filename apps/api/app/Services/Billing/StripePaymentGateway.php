<?php

namespace App\Services\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentProvider;
use App\Exceptions\Billing\InvalidWebhookSignatureException;
use App\Exceptions\Billing\PaymentGatewayUnavailableException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talks to Stripe's REST API directly over HTTP (no `stripe/stripe-php`
 * SDK dependency -- same "adapter over raw HTTP, no vendor SDK" pattern
 * `OpenAICompatibleProvider`/`AnthropicProvider` (Phase 7) already use).
 * Webhook signature verification implements Stripe's own public,
 * documented HMAC scheme directly (spec §35 "signed webhooks") -- no
 * SDK needed for that either.
 *
 * Every method throws `PaymentGatewayUnavailableException` immediately,
 * before making any HTTP call, when `STRIPE_SECRET` isn't configured --
 * this dev environment has no real Stripe account, the same class of
 * gap as Phase 7/9/10's missing AI/WordPress credentials. See
 * docs/billing.md.
 */
class StripePaymentGateway implements PaymentGatewayInterface
{
    private const API_BASE = 'https://api.stripe.com/v1';

    public function createCheckoutSession(Organization $organization, Plan $plan, string $successUrl, string $cancelUrl): CheckoutSession
    {
        $secretKey = $this->secretKey();

        if ($plan->price_cents === null) {
            // CLAUDE.md "no invented precision" -- never charge a
            // fabricated amount. A real price must be configured
            // (directly on the `plans` row) before checkout can run.
            throw new PaymentGatewayUnavailableException(
                "The {$plan->name} plan has no price configured yet -- checkout is not available."
            );
        }

        $response = Http::asForm()->withToken($secretKey)->post(self::API_BASE.'/checkout/sessions', [
            'mode' => 'subscription',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => $organization->id,
            'customer_email' => $organization->creator?->email,
            'metadata' => ['organization_id' => $organization->id, 'plan_id' => $plan->id],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => $plan->price_cents,
                    'recurring' => ['interval' => $plan->billing_interval ?? 'month'],
                    'product_data' => ['name' => "DIGICONNECT {$plan->name} Plan"],
                ],
            ]],
        ]);

        if ($response->failed()) {
            Log::warning('stripe_checkout_session_failed', ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'error' => $response->json('error.message')]);

            throw new PaymentGatewayUnavailableException(
                $response->json('error.message') ?? 'Could not start checkout with the payment provider.'
            );
        }

        return new CheckoutSession(
            providerSessionId: $response->json('id'),
            url: $response->json('url'),
        );
    }

    public function cancelSubscription(Subscription $subscription): void
    {
        if ($subscription->provider_subscription_id === null) {
            // A Starter/free subscription that never went through a
            // real checkout has nothing to cancel at Stripe -- the
            // caller updates the local row directly (see
            // SubscriptionController::cancel).
            return;
        }

        $secretKey = $this->secretKey();

        $response = Http::asForm()->withToken($secretKey)
            ->post(self::API_BASE."/subscriptions/{$subscription->provider_subscription_id}", [
                'cancel_at_period_end' => 'true',
            ]);

        if ($response->failed()) {
            throw new PaymentGatewayUnavailableException(
                $response->json('error.message') ?? 'Could not cancel the subscription with the payment provider.'
            );
        }
    }

    /**
     * Stripe's own documented signing scheme: header is
     * `t=<unix timestamp>,v1=<hex hmac>[,v1=<hex hmac>...]` (Stripe
     * sends multiple `v1` values during secret rotation -- any one
     * matching is valid). The signed payload is `"{timestamp}.{raw
     * body}"`, HMAC-SHA256 with the webhook signing secret. A 5-minute
     * timestamp tolerance guards against replay of an intercepted
     * request.
     *
     * @throws InvalidWebhookSignatureException
     */
    public function verifyWebhook(string $payload, string $signatureHeader): WebhookEvent
    {
        $webhookSecret = config('services.stripe.webhook_secret');

        if (! $webhookSecret) {
            throw new InvalidWebhookSignatureException('No Stripe webhook secret is configured.');
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $parts[$key][] = $value;
        }

        $timestamp = $parts['t'][0] ?? null;
        $signatures = $parts['v1'] ?? [];

        if ($timestamp === null || $signatures === []) {
            throw new InvalidWebhookSignatureException('Malformed Stripe-Signature header.');
        }

        if (abs(time() - (int) $timestamp) > 300) {
            throw new InvalidWebhookSignatureException('Stripe webhook timestamp is outside the tolerance window.');
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $webhookSecret);

        $matched = false;
        foreach ($signatures as $signature) {
            if ($signature !== null && hash_equals($expected, $signature)) {
                $matched = true;
                break;
            }
        }

        if (! $matched) {
            throw new InvalidWebhookSignatureException('Stripe webhook signature does not match.');
        }

        $event = json_decode($payload, associative: true);

        if (! is_array($event) || ! isset($event['type'])) {
            throw new InvalidWebhookSignatureException('Stripe webhook payload is not valid JSON.');
        }

        return new WebhookEvent(
            type: $event['type'],
            data: $event['data']['object'] ?? [],
        );
    }

    public function provider(): PaymentProvider
    {
        return PaymentProvider::Stripe;
    }

    /**
     * @throws PaymentGatewayUnavailableException
     */
    private function secretKey(): string
    {
        $key = config('services.stripe.secret');

        if (! $key) {
            throw new PaymentGatewayUnavailableException(
                'No payment provider is configured for this environment yet.'
            );
        }

        return $key;
    }
}

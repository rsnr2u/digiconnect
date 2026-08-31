<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * spec §35 "signed webhooks" -- these tests compute a REAL HMAC-SHA256
 * signature using Stripe's own documented scheme (the same code path
 * `StripePaymentGateway::verifyWebhook` implements), not a mocked
 * signature check, so a change to either side that breaks compatibility
 * with Stripe's real algorithm would actually fail here.
 */
class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    private function postSignedWebhook(array $event, ?int $timestamp = null): TestResponse
    {
        $payload = json_encode($event);
        $timestamp ??= time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/v1/webhooks/stripe',
            server: [
                'HTTP_Stripe-Signature' => "t={$timestamp},v1={$signature}",
                'CONTENT_TYPE' => 'application/json',
                'HTTP_Origin' => config('app.frontend_url'),
            ],
            content: $payload,
        );
    }

    public function test_checkout_completed_activates_the_subscription_on_the_purchased_plan(): void
    {
        $organization = Organization::factory()->create();
        $growth = Plan::where('slug', 'growth')->firstOrFail();

        $response = $this->postSignedWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_123',
                'customer' => 'cus_test_123',
                'subscription' => 'sub_test_123',
                'metadata' => ['organization_id' => $organization->id, 'plan_id' => $growth->id],
            ]],
        ]);

        $response->assertOk();
        $subscription = $organization->subscription()->first();
        $this->assertSame($growth->id, $subscription->plan_id);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('cus_test_123', $subscription->provider_customer_id);
        $this->assertSame('sub_test_123', $subscription->provider_subscription_id);
    }

    public function test_subscription_deleted_marks_the_subscription_canceled(): void
    {
        $organization = Organization::factory()->create();
        $organization->subscription()->update(['provider_subscription_id' => 'sub_test_456']);

        $response = $this->postSignedWebhook([
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_test_456']],
        ]);

        $response->assertOk();
        $this->assertSame(SubscriptionStatus::Canceled, $organization->subscription()->first()->status);
    }

    public function test_payment_failed_marks_the_subscription_past_due(): void
    {
        $organization = Organization::factory()->create();
        $organization->subscription()->update(['provider_subscription_id' => 'sub_test_789']);

        $response = $this->postSignedWebhook([
            'type' => 'invoice.payment_failed',
            'data' => ['object' => ['subscription' => 'sub_test_789']],
        ]);

        $response->assertOk();
        $this->assertSame(SubscriptionStatus::PastDue, $organization->subscription()->first()->status);
    }

    public function test_an_unrecognized_event_type_is_acknowledged_and_ignored(): void
    {
        $response = $this->postSignedWebhook(['type' => 'some.future.event', 'data' => ['object' => []]]);

        $response->assertOk()->assertJsonPath('data.received', true);
    }

    public function test_an_invalid_signature_is_rejected(): void
    {
        $response = $this->call(
            'POST',
            '/api/v1/webhooks/stripe',
            server: [
                'HTTP_Stripe-Signature' => 't='.time().',v1=not-the-real-signature',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_Origin' => config('app.frontend_url'),
            ],
            content: json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => []]]),
        );

        $response->assertStatus(400)->assertJsonPath('error.code', 'INVALID_WEBHOOK_SIGNATURE');
    }

    public function test_a_stale_timestamp_is_rejected_even_with_a_correct_signature(): void
    {
        $response = $this->postSignedWebhook(
            ['type' => 'checkout.session.completed', 'data' => ['object' => []]],
            timestamp: time() - 3600,
        );

        $response->assertStatus(400)->assertJsonPath('error.code', 'INVALID_WEBHOOK_SIGNATURE');
    }
}

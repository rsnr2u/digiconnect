<?php

namespace Tests\Unit;

use App\Exceptions\Billing\PaymentGatewayUnavailableException;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\Billing\StripePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripePaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_real_checkout_session_when_configured_and_priced(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $organization = Organization::factory()->create();
        $plan = Plan::where('slug', 'growth')->firstOrFail();
        $plan->update(['price_cents' => 4900, 'billing_interval' => 'month']);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/cs_test_1'], 200)]);

        $session = app(StripePaymentGateway::class)->createCheckoutSession(
            $organization,
            $plan,
            'https://app.example.com/success',
            'https://app.example.com/cancel',
        );

        $this->assertSame('cs_test_1', $session->providerSessionId);
        $this->assertSame('https://checkout.stripe.com/cs_test_1', $session->url);
        Http::assertSent(function ($request) use ($organization, $plan) {
            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->hasHeader('Authorization', 'Bearer sk_test_fake')
                && $request['mode'] === 'subscription'
                && $request['metadata']['organization_id'] === $organization->id
                && $request['metadata']['plan_id'] === $plan->id
                && $request['line_items'][0]['price_data']['unit_amount'] === 4900;
        });
    }

    public function test_refuses_checkout_for_a_plan_with_no_price_without_calling_stripe(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        Http::fake();
        $organization = Organization::factory()->create();
        $plan = Plan::where('slug', 'growth')->firstOrFail(); // price_cents is null (seeded)

        $this->expectException(PaymentGatewayUnavailableException::class);
        $this->expectExceptionMessage('no price configured');

        try {
            app(StripePaymentGateway::class)->createCheckoutSession($organization, $plan, 'https://a', 'https://b');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_refuses_checkout_without_a_configured_secret_key(): void
    {
        config(['services.stripe.secret' => null]);
        Http::fake();
        $organization = Organization::factory()->create();
        $plan = Plan::where('slug', 'growth')->firstOrFail();
        $plan->update(['price_cents' => 4900]);

        $this->expectException(PaymentGatewayUnavailableException::class);

        try {
            app(StripePaymentGateway::class)->createCheckoutSession($organization, $plan, 'https://a', 'https://b');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_surfaces_a_real_stripe_error_message_on_failure(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $organization = Organization::factory()->create();
        $plan = Plan::where('slug', 'growth')->firstOrFail();
        $plan->update(['price_cents' => 4900]);
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'Invalid API Key provided.']], 401)]);

        $this->expectException(PaymentGatewayUnavailableException::class);
        $this->expectExceptionMessage('Invalid API Key provided.');

        app(StripePaymentGateway::class)->createCheckoutSession($organization, $plan, 'https://a', 'https://b');
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\SubscriptionStatus;
use App\Exceptions\Billing\PaymentGatewayUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreCheckoutRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\Ai\AiUsageService;
use App\Services\Audit\AuditLogService;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §39 "Billing Architecture" / §38's "Organization Plan" dashboard
 * example, generalized beyond just AI credits to every plan-limited
 * feature.
 */
class SubscriptionController extends Controller
{
    public function show(Request $request, Organization $organization, FeatureService $features, AiUsageService $aiUsage): JsonResponse
    {
        $this->authorize('view', $organization);

        $subscription = $organization->subscription()->with('plan.featureLimits.feature')->firstOrFail();

        $seatsUsed = $organization->members()->count() + $organization->pendingInvitations()->count();

        return ApiResponse::success([
            'subscription' => new SubscriptionResource($subscription),
            'usage' => [
                'websites' => [
                    'used' => $organization->websites()->count(),
                    'limit' => $features->limitFor($organization, 'websites'),
                ],
                'team_members' => [
                    'used' => $seatsUsed,
                    'limit' => $features->limitFor($organization, 'team_members'),
                ],
                'ai_credits' => [
                    'used' => $aiUsage->currentPeriodUsage($organization)->credits_used,
                    'limit' => $aiUsage->effectiveCreditLimit($organization),
                ],
            ],
        ]);
    }

    /**
     * spec §39: starts a real Stripe Checkout session for a paid plan.
     * Never available for a plan with no configured price (never a
     * fabricated amount, CLAUDE.md "no invented precision") or when no
     * payment provider is configured in this environment -- see
     * `StripePaymentGateway`.
     */
    public function checkout(StoreCheckoutRequest $request, Organization $organization, PaymentGatewayInterface $gateway): JsonResponse
    {
        $plan = Plan::where('slug', $request->validated('plan_slug'))->firstOrFail();
        $frontendUrl = rtrim(config('app.frontend_url'), '/');

        try {
            $session = $gateway->createCheckoutSession(
                $organization,
                $plan,
                successUrl: "{$frontendUrl}/dashboard/billing?checkout=success",
                cancelUrl: "{$frontendUrl}/dashboard/billing?checkout=cancel",
            );
        } catch (PaymentGatewayUnavailableException $e) {
            return ApiResponse::error('PAYMENT_GATEWAY_UNAVAILABLE', $e->getMessage(), status: 503);
        }

        return ApiResponse::success(['checkout_url' => $session->url]);
    }

    /**
     * Cancels at the end of the current billing period (never
     * immediately) -- a paying customer keeps what they already paid
     * for. Downgrading a free Starter subscription just updates the
     * local row; there's nothing to cancel at Stripe (see
     * `StripePaymentGateway::cancelSubscription`).
     */
    public function cancel(Request $request, Organization $organization, PaymentGatewayInterface $gateway, AuditLogService $auditLog): JsonResponse
    {
        $this->authorize('manageBilling', $organization);

        $subscription = $organization->subscription()->firstOrFail();

        try {
            $gateway->cancelSubscription($subscription);
        } catch (PaymentGatewayUnavailableException $e) {
            return ApiResponse::error('PAYMENT_GATEWAY_UNAVAILABLE', $e->getMessage(), status: 503);
        }

        $beforePlanId = $subscription->plan_id;

        $subscription->update([
            'cancel_at_period_end' => true,
            'canceled_at' => now(),
            'status' => $subscription->provider_subscription_id === null ? SubscriptionStatus::Canceled : $subscription->status,
        ]);

        $auditLog->record(
            'subscription.canceled',
            actor: $request->user(),
            organization: $organization,
            auditable: $subscription,
            before: ['plan_id' => $beforePlanId, 'cancel_at_period_end' => false],
            after: ['cancel_at_period_end' => true],
            ip: $request->ip(),
        );

        return ApiResponse::success(new SubscriptionResource($subscription->fresh('plan.featureLimits.feature')));
    }
}

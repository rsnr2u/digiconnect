# Billing

*As of: 2026-08-28 (Phase 12 -- Billing).*

## Architecture (spec §39)

```text
Plan            -- Starter / Growth / Agency, seeded (not admin-editable
   |                yet), price_cents null for all three (see "On price" below)
   |
FeatureLimit    -- one row per (plan, feature): limit_value (null =
   |                unlimited) + is_enabled
   |
Feature         -- websites / team_members / ai_credits / ai_content /
   |                geo / competitor_analysis / integrations / keyword_tracking
   v
FeatureService  -- the ONLY code that reads feature_limits (spec §39:
   |                "Do not hard-code plan limits throughout the
   |                application"). Every gated controller calls
   |                assertFeatureEnabled()/assertWithinLimit() here,
   |                never queries feature_limits itself.
   v
Subscription    -- one per organization (auto-provisioned on Starter the
                    moment the organization is created, Organization::booted())
```

`FeatureService` is genuinely load-bearing today, wired into six existing
controllers:

| Action | Feature key | Gate |
|---|---|---|
| Create a website | `websites` | numeric limit (Starter: 1) |
| Invite a member | `team_members` | numeric limit (Starter: 3), skipped for a re-invite of an already-pending email |
| Generate a content brief/draft | `ai_content` | on/off (Starter: off) |
| Track a GEO monitored query | `geo` | on/off (Starter: off) |
| Add a competitor | `competitor_analysis` | on/off (Starter: off) |
| Connect a CMS | `integrations` | on/off (Starter: off) |

`AiUsageService::checkQuota()` (Phase 7) now resolves its limit through
`FeatureService` too -- `organizations.ai_credit_limit` (the Phase-7
placeholder) is repurposed as a manual per-org **override** (null = use
the plan's limit, set = an explicit exception) rather than removed,
since a real support/sales exception is a genuine need a rigid plan
table can't cover on its own.

## On price: deliberately not invented

`plans.price_cents` is `null` for all three seeded plans. The spec names
Starter/Growth/Agency and what each includes, but states no dollar
figure anywhere -- CLAUDE.md's "no invented precision" applies doubly
hard to money. `StripePaymentGateway::createCheckoutSession()` refuses
to run (throws `PaymentGatewayUnavailableException`) for any plan with
no price configured, rather than charging a fabricated amount. A real
price would need to be set directly on the `plans` row (or via a future
admin UI, not built yet) before checkout could ever charge anyone.

Numeric plan *limits* (1 website, 50 AI credits, etc.) are a different
kind of number -- a genuine product/business decision this project is
allowed to make (like every other documented-assumption threshold in
this codebase: crawl depth, Jaccard similarity cutoff, severity scales),
not a fact being fabricated as verified truth. Documented in the
`create_feature_limits_table` migration, not silently invented.

## Payments: Stripe over raw HTTP, no SDK (spec §3)

`App\Contracts\PaymentGatewayInterface` + `StripePaymentGateway` -- calls
Stripe's REST API directly via Laravel's HTTP client, the same "adapter
over raw HTTP, no vendor SDK" pattern `OpenAICompatibleProvider`/
`AnthropicProvider` (Phase 7) already use. Razorpay (spec §3's own second
option) is deferred the same way `CmsPublisherInterface`'s Shopify/
Webflow are -- the interface exists so adding it is a new class, not a
redesign.

**No real Stripe account exists in this dev environment** (same class of
gap as Phase 7/9/10's missing AI/WordPress credentials) --
`config('services.stripe.secret')` is unset, so every payment-provider
call degrades to `PaymentGatewayUnavailableException` before any HTTP
request is attempted (verified: `Http::assertNothingSent()` in
`StripePaymentGatewayTest`/`SubscriptionTest`). What *is* real and
verified:

- **Checkout session creation** against a real (mocked-transport)
  Stripe REST shape -- request body, headers, and error-surfacing all
  asserted directly (`StripePaymentGatewayTest`).
- **Webhook signature verification implements Stripe's actual
  documented HMAC-SHA256 scheme** (spec §35 "signed webhooks") -- tests
  compute a real signature the same way `verifyWebhook()` does and POST
  it to the real endpoint through the full HTTP+routing stack, not a
  mocked check (`StripeWebhookTest`). A stale/wrong signature and a
  replayed (>5 min old) timestamp are both genuinely rejected.
- **Plan-gating enforcement** verified live via `tinker` against a real
  organization in this dev environment with real accumulated history
  from earlier phases: correctly blocked on Starter, correctly unblocked
  after a real plan change, DB left as found afterward.

What's *not* verified: an actual successful charge, a real webhook
delivered by Stripe's own infrastructure, or the checkout redirect flow
end-to-end against Stripe's hosted checkout page. Dropping a real
`STRIPE_SECRET`/`STRIPE_WEBHOOK_SECRET` into `apps/api/.env` is the only
remaining step, same disclosure shape as Phase 7's OpenAI/Anthropic
gap.

### Webhook events handled

```text
POST /api/v1/webhooks/stripe   -- public, self-authenticating (no session)

checkout.session.completed   -> activates the subscription on the purchased plan
customer.subscription.updated -> syncs status/period/cancel_at_period_end
customer.subscription.deleted -> marks the subscription canceled
invoice.payment_failed        -> marks the subscription past_due
(anything else)                -> acknowledged (200) and ignored, per
                                   Stripe's own guidance not to error on
                                   event types you don't act on
```

## Cancellation: always at period end, never immediate

`SubscriptionController::cancel` (Owner-only, spec: billing is a
higher-stakes action than most management, same threshold as deleting
the organization) sets `cancel_at_period_end` rather than revoking
access immediately -- a paying customer keeps what they already paid
for. Canceling a free Starter subscription (no `provider_subscription_id`)
never calls Stripe at all -- `StripePaymentGateway::cancelSubscription()`
returns immediately since there's nothing to cancel there; only the
local row updates.

## Database (spec §32)

- `plans` -- 3 seeded rows (Starter/Growth/Agency), seeded in the
  migration itself (not a separate Seeder) so every environment that
  runs migrations -- including the ephemeral PHPUnit test database --
  has them, not just environments where someone remembered to seed.
- `features` -- 8 seeded rows (see the Feature key table above).
- `feature_limits` -- 24 seeded rows (one per plan × feature).
- `subscriptions` -- one row per organization, unique on
  `organization_id`. Backfilled for every organization that existed
  before this migration (Phases 1-11), not left in an undefined
  pre-billing state.

## Scope explicitly deferred, per spec's own wording or genuine size

- **Razorpay**: spec's own "Future:" second payment option (see
  `PaymentProvider`'s docblock).
- **"Multiple clients" (Agency)**: a formal agency-parent/client-sub-org
  hierarchy isn't modeled -- this project's existing "a user can belong
  to many organizations" (Phase 2) already gives an agency-like
  workflow without a new hierarchy, but a dedicated parent/child
  structure with cross-client reporting is real, larger future work.
- **White-label reports (Agency)**: nothing to white-label yet --
  Phase 11's reports are API JSON with no PDF/branded export (spec §26
  itself defers PDF export as "later").
- **Admin plan/price editing UI**: `plans`/`feature_limits` are
  DB-editable but there's no dashboard for it yet -- out of this
  phase's scope, same as Phase 3's deferred `website_settings` UI.
- **`keyword_tracking` feature row is real but unenforced**: every plan
  has it enabled (spec lists it as a Starter feature, nothing removes it
  elsewhere) -- included in the plan-comparison UI for a complete,
  honest listing, but no code path gates it since there's no plan that
  lacks it (see `FeatureService`'s docblock).

## API (spec §33)

```text
GET  /api/v1/plans                                              session (any member)
GET  /api/v1/organizations/{organization}/subscription          session (any member)
POST /api/v1/organizations/{organization}/subscription/checkout session, Owner, throttled 10/min
POST /api/v1/organizations/{organization}/subscription/cancel   session, Owner
POST /api/v1/webhooks/stripe                                     public, signature-verified
```

## Frontend

`/dashboard/billing` -- current plan + real usage (websites/team
members/AI credits, "Unlimited" shown honestly rather than a number when
a plan has no cap) via `SubscriptionCard`, plus a `PlanComparison` grid
(Owner-only "Switch to X" buttons redirect to the real Stripe Checkout
URL once one exists; disabled features shown struck-through rather than
hidden, so a Starter user can see what upgrading actually unlocks).
`?checkout=success`/`?checkout=cancel` query params (Stripe's own
redirect shape) show a plain confirmation/cancellation banner.

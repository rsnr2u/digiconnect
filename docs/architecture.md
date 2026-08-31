# Architecture

*As of: 2026-08-28 (Phase 13 -- Production Hardening). Re-check this doc's accuracy whenever a new phase changes the shape of the system; an unreviewed architecture doc should say so rather than look current.*

## System overview

DIGICONNECT is three applications plus shared infrastructure, per spec §4:

```text
                    DIGICONNECT
                         |
              ┌──────────┴──────────┐
              |                     |
         Next.js App           Laravel API
        (apps/web)             (apps/api)
              |                     |
              |                PostgreSQL
              |                (+ pgvector)
              |                     |
              |                   Redis
              |                     |
              |             Horizon / Scheduler
              |                     |
              └──────────┬──────────┘
                          |
                 Python Intelligence
                  (apps/intelligence)
                          |
        ┌─────────────────┼─────────────────┐
        |                 |                 |
     Crawler          SEO Engine         AI Engine
   (Phase 4)          (Phase 5)         (Phase 7+)
```

For V1 (spec §4), this stays exactly three applications -- no extra microservices split off the intelligence service.

## Applications

| App | Path | Stack | Role |
|---|---|---|---|
| Web | `apps/web` | Next.js 16 (App Router), TypeScript, Tailwind v4, shadcn/ui (base-nova style, built on `@base-ui/react`) | Authenticated SPA-style dashboard + (later) marketing pages |
| API | `apps/api` | Laravel 13, PHP 8.3 | REST API, auth, tenancy, business logic, job orchestration |
| Intelligence | `apps/intelligence` | FastAPI, Python 3.12 | Crawler, SEO/GEO/AEO analysis, AI orchestration (later phases) |

### Why no monorepo tooling

`packages/` and a root `package.json`/workspace tool (pnpm/turborepo) from spec §46's example structure were deliberately dropped -- spec §46 itself allows this ("If a monorepo creates unnecessary complexity for the selected tools, use separate application directories"). Mixing a Node workspace with PHP and Python apps that don't participate in it added ceremony with no shared code to justify it yet. `docker-compose.yml` is the integration point instead. Revisit if/when `packages/types` or `packages/api-client` becomes real (e.g. OpenAPI-generated TypeScript types from the Laravel API).

## Request flow

```text
Browser --> Next.js (apps/web, :3000)
              |
              | fetch, credentials: 'include' (apps/web/src/lib/api-client.ts)
              v
         Laravel API (apps/api, :8000/api/v1/*)
              |  Sanctum SPA cookie auth (stateful, CSRF-protected)
       ┌──────┴──────┐
       v             v
  PostgreSQL       Redis
 (data, pgvector)  (cache, session, queue)
```

The frontend and backend are now genuinely wired together: `apps/web/src/lib/api-client.ts` handles Sanctum's CSRF-cookie handshake automatically, and `apps/web/src/hooks/use-auth.ts` / `use-organizations.ts` (TanStack Query) are the single source of truth for client-side auth/org state. `proxy.ts` (Next's renamed `middleware.ts`) does a fast, cookie-presence-only redirect for `/dashboard/*` and `/login`/`/register` -- real enforcement is always the API's 401/403, which `AuthGuard` (`apps/web/src/components/auth/auth-guard.tsx`) reacts to client-side as a second layer (CLAUDE.md "Display is not a gate").

The Python intelligence service is now called for real, twice over (Phase 4's crawler and Phase 5's SEO engine, below) -- `App\Services\Intelligence\IntelligenceClient` (Laravel) is the only thing that calls it. Its own AI orchestration role starts in Phase 7.

## Multi-tenancy & authorization (spec §6)

- **Tenancy unit**: `Organization` (UUID PK). A `User` belongs to many organizations through `organization_members` (role: Owner/Admin/Manager/Member/Viewer, see `App\Enums\OrganizationRole`), and has one `current_organization_id` (their active workspace).
- **Enforcement is at two levels**, per spec §6's explicit requirement:
  - *API level*: `App\Policies\OrganizationPolicy` gates every organization/member/invitation action. Role comparisons go through `OrganizationRole::level()`/`atLeast()` rather than ad-hoc string checks scattered across policy methods.
  - *Query level*: controllers always reach tenant data through a relationship (`$organization->members()`, `$user->organizations()`), never a bare `Member::where(...)` -- so a query can't accidentally cross into another tenant's rows even if an authorization check were missing.
- **Business rules beyond simple RBAC** (enforced in `OrganizationMemberController`, not just the policy): an organization can never be left without an Owner (blocks demoting/removing the last one), and Admins can't touch Owners, other Admins, or themselves through the role/removal endpoints.
- **Invitations** (`OrganizationInvitation`) are token-based, expire after 7 days, and re-inviting the same email updates the existing row rather than accumulating duplicates (a DB unique constraint on `(organization_id, email)` makes this the only option).

## API response contract

Every JSON endpoint returns one of two shapes (spec §34), enforced centrally:

- Success: built by `App\Support\ApiResponse::success()` (`apps/api/app/Support/ApiResponse.php`)
- Error: built by `App\Support\ApiResponse::error()`, and every exception type Laravel actually *hands to a render() closure* is mapped to it in `apps/api/bootstrap/app.php`'s `withExceptions()` closure -- validation errors, auth errors, 404s, rate limits, and a catch-all 500. No controller should hand-build an error response; extend the exception mapping instead if a new exception type needs a specific code.

  **Note found during Phase 2 verification**: Laravel's own `Handler::prepareException()` converts `AuthorizationException` → `AccessDeniedHttpException` and `ModelNotFoundException` → `NotFoundHttpException` *before* any `render()` closure runs. A closure type-hinted on the original exception class is silently dead code. `bootstrap/app.php` is written against the classes Laravel actually delivers, with a comment at the point where this matters.

See `docs/api.md`.

## Database

PostgreSQL + pgvector, per spec §3 (not MySQL, without a documented, justified reason). See `docs/database.md`.

## Observability (partial)

Structured logging exists in both backend services (Laravel's default JSON-capable logging, and a custom `JsonFormatter` in `apps/intelligence/app/core/logging.py`). The full observability contract from spec §37 (request_id/organization_id/website_id/... on every operation) isn't wired through yet -- `website_id`, `crawl_run_id`, and now analysis findings/scores exist to attach (Phase 3/4/5), but nothing threads them through every log line as a standard context yet. Not faked here in the meantime.

## Websites & verification (spec §7/§8, Phase 3)

- **Tenancy**: a `Website` belongs to exactly one `Organization` (`organization_id`). Unlike organization sub-resources (members, invitations), website routes are **flat** (`/api/v1/websites`, matching spec §33's example exactly) rather than nested under `/organizations/{organization}/...` -- `WebsiteController::index`/`store` resolve the acting organization from `$request->user()->currentOrganization` (the same `current_organization_id` the workspace switcher sets), not a URL segment. `show`/`update`/`destroy` and the verification endpoints instead authorize against the route-bound website's own `organization_id`, so they work independent of whichever workspace happens to be "current" -- the same shape `OrganizationController::show` already uses. See `docs/api.md`.
- **Authorization**: `App\Policies\WebsitePolicy`, same query-level-plus-policy shape as organizations. Manager+ can create/edit/manage verification/start a crawl/(re-)run analysis/manage opportunity status (a website is a working asset); Admin+ is required to delete one (destructive actions reserved above Manager, matching organization deletion needing Owner).
- **Lifecycle** (spec §7): `Created -> VerificationPending -> Verified -> Crawling -> Analyzing -> Ready` (`App\Enums\WebsiteStatus`). As of Phase 5, every state in this diagram is real: a crawl drives `Crawling`, and (since a successful crawl auto-chains into analysis) `Analyzing` then `Ready`. Any failure anywhere in that chain falls back to `Verified` -- the last state that's still actually true -- rather than getting stuck or advancing to `Ready` without a real score behind it. Phase 6's opportunity discovery chains one step further but deliberately does **not** add a new status of its own -- see `docs/opportunity-engine.md`.
- **Verification** (spec §8) is a provider/service abstraction, not a hardcoded switch: `WebsiteVerificationService` resolves one of three tagged `WebsiteVerifierContract` implementations (`MetaTagVerifier`/`DnsTxtVerifier`/`HtmlFileVerifier`) per `App\Enums\VerificationMethod`. A website has one active verification record at a time -- switching methods replaces it rather than accumulating a history table. See `docs/database.md` for the schema and the SSRF protection (`App\Services\Http\SafeUrlFetcher`) both HTTP-fetching verifiers share -- verified against a real internal Docker hostname during Phase 3, not just a mocked test.

## Crawler (spec §9, Phase 4)

`App\Jobs\CrawlWebsiteJob` (a dedicated `crawl` Horizon queue, per spec §31) calls the Python intelligence service's stateless `POST /api/v1/crawl` and persists the result as `crawl_runs`/`crawled_pages` rows -- Laravel owns the schema, apps/intelligence has no database access of its own for this. On success it dispatches `AnalyzeWebsiteJob` (Phase 5, below). Full architecture, the SSRF protection both languages implement independently, and a Postgres+UUID `latestOfMany()` gotcha found while building this: `docs/crawler.md`.

## SEO Analysis Engine (spec §10/§11, Phase 5)

`App\Jobs\AnalyzeWebsiteJob` (same `crawl` Horizon queue as the crawler -- both call the intelligence service and need the same generous timeout) sends a crawl's already-persisted `crawled_pages` to the stateless `POST /api/v1/analyze` and persists the result as `seo_findings`/`seo_scores` rows. Seven independent analyzers (Technical/Metadata/Content/Heading/Link/Image/Schema) produce structured findings that roll up into a deterministic, versioned DIGICONNECT Growth Score -- 5 of spec §11's 11 named subscores are honestly computable in Phase 5, the rest are explicitly `null`/`available: false` rather than a fabricated 0. A real cross-language JSON serialization bug (PHP's `json_encode` can't distinguish an empty dict from an empty list) was found and fixed here via a live crawl, not just the test suite. On success it dispatches `DiscoverOpportunitiesJob` (Phase 6, below). Full architecture: `docs/seo-engine.md`.

## Opportunity Engine (spec §12, Phase 6)

`App\Jobs\DiscoverOpportunitiesJob` (same `crawl` Horizon queue) sends an analysis's already-persisted `seo_findings` + `crawled_pages` + the website's own declared profile to the stateless `POST /api/v1/opportunities` and persists the result as `opportunities` rows. Four independent detectors (Weak Page/Internal Link/Schema/Local SEO) fire on real, already-collected evidence -- the other 6 of spec §12's 10 opportunity types need keyword/competitor/GEO data that don't exist until Phase 8/9, and spec §13's "AI Recommendation Engine" (a genuinely different, larger piece of work needing an AI Gateway plus that same missing data) is explicitly deferred rather than built hollow. A discovery failure never resets the website's status -- opportunities are a bonus layer on an already-successful analysis. Full architecture and the scope decision: `docs/opportunity-engine.md`.

## AI Gateway & Content Engine (spec §3/§14-§18, Phase 7)

The first place this project makes a real LLM call, and it lives entirely
in `apps/intelligence` -- `apps/api` never talks to an AI vendor
directly, only to the same Python service it already calls for crawl/
analyze/opportunities (`AiGatewayClient`, mirroring `IntelligenceClient`).
`AIGateway` picks between two real provider adapters
(`OpenAICompatibleProvider`/`AnthropicProvider`) via `AI_PROVIDER`, and
degrades to an honest `AIUnavailableError` (never a fabricated response)
when none is configured. One specialized agent ships (`ContentAgent`) --
the rest of spec §14's agent roster is deferred to the phases that own
the data they'd need. `App\Jobs\GenerateContentBriefJob`/
`GenerateContentDraftJob` (a dedicated `ai` Horizon queue, separate from
`crawl`, for cost-isolation per spec §38) persist `content_briefs`/
`content_documents`/`ai_runs` rows, gated by a per-organization monthly
AI-credit quota (`AiUsageService`) checked *before* dispatch. Internal
link suggestions (spec §18) are a deterministic term-overlap engine, not
an LLM call, chained alongside opportunity discovery after every
analysis. Full architecture: `docs/ai-architecture.md` and
`docs/content-engine.md`.

## Keyword & Competitor Modules (spec §19/§20, Phase 8)

The Keyword Module is pure Laravel CRUD (`keywords`/`keyword_rankings`)
-- no computation needed, so no Python involvement. Volume/difficulty
are never fabricated (spec §19); rank tracking is an append-only history
of manually-logged readings, since no automated SERP-checking provider
is configured (see `docs/keyword-competitor-engine.md` for why that's
a disclosed scope decision, not an oversight). The Competitor Module
reuses the existing crawler wholesale -- `CrawlCompetitorJob` calls the
same stateless `/api/v1/crawl` Python endpoint the tenant's own
`CrawlWebsiteJob` uses, just capped smaller (15 pages) -- then
`DiscoverCompetitorGapsJob` compares the results against the tenant's
own latest crawl via a new deterministic engine
(`apps/intelligence`'s `app/competitors/`), finally implementing spec
§12's `competitor_gap` opportunity type (defined since Phase 6,
undetected until now). Full architecture:
`docs/keyword-competitor-engine.md`.

## GEO, AEO & Local SEO (spec §21/§22/§23, Phase 9)

GEO reuses the exact same AI Gateway (Phase 7) -- `App\Jobs\RunGeoQueryJob`
(same `ai` Horizon queue as content generation) asks the configured AI
provider a monitored query for real via `AiGatewayClient::runGeoQuery()`
-> `apps/intelligence`'s `GeoQueryAgent`, then deterministically parses
the raw answer for mentions/citations (`app/geo/analysis.py` -- never a
second AI call). `App\Services\Geo\GeoMetricsService` computes the AI
Visibility Score/Mention Rate/Citation Rate/Competitor Share/Topic
Visibility live from stored `geo_runs` data -- the one deliberate
exception to "Python computes scores," since that historical data only
exists in this Postgres database. AEO is a deterministic Python analyzer
(`AeoAnalyzer`/`AeoOpportunityDetector`), not an LLM agent -- no data
existed yet to justify an AI call. Local SEO extends the existing
`LocalSeoOpportunityDetector` with NAP-completeness and local-landing-
page checks, plus a new `LocalSeoAnalyzer` feeding the DIGICONNECT Score.
The Growth Score's previously-null `local_seo`/`aeo`/`geo`/`ai_visibility`
subscores are now real (`score_version` bumped to `1.1`) -- `geo`/
`ai_visibility` only become available once a website has actually run a
GEO query. Full architecture: `docs/geo-aeo-engine.md`.

## CMS Integrations (spec §25, Phase 10)

WordPress only, via `CmsPublisherInterface` -> `WordPressPublisher` (spec
says "Start with: WordPress"; Shopify/Webflow are spec's own explicit
"Future:" list). Connects using a WordPress Application Password over
HTTP Basic Auth, not OAuth -- a self-hosted WordPress site has no OAuth
server of its own; spec §24's "Use OAuth" is written for the Google
integrations section, not this one. Every outbound call (to the site
itself, and to fetch a user-supplied featured-image URL) goes through
`SafeUrlFetcher`, the same SSRF protection the crawler and website
verification use. `PublishContentToCmsJob` (its own `cms` Horizon queue)
decides create-vs-update from the document's own publish history, never
a user choice, so a re-push can't create a duplicate WordPress post; it
deliberately never auto-retries, since an automatic retry of a real
external write risks a silent duplicate if an earlier attempt actually
succeeded server-side. Full architecture: `docs/cms-integrations.md`.

## Reporting (spec §26/§28, Phase 11)

`App\Services\Reporting\ReportingService` -- a read-only aggregation
layer, not a new analysis engine, over data every earlier phase already
computed (Growth Score, opportunities, keyword tracking, GEO metrics,
CMS pushes). Three reports: Website Overview (growth score, open-
opportunity counts, keyword visibility, a real "Recent Actions" feed
computed on read from existing timestamped state, and organic traffic
honestly marked unavailable since Google Search Console isn't
connected), SEO Report (findings/internal-links/keyword/competitor-gap
rollups from the latest crawl), and AI Visibility Report (mentions/
citations/visibility-trend/query-performance, built on Phase 9's GEO
data). Full architecture: `docs/reporting.md`.

## Billing (spec §3/§32/§38/§39, Phase 12)

`Plan`/`Feature`/`FeatureLimit`/`Subscription` (seeded: Starter/Growth/
Agency, no invented prices) + `FeatureService`, the single place every
plan-gated action checks (spec §39: "Do not hard-code plan limits
throughout the application") -- wired into website creation, member
invitations, AI content generation, GEO queries, competitor analysis,
and CMS connections. `PaymentGatewayInterface` + `StripePaymentGateway`
(raw HTTP, no vendor SDK) handle real Stripe Checkout session creation
and signed webhook verification (spec §35) -- no real Stripe account
exists in this dev environment, so checkout/webhooks are verified
against a real, documented Stripe wire format rather than live Stripe
infrastructure. Full architecture: `docs/billing.md`.

## Task / Action System (spec §30/§50, Phase 13)

`Task`, converted from an `Opportunity` via
`OpportunityController::convertToTask` (type inferred from the
opportunity's own type), with a real server-enforced status lifecycle
(Recommended -> Queued -> In Progress -> Awaiting Approval -> Completed,
Dismissed/Failed from anywhere). Closes spec §50 V1 Definition of Done
item 17, a genuine gap left open through Phases 1-12 (not a disclosed
deferral like §13's AI Recommendation Engine). Full architecture:
`docs/tasks.md`.

## Production Hardening (Phase 13)

Real, **built and locally verified** production Docker images
(`infrastructure/docker/*.prod.Dockerfile`) and a `docker-compose.prod.yml`
behind an nginx reverse proxy -- closing a gap `docs/deployment.md`
flagged in three separate docs since Phase 1. Also this phase: an
append-only `AuditLog`/`AuditLogService` (CLAUDE.md `[HARD]` "audit
trail on every write", partially resolved -- disclosed, not exhaustive),
a real env-configured Horizon access gate (was a stub since Phase 1), a
request-ID correlation middleware (spec §37), per-organization-plan API
rate limits (spec §35/§38/§39, replacing the flat baseline every org
shared before billing existed), Sentry wired (no-ops without a real
DSN), and a CI job that builds and pushes production images to GHCR.
Full details, including two real bugs found by actually building the
images and one real operational gotcha found by actually running the
stack: `docs/deployment.md`.

## What's NOT built yet

Per the phase plan (master spec §40): every phase has now been
attempted at least once (Phase 13 was the last one) -- what's left is
what earlier phases each disclosed as out of reach in *this*
environment, not an unaddressed phase. Google integrations (spec §24 --
Search Console/Analytics/Business Profile) are not built; Shopify/
Webflow/custom-REST CMS publishers are spec's own "Future:" list on top
of WordPress; Razorpay is spec's own "Future:" second payment option.
Spec §13's AI Recommendation Engine is also still not built -- Phase 7
gave it an AI Gateway, Phase 8 gave it real keyword/competitor data, and
Phase 9 gave it real GEO data, but keyword *volume* is still honestly
`null` most of the time (no provider) -- see `docs/opportunity-engine.md`
and `docs/keyword-competitor-engine.md`. Local SEO's multi-location
support, reviews, and real Google Business Profile sync are also
deferred -- see `docs/geo-aeo-engine.md`. No feature in this project has
ever been verified against a real external vendor account (OpenAI/
Anthropic, Stripe, a real WordPress site, Sentry, a real production
host) -- every one of those is a real, working integration verified as
far as this dev environment's own credentials allow, with the exact gap
disclosed in that feature's own doc rather than papered over.

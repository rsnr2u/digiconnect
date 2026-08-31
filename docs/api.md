# API

*As of: 2026-08-28 (Phase 13 -- Production Hardening).*

## Versioning

Every route lives under `/api/v1/...` (spec §33), defined in `apps/api/routes/api.php` inside a `Route::prefix('v1')` group. A future breaking change ships as `/api/v2/...` alongside the existing routes, rather than mutating a contract existing clients depend on.

## Response envelope

Every endpoint returns one of these two shapes (spec §34):

**Success**
```json
{
  "success": true,
  "data": { },
  "meta": { }
}
```

**Error**
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The given data was invalid.",
    "details": { }
  }
}
```

Built by `App\Support\ApiResponse` (`apps/api/app/Support/ApiResponse.php`). `details` is omitted entirely (not sent as `null`) when there's nothing to add.

Exceptions are mapped to this envelope centrally in `apps/api/bootstrap/app.php`'s `withExceptions()` closure, not per-controller. This table lists the exception classes Laravel actually delivers to a `render()` closure -- not always the one you'd naively type-hint (see the Phase 2 note in `docs/architecture.md`: `AuthorizationException`/`ModelNotFoundException` never reach here, Laravel converts them first):

| Exception | `code` | HTTP status |
|---|---|---|
| `ValidationException` | `VALIDATION_ERROR` | 422 (validation errors in `details`) |
| `AuthenticationException` | `UNAUTHENTICATED` | 401 |
| `AccessDeniedHttpException` (what `AuthorizationException`/policy denials become) | `FORBIDDEN` | 403 |
| `NotFoundHttpException` (what `ModelNotFoundException` becomes, plus unmatched routes) | `NOT_FOUND` | 404 |
| `TooManyRequestsHttpException` | `TOO_MANY_REQUESTS` | 429 |
| Any other `HttpExceptionInterface` | `HTTP_ERROR` | from the exception |
| Anything else | `SERVER_ERROR` | 500 (message/stack only included when `APP_DEBUG=true`) |

## Auth

Sanctum SPA cookie auth (`apps/api/config/sanctum.php`, `statefulApi()` in `bootstrap/app.php`), CORS configured for credentialed requests from `FRONTEND_URL` (`apps/api/config/cors.php`). The frontend must `GET /sanctum/csrf-cookie` before any mutating request and echo the `XSRF-TOKEN` cookie back as an `X-XSRF-TOKEN` header -- `apps/web/src/lib/api-client.ts` does this automatically.

Registering signs the user in immediately; email verification is enforced per-route later (no route requires `verified` yet, since nothing gated behind it exists).

## Rate limiting

- **General**: every `/api/*` request goes through the `api` rate limiter (`throttleApi()` in `bootstrap/app.php`, defined in `App\Providers\AppServiceProvider::boot()`): 60 requests/minute, keyed by authenticated user ID or IP for anonymous requests.
- **Login**: an additional, independent throttle keyed by `email|ip` (`AuthenticatedSessionController::store`) locks out after 5 failed attempts for 60 seconds -- a brute-force guard separate from the general API limiter.

Per-plan limits (spec §38/§39) will extend the general limiter once billing exists.

## Endpoints

| Method | Path | Auth | Description |
|---|---|---|---|
| `GET` | `/api/v1/health` | none | Service health, with real DB + Redis connectivity checks |
| `GET` | `/up` | none | Laravel's built-in framework liveness probe |
| `POST` | `/api/v1/auth/register` | none | Create account, signs in immediately |
| `POST` | `/api/v1/auth/login` | none | Session login (throttled) |
| `POST` | `/api/v1/auth/logout` | session | End the current session |
| `POST` | `/api/v1/auth/logout-other-sessions` | session | End every *other* session (requires current password) |
| `GET` | `/api/v1/auth/user` | session | Current user + their organizations |
| `PUT` | `/api/v1/auth/profile` | session | Update name/email (email change resets verification) |
| `PUT` | `/api/v1/auth/password` | session | Change password (requires current password) |
| `POST` | `/api/v1/auth/forgot-password` | none | Send a reset link (same response whether or not the email exists) |
| `POST` | `/api/v1/auth/reset-password` | none | Consume a reset token |
| `POST` | `/api/v1/auth/email/verification-notification` | session | Resend the verification email |
| `GET` | `/api/v1/auth/email/verify/{id}/{hash}` | session + signed URL | Verify email, redirects to the frontend |
| `GET` | `/api/v1/organizations` | session | Organizations the user belongs to |
| `POST` | `/api/v1/organizations` | session | Create one (creator becomes Owner) |
| `GET`/`PUT`/`DELETE` | `/api/v1/organizations/{organization}` | session, role-gated | View/rename/delete |
| `POST` | `/api/v1/organizations/{organization}/switch` | session, member | Set as current workspace |
| `POST` | `/api/v1/organizations/{organization}/leave` | session, member | Leave (blocked if you're the last Owner) |
| `GET` | `/api/v1/organizations/{organization}/members` | session, member | List members + roles |
| `PUT`/`DELETE` | `/api/v1/organizations/{organization}/members/{member}` | session, Admin+ | Change role / remove (see role-hierarchy rules in `docs/architecture.md`) |
| `GET`/`POST` | `/api/v1/organizations/{organization}/invitations` | session, Admin+ | List pending / send |
| `DELETE` | `/api/v1/organizations/{organization}/invitations/{invitation}` | session, Admin+ | Revoke |
| `POST` | `/api/v1/invitations/{token}/accept` | session | Accept an invitation sent to your email |
| `GET` | `/api/v1/websites` | session, member | Websites in the caller's *current* workspace (see below) |
| `POST` | `/api/v1/websites` | session, Manager+ | Create a website in the current workspace |
| `GET` | `/api/v1/websites/{website}` | session, member of the website's org | Show one |
| `PUT` | `/api/v1/websites/{website}` | session, Manager+ | Update (full replace, like organization update) |
| `DELETE` | `/api/v1/websites/{website}` | session, Admin+ | Soft-delete |
| `GET` | `/api/v1/websites/{website}/verification` | session, member | Current verification state + method instructions |
| `POST` | `/api/v1/websites/{website}/verification` | session, Manager+ | Select/switch method, issues a fresh token |
| `POST` | `/api/v1/websites/{website}/verification/check` | session, Manager+, throttled 12/min | Run the check now (real outbound DNS/HTTP call) |
| `POST` | `/api/v1/websites/{website}/crawl` | session, Manager+, throttled 6/min | Start a crawl (spec §9) -- 422 if unverified or one's already in progress |
| `GET` | `/api/v1/websites/{website}/crawl` | session, member | The latest crawl run's status |
| `GET` | `/api/v1/websites/{website}/pages` | session, member | Paginated pages from the latest crawl run (`search`, `indexable_only`, `per_page` query params) |
| `GET` | `/api/v1/websites/{website}/pages/{crawledPage}` | session, member | One page's full extracted data |
| `POST` | `/api/v1/websites/{website}/analyze` | session, Manager+, throttled 6/min | Manually (re)run analysis against the latest completed crawl (spec §10) -- 422 if none exists |
| `GET` | `/api/v1/websites/{website}/analysis` | session, member | The latest DIGICONNECT Growth Score (spec §11) -- 404 if never analyzed |
| `GET` | `/api/v1/websites/{website}/findings` | session, member | Paginated findings from the latest crawl run (`search`, `category`, `severity`, `per_page` query params), ordered critical-first |
| `GET` | `/api/v1/websites/{website}/opportunities` | session, member | Paginated opportunities from the latest crawl run (spec §12) (`search`, `type`, `status`, `per_page` query params), ordered priority-first |
| `PATCH` | `/api/v1/websites/{website}/opportunities/{opportunity}` | session, Manager+ | Update an opportunity's `status` (open/in_progress/resolved/dismissed) |
| `POST` | `/api/v1/websites/{website}/content-briefs` | session, Manager+, throttled 10/min | Generate a content brief from a keyword (spec §15) -- 402 if the org's AI quota is used up |
| `GET` | `/api/v1/websites/{website}/content-briefs` | session, member | Paginated briefs (`status` filter) |
| `GET` | `/api/v1/websites/{website}/content-briefs/{contentBrief}` | session, member | One brief's full generated fields |
| `POST` | `/api/v1/websites/{website}/content-documents` | session, Manager+, throttled 10/min | Generate a draft from a Ready brief (spec §16) -- 422 if the brief isn't ready, 402 if over quota |
| `GET` | `/api/v1/websites/{website}/content-documents` | session, member | Paginated documents (`search`, `status` filters) |
| `GET` | `/api/v1/websites/{website}/content-documents/{contentDocument}` | session, member | One document's full content + SEO check |
| `PUT` | `/api/v1/websites/{website}/content-documents/{contentDocument}` | session, Manager+ | Manual edit (title/slug/meta/body) -- appends a new `content_versions` row |
| `PATCH` | `/api/v1/websites/{website}/content-documents/{contentDocument}/status` | session, Manager+ | Status transition (spec §17), validated server-side against the current status |
| `GET` | `/api/v1/websites/{website}/internal-links` | session, member | Paginated internal-link suggestions from the latest crawl run (spec §18) (`status` filter) |
| `PATCH` | `/api/v1/websites/{website}/internal-links/{internalLink}` | session, Manager+ | Accept/dismiss a suggestion |
| `GET` | `/api/v1/organizations/{organization}/ai-usage` | session, member | Current month's AI credit usage (spec §38) |
| `GET` | `/api/v1/websites/{website}/keywords` | session, member | Paginated tracked keywords (`group`, `status`, `search` filters, spec §19) |
| `POST` | `/api/v1/websites/{website}/keywords` | session, Manager+ | Track a new keyword -- volume/difficulty require a `data_source` |
| `GET`/`PUT`/`DELETE` | `/api/v1/websites/{website}/keywords/{keyword}` | session, Manager+ for write | View/edit/remove |
| `GET`/`POST` | `/api/v1/websites/{website}/keywords/{keyword}/rankings` | session, Manager+ for write | List / manually log a ranking reading |
| `GET` | `/api/v1/websites/{website}/competitors` | session, member | List competitors with their crawled-page count |
| `POST` | `/api/v1/websites/{website}/competitors` | session, Manager+ | Add a competitor manually (spec §20) |
| `DELETE` | `/api/v1/websites/{website}/competitors/{competitor}` | session, Manager+ | Remove |
| `GET` | `/api/v1/websites/{website}/competitors/{competitor}/pages` | session, member | Pages crawled from this competitor |
| `POST` | `/api/v1/websites/{website}/competitors/{competitor}/analyze` | session, Manager+, throttled 6/min | Crawl the competitor + run a gap analysis -- 422 if the tenant's own site has never been crawled |
| `GET` | `/api/v1/websites/{website}/geo` | session, member | Deterministic GEO metrics (AI Visibility Score/Mention Rate/Citation Rate/Competitor Share/Topic Visibility, spec §21) |
| `GET` | `/api/v1/websites/{website}/geo/queries` | session, member | List monitored queries + their latest run |
| `POST` | `/api/v1/websites/{website}/geo/queries` | session, Manager+ | Track a new monitored query |
| `DELETE` | `/api/v1/websites/{website}/geo/queries/{geoQuery}` | session, Manager+ | Stop tracking |
| `GET` | `/api/v1/websites/{website}/geo/queries/{geoQuery}/runs` | session, member | One query's run history |
| `POST` | `/api/v1/websites/{website}/geo/run` | session, Manager+, throttled 6/min | Run every active monitored query -- one real AI call each (spec §14/§38), 422 if none are active, 402 if the batch would exceed the org's AI quota |
| `GET`/`POST` | `/api/v1/websites/{website}/cms-connections` | session, member for read, Manager+ for write | List / connect (or reconnect) a WordPress site (spec §25) |
| `PUT`/`DELETE` | `/api/v1/websites/{website}/cms-connections/{cmsConnection}` | session, Manager+ | Rotate credentials / disconnect |
| `POST` | `/api/v1/websites/{website}/cms-connections/{cmsConnection}/test` | session, Manager+, throttled 10/min | Actually call the CMS to verify the credentials |
| `GET` | `/api/v1/websites/{website}/content-documents/{contentDocument}/cms-publications` | session, member | Push/publish history for one document |
| `POST` | `/api/v1/websites/{website}/content-documents/{contentDocument}/cms-publications` | session, Manager+, throttled 10/min | Push (create/update as a CMS draft) or publish live -- 422 if the document isn't Approved/Published yet |
| `GET` | `/api/v1/websites/{website}/reports/overview` | session, member | Growth score, open-opportunity counts, keyword visibility, GEO metrics, recent actions (spec §26/§28) |
| `GET` | `/api/v1/websites/{website}/reports/seo` | session, member | Findings/internal-links/keyword/competitor-gap rollup from the latest crawl (spec §26) |
| `GET` | `/api/v1/websites/{website}/reports/ai-visibility` | session, member | Mentions/citations/visibility-trend/query-performance built on Phase 9's GEO data (spec §26) |
| `GET` | `/api/v1/plans` | session, any member | The three real plans with their features/limits (spec §39) |
| `GET` | `/api/v1/organizations/{organization}/subscription` | session, member | Current plan + real usage (websites/team members/AI credits) |
| `POST` | `/api/v1/organizations/{organization}/subscription/checkout` | session, Owner, throttled 10/min | Start a real Stripe Checkout session -- 503 if unconfigured or the plan has no price |
| `POST` | `/api/v1/organizations/{organization}/subscription/cancel` | session, Owner | Cancel at period end (never immediately) |
| `POST` | `/api/v1/webhooks/stripe` | public, signature-verified | Stripe webhook receiver (spec §35 "signed webhooks") |
| `POST` | `/api/v1/websites/{website}/opportunities/{opportunity}/convert-to-task` | session, Manager+ | Convert an opportunity into a tracked task (spec §30/§50) |
| `GET` | `/api/v1/websites/{website}/tasks` | session, member | Paginated tasks (`status` filter) |
| `PATCH` | `/api/v1/websites/{website}/tasks/{task}/status` | session, Manager+ | Move a task through its real status lifecycle |
| `GET` | `/api/v1/organizations/{organization}/audit-logs` | session, Admin+ | Append-only audit trail, scoped to the caller's own organization (CLAUDE.md "audit trail on every write") |

**Websites are scoped to the caller's active workspace, not a URL-nested organization ID** -- spec §33's example routes are flat (`/api/v1/websites`, not `/api/v1/organizations/{id}/websites`), so `WebsiteController::index`/`store` read `$request->user()->currentOrganization` (the same `current_organization_id` the dashboard's workspace switcher sets) rather than taking an organization ID from the URL. `show`/`update`/`destroy`/verification/crawl endpoints authorize directly against the website's own `organization_id` instead, so they work regardless of which workspace is currently "active" -- consistent with how organization endpoints already behave. See `docs/architecture.md`.

**Starting a crawl returns immediately** with the new `crawl_run`'s status (`queued`, or already `completed`/`failed` if the local `sync` queue connection ran it inline before the response was built -- see `docs/crawler.md`) -- poll `GET .../crawl` for progress. See `docs/crawler.md` for the full crawler architecture and `docs/security.md` for its SSRF protection.

**A successful crawl chains straight into analysis** (spec §10) -- `POST .../analyze` is only for a manual re-run (e.g. after a scoring-rule change), not the normal path. See `docs/seo-engine.md`.

**A successful analysis chains straight into opportunity discovery** (spec §12) -- there is no manual "discover" endpoint at all; re-running analysis is what re-triggers it. Unlike the crawl→analyze step, an opportunity-discovery failure never changes `websites.status` -- see `docs/opportunity-engine.md`.

**A successful analysis also chains into internal-link discovery** (spec §18), alongside opportunity discovery -- same "no manual trigger, never changes `websites.status`" shape. See `docs/content-engine.md`.

**Content brief/draft generation each make a real AI call** and are throttled tighter (10/min) than the read/write routes above, on top of the org-level AI credit quota (spec §38) that's checked before the job is even dispatched -- see `docs/ai-architecture.md` and `docs/content-engine.md`.

**Analyzing a competitor chains a real crawl + gap analysis** (spec §20) -- there is no separate "crawl this competitor" endpoint, `POST .../competitors/{competitor}/analyze` does both, throttled at 6/min like the tenant's own crawl/analyze routes. See `docs/keyword-competitor-engine.md`.

**GEO monitored-query CRUD is separate from running it** (spec §21) -- `POST .../geo/queries` just tracks a query; `POST .../geo/run` is what makes a real AI call for every active query, quota-checked as a whole batch up front (spec §38) so an org never gets a partially-run batch. AEO (spec §22) has no endpoints of its own -- it surfaces through the existing `/analysis`, `/findings`, and `/opportunities` endpoints. See `docs/geo-aeo-engine.md`.

**CMS connection CRUD is separate from testing and from publishing** (spec §25) -- `POST .../cms-connections` just saves credentials, `POST .../cms-connections/{id}/test` is what actually calls WordPress, and `POST .../content-documents/{id}/cms-publications` is a real push/publish to that connection. A push is rejected with a 422 up front if the document isn't Approved/Published yet, rather than queuing a job that would only fail later. See `docs/cms-integrations.md`.

**The three report endpoints are pure aggregation, not new analysis** (spec §26) -- every number comes from data an earlier phase already computed and persisted; findings/opportunities/internal-links are scoped to the latest crawl run, the same convention `/findings`/`/opportunities` already use. See `docs/reporting.md`.

**Six existing write endpoints (spec §39) now also check the organization's current plan** before doing anything else -- creating a website, inviting a member, generating AI content, tracking a GEO query, adding a competitor, and connecting a CMS all return `402 PLAN_LIMIT_EXCEEDED`/`PLAN_FEATURE_UNAVAILABLE` on a Starter organization trying to exceed a numeric limit or use a Growth+-only feature. The Stripe webhook is the one genuinely public, unauthenticated route in this API -- authenticated by its own signature check instead of a session. See `docs/billing.md`.

**A task is only ever created by converting an opportunity** (spec §30/§50, Phase 13) -- there is no standalone "create a task" endpoint. See `docs/tasks.md`.

**Every response carries an `X-Request-Id` header** (spec §37, Phase 13) -- echoes back a client-supplied one if present, mints a fresh one otherwise, and the same value tags every log line written while handling that request (including the authenticated `user_id`/`organization_id` once resolved). See `docs/deployment.md`.

## Client

`apps/web/src/lib/api-client.ts` is a typed `fetch` wrapper that understands this envelope, handles the Sanctum CSRF handshake, and throws a single `ApiRequestError` type for both transport failures and `{ success: false }` responses. `apps/web/src/hooks/use-auth.ts`, `use-organizations.ts`, and `use-websites.ts` wrap it in TanStack Query hooks -- components should use those, not call `apiClient` directly. Paginated endpoints (`/pages`, `/findings`) go through `apiFetchWithMeta` instead of the usual `apiFetch`, since callers need `meta` (page/total) alongside `data`.

`useCrawlRun` and `useWebsite` (`use-websites.ts`) poll every 2s while a crawl/analysis is in flight (`crawling`/`analyzing` website status, or `queued`/`running` crawl status) and stop on their own once they reach a finished state -- see `docs/crawler.md`/`docs/seo-engine.md`.

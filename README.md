# DIGICONNECT

AI-powered SEO + GEO + AEO growth platform for businesses and agencies.

> **Status: Phase 13 -- Production Hardening (final phase per spec §40).** Registration, login, password reset, email verification, and multi-tenant organizations with role-based access (Owner/Admin/Manager/Member/Viewer) and invitations are real and wired end-to-end (frontend + backend), as is website management, the crawler (real robots.txt/sitemap.xml-aware crawling with SSRF protection -- static HTML only, see `docs/crawler.md`), the SEO analysis engine (7 independent analyzers producing a deterministic, versioned DIGICONNECT Growth Score), the opportunity engine, and the AI content engine (a real AI Gateway with OpenAI-compatible + Anthropic provider adapters, a Content Agent generating SEO briefs and drafts, a rich-text content editor with a Draft→In Review→Approved→Published workflow, and a deterministic Internal Linking Engine -- see `docs/ai-architecture.md`/`docs/content-engine.md`). Phase 8 added the Keyword Module (track keywords with real search-intent/group/locale metadata; volume/difficulty are never claimed without a stated data source, per spec §19; rank history is manually logged since no automated SERP provider is configured) and the Competitor Module (add competitors manually, spec §20; DIGICONNECT crawls their public site -- reusing the exact same crawler and SSRF protection as the tenant's own -- and runs a deterministic Competitor Gap Report comparing content topics and schema.org usage, implementing spec §12's `competitor_gap` opportunity type). Phase 9 added GEO (monitored AI-visibility queries, reusing the same AI Gateway, spec §21), AEO (a deterministic conversational-content/FAQ-schema analyzer, spec §22), and Local SEO scoring (spec §23), completing the DIGICONNECT Growth Score's last subscores -- see `docs/geo-aeo-engine.md`. Phase 10 added WordPress publishing (spec §25): connect a site with a WordPress Application Password (encrypted at rest), test the connection for real, then push a reviewed content document as a CMS draft or publish it live, including its featured image -- see `docs/cms-integrations.md`. Phase 11 added Reporting (spec §26): a Website Overview (growth score, open-opportunity counts, keyword visibility, a real recent-actions feed, and organic traffic honestly marked unavailable since Google Search Console isn't connected), an SEO Report, and an AI Visibility Report -- all pure aggregation over data earlier phases already computed, no new analysis engine -- see `docs/reporting.md`. Phase 12 added Billing (spec §39): three real plans (Starter/Growth/Agency) with a `FeatureService` that's the single source of truth for every plan limit (spec: "do not hard-code plan limits throughout the application"), wired into website creation, member invitations, AI content, GEO, competitor analysis, and CMS connections; a Stripe payment abstraction (raw HTTP, no vendor SDK) with real, verified webhook-signature checking (spec §35) -- no real Stripe account exists in this dev environment, so checkout/webhooks are verified against Stripe's real documented wire format rather than live Stripe infrastructure -- see `docs/billing.md`. Phase 13 added a real Task/Action System (spec §30: convert an opportunity into a tracked task with a server-enforced status lifecycle -- see `docs/tasks.md`), an append-only audit log (spec's own "who did this and when" discipline, wired into login/role-change/member-removal/website-deletion/CMS-disconnect/subscription-cancel), request-correlated structured logging (`X-Request-Id`, `Log::withContext`), a real Horizon dashboard access gate (env-configured admin allowlist, no longer a stub), per-plan API rate limiting (replacing one flat limit for everyone), Sentry error tracking (official SDK, genuinely no-op without a DSN configured), and a full production Docker/Compose/nginx stack -- multi-stage images, a reverse proxy, CI image publishing to GHCR -- built and live-verified end-to-end against the real Docker stack (see `docs/deployment.md` for the two real build bugs and one real nginx/DNS gotcha found and fixed during that verification). Google integrations (spec §24) remain out of scope for this build (never started -- disclosed, not silently dropped). See `DIGICONNECT — Master Code Generation Prompt.md` for the full spec and phase plan, and `docs/architecture.md` for what actually exists today.

## Stack

- **Frontend** (`apps/web`): Next.js 16, TypeScript, Tailwind v4, shadcn/ui
- **Backend** (`apps/api`): Laravel 13, PHP 8.3, PostgreSQL + pgvector, Redis, Horizon
- **Intelligence** (`apps/intelligence`): FastAPI, Python 3.12 -- crawler, SEO analysis, opportunity discovery, and the AI Gateway/Content Agent all live here

## Quick start

```bash
cp .env.example .env
cp apps/web/.env.example apps/web/.env.local
cp apps/api/.env.example apps/api/.env
cp apps/intelligence/.env.example apps/intelligence/.env

docker-compose build
docker-compose up -d

docker-compose exec backend php artisan key:generate   # if APP_KEY is empty
docker-compose exec backend php artisan migrate
```

- Frontend: http://localhost:3000
- API: http://localhost:8000/api/v1/health
- Intelligence service: http://localhost:8001/docs

Full instructions, port-conflict handling, and known environment quirks: [`docs/development.md`](docs/development.md).

## Documentation

| Doc | Covers |
|---|---|
| [`docs/architecture.md`](docs/architecture.md) | System overview, why certain structural choices were made |
| [`docs/database.md`](docs/database.md) | Schema, PostgreSQL/pgvector, migration conventions |
| [`docs/api.md`](docs/api.md) | REST API versioning, response envelope, endpoints |
| [`docs/development.md`](docs/development.md) | Local dev setup, running tests, environment quirks |
| [`docs/deployment.md`](docs/deployment.md) | Current (dev-only) deployment story and the production gap |
| [`docs/security.md`](docs/security.md) | What's actually secured today vs. deferred |
| [`docs/crawler.md`](docs/crawler.md) | Crawler architecture, SSRF protection, the Playwright scope decision |
| [`docs/seo-engine.md`](docs/seo-engine.md) | SEO analyzers, the DIGICONNECT Growth Score's honest-null design, scope decisions |
| [`docs/opportunity-engine.md`](docs/opportunity-engine.md) | Opportunity detectors, why the AI Recommendation Engine is deferred |
| [`docs/ai-architecture.md`](docs/ai-architecture.md) | AI Gateway, provider adapters, agent architecture, prompt-injection defense, cost control |
| [`docs/content-engine.md`](docs/content-engine.md) | Content brief/draft generation pipeline, content editor, Internal Linking Engine |
| [`docs/keyword-competitor-engine.md`](docs/keyword-competitor-engine.md) | Keyword tracking, competitor crawling, the Competitor Gap Report |
| [`docs/billing.md`](docs/billing.md) | Stub -- written when billing lands |

## Development methodology

Per the spec's own rules (§40/§51/§52), this project is built one phase at a time, each phase reviewed before the next starts. See §40 in the master spec for the full phase list.

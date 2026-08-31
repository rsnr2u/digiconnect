# Database

*As of: 2026-08-28 (Phase 13 -- Production Hardening).*

## Engine

PostgreSQL 16 with the pgvector extension (`pgvector/pgvector:pg16` Docker image), per spec §3/§4. Do **not** switch to MySQL without a specific, documented reason -- pgvector is a Postgres extension with no equivalent MySQL story at the maturity this product needs for embeddings/RAG (spec §13/§14/§21).

The `vector` extension is enabled automatically on container init via `infrastructure/docker/postgres/01-extensions.sql`, so it's available from Phase 1 rather than retrofitted when the AI engine (Phase 7) needs it.

## Databases

Two databases exist on the same Postgres server (both provisioned by `infrastructure/docker/postgres/`):

- `digiconnect` -- the actual dev database.
- `digiconnect_testing` -- what `apps/api/phpunit.xml` points the test suite at, so `php artisan test` never touches dev data (see `infrastructure/docker/postgres/02-create-testing-db.sh`).

  **A real bug this caught**: `docker-compose`'s `env_file:` used to inject the whole `apps/api/.env` into the container as real OS environment variables. Laravel's env() helper checks those before it checks the `putenv()` values phpunit.xml's `<env>` sets, so tests were silently running against `digiconnect` (dev) instead of `digiconnect_testing` -- found via `tests/Feature/DatabaseConnectionTest.php`, fixed by dropping `env_file:` (each app reads its own bind-mounted `.env` natively) and adding `force="true"` to phpunit.xml's `DB_*` entries as defense in depth.

## Current schema (Phase 8)

**Framework tables** (Phase 1, `php artisan migrate`):
- `users`, `password_reset_tokens`, `sessions`
- `cache`, `cache_locks`
- `jobs`, `job_batches`, `failed_jobs`
- `personal_access_tokens` (Sanctum)

**Multi-tenancy tables** (Phase 2):
- `organizations` -- UUID PK, `name`, `slug` (unique), `created_by`, soft-deletable.
- `organization_members` -- pivot (`organization_id`, `user_id`, `role`), unique on the pair. Role is a plain string validated against `App\Enums\OrganizationRole` at the application layer, not a DB check constraint (spec §32's schema evolves per phase; a DB-level enum would need a migration every time the role set changes).
- `organization_invitations` -- UUID PK, unique `token`, unique on `(organization_id, email)` (re-inviting updates the row rather than duplicating it). Expires after 7 days.
- `users.current_organization_id` -- nullable FK to `organizations`, added via a Phase 2 migration; which workspace the user is currently viewing (spec §27's switcher).

**Website tables** (Phase 3):
- `websites` -- UUID PK, `organization_id` (FK, cascade-deletes with the org), `created_by`. Core identity/profile fields from spec §7 (`name`, `url`, `business_name`, `industry`, `business_description`, `business_type`, `cms`, `target_audience`) plus JSON list fields (`target_countries`, `target_cities`, `target_languages`, `main_services`, `competitors`, `google_business_profile`). `status` is a plain string validated against `App\Enums\WebsiteStatus` at the application layer (same reasoning as `organization_members.role` above). Soft-deletable. Unique on `(organization_id, domain)` -- **not** globally unique, since two different tenants can legitimately track the same real-world domain (see `docs/architecture.md`).
  - `domain` is *derived* from `url`'s host by the controller on every write, not a second independently-editable input -- spec §7 lists "Domain" and "URL" as separate form fields, but storing both as independent sources of truth would let them drift (CLAUDE.md "one source of truth"). `url` is authoritative; `domain` is a stored, indexed projection of it, kept for the uniqueness constraint and as the DNS verification/crawl target.
  - `website_settings` (listed in spec §32's full-project entity list) was deliberately **not** created in Phase 3 -- nothing in this phase's actual scope (create/verify/dashboard) needs a settings table yet. Add it when a later phase (crawler config, notification prefs) has a real field to put in it, rather than standing up an empty table now.
- `website_verifications` -- UUID PK, **unique** `website_id` (one active verification attempt per website, not a history log -- switching methods replaces the row). `method`/`status` are app-validated strings (`App\Enums\VerificationMethod`/`VerificationStatus`), `token`, `attempts`, `last_checked_at`, `verified_at`, `last_error` (human-readable reason the last check failed -- CLAUDE.md "halts and flags", never a bare "failed").

## Website ownership verification (spec §8)

Provider/service abstraction, not a hardcoded switch statement:

```text
WebsiteVerificationService (apps/api/app/Services/WebsiteVerification/)
    |
    +-- MetaTagVerifier   (fetches the site, checks for a <meta> tag)
    +-- DnsTxtVerifier    (checks a TXT record via App\Contracts\DnsResolverContract)
    +-- HtmlFileVerifier  (fetches an uploaded file, checks its content)
```

Each verifier is tagged `website-verifiers` in `AppServiceProvider::register()` and injected into `WebsiteVerificationService` as a collection -- adding a fourth method later means adding one class and one line in the provider, not touching the service or controller.

**SSRF protection** (spec §35's crawler requirement, applied here too since verification already fetches an attacker-influenced domain): `App\Services\Http\SafeUrlFetcher` resolves the target host first and refuses anything that isn't a public IP (`FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`) before making the request, and never follows redirects. Verified against a real internal Docker hostname during Phase 3 manual testing, not just asserted by a mocked unit test -- see `tests/Feature/WebsiteVerificationTest.php`. The Phase 4 crawler should reuse `SafeUrlFetcher`/`DnsResolverContract` rather than re-solving SSRF from scratch.

**Crawler tables** (Phase 4, spec §9/§40 -- see `docs/crawler.md` for the full architecture):
- `crawl_runs` -- UUID PK, `website_id` (FK, cascade), `triggered_by`. Its own `status` (`queued`/`running`/`completed`/`failed`, `App\Enums\CrawlStatus`) is spec §40's "crawl status" requirement, distinct from `websites.status`, which only reflects `Crawling` transiently. Records the config actually used for that run (`max_pages`/`max_depth`/`crawl_delay_ms`) plus the outcome (`pages_crawled`, `pages_discovered`, `robots_txt_found`, `sitemap_urls`, `stopped_reason`, `started_at`/`finished_at`, `error`).
- `crawled_pages` -- UUID PK, `crawl_run_id` (FK, cascade) and a denormalized `website_id` (FK, cascade) so "this website's pages" doesn't need a join through `crawl_runs` on every read -- written once by `CrawlWebsiteJob` alongside `crawl_run_id`, never edited independently afterward. Holds every spec §9 discovery field (title, meta description, H1-H6, images, links, structured data, Open Graph, hreflang, word count, indexability, ...) as JSON columns for the list-shaped fields. Unique on `(crawl_run_id, normalized_url)`.
- `website_settings` (spec §32's full-project list) is still **not** created -- still nothing in scope that needs it (Phase 3's note above still applies; the crawler's own config lives on `crawl_runs` per-run, not a website-wide settings table).

**SEO engine tables** (Phase 5, spec §10/§11/§40 -- see `docs/seo-engine.md` for the full architecture):
- `seo_scores` -- UUID PK, `website_id` (FK, cascade), **unique** `crawl_run_id` (FK, cascade -- one score per crawl, recomputed not appended on re-analysis, same shape as `website_verifications`). `score_version` (string, always stored, never inferred) + `growth_score` (nullable float -- null, not 0, when nothing was computable) + `subscores` (JSON array of `{key, label, value, available}` for all 11 spec §11 subscores, only 5 of which Phase 5 can actually compute -- see `docs/seo-engine.md`).
- `seo_findings` -- UUID PK, `website_id`/`crawl_run_id` (FK, cascade), nullable `crawled_page_id` (FK, **null-on-delete** -- a finding can be site-wide, e.g. "3 pages share the same title", not tied to one page). `category`/`severity` are app-validated strings (`App\Enums\FindingCategory`/`FindingSeverity`, same reasoning as other enum-backed string columns in this project). `page_url` is denormalized from `crawled_page_id` purely for display without a join, and survives even when `crawled_page_id` is null. Indexed on `(crawl_run_id, category)` and `(crawl_run_id, severity)` for the findings list's filters.

**Opportunity engine table** (Phase 6, spec §12/§40 -- see `docs/opportunity-engine.md` for the full architecture):
- `opportunities` -- UUID PK, `website_id`/`crawl_run_id` (FK, cascade), nullable `crawled_page_id` (FK, null-on-delete, same reasoning as `seo_findings`). Maps spec §12's field list exactly: `type` (`App\Enums\OpportunityType`, all 10 spec values defined even though Phase 6 only ships 4 detectors -- see `docs/opportunity-engine.md`), `title`, `description`, `evidence` (JSON array), `priority`/`impact`/`difficulty`/`estimated_effort` (app-validated enum strings, several are documented assumptions since spec names the fields but not their values), `recommended_action`, `status` (defaults `open`, user-settable via `PATCH`). `page_url` denormalized for display, same pattern as `seo_findings.page_url`. Indexed on `(crawl_run_id, type)`, `(crawl_run_id, priority)`, `(website_id, status)`.

**AI Gateway tables** (Phase 7, spec §32/§37/§38 -- see `docs/ai-architecture.md`):
- `ai_prompts` -- UUID PK, unique on `(key, version)`. A lightweight reference table seeded from the prompt-version constants in `apps/intelligence`'s `content_agent.py`, not a full in-app prompt editor.
- `ai_runs` -- UUID PK, `organization_id`/`website_id` (FK, cascade/null-on-delete), nullable `ai_prompt_id`. One row per AI call: `agent_type`, `provider`, `model`, `input_tokens`/`output_tokens`/`latency_ms`, `cost` (nullable, always -- no verified per-model pricing table exists yet, see the migration's own comment), `status` (`App\Enums\AiRunStatus`: succeeded/failed/unavailable), `error`.
- `ai_usage` -- UUID PK, `organization_id` (FK, cascade), unique on `(organization_id, period)` where `period` is `"YYYY-MM"`. `credits_used`, incremented by `App\Services\Ai\AiUsageService` on every successful generation (1 credit = 1 call, not a token count). Explicit `protected $table = 'ai_usage'` on the model -- Eloquent's default pluralization of `AiUsage` is `ai_usages`, but spec §32 and the migration both name it singular.
- `organizations.ai_credit_limit` -- nullable int, added via a Phase 7 migration. As of Phase 12, null (the default -- no longer set at organization-creation time) means "use the organization's plan's `ai_credits` feature_limits row"; a non-null value is a manual per-org override (e.g. a negotiated support exception). See `docs/billing.md`.
- `websites.brand_voice` -- nullable text, added via a Phase 7 migration; spec §16 requires "brand voice" as a content-generation input, and it's a business-level concept (belongs with `business_description`/`target_audience`), not a per-article one.

**Content Engine tables** (Phase 7, spec §15/§16/§17/§32 -- see `docs/content-engine.md`):
- `content_projects` -- UUID PK, `website_id` (FK, cascade), `created_by`. Optional grouping container; no management UI built yet (see `docs/content-engine.md`).
- `content_briefs` -- UUID PK, `website_id`/nullable `content_project_id` (FK, cascade/null-on-delete), `created_by`, nullable `ai_run_id`. Matches spec §15's field list exactly (see `docs/content-engine.md`); AI-generated fields are nullable and stay null on failure rather than holding fabricated content. `status`: `App\Enums\ContentBriefStatus` (generating/ready/failed).
- `content_documents` -- UUID PK, `website_id`/nullable `content_project_id`/`content_brief_id` (FK, cascade/null-on-delete), `created_by`, nullable `ai_run_id`. Spec §17's editor fields (`title`/`slug`/`meta_title`/`meta_description`/`body`) plus `seo_score`/`keyword_usage`/`heading_analysis` (a generation-time snapshot, see `docs/content-engine.md`), `model`/`prompt_version` (spec §16: "prompt versions must be tracked"), reviewer/approver attribution (`reviewed_by`/`reviewed_at`/`approved_by`/`approved_at`/`published_at`). `status`: `App\Enums\ContentDocumentStatus`, spec §17's Draft/In Review/Approved/Published/Archived plus Generating/Failed for the async-generation lifecycle; transitions are validated server-side (`allowedTransitions()`), not just hidden in the UI. Soft-deletable.
- `content_versions` -- UUID PK, `content_document_id` (FK, cascade), unique on `(content_document_id, version)`, nullable `edited_by` (null = the AI-generated version 1). Append-only -- no `updated_at`, every save (AI generation or a human edit) adds a new row rather than overwriting history.
- `internal_link_opportunities` -- UUID PK, `website_id`/`crawl_run_id` (FK, cascade), `source_crawled_page_id`/`target_crawled_page_id` (FK to `crawled_pages`, cascade). Spec §18's exact field list: `source_url`/`target_url`/`anchor_text`/`relevance_score`/`reason`/`status` (`App\Enums\InternalLinkStatus`: open/accepted/dismissed). Unique on `(crawl_run_id, source_crawled_page_id, target_crawled_page_id)`. Deliberately its own table, not another `opportunities` row -- see `docs/content-engine.md`.

**Keyword Module tables** (Phase 8, spec §19/§32 -- see `docs/keyword-competitor-engine.md`):
- `keywords` -- UUID PK, `website_id` (FK, cascade), `created_by`. Every spec §19 field (`group` -- `App\Enums\KeywordGroup`, `search_intent`, `country`, `language`, `location`, `target_url`); `volume`/`difficulty` nullable and never auto-populated, `data_source` required (app-validated) whenever either is set (spec: "Do not claim search volume or difficulty unless supplied by a legitimate data provider"). Unique on `(website_id, keyword, country, language)`. Soft-deletable.
- `keyword_rankings` -- UUID PK, `keyword_id` (FK, cascade), nullable `recorded_by`. Append-only (no `updated_at`) -- "current rank"/"previous rank" (spec §19) are the latest two rows, never mutable columns. `checked_at` is `timestamp(6)` (microsecond precision) and `KeywordRanking::$dateFormat` is explicitly overridden -- see `docs/keyword-competitor-engine.md`'s "real Eloquent gotcha" section for why both were needed to make same-second entries orderable at all.

**Competitor Module tables** (Phase 8, spec §20/§32 -- see `docs/keyword-competitor-engine.md`):
- `competitors` -- UUID PK, `website_id` (FK, cascade), `created_by`. Manual entry only (`name`/`domain`/`url`/`notes`), unique on `(website_id, domain)`. `last_crawled_at` tracks the most recent gap analysis. Soft-deletable.
- `competitor_pages` -- UUID PK, `competitor_id` (FK, cascade). A trimmed `crawled_pages` shape (only what the gap engine compares: title/meta_description/headings/structured_data/word_count), populated by reusing the same stateless `/api/v1/crawl` Python endpoint the tenant's own crawler uses. Unique on `(competitor_id, normalized_url)`.
- `opportunities.competitor_id` -- nullable FK (added via a Phase 8 migration) to `competitors`, null-on-delete. Lets competitor-gap opportunities (spec §12's `competitor_gap` type, detected as of Phase 8) be re-generated idempotently per competitor without touching another competitor's gaps on the same `crawl_run_id`.

**GEO tables** (Phase 9, spec §21/§32 -- see `docs/geo-aeo-engine.md`):
- `geo_queries` -- UUID PK, `website_id` (FK, cascade), `created_by`. Manual entry (`query`, optional `topic` free-text label feeding Topic Visibility, `is_active`). Unique on `(website_id, query)`. Soft-deletable.
- `geo_runs` -- UUID PK, `geo_query_id`/denormalized `website_id` (FK, cascade), nullable `ai_run_id` (FK, null-on-delete, provenance). `provider`/`model`/`status` (`App\Enums\AiRunStatus`, reused)/`answer`/`business_mentioned`/`visibility_result` (`App\Enums\GeoVisibilityResult`)/`confidence`/`error` -- matches spec §21's field list exactly (query/website reached via `geo_query_id`, timestamp is `created_at`).
- `geo_mentions` -- UUID PK, `geo_run_id` (FK, cascade), nullable `competitor_id` (FK, null-on-delete). One row per *actually-detected* competitor mention (`competitor_name`, `excerpt`) -- never a row recording an absence.
- `geo_citations` -- UUID PK, `geo_run_id` (FK, cascade). One row per detected cited domain (`domain`, nullable `url`).

**Local SEO fields on `websites`** (Phase 9, spec §23 -- see `docs/geo-aeo-engine.md`): `address`/`phone` (string, nullable), `opening_hours` (JSON day->hours map, nullable), `service_areas` (JSON array, nullable) -- the genuinely-missing subset of spec §23's field list (name/business_type/GBP placeholder already existed since Phase 3). Multi-location support and reviews are deliberately not modeled yet -- disclosed limitation, see `docs/geo-aeo-engine.md`.

**`App\Enums\FindingCategory`** gained `Aeo`/`LocalSeo` cases (Phase 9) matching the two new Python analyzers' category strings -- found as a real bug during live verification (an unhandled enum-backing-value error) before this doc was written, not assumed to be needed in advance.

**CMS Integration tables** (Phase 10, spec §25/§32 -- see `docs/cms-integrations.md`):
- `cms_connections` -- UUID PK, `website_id` (FK, cascade), `created_by`. `provider`/`site_url`/`username`/`application_password` (Eloquent `encrypted` cast, `#[Hidden]` on the model), `status`/`last_tested_at`/`last_error`. Unique on `(website_id, provider)` -- reconnecting the same provider updates the existing row (`updateOrCreate`) rather than creating a duplicate. Soft-deletable.
- `cms_publications` -- UUID PK, `website_id`/`content_document_id`/`cms_connection_id` (FK, cascade), `requested_by`. One row per push/publish attempt: `action` (`push`/`publish`)/`status` (`pending`/`succeeded`/`failed`)/`remote_post_id`/`remote_url`/`featured_image_uploaded`/`error`. Created `pending`, updated in place to a terminal status -- same shape as `ai_runs`/`crawl_runs`, not append-only (this isn't financial data).
- `content_documents.featured_image_url` -- nullable string, a manually-pasted URL (no image-generation AI capability exists in this project to auto-produce one).

**Phase 11 (Reporting) added no new tables** -- `ReportingService` is a pure read-only aggregation over data every earlier phase already persisted (see `docs/reporting.md`). This is deliberate, not incomplete: a new "recent actions" activity-log table would be a second, driftable copy of state every underlying table already timestamps accurately (CLAUDE.md "one source of truth").

**Billing tables** (Phase 12, spec §32/§39 -- see `docs/billing.md`):
- `plans` -- 3 seeded rows (starter/growth/agency), seeded in the migration itself so every environment (including the ephemeral PHPUnit test database) has them without a separate seeder step. `price_cents` is null for all three -- no real price exists anywhere in the spec, never invented (CLAUDE.md "no invented precision").
- `features` -- 8 seeded rows (websites/team_members/ai_credits/ai_content/geo/competitor_analysis/integrations/keyword_tracking).
- `feature_limits` -- 24 seeded rows (one per plan × feature): `limit_value` (null = unlimited) + `is_enabled`. The only table `FeatureService` reads.
- `subscriptions` -- one row per organization (unique on `organization_id`), auto-provisioned on Starter the moment an organization is created (`Organization::booted()`) and backfilled here for every organization that existed before this migration.

**Task/audit tables** (Phase 13, spec §30/§32/§35 -- see `docs/tasks.md`/`docs/security.md`):
- `tasks` -- UUID PK, `organization_id`/`website_id` (FK, cascade), nullable `opportunity_id` (FK, null-on-delete -- the only creation path today is converting an opportunity, but the column doesn't require one, see `docs/tasks.md`). `type`/`status` are the enums spec §30 lists exactly. `assigned_to`/`created_by` nullable FKs to `users`.
- `audit_logs` -- UUID PK, nullable `organization_id` (FK, null-on-delete), nullable `actor_id` (FK, null-on-delete) plus `actor_email`/`actor_role` *snapshots* (stay readable even if the user is later deleted or re-roled). `auditable_type`/`auditable_id` (no formal polymorphic relation, just matching columns), `before`/`after` JSON, `ip_address`. `created_at` only (`UPDATED_AT = null`) -- append-only, nothing in this app ever updates or deletes a row here.

Remaining tables from spec §32's ~30-table list (`recommendations`/`notifications`/...) don't exist yet -- `recommendations` specifically is still deferred alongside spec §13's AI Recommendation Engine (see `docs/opportunity-engine.md`'s scope decision): keyword tracking, competitor data, and now GEO data all exist, but keyword *volume* is still honestly `null` most of the time (no provider). Phase 13 was the last phase in the spec's own plan (master spec §40) -- what's left from here is each phase's own disclosed, environment-specific gap (a real vendor key/account/host), not an unbuilt phase.

## A Postgres + UUID gotcha (found in Phase 4, applies project-wide)

Eloquent's `hasOne(...)->latestOfMany()` always additionally aggregates
`MAX(<primary key>)` as a tiebreaker, regardless of which column you ask
it to order by. Postgres has no `MAX()` aggregate for the `uuid` type
(confirmed directly: `SELECT MAX(id) FROM crawl_runs` errors with
`function max(uuid) does not exist`), so `latestOfMany()`/`ofMany()`
cannot be used on any UUID-primary-keyed table in this project (every
table so far). Use a plain ordered query instead -- see
`Website::latestCrawlRun()` and `docs/crawler.md`.

## Conventions (binding, established in Phase 2)

Per spec §32:

- UUIDs for primary keys on anything externally referenced (organizations, invitations) -- `HasUuids` trait, not an auto-increment ID. Internal-only pivot-like tables (`organization_members`) keep a plain auto-increment ID since nothing addresses them directly.
- `created_at`/`updated_at` timestamps on every table.
- Soft deletes where a record's history matters (`organizations` -- deleting one shouldn't silently orphan historical references once websites/reports exist under it). Crawl data (`crawl_runs`/`crawled_pages`) is hard-deleted with its website instead -- it's a re-derivable snapshot from the next crawl, not a historical record that needs preserving after the website itself is gone.
- Explicit foreign keys and unique constraints -- never rely on application code alone for referential integrity (see `organization_members`'s unique-per-user-per-org constraint, enforced at the DB level, not just checked in a controller).
- A tenant (`organization_id`) column on every tenant-scoped table, and every query reaches it through a relationship (`$organization->members()`, `$user->organizations()`) rather than a bare `Model::where(...)` -- see `docs/architecture.md`'s "Multi-tenancy & authorization" section.

## Migrations

Schema changes only go through Laravel migrations (`apps/api/database/migrations/`), applied in order, never a hand-run `ALTER TABLE`. Never edit a migration that has already run in a shared environment -- add a new one.

Factories exist for `User`, `Organization`, `OrganizationMember`, `OrganizationInvitation`, `Website`, `CrawlRun`, `CrawledPage`, `SeoScore`, `SeoFinding` (spec §43).

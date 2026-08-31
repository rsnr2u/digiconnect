# Crawler

*As of: 2026-08-27 (Phase 4 -- Crawler).*

## Scope decision: static HTML only, Playwright deferred

Spec §3/§9 lists Playwright for JS-rendered pages. Phase 4 ships an
**httpx2 + BeautifulSoup/lxml crawler only** -- a deliberate, user-confirmed
scope decision, not an oversight: full browser automation is a
substantially bigger image (~700MB+ for Chromium), slower crawls, and
meaningfully more complexity than the rest of this phase. `infrastructure/
docker/intelligence.Dockerfile` still does not install Playwright/browser
dependencies.

This is a real, disclosed limitation: a page whose content is rendered
client-side (an SPA with an empty server-rendered `<body>`) will crawl
with a near-empty `word_count` and no real content, because there is
nothing else in the raw HTML to extract. Nothing hides this -- the page
is recorded honestly with whatever the static HTML actually contained,
not silently skipped or faked. Adding Playwright is a tracked follow-up,
not assumed to already exist.

## Architecture

Two services split by what each is good at, wired together by
`App\Jobs\CrawlWebsiteJob` (Laravel):

```text
WebsiteCrawlController (apps/api)
        |  POST /websites/{website}/crawl
        v
   creates a CrawlRun row (status: queued)
        |  dispatches
        v
 CrawlWebsiteJob (Horizon `crawl` queue)
        |  calls
        v
 IntelligenceClient -> POST /api/v1/crawl (apps/intelligence)
        |
        v
   crawl_website() (app/crawler/engine.py) -- stateless, no DB access
        |  returns the full CrawlResult as JSON
        v
 CrawlWebsiteJob persists crawl_runs + crawled_pages, updates website.status
```

**Laravel owns the schema; the intelligence service is stateless** (spec
§4's "Python Intelligence -> PostgreSQL" in the architecture diagram is
satisfied *through* Laravel here, not by apps/intelligence holding its
own competing model layer for the same tables -- see
`apps/intelligence/app/api/v1/crawl.py`'s docstring). This keeps the
`crawl_runs`/`crawled_pages` schema in exactly one editable place
(CLAUDE.md "one source of truth") instead of a Laravel migration and a
parallel SQLAlchemy model needing to be kept in sync by hand.

## Crawler modules (`apps/intelligence/app/crawler/`)

| Module | Responsibility |
|---|---|
| `safety.py` | SSRF guard -- resolves a URL's host and refuses anything outside the public IP range (see Security below) |
| `fetcher.py` | `SafeFetcher` -- the only thing that makes outbound HTTP calls; manual redirect handling (never `follow_redirects=True`) so every hop is re-checked by `safety.py` |
| `robots.py` | robots.txt fetch + parse (stdlib `urllib.robotparser`) -- disallow rules, `Crawl-delay`, `Sitemap:` directives |
| `sitemap.py` | Sitemap discovery, including recursing into a sitemap index, bounded (`max_sitemaps`/`max_urls`) |
| `normalize.py` | URL normalization (case, default ports, trailing slash, sorted query params, no fragment) and same-site comparison (`www.` treated as the same site) |
| `parser.py` | Extracts spec §9's per-page fields from fetched HTML via BeautifulSoup/lxml |
| `engine.py` | `crawl_website()` -- the BFS orchestration: robots/sitemap seeding, max pages/depth, crawl delay, retries, indexability |
| `schemas.py` | The one place the request/response shape is defined -- `CrawlWebsiteJob`'s field mapping must match this if a field is ever added |

## "Do not create an uncontrolled crawler" (spec §9)

Every loop has an explicit, configurable bound:

- `max_pages` / `max_depth` -- per-run, defaults in `config/crawler.php` (Laravel), hard ceilings enforced by both the Laravel request validation (`StoreWebsiteCrawlRequest`) *and* the Python request schema (`CrawlRequest`'s `Field(..., le=...)`) -- defense in depth, not just a UI limit.
- `crawl_delay_seconds` -- the larger of the request's configured delay and the site's own robots.txt `Crawl-delay`, applied between every request.
- Same-site only -- external links are recorded (for later SEO/backlink use) but never followed.
- Redirect chains capped at 5 hops (`fetcher.py`).
- Sitemap fan-out capped at 5 sitemaps / 500 URLs (`sitemap.py`).
- A transient fetch failure retries once with backoff; a permanent one (SSRF-refused, too many redirects) does not retry at all.

## Security

**SSRF protection** (spec §35's "IMPORTANT" crawler requirement) is real,
not a TODO: `App\Services\Http\SafeUrlFetcher`'s Python counterpart,
`app/crawler/safety.py`, resolves every URL's host and refuses anything
outside the public IP range (Python's `ipaddress.IPv4Address.is_global`/
`IPv6Address.is_global`, the same policy as the Laravel side's
`FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`) *before* the
request is made -- applied to the initial URL and every redirect hop,
since `SafeFetcher` never auto-follows redirects. **Verified against a
real internal Docker hostname during Phase 4** (`http://backend:8000`
was correctly refused with "resolves to a non-public address"), not just
asserted by a mocked unit test -- see `docs/security.md`.

Both `SafeUrlFetcher` (Laravel, website verification) and
`SafeFetcher`/`safety.py` (Python, crawler) implement the same policy
independently in their own language, because each makes its own outbound
requests. Any future feature that fetches a user-supplied URL should
reuse one of these rather than adding a third bespoke implementation.

## Crawl status & the website lifecycle

A `CrawlRun` has its own status (`queued`/`running`/`completed`/`failed`)
-- that is spec §40 Phase 4's "crawl status" requirement. `Website.status`
only reflects `Crawling` transiently while a run is active, then returns
to `Verified` once it finishes (success or failure) -- **not** `Analyzing`,
because nothing analyzes a crawl's results yet (Phase 5's SEO engine).
Auto-advancing to `Analyzing` here would be a status that never resolves
to anything, since no consumer exists yet to move it to `Ready`
(CLAUDE.md: a displayed value must state its own nature, not an
intended-but-unbuilt one). See `docs/database.md`.

## Background job (spec §31)

`App\Jobs\CrawlWebsiteJob` runs on a dedicated `crawl` Horizon queue/
supervisor (`config/horizon.php`), separate from the default 60s-timeout
supervisor -- a real multi-page crawl can legitimately run for minutes.

- **Retries**: `$tries = 2`, `backoff() = [30]`. A `CrawlRequestFailedException`
  (the intelligence service unreachable/erroring) is deliberately **not**
  caught in `handle()` -- letting it propagate is what makes Laravel's
  queue retry apply. Only once retries are exhausted does `failed()` mark
  the run `Failed` with a reason and reset the website's status.
- **Idempotency**: `handle()` deletes this run's previously-persisted
  pages before writing new ones, so a retried (or manually replayed)
  attempt never duplicates rows.
- **Timeout**: `$timeout = 900` on the job itself, matching the
  supervisor's timeout -- belt-and-suspenders.

## A Postgres + UUID gotcha found here

`Website::latestCrawlRun()` is a plain `crawlRuns()->latest('created_at')
->first()` query, **not** Eloquent's `hasOne(...)->latestOfMany()`.
`latestOfMany()` always additionally aggregates `MAX(<primary key>)` as a
tiebreaker regardless of which column you ask it to order by, and
Postgres has no `MAX()` aggregate for the `uuid` type (confirmed directly
against Postgres: `SELECT MAX(id) FROM crawl_runs` errors with `function
max(uuid) does not exist`). Avoid `latestOfMany()`/`ofMany()` for any
UUID-primary-keyed table in this project for the same reason.

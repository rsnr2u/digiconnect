# Keyword Module & Competitor Module

*As of: 2026-08-27 (Phase 8 -- Keyword + Competitor Engine).*

## Keyword Module (spec §19)

Pure Laravel CRUD -- no Python/AI involvement, since tracking a keyword's
metadata doesn't need computation. `keywords` stores every field spec
§19 lists (keyword, search intent, country, language, location,
target URL) plus `group` (`App\Enums\KeywordGroup`, spec's exact list:
Primary/Secondary/Branded/Local/Commercial/Informational/Transactional).

### Volume and difficulty are never fabricated

Spec §19: "Do not claim search volume or difficulty unless supplied by
a legitimate data provider." This is enforced, not just documented:
`StoreKeywordRequest`/`UpdateKeywordRequest` require a non-empty
`data_source` string whenever `volume` or `difficulty` is set
(`Rule::requiredIf`) -- a number can never be saved without stating
where it came from. Today that source is always a human ("I checked
Google Keyword Planner myself"), since no automated provider is wired
up -- see "Known limitation" below.

### Current/previous rank is an append-only history, not a mutable field

`keyword_rankings` is append-only (no `updated_at`, same shape as
`content_versions`/`ai_runs`) -- "current rank" and "previous rank"
(spec §19) are the latest two rows for a keyword, derived by
`Keyword::latestRanking()`/`previousRanking()`, never overwritten
in place. Manual entry only: `POST .../keywords/{keyword}/rankings`
requires a `source` string (e.g. "manual", "Search Console export") and
an optional `rank`/`url_ranking`/`serp_features`.

**Known limitation: no automated rank checking.** Spec §31 names
`AnalyzeKeywordsJob` as an example background job, and a full product
would check rankings automatically. That needs a real, ToS-compliant
SERP data provider (SerpApi, DataForSEO, or Google Search Console once
Phase 10's Google OAuth integration exists) -- none is configured in
this environment, and building a Google-results scraper would violate
the same "do not build the system around bypassing provider
protections or violating terms of service" principle spec §21 states
for GEO (the ethic generalizes). Rather than fabricate a rank or fake
an integration that can't be verified, Phase 8 ships the full data
model and manual-entry UI; automated checking is a real extension point
(a scheduled job could call a `RankTrackingProvider`-shaped adapter,
mirroring `docs/ai-architecture.md`'s `AIProvider` pattern) for whoever
wires up a real provider key later -- not built now because it can't be
verified here (CLAUDE.md "never claim an integration works without
actually testing it").

**Known perf note**: `KeywordResource` calls `latestRanking()`/
`previousRanking()` per keyword in a list response (2 extra queries per
row) -- acceptable for the list sizes a single website's keyword set
realistically has today; revisit with a single aggregated query
(window function or a `ai_runs`-style precomputed snapshot) if this
becomes a real bottleneck at scale.

## Competitor Module (spec §20)

**Manual entry only** -- spec's own wording ("Allow users to add
competitors manually. Later support discovery.") explicitly permits
deferring automated competitor discovery; not built in Phase 8.

### Reuses the existing crawler, no new crawling code

```text
CompetitorController::analyze (throttled 6/min, Manager+)
        |  422 if the tenant's own website has never been crawled --
        |  nothing to compare against yet
        v
CrawlCompetitorJob (Horizon `crawl` queue)
        |  calls the SAME stateless IntelligenceClient::crawl() the
        |  tenant's own CrawlWebsiteJob uses -- same SSRF protection,
        |  same robots.txt compliance, same Python endpoint. Capped at
        |  15 pages / depth 2 (competitive analysis, not a full audit
        |  of someone else's site) with its own 1s crawl delay.
        v
persists `competitor_pages` (a trimmed CrawledPage shape: title,
meta_description, headings, structured_data, word_count -- only what
the gap engine actually compares)
        |  dispatches
        v
DiscoverCompetitorGapsJob (Horizon `crawl` queue)
        |  reads the tenant's own latest crawl_run pages +
        |  this competitor's just-crawled pages
        v
IntelligenceClient::generateCompetitorGapReport()
        -> POST /api/v1/competitors/gap-report (apps/intelligence, stateless)
        -> app/competitors/engine.py's generate_gap_report()
        |  returns opportunities (reuses Opportunity, spec §12's
        |  `competitor_gap` type -- defined since Phase 6, undetected
        |  until now)
        v
persists `opportunities` rows, idempotent per (crawl_run_id,
competitor_id) -- re-analyzing one competitor never duplicates its own
gaps and never touches another competitor's (added `opportunities.
competitor_id`, nullable, specifically for this)
```

A failure anywhere in this chain never touches `websites.status` --
same "bonus layer" reasoning as opportunity/internal-link discovery.

### 2 of spec §20's 9 analysis dimensions, honestly

Spec §20 asks to analyze: "keywords, pages, content topics, title/meta
patterns, service coverage, content gaps, internal linking, schema,
visibility, authority signals." Phase 8 ships two real, evidenced
detectors (`app/competitors/engine.py`):

| Detector | Evidenced by |
|---|---|
| `TopicGapDetector` (covers content topics + service coverage + content gaps) | A substantial (>=100 word) competitor page whose title/heading terms barely overlap with anything on the tenant's own crawled pages. Priority is boosted to `high` when the gap's terms match one of the website's own declared `main_services` (spec §7) -- a competitor visibly covering a service the business claims to offer is a sharper, more urgent gap. |
| `SchemaGapDetector` | schema.org `@type` values present on the competitor's pages, absent from every one of the tenant's own crawled pages. |

The other 7 -- keywords (needs volume/ranking comparison, and Phase
8's own keyword volume is honestly `null` most of the time, see above),
pages (a page-count comparison alone isn't a real "gap" without more
signal), title/meta patterns (would need a much larger competitor
sample to say anything statistically meaningful), internal linking
authority (needs a real link-graph/backlink index, not an on-page
crawl), visibility/authority signals (domain-authority-style metrics
need a paid third-party index this project doesn't integrate) -- are
deliberately not built rather than approximated with an invented score
(CLAUDE.md "no invented precision").

## Database (spec §32)

`keywords`, `keyword_rankings`, `competitors`, `competitor_pages` --
see `docs/database.md` for the full field-by-field breakdown.
`opportunities.competitor_id` (nullable FK) was added specifically to
make per-competitor gap re-analysis idempotent.

## A real Eloquent gotcha found while building this

**A DB column default is not reflected onto the in-memory model
after `create()`.** `Keyword`/`Competitor` both have a `status` column
with a migration-level `->default('active')`. Confirmed directly:
`$model->status` was `null` immediately after
`$relation->create([...without 'status'...])` -- Postgres applied the
default at the row level, but Eloquent never re-read it back into the
in-memory object, so a `Resource` calling `$this->status->value` right
after `create()` crashed. Every `store()` action in this project now
sets status-like columns explicitly in the `create()` array (the
pattern Phase 7's `ContentBriefController`/`ContentDocumentController`
already used) rather than relying on the DB default alone -- a DB
default is a safety net for direct SQL, not a substitute for the
application setting the value it actually means.

**A bound Carbon value loses microsecond precision unless the column
explicitly declares it and the query explicitly formats it.** Two
`keyword_rankings` logged within the same second compared as equal
until both: (1) the migration declared `timestamp('checked_at', 6)`
(microsecond precision -- the unqualified default truncates to whole
seconds on this stack), and (2) `KeywordRanking::$dateFormat` was
overridden to `'Y-m-d H:i:s.u'` (Eloquent writes date-cast attributes
using the connection's default date format regardless of the column's
own precision), and (3) `Keyword::previousRanking()`'s `where('checked_at',
'<', ...)` comparison explicitly formatted the bound Carbon value with
`->format('Y-m-d H:i:s.u')` (a bound `DateTimeInterface` value is
otherwise formatted via the query grammar's own default too, not the
model's `$dateFormat`). All three were required together -- confirmed
by testing each one in isolation against the real Postgres connection,
not assumed. Worth remembering for any future append-only, same-second-
ordering-sensitive table.

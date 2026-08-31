# Opportunity Engine

*As of: 2026-08-28 (Phase 9 -- GEO/AEO). Originally written for Phase 6 -- the "4 of 10 opportunity types" section below is superseded, see the note at the end of that section.*

## Scope decision: the Opportunity Engine, not the AI Recommendation Engine

Spec §40 names Phase 6 "Opportunity + recommendation engine", but §12
(SEO Opportunity Engine) and §13 (AI Recommendation Engine) are two
genuinely different pieces of work:

- **§12's Opportunity Engine** is deterministic, rule-based discovery
  from data this product already has (crawled pages + SEO findings +
  the website's own declared profile). Fully buildable now.
- **§13's AI Recommendation Engine** explicitly requires "Keyword data",
  "Competitor data", and "GEO data" as input, plus an AI Gateway to
  actually call an LLM -- none of which exist yet (keyword/competitor
  tracking is Phase 8, GEO/AEO runs are Phase 9, the AI Gateway is
  Phase 7). Building a hollow version of it now -- either fabricating
  the missing inputs or calling an LLM with most of its intended context
  missing -- would violate CLAUDE.md's "never fabricate" rules and
  spec §13's own "Do not allow the AI to invent factual business
  information."

Phase 6 ships §12 in full and explicitly defers §13 to whichever later
phase actually has the inputs it needs (likely folded into Phase 7-9 as
each dependency lands, or its own dedicated pass once all three exist).
This mirrors Phase 5's "5 of 11 subscores" honesty pattern -- ship what's
real, name what isn't rather than faking it.

## Architecture

Same "stateless Python, Laravel owns the schema" shape as the crawler
and SEO engine, chained one step further:

```text
AnalyzeWebsiteJob (apps/api) -- on success
        |  dispatches
        v
DiscoverOpportunitiesJob (Horizon `crawl` queue)
        |  reads this run's already-persisted seo_findings + crawled_pages
        |  calls
        v
IntelligenceClient::discoverOpportunities() -> POST /api/v1/opportunities
        |
        v
   discover_opportunities() (app/opportunities/engine.py) -- stateless
        |  returns opportunities (spec §12's exact field shape)
        v
DiscoverOpportunitiesJob persists `opportunities` rows
```

**A failure here never changes `websites.status`** -- unlike the
crawl→analyze chain, opportunities are a derived bonus layer on top of
an already-successful analysis. If discovery fails, the website
correctly stays `Ready` (the analysis genuinely succeeded); the failure
is logged (`Log::warning('opportunity_discovery_failed', ...)`) rather
than silently lost or misrepresented as an analysis failure.

## 4 of 10 opportunity types, honestly

Spec §12 lists 10 opportunity types. Phase 6 ships detectors for the 4
that are honestly evidenced by data this product already has:

| Type | Detector | Evidenced by |
|---|---|---|
| Weak Page | `WeakPageDetector` | Accumulated `seo_findings` score_impact per page (Phase 5) |
| Internal Link Opportunity | `InternalLinkOpportunityDetector` | LinkAnalyzer's orphan-page findings (Phase 5) |
| Schema Opportunity | `SchemaOpportunityDetector` | SchemaAnalyzer's missing-structured-data findings (Phase 5) |
| Local SEO Opportunity | `LocalSeoOpportunityDetector` | The website's own declared `business_type` (Phase 3) + crawled structured data |

The other 6 -- Missing Page, Keyword Gap, Topic Gap, Content Gap,
Competitor Gap, AI Visibility Gap -- all need comparison data (keyword
volumes, competitor pages, GEO/AEO run results) that doesn't exist until
Phase 8/9. `App\Enums\OpportunityType` already defines all 10 values so
the `opportunities.type` column never needs a breaking migration when
those detectors are added later -- they just don't fire yet.

**Superseded by Phase 8/9**: Competitor Gap shipped in Phase 8
(`docs/keyword-competitor-engine.md`); AI Visibility Gap ships in Phase 9
via `AeoOpportunityDetector` (FAQ/entity-coverage gaps, spec §22 -- see
`docs/geo-aeo-engine.md`), and `LocalSeoOpportunityDetector` gained
NAP-completeness and local-landing-page checks in the same phase. 6 of
10 types are now honestly detected; Missing Page/Keyword Gap/Topic
Gap/Content Gap still need data (a real SERP/rank-comparison provider,
mainly) this project doesn't have.

Each detector is deterministic and isolated (one throwing never takes
the others down, same pattern as Phase 5's analyzers) -- see
`app/opportunities/detectors/base.py`.

## Data model (spec §12)

`Opportunity` maps spec §12's field list exactly: `type`, `title`,
`description`, `evidence` (JSON array -- concrete findings/URLs, never a
vague claim), `priority` (Critical/High/Medium/Low, matching spec §12's
own scale exactly), `impact`/`difficulty`/`estimated_effort` (documented
assumptions -- spec names the fields but not their values, see each
enum's own docblock), `status` (also a documented assumption: Open ->
InProgress -> Resolved/Dismissed), plus `website_id`/`crawl_run_id`/
`crawled_page_id`/`created_at` for the ID/Website/Created-at part of the
spec's list.

**Known limitation**: opportunities are recomputed fresh per crawl_run
(idempotent delete-then-insert, same as findings/scores) -- a user-set
`status` (e.g. marking one Resolved) does not carry over to the next
crawl's freshly-discovered opportunities, since they're a new set of
rows tied to a new `crawl_run_id`. Proper cross-run dedup/merge (e.g.
matching by type + page + a stable evidence hash) is real, valuable
future work, not attempted in Phase 6 -- documented here rather than
silently shipped as if opportunity tracking persisted across crawls.

## API

`GET .../opportunities` lists the latest crawl run's opportunities
(search/type/status filters, priority-ordered critical-first, same
shape as `.../findings`). `PATCH .../opportunities/{opportunity}`
updates `status` (Manager+, same threshold as editing the website
itself). There is **no manual "discover" trigger** -- discovery only
happens as part of the crawl→analyze→opportunities chain; re-running
analysis (`POST .../analyze`) is what re-triggers it.

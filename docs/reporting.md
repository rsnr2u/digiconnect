# Reporting

*As of: 2026-08-28 (Phase 11 -- Reporting).*

## What this phase is (and isn't)

spec §26 "Reporting" asks for three views: **Website Overview** (spec
§26/§28), **SEO Report**, and **AI Visibility Report**. Every number
those views need was already computed by an earlier phase -- Growth
Score/subscores (Phase 5), opportunities (Phase 6), keyword tracking
(Phase 8), GEO metrics (Phase 9), CMS pushes (Phase 10). Phase 11 adds
**no new analysis engine and no new Python endpoint** -- `ReportingService`
(Laravel) is a pure read-only aggregation layer over data that already
exists, matching spec §41's "prefer simple architecture over unnecessary
abstraction." See `App\Services\Reporting\ReportingService`'s own
docblock for the full reasoning.

PDF export and scheduled email reports are spec §26's own "later" --
explicitly deferred by the spec's wording, not an oversight here.

## Scoping: latest crawl run only

Findings/opportunities/internal-links in every report are scoped to the
website's *latest* crawl run -- the exact same convention
`OpportunityController`/`SeoFindingController` already use (see
`docs/api.md`). A report describes current state, not accumulated
history across every past crawl.

## Website Overview (spec §26/§28)

`GET /websites/{website}/reports/overview` returns:

- `growth_score`/`score_version`/`subscores` -- straight from the
  latest `seo_scores` row (Phase 5).
- `opportunities_by_priority` -- counts of *open* opportunities from the
  latest crawl, by priority (critical/high/medium/low). Resolved/
  dismissed/in-progress opportunities don't count -- this rollup answers
  "what's still actionable," not "how many were ever found."
- `top_opportunities` -- the 5 highest-priority open opportunities.
- `keyword_visibility` -- `keywords_tracked`/`keywords_with_ranking`/
  `average_rank`, computed from real `keyword_rankings` data (Phase 8).
  Never a fabricated "visibility score" formula the spec doesn't define.
- `organic_traffic` -- **honestly unavailable**. spec §28's "Organic
  clicks / Impressions / Average position" are Google Search Console
  metrics; Google integrations (spec §24) aren't built. `available:
  false` with a `reason` string naming exactly why, never a
  zero/placeholder value standing in for a real one (CLAUDE.md "never
  fabricate SEO metrics").
- `geo_metrics` -- the full `GeoMetricsService::compute()` output (Phase
  9, same shape `GET .../geo` already returns), so "AI visibility" in
  the overview is the same real number everywhere it appears.
- `recent_actions` -- see below.

### Recent Actions: computed on read, not a new table

spec §28's example shows "Homepage optimized / FAQ added / New service
page created." Rather than a new activity-log table (a second copy of
state that could drift from the real source, CLAUDE.md "one source of
truth"), `ReportingService::recentActions()` merges already-timestamped
real events on read: published content documents, resolved
opportunities, accepted internal-link suggestions, and successful CMS
pushes (Phase 10) -- sorted newest-first, capped at 10. Every entry is a
real, already-persisted state change; nothing is synthesized for
display.

## SEO Report (spec §26)

`GET /websites/{website}/reports/seo` returns:

- `findings_by_category` -- every `SeoFinding` category (technical,
  metadata, content, headings, links, images, schema, aeo, local_seo --
  a superset of spec §26's example bullets, since this project already
  tracks more categories than the spec's illustrative list) broken down
  by severity, from the latest crawl.
- `internal_links` -- open/accepted/dismissed counts (Phase 7's
  Internal Linking Engine).
- `keyword_findings` -- keywords tracked/without-ranking, plus a count
  of `keyword_gap` opportunities (still 0 in practice -- that detector
  needs SERP/rank-comparison data this project doesn't have, a known
  limitation carried over from Phase 8/9, not new here).
- `competitor_gaps` -- `competitor_gap` opportunity counts by status,
  plus how many competitors have actually been analyzed.

**Presented as a table, not a chart**: 9 finding categories exceeds the
point where more chart color genuinely helps distinguish them (see the
`dataviz` skill's own "more than ~7 classes → a table" guidance) -- exact
counts in a table are more honest here than forcing a 9-series chart.

## AI Visibility Report (spec §26)

`GET /websites/{website}/reports/ai-visibility` returns:

- `metrics` -- the same `GeoMetricsService::compute()` output as the
  overview report and `GET .../geo`.
- `mentions`/`citations` -- totals plus the 10 most recent of each,
  built from `geo_runs`/`geo_mentions`/`geo_citations` (Phase 9).
- `visibility_trend` -- every active query's successful runs,
  chronological, each `{occurred_at, query, mentioned,
  visibility_result}`.
- `query_performance` -- per active `geo_queries` row: run count,
  mention rate, latest visibility result.

**The trend is a status-dot strip, not a line chart**: a mentioned/
not-mentioned outcome per run is fundamentally a binary status sequence,
not a magnitude -- forcing it onto a 0/1 line chart would misrepresent
sparse data as a continuous trend. A row of status-colored dots (filled
= mentioned, hollow = not) with a hover tooltip and a plain-language
summary line is the more honest form for this specific data shape
(`dataviz` skill: "is it even a chart?" — here, no).

## API (spec §33)

```text
GET /api/v1/websites/{website}/reports/overview       session, member
GET /api/v1/websites/{website}/reports/seo             session, member
GET /api/v1/websites/{website}/reports/ai-visibility   session, member
```

All three are read-only, same `view` policy threshold as `/analysis`,
`/findings`, `/opportunities` -- viewing a report isn't a management
action.

## Frontend

- `WebsiteOverviewCard` -- sits at the top of the existing per-website
  dashboard page (which already renders the detailed drill-down tables
  from every earlier phase) and links to the full reports page.
- `/dashboard/websites/{id}/reports` -- the full three-report view
  (overview + SEO + AI visibility), linked from the website's own page.
- `/dashboard/reports` -- a website picker into each site's reports
  page, the same pattern Phase 10's `/dashboard/integrations` uses
  (CMS connections are also inherently per-website).

## Verified live

`ReportingService`'s three methods were run directly (via `tinker`)
against a real website in this dev environment with genuine crawl/
analysis/GEO history accumulated from earlier phases' own live
verification (`example.com`, `growth_score` 73) -- not synthetic
fixtures. All three reports returned internally consistent, real
numbers (2 high + 6 medium open opportunities, 1 real GEO query's
performance, organic traffic correctly still unavailable). Phase 11
introduces no new outbound HTTP/AI calls of its own -- it is pure
computation over already-persisted Postgres data -- so the full
PHPUnit suite running against the real Postgres test database is the
proportionate verification bar here, unlike phases that add a new
external I/O path.

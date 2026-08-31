# SEO Analysis Engine

*As of: 2026-08-28 (Phase 9 -- GEO/AEO). Originally written for Phase 5; the "5 of 11 subscores" section below is superseded by Phase 9 -- see the note at the end of that section.*

## Architecture

Same "stateless Python, Laravel owns the schema" shape as the crawler
(`docs/crawler.md`), and a successful crawl chains straight into it:

```text
CrawlWebsiteJob (apps/api) -- on success
        |  dispatches
        v
AnalyzeWebsiteJob (Horizon `crawl` queue)
        |  reads this run's already-persisted crawled_pages
        |  calls
        v
IntelligenceClient::analyze() -> POST /api/v1/analyze (apps/intelligence)
        |
        v
   analyze_website() (app/seo/engine.py) -- stateless, no DB access
        |  returns findings + a DIGICONNECT Growth Score
        v
AnalyzeWebsiteJob persists seo_findings + seo_scores, website.status -> Ready
```

apps/intelligence never re-fetches or re-parses HTML here -- it receives
the *already-extracted* structured data from `crawled_pages`
(`app/seo/schemas.py`'s `PageInput`, matching
`App\Http\Resources\CrawledPageResource`). Analysis is pure computation
over that data.

## Independent analyzers (spec §10)

```text
SEOAnalyzer (app/seo/engine.py)
    |
    +-- TechnicalAnalyzer   (broken/slow pages, indexability, canonical mismatches)
    +-- MetadataAnalyzer    (title/meta description: missing, length, duplicates)
    +-- ContentAnalyzer     (thin content)
    +-- HeadingAnalyzer     (missing/multiple H1, heading level skips)
    +-- LinkAnalyzer        (broken internal links, orphan pages)
    +-- ImageAnalyzer       (missing alt text)
    +-- SchemaAnalyzer      (missing/malformed structured data)
```

Each analyzer sees the **whole crawled site**, not one page at a time --
several real checks are inherently cross-page (duplicate titles, orphan
pages) and a page-at-a-time analyzer couldn't find those. `engine.py`
isolates every analyzer in a `try`/`except`: one throwing never takes the
others down, logged and skipped instead (a bug in one check shouldn't
blank out the whole report).

### Scope decision: 7 analyzers, not 10

Spec §10's diagram also names `IndexabilityAnalyzer`, `MobileAnalyzer`,
and `PerformanceAnalyzer`. Phase 5 deliberately does not build these as
separate classes:

- **Indexability** is folded into `TechnicalAnalyzer` -- it's already a
  field on every crawled page (`is_indexable`, computed by the crawler),
  not a new capability that needs its own analyzer.
- **Mobile**: a real mobile analysis needs device-viewport rendering,
  which the crawler doesn't do (Phase 4's own scope decision: static
  HTML only, no Playwright -- see `docs/crawler.md`). Building a "Mobile"
  analyzer with no actual mobile data behind it would be exactly the kind
  of fabricated metric CLAUDE.md rules out.
- **Performance**: a real performance analyzer needs Core Web
  Vitals/Lighthouse-grade measurement, which this crawler does not
  collect. The one real, measured timing value that does exist
  (`response_time_ms`, a single fetch's wall-clock time) is folded into
  `TechnicalAnalyzer` as a "slow response" check instead of being
  inflated into a full "Performance" subsystem it doesn't back up.

## The DIGICONNECT Growth Score (spec §11)

"Do NOT pretend these scores are official Google metrics... Score
calculation must be deterministic and versioned."

- **Deterministic**: `app/seo/scoring.py:compute_score()` is a pure
  function of the findings list -- no randomness, no external calls,
  same input always produces the same output (covered by
  `test_score_computation_is_deterministic`).
- **Versioned**: every score carries `score_version` (currently `"1.0"`)
  in the `seo_scores` row. A future change to the point-deduction rules
  bumps this constant -- a historically-stored score is never silently
  reinterpreted under new rules; it stays tagged with the version that
  actually produced it.

### 5 of 11 subscores, honestly

Spec §11 names 11 subscores. Phase 5 only has real data behind 5 of them:

| Subscore | Fed by | Available in Phase 5? |
|---|---|---|
| Technical SEO | TechnicalAnalyzer | Yes |
| On-Page SEO | MetadataAnalyzer + HeadingAnalyzer | Yes |
| Content | ContentAnalyzer + ImageAnalyzer | Yes |
| Internal Linking | LinkAnalyzer | Yes |
| Schema | SchemaAnalyzer | Yes |
| Local SEO | -- (needs Local SEO data, no phase yet) | No |
| Authority | -- (needs backlink/competitor data, Phase 8) | No |
| Keyword Coverage | -- (needs keyword tracking, Phase 8) | No |
| AEO | -- (needs AEO runs, Phase 9) | No |
| GEO | -- (needs GEO runs, Phase 9) | No |
| AI Visibility | -- (needs GEO/AEO data, Phase 9) | No |

The 6 not-yet-available subscores are returned as `{"value": null,
"available": false}`, **not** a fabricated `0`. A `0` would read as "this
website scored zero on Authority" -- a real claim about data this phase
never measured. `growth_score` is the mean of only the *available*
subscores, so a website isn't unfairly penalized for capabilities that
simply don't exist yet (CLAUDE.md "no invented precision" / "a displayed
value states its own nature"). The frontend (`WebsiteScoreCard`) renders
unavailable subscores as "Not yet available" text, never a blank or a
zero that could be misread as measured.

**Superseded by Phase 9** (spec §21/§22/§23, see `docs/geo-aeo-engine.md`):
`SCORE_VERSION` bumped to `"1.1"` -- `local_seo` and `aeo` are now real,
computed subscores (`LocalSeoAnalyzer`/`AeoAnalyzer`), and `geo`/
`ai_visibility` are filled in by `App\Jobs\AnalyzeWebsiteJob` itself
(Laravel, not Python) once a website has actually run a GEO query --
7 of 11 subscores are now honestly available in the common case, 9 once
GEO data exists. Only `authority`/`keyword_coverage` remain unavailable
-- still no backlink/domain-authority index or non-null keyword *volume*
data to compute them from.

A crawl that completes with **zero pages** (e.g. the entire site is
robots.txt-disallowed) gets `score_version: "none"`, `growth_score:
null`, and no findings -- `AnalyzeWebsiteJob` never even calls the
intelligence service in that case (verified: `Http::assertNothingSent()`
in `AnalyzeWebsiteJobTest`). A "perfect" score computed from zero
findings over zero pages would be true only in the vacuous sense that
nothing was checked -- exactly the kind of misleading-though-technically-
correct number CLAUDE.md's scoring rules exist to prevent.

## `AnalyzePageJob`: not built in Phase 5

Spec §31's background job list also names `AnalyzePageJob` alongside
`AnalyzeWebsiteJob`. Phase 5 only implements the latter -- every analyzer
needs the whole-site view for its cross-page checks (duplicate titles,
orphan pages), and one HTTP call analyzing all pages at once is both
simpler and cheaper than N page-level round trips to the intelligence
service. Revisit `AnalyzePageJob` if a later phase needs to re-check a
single page without a full site re-analysis (e.g. a live "recheck this
page" button after a content edit).

## Website lifecycle: Analyzing/Ready finally become real

`App\Enums\WebsiteStatus`'s `Analyzing`/`Ready` states existed since
Phase 3 but were never actually set until now:

```text
Verified --[crawl starts]--> Crawling --[crawl succeeds]-->
Analyzing --[analysis succeeds]--> Ready
```

Any failure along the way -- crawl or analysis -- falls back to
`Verified`, the last state that's still actually true, rather than
getting stuck on a transient state (`Crawling`/`Analyzing` forever) or
advancing to `Ready` without a real score behind it.

## A real cross-language JSON bug found and fixed here

Python's `PageInput` types `headings`/`open_graph` as `dict[str, ...]`.
PHP's `json_encode()` cannot distinguish an empty associative array from
an empty list -- an unguarded `$page->open_graph ?? []` serializes as a
JSON **array** (`[]`), and Pydantic rejects that for a dict-typed field
("Input should be a valid dictionary"). Found via a real crawl of
`example.com` (a page with no Open Graph tags), not caught by any unit
test that happened to always populate those fields -- fixed by casting to
`(object)` in `AnalyzeWebsiteJob` before sending, with a regression test
(`test_sends_empty_dict_shaped_fields_as_json_objects_not_arrays`) that
inspects the actual outgoing JSON body rather than trusting a mock.

# GEO, AEO & Local SEO

*As of: 2026-08-28 (Phase 9 -- GEO/AEO).*

## GEO -- Generative Engine Optimization (spec §21)

### Architecture

Reuses the exact same AI Gateway built in Phase 7 (`docs/ai-architecture.md`)
-- no new AI client, no new vendor SDK:

```text
GeoQuery (apps/api, manual entry, like Phase 8's keywords/competitors)
        |
POST .../geo/run (Manager+, throttled 6/min)
        |  dispatches one RunGeoQueryJob per active query
        v
RunGeoQueryJob (Horizon `ai` queue -- same cost-isolated queue as
        |       content generation, spec §38)
        |  calls
        v
AiGatewayClient::runGeoQuery() -> POST /api/v1/geo/query (apps/intelligence)
        |
        v
   run_geo_query() (app/geo/engine.py)
        |
        +-- GeoQueryAgent.ask() -- a REAL AI call: sends the monitored
        |     query directly to the configured provider (OpenAI-compatible/
        |     Anthropic/dev-only Echo), gets back the model's own raw,
        |     natural-language answer. No JSON schema requested -- see
        |     "Why the GEO Agent is different" below.
        |
        +-- app.geo.analysis -- deterministic parsing of that raw answer:
              business mention (word-boundary name/domain match),
              competitor mentions, cited domains/URLs, confidence,
              visibility_result. NEVER another AI call.
        v
RunGeoQueryJob persists geo_runs + geo_mentions + geo_citations,
records ai_runs/ai_usage (1 credit = 1 query run, same as content gen)
```

### Why the GEO Agent is different from every other agent in this project

Every other agent (`ContentAgent`) asks the model for a JSON-schema-
validated structured response. `GeoQueryAgent` (`apps/intelligence/app/geo/agent.py`)
deliberately does **not**:

- The entire point of a monitored query is to observe the model's own
  natural, unprompted answer -- exactly what a real end user asking an
  AI assistant would see (spec §21: "Use official APIs or permitted data
  sources... ask the model the query themselves via the API" is the
  sanctioned mechanism this project uses). Asking the model to also
  self-report whether it mentioned a business would change how it
  answers and make the measurement unreliable.
- It does **not** use the shared `SYSTEM_PREAMBLE` (`app.ai.security`)
  either -- that preamble announces "you are a specialized agent inside
  DIGICONNECT," which would visibly tell the model it's being evaluated.
- The query text itself is **not** wrapped in `wrap_untrusted` delimiters
  -- unlike a business-profile field or free-text "additional
  instructions" (incidental context an agent reasons *around*), the
  query *is* the task specification here, exactly like `ContentAgent`'s
  `primary_keyword` (also embedded directly, unwrapped). It's supplied by
  an authenticated Manager+ user of the tenant's own organization, and
  its only effect is producing an answer stored and displayed back to
  that same organization -- no cross-tenant blast radius, and the answer
  is never executed or treated as an instruction, only pattern-matched.

### Deterministic analysis, not another AI call

`app/geo/analysis.py` extracts everything from the raw answer text with
plain regex/word-boundary matching -- no LLM call, cheap, reliable,
testable without a live provider key (same reasoning as
`app.content.seo_check.compute_seo_check`):

- **Business mention**: exact name match (confidence `1.0`) or bare-
  domain-only match (confidence `0.7`); neither -> not mentioned
  (confidence `0.0`). Word-boundary matching so "Acme" doesn't falsely
  match inside "AcmeCorpConsulting".
- **Competitor mentions**: same word-boundary match against each
  declared `Competitor` row's name/domain (Phase 8), plus a short excerpt
  around the match.
- **Citations**: every `https://...` URL and bare `domain.tld` mention in
  the answer, deduplicated by domain.
- **`visibility_result`**: `mentioned` if the business was named,
  `cited` if not named but its own domain was cited, else `not_mentioned`.

### GEO Metrics (spec §21): computed in Laravel, not Python

`App\Services\Geo\GeoMetricsService` computes AI Visibility Score /
Mention Rate / Citation Rate / Competitor Share / Topic Visibility --
deterministic and versioned (`METRICS_VERSION`), like every other score
in this project, but it lives in **Laravel**, not apps/intelligence. This
is the one deliberate exception to the "Python computes scores" pattern
used for the DIGICONNECT Growth Score (`docs/seo-engine.md`): the
historical `geo_runs` data these metrics need only exists in this
Postgres database, which the stateless Python service has no access to
(same "stateless Python, Laravel owns the schema" split used everywhere
else). Round-tripping months of GEO history through an HTTP call just so
Python could re-derive what Laravel already has would be needless
complexity (spec §41 "prefer simple architecture").

- **AI Visibility Score** = `mention_rate * 0.6 + citation_rate * 0.4`
  (documented assumption -- spec names the metric, not its exact formula;
  weighted toward mentions since a direct mention is a stronger signal
  than merely being cited alongside other sources).
- **Mention Rate / Citation Rate** = percentage of active queries' *latest
  successful run* that mentioned the business / cited its own domain --
  "current visibility," not full history, same "latest reading" 
  semantics as `Keyword::latestRanking()` (`docs/keyword-competitor-engine.md`).
- **Competitor Share** = per-competitor percentage of queries that
  mentioned them.
- **Topic Visibility** = mention rate grouped by each `geo_queries.topic`
  (a free-text label a user optionally sets when tracking a query;
  ungrouped queries fall under "Uncategorized" -- a documented
  assumption, since spec doesn't define "topic" structurally).
- **Honesty**: every metric is `null` (not `0`) until at least one
  monitored query has actually run -- `queries_run: 0` is the signal, not
  a fabricated zero score.

### Wired into the DIGICONNECT Growth Score (spec §11)

`App\Jobs\AnalyzeWebsiteJob` calls `GeoMetricsService` after receiving
apps/intelligence's `/analyze` response and overwrites the `geo`/
`ai_visibility` subscores (still `available: false`/`null` from Python,
which has no access to this data) whenever real GEO run data exists --
`geo` <- AI Visibility Score, `ai_visibility` <- Mention Rate (a
documented split: "GEO" is the composite health score, "AI Visibility"
is the purest single "were we mentioned" signal). `growth_score` is then
recomputed as the mean of the now-larger available set. When no GEO data
exists yet, both subscores and `growth_score` pass through **completely
unchanged** from Python's own response -- enrichment is additive, never
a behavior change for a website that hasn't used GEO yet.

## AEO -- Answer Engine Optimization (spec §22)

A **deterministic Python analyzer**, like Phase 5's SEO analyzers --
explicitly NOT an LLM agent, per the task's own instruction: no data
exists yet that would justify an AI call here, and detecting an existing
heading/schema shape needs pattern matching, not generation.

Two places, mirroring the existing Schema pattern (`SchemaAnalyzer` for
scoring + `SchemaOpportunityDetector` for actionable opportunities):

- **`AeoAnalyzer`** (`apps/intelligence/app/seo/analyzers/aeo.py`) --
  registered in the SEO engine's `_ANALYZERS` list, feeds `seo_findings`
  (category `aeo`) and the previously-null `aeo` score subscore. Flags
  (a) a page with question-shaped heading(s) (`is_question_heading()`:
  ends in `?`, or starts with what/why/how/when/where/who/which/can/
  is/are/does/do/will/should) but no FAQPage/QAPage/HowTo schema, and
  (b) a site-wide finding when NO page has any question content or QA
  schema at all (never fires when every page was broken/skipped --
  nothing legitimate was evaluated).
- **`AeoOpportunityDetector`** (`apps/intelligence/app/opportunities/detectors/aeo.py`)
  -- registered in the opportunity engine's `_DETECTORS` list, turns the
  same signal into `Opportunity` rows of type `ai_visibility_gap` (spec
  §12's type reserved for exactly this since Phase 6, undetected until
  now). Also covers spec §22's "entity coverage": a declared
  `main_services` (spec §7) entry that never appears in any crawled
  page's headings is a real, evidenced content gap for AI answer engines
  (which lean on heading/entity structure to understand a page's topic).

## Local SEO enhancement (spec §23)

**What already existed** (Phase 3/6, confirmed by reading the code before
building anything new): `websites.business_name`/`business_type`/
`google_business_profile` (name/place_id/url placeholder for a future
GBP API connection), and a `LocalSeoOpportunityDetector` that only
checked for LocalBusiness schema *presence*. Local keywords were already
covered by Phase 8's `KeywordGroup::Local`.

**Genuinely missing, added in Phase 9**: `websites.address`/`phone`/
`opening_hours` (JSON day->hours map)/`service_areas` (JSON array) --
spec §23's field list minus what already existed. "Locations"
(multi-location businesses) and "reviews" are deliberately **not**
added -- see "Known limitations" below.

- **`LocalSeoAnalyzer`** (`apps/intelligence/app/seo/analyzers/local_seo.py`)
  -- feeds the previously-null `local_seo` score subscore. Only computed
  when `business_type` is declared at all (else the subscore stays
  `available: false` -- computing it against fields nobody was asked to
  fill in would be exactly the "vacuous perfect score from zero real
  checks" CLAUDE.md's scoring rules rule out; `App\Jobs\AnalyzeWebsiteJob`
  sends the declared local fields alongside crawled pages, and
  `compute_score(..., local_seo_available=...)` takes an explicit flag
  for this rather than inferring availability from an empty findings
  list). Deducts for missing address/phone/opening_hours/service_areas
  and for missing LocalBusiness-family schema.
- **`LocalSeoOpportunityDetector`** (existing file, extended) -- now
  ALSO checks NAP (name/address/phone/hours) completeness of the
  declared profile, and flags a declared `service_areas` entry that never
  appears in any crawled page's URL/headings as a missing "local landing
  page" (spec §23's own term) -- both real, evidenced gaps, not invented.

### Known limitations (disclosed, not oversights)

- **Multi-location businesses**: not modeled. A `locations` field would
  currently have no detector/consumer -- adding unused schema ahead of a
  real need is exactly the premature-abstraction spec §41 warns against.
  Revisit if a franchise-style multi-location use case becomes concrete.
- **Reviews**: not built. A real review count/rating needs a genuine
  Google Business Profile or Yelp API this dev environment has no access
  to -- fabricating a review count would violate "never invent local
  business information" (spec §23's own explicit rule). Same reasoning
  as GBP integration itself (below).
- **Google Business Profile integration**: still just the Phase 3
  placeholder (`google_business_profile.name/place_id/url`) -- spec §23
  itself says "where API access permits," and no Google OAuth
  integration exists yet (that's spec §24, Phase 10+). Documented here,
  not silently left unmentioned.

## GEO data model (spec §21/§32)

- **`geo_queries`** -- a monitored query (manual entry, like keywords/
  competitors). `topic` (nullable, free text) feeds Topic Visibility.
  Unique on `(website_id, query)`. Soft-deletable.
- **`geo_runs`** -- one real AI-answer check. `provider`/`model`/`status`
  (`App\Enums\AiRunStatus`, reused -- a GEO run's outcome is the exact
  same shape as any other AI call's outcome)/`answer`/
  `business_mentioned`/`visibility_result` (`App\Enums\GeoVisibilityResult`)/
  `confidence`/`error`. `ai_run_id` nullable FK for cost/token provenance
  (spec §37/§38), same pattern as `content_briefs.ai_run_id`.
- **`geo_mentions`** -- one row per *actually-detected* competitor
  mention (never a row recording an absence -- same "evidence, not
  invented absence" reasoning as `opportunities.evidence`).
  `competitor_id` nullable FK (a mention is still real evidence even
  when the matched name doesn't map to a tracked `Competitor` row).
- **`geo_citations`** -- one row per detected cited domain (`url`
  nullable -- a bare domain mention is still a real citation signal).

## API (spec §33)

```text
GET    /api/v1/websites/{website}/geo                        deterministic GEO metrics (GeoMetricsService)
GET    /api/v1/websites/{website}/geo/queries                 list monitored queries + their latest run
POST   /api/v1/websites/{website}/geo/queries                 track a new query (Manager+)
DELETE /api/v1/websites/{website}/geo/queries/{geoQuery}       stop tracking (Manager+)
GET    /api/v1/websites/{website}/geo/queries/{geoQuery}/runs  one query's run history
POST   /api/v1/websites/{website}/geo/run                      run every active query (Manager+, throttled 6/min) --
                                                                one real AI call per query, quota-checked as a whole
                                                                batch before any job is dispatched (spec §38)
```

AEO has **no endpoints of its own** -- it surfaces through the existing
`/analysis` (the `aeo` subscore), `/findings` (category `aeo`), and
`/opportunities` (type `ai_visibility_gap`) endpoints, same "no new
surface for a deterministic analyzer" reasoning as Schema.

## Known limitation: GEO verified live only via the dev-only Echo provider

Same disclosed limitation as Phase 7's content engine, not re-litigated
as new: this dev environment has no real `OPENAI_API_KEY`/
`ANTHROPIC_API_KEY`. `GeoQueryAgent` was verified live against the real
Docker stack with `AI_PROVIDER=echo` -- a real Horizon `ai`-queue job, a
real HTTP call to the real running `python-ai` container, a real
deterministically-analyzed result, real persisted `geo_runs`/
`geo_mentions`/`geo_citations`/`ai_runs` rows, and a real recomputed
`geo`/`ai_visibility` Growth Score subscore once that data existed.
Because Echo mode returns a JSON-schema-stub-shaped string (there's no
JSON Schema in this agent's prompt, so it falls back to
`{"note": "[DEV ECHO] no JSON Schema found in prompt"}`), the
deterministic analyzer correctly and honestly finds no business mention
in it -- this proves the plumbing, not mention-detection accuracy against
a real answer (mention/citation extraction itself is covered by real
unit tests in `apps/intelligence/tests/geo/test_analysis.py` using
realistic AI-answer-shaped text). Dropping a real vendor key into
`apps/intelligence/.env` and setting `AI_PROVIDER=openai` (or
`anthropic`) is the only remaining step to go from "verified plumbing"
to "verified against a real model" -- no code change required.

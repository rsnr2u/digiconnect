# Content Engine, Content Editor & Internal Linking Engine

*As of: 2026-08-27 (Phase 7 -- AI Content Engine).*

See docs/ai-architecture.md for the AI Gateway/agent/security/cost-
control machinery this builds on top of.

## Content Engine pipeline (spec §15)

```text
Keyword          -- user-supplied `primary_keyword` (spec §19's keyword
   |                 tracking module is Phase 8; a strategist typing a
   |                 target keyword by hand is the normal starting point
   |                 regardless of tooling)
   v
Search Intent    -- inferred by the Content Agent as part of brief generation
   |
   v
Topic            -- inferred by the Content Agent as part of brief generation
   |
   v
Content Brief    -- ContentBrief (Python) / content_briefs (Laravel), spec §15's exact field list
   |
   v
Draft            -- ContentDraft (Python) / content_documents (Laravel), spec §16
   |
   v
SEO Optimization -- compute_seo_check() (app/content/seo_check.py) -- deterministic,
   |                 not another AI call: word count, keyword usage, heading structure
   v
Human Review     -- content_documents.status: Draft -> In Review -> Approved (spec §17)
   |
   v
Publish          -- status settable to Published; does NOT push content live anywhere yet
                     (Phase 10 CMS integrations, spec §25) -- see "Known limitation" below
```

### Request flow

```text
ContentBriefController@store           ContentDocumentController@store
  creates content_briefs row              creates content_documents row
  (status=generating)                     (status=generating, from a Ready brief)
  dispatches                              dispatches
  GenerateContentBriefJob  ---- ai queue ----  GenerateContentDraftJob
        |                                            |
        v                                            v
  AiGatewayClient::generateBrief()          AiGatewayClient::generateDraft()
        |                                            |
        v                                            v
  POST /api/v1/content/brief                POST /api/v1/content/draft
        |  (apps/intelligence, stateless)            |
        v                                            v
  ContentAgent.generate_brief()             ContentAgent.generate_draft()
        |  -> AIGateway.complete()                   |  -> AIGateway.complete() + compute_seo_check()
        v                                            v
  persists content_briefs + ai_runs         persists content_documents + content_versions[1] + ai_runs
  (status=ready, or failed with error)      (status=draft, or failed with error)
```

Both jobs are the pattern documented in `GenerateContentBriefJob`'s
docblock: `AiUnavailableException` (no provider configured) is caught
and finalized immediately as `failed` with a clear error, never retried
-- it's an expected, instant, non-transient state, not a transient
failure worth Laravel's normal retry/backoff. A real
`AiGenerationFailedException` does propagate for retry (`tries=2`,
15s backoff), same shape as the crawler/analyzer jobs.

**Never fabricated**: if generation fails or AI is unavailable, the
brief/document's AI-generated fields stay `null` and `status=failed`
with a real error message -- never filled with placeholder text
pretending to be a result (spec §16: "Never fabricate ... Do not allow
the AI to invent factual business information", CLAUDE.md "never fake
data").

## Content Brief fields (spec §15)

`content_briefs` matches the spec's field list exactly: primary/
secondary keyword, search intent, target audience, suggested title, meta
title/description, H1, H2/H3 structure (`heading_structure`, JSON),
questions to answer, entities, internal links, external references, CTA,
schema recommendation -- plus `status` (`generating`/`ready`/`failed`,
not in the spec's list but needed for the async generation lifecycle)
and `ai_run_id` for provenance.

## Content Editor (spec §17)

`apps/web`'s editor (`/dashboard/websites/[websiteId]/content/[documentId]`)
implements every listed feature:

- **Rich text editing**: Tiptap (`@tiptap/react` + `starter-kit` +
  `extension-link`), a self-hosted, npm-bundled editor -- no runtime
  fetch to a third-party editor service (CLAUDE.md: "no delivered
  product fetches anything from a third party at runtime"). Bold/
  italic/H2/H3/lists/links toolbar; content stored as sanitized-by-
  construction HTML (Tiptap only ever emits the schema's own node
  types, there's no raw-HTML-paste path in the StarterKit config used
  here).
- **Title/slug/meta title/meta description**: plain fields above the
  editor, saved together with the body on "Save draft".
- **SEO score / keyword usage / heading analysis**: read directly from
  `compute_seo_check()`'s output, stored on `content_documents.seo_score`/
  `keyword_usage`/`heading_analysis` at draft-generation time -- a
  *snapshot* from generation, not recomputed live as the user edits (see
  "Known limitation" below).
- **Internal-link suggestions**: surfaced via the separate Internal
  Linking Engine table on the website dashboard (not embedded per-draft
  yet -- see below).
- **Schema suggestions**: `content_briefs.schema_recommendation`,
  visible on the brief; not yet surfaced inline in the editor itself.
- **Preview**: the rich text area *is* the preview -- Tiptap renders the
  actual formatted HTML while editing, there's no separate read-only
  preview mode.
- **Save draft / approve / publish**: `content_documents.status`
  machine, enforced server-side (`ContentDocumentStatus::allowedTransitions()`,
  checked in `ContentDocumentController::updateStatus` -- CLAUDE.md
  "display is not a gate", the UI only shows buttons for transitions the
  server will actually accept).

Statuses: `Generating`/`Failed` (added ahead of the spec's own list --
see `ContentDocumentStatus`'s docblock) then the spec's own
`Draft -> In Review -> Approved -> Published`, plus `Archived` reachable
from any non-terminal state.

**Every manual edit appends a new `content_versions` row** rather than
only overwriting the live columns (append-only editorial history,
version 1 is always the AI-generated draft with `edited_by=null`) --
same reasoning CLAUDE.md applies to ledger data, applied here to "what
did this look like before."

### Known limitation: Publish records status only

Setting a document to `Published` does not push it to WordPress or any
other CMS -- that's Phase 10 (spec §25, "CMS Integrations"), which
doesn't exist yet. The editor shows an explicit banner saying so rather
than silently no-opping (CLAUDE.md: an honest label beats a fake
action). This is a disclosed scope decision, not an oversight.

### Known limitation: SEO check is a generation-time snapshot

`seo_score`/`keyword_usage`/`heading_analysis` are computed once, right
after AI generation, and stored. Editing the draft afterward (adding a
paragraph, changing the title) does not live-recompute them. Real-time
re-scoring as the user types is real, valuable future work -- not
attempted here to keep Phase 7's scope to what's concretely asked for.

### Content Projects: table exists, no management UI

`content_projects` (spec §32) exists as an optional grouping container
(`content_briefs`/`content_documents.content_project_id`, nullable) --
nothing in spec §15-§17's actual pipeline/editor description requires a
project/campaign concept to function, so no dedicated CRUD UI was built
for it in Phase 7. Same "table ready, UI deferred until there's a real
concrete need" pattern as Phase 3's `website_settings`.

## Internal Linking Engine (spec §18)

A **deterministic** engine, not an LLM agent -- see
docs/ai-architecture.md's AI Agent Architecture section for why. Chained
automatically after every successful analysis, alongside opportunity
discovery (`AnalyzeWebsiteJob` dispatches both
`DiscoverOpportunitiesJob` and `DiscoverInternalLinksJob`); a failure
never changes `websites.status`, same "bonus layer" reasoning as
opportunities (docs/opportunity-engine.md).

**Scoring**: for every pair of indexable crawled pages, tokenize each
page's title + meta description + H1/H2 headings (lowercased, stopwords
and words <=2 chars removed) and score relevance as the Jaccard
similarity (`|shared| / |union|`) of the two token sets, thresholded at
`0.15`. Above threshold, the *target* page's own H1 (or title, if no
H1) becomes the suggested anchor text, and the shared terms become the
evidenced `reason`. Capped at `max_suggestions_per_page` (default 5) per
source page.

This is deliberately simple and dependency-free (no embeddings, no
external service) -- reliably testable without a live AI provider key,
unlike content generation which is inherently generative. **Known
characteristic, confirmed during live verification**: a page with a
long, generic, or unrelated meta description can dilute its token set
enough to push otherwise-related pages below the relevance threshold
(more unique words in the union lowers the Jaccard score). This is
expected behavior for a term-overlap scorer, not a bug -- pages with
thin/boilerplate metadata will surface fewer suggestions until their
titles/headings carry more of the topical signal. Revisit with
embeddings-based similarity if this proves too conservative in practice.

`internal_link_opportunities` is its own table (not another
`opportunities` row) -- spec §18 asks for a dedicated source/target/
anchor/relevance/reason/status shape at the page-*pair* level, distinct
from Phase 6's coarser page-*level* `internal_link_opportunity`
`Opportunity` type (a page has too few internal links, full stop, no
specific target suggested).

## RAG / embeddings: not built (spec §3 "RAG where useful")

Nothing in Phase 7's concrete deliverables needs retrieval over a large
corpus -- content generation is grounded directly in the website's own
already-fetched business profile (a handful of fields, not a corpus to
search), and the Internal Linking Engine's term-overlap scoring above
doesn't need embeddings either. Building a speculative embeddings/vector-
search pipeline with no real consumer yet would be exactly the kind of
premature abstraction spec §41 warns against ("prefer simple
architecture over unnecessary abstraction"). Revisit once a genuine
retrieval use case exists (e.g. a large competitor/knowledge-base corpus
in Phase 8/9).

## Deferred: spec §13's AI Recommendation Engine, still

Phase 6 deferred §13 because it needs an AI Gateway (now built) *and*
keyword/competitor/GEO data (still Phase 8/9). The AI Gateway existing
now doesn't unblock it on its own -- still deferred, same reasoning as
before, see docs/opportunity-engine.md.

## API (spec §33)

```text
POST   /api/v1/websites/{website}/content-briefs             create + generate (Manager+, throttled 10/min)
GET    /api/v1/websites/{website}/content-briefs              list
GET    /api/v1/websites/{website}/content-briefs/{id}         show

POST   /api/v1/websites/{website}/content-documents           create + generate from a Ready brief (Manager+, throttled 10/min)
GET    /api/v1/websites/{website}/content-documents            list (search/status filters)
GET    /api/v1/websites/{website}/content-documents/{id}       show
PUT    /api/v1/websites/{website}/content-documents/{id}       manual edit -> new content_versions row
PATCH  /api/v1/websites/{website}/content-documents/{id}/status  status transition (validated server-side)

GET    /api/v1/websites/{website}/internal-links               list (status filter; no manual trigger, chained after analysis)
PATCH  /api/v1/websites/{website}/internal-links/{id}           accept/dismiss

GET    /api/v1/organizations/{organization}/ai-usage           current month's AI credit usage (spec §38)
```

Named `content-briefs`/`content-documents` rather than spec §33's
generic `/content` example, for the same reason Phase 3 deviated from
literal spec route examples -- the two really are different resources
with different lifecycles (a brief is an input, a document is the
generated asset), and a single `/content` endpoint would blur that.

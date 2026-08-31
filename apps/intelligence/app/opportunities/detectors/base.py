"""Independent opportunity detectors (spec §12):

    OpportunityEngine (app/opportunities/engine.py)
        |
        +-- WeakPageDetector
        +-- InternalLinkOpportunityDetector
        +-- SchemaOpportunityDetector
        +-- LocalSeoOpportunityDetector

**Scope decision for Phase 6** (see docs/opportunity-engine.md): spec
§12 lists 10 opportunity types. Only 4 are honestly detectable from data
this product actually has yet (crawled pages + SEO findings + a
website's own declared profile) -- MissingPage/KeywordGap/TopicGap/
ContentGap/CompetitorGap need keyword and competitor data (Phase 8),
AiVisibilityGap needs GEO/AEO run data (Phase 9). Building detectors for
those now would mean either fabricating the comparison data or shipping
a detector that can never actually fire -- both worse than not building
it yet. `App\Enums\OpportunityType` (apps/api) already defines all 10
values so the remaining 6 don't need a breaking migration when their
phase arrives; this file just doesn't populate them.

Every detector is deterministic and rule-based -- no LLM call. Spec §13's
"AI Recommendation Engine" (which explicitly needs keyword/competitor/
GEO data as input, and an AI Gateway that doesn't exist until Phase 7)
is a distinct, larger piece of work deferred in full; see
docs/opportunity-engine.md for why building a hollow version of it now
would violate CLAUDE.md's "never fabricate" rules.
"""

from __future__ import annotations

from typing import Protocol

from app.opportunities.schemas import FindingInput, Opportunity, PageSummaryInput, WebsiteContext


class OpportunityDetector(Protocol):
    def detect(
        self,
        website_url: str,
        website: WebsiteContext,
        pages: list[PageSummaryInput],
        findings: list[FindingInput],
    ) -> list[Opportunity]: ...

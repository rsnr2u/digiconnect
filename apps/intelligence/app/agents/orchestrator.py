"""AI Orchestrator (spec §14):

```text
AI Orchestrator
      |
      +-- Content Agent        (Phase 7 -- shipped)
      +-- SEO Agent             (deferred -- SEO engine, Phase 5, has no AI step yet)
      +-- Keyword Agent         (deferred -- Phase 8)
      +-- Competitor Agent      (deferred -- Phase 8)
      +-- GEO Agent             (Phase 9 -- shipped, app/geo/agent.py)
      +-- AEO Agent             (built as a deterministic analyzer instead,
      |                          see app/seo/analyzers/aeo.py -- no data
      |                          exists yet to justify an AI call for AEO
      |                          detection, same reasoning as the
      |                          Internal Link Agent below.)
      +-- Local SEO Agent       (built as a deterministic analyzer instead,
      |                          see app/seo/analyzers/local_seo.py -- NAP
      |                          completeness/schema presence is a
      |                          detection problem, not a generation one.)
      +-- Internal Link Agent   (built as a deterministic engine instead,
      |                          see app/internal_links/ -- no LLM call is
      |                          needed for keyword/title-overlap link
      |                          suggestions, and a deterministic engine is
      |                          reliably testable without a live provider
      |                          key. Revisit as an AI-assisted agent once
      |                          semantic embeddings are added.)
      +-- Reporting Agent       (deferred -- Phase 11)
```

This is the single fan-out point apps/api's Phase 7+ jobs call into --
adding a real agent later means registering it here, not touching every
call site.
"""

from __future__ import annotations

from app.agents.content_agent import ContentAgent
from app.ai.gateway import AIGateway
from app.geo.agent import GeoQueryAgent


class AIOrchestrator:
    def __init__(self, gateway: AIGateway | None = None) -> None:
        self.gateway = gateway or AIGateway.from_settings()
        self.content = ContentAgent(self.gateway)
        self.geo = GeoQueryAgent(self.gateway)

    async def aclose(self) -> None:
        await self.gateway.aclose()

    async def __aenter__(self) -> AIOrchestrator:
        return self

    async def __aexit__(self, *exc: object) -> None:
        await self.aclose()

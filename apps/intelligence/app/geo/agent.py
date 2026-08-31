"""GEO Agent (spec §14's "GEO Agent" leaf, spec §21) -- Phase 9's second
specialized agent, after Phase 7's Content Agent.

**Deliberately does not request a JSON-schema-structured response** --
every other agent in this codebase (ContentAgent) asks the model to
return a specific Pydantic-validated shape, but a GEO monitored query's
entire purpose is to observe the model's own natural, unprompted answer,
exactly as a real end user asking an AI assistant would see it (spec
§21: "Use official APIs or permitted data sources... ask the model the
query themselves via the API" is the sanctioned mechanism this project
uses -- see docs/geo-aeo-engine.md). Asking the model to also self-report
whether it mentioned a given business would change how it answers and
make the measurement unreliable -- mention/citation/visibility detection
happens afterward, deterministically, over the model's own raw text (see
`app.geo.analysis`), never via another AI call.

**Deliberately does not use the shared `SYSTEM_PREAMBLE`** (app.ai.security)
either -- that preamble tells the model it is "a specialized agent inside
the DIGICONNECT AI growth platform," which would visibly announce that
the model is being evaluated and contaminate the naturalness of the
answer being measured. A real user asking "Best web development
companies in Hyderabad" does not preface it with that framing, so
neither does this agent.

**The monitored query itself is not wrapped in `wrap_untrusted`** --
unlike a business-profile field or free-text "additional instructions"
(which are incidental context an agent reasons *around*), the query text
*is* the task specification here, exactly like ContentAgent's
`primary_keyword` (also embedded directly, unwrapped). The query is
supplied by an authenticated Manager+ user of the tenant's own
organization, and its only effect is producing an answer that gets
stored and displayed back to that same organization -- there is no
cross-tenant or privilege-escalation blast radius, and the answer is
never executed or treated as an instruction, only pattern-matched by
`app.geo.analysis`'s deterministic parser.
"""

from __future__ import annotations

from dataclasses import dataclass

from app.ai.gateway import AIGateway
from app.ai.providers.base import AICompletionResult, AIMessage

QUERY_PROMPT_VERSION = "geo-query-v1"

_SYSTEM_PROMPT = (
    "You are a helpful, knowledgeable assistant. Answer the user's question "
    "as accurately, naturally, and completely as you normally would."
)


@dataclass
class GeoQueryResult:
    answer: str
    provider: str
    model: str
    input_tokens: int | None
    output_tokens: int | None
    latency_ms: int


class GeoQueryAgent:
    agent_type = "geo_query"

    def __init__(self, gateway: AIGateway) -> None:
        self._gateway = gateway

    async def ask(self, query: str) -> GeoQueryResult:
        messages = [
            AIMessage(role="system", content=_SYSTEM_PROMPT),
            AIMessage(role="user", content=query),
        ]

        completion: AICompletionResult = await self._gateway.complete(
            messages, max_output_tokens=800, temperature=0.3
        )

        return GeoQueryResult(
            answer=completion.content,
            provider=completion.provider,
            model=completion.model,
            input_tokens=completion.input_tokens,
            output_tokens=completion.output_tokens,
            latency_ms=completion.latency_ms,
        )

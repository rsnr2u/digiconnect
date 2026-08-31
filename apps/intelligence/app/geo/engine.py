"""GEO Engine (spec §21): asks the configured AI provider a monitored
query for real (via the same AI Gateway as the content engine, spec §3),
then deterministically analyzes the raw answer -- never a second AI call
for extraction (see `app.geo.analysis`).
"""

from __future__ import annotations

from app.agents.orchestrator import AIOrchestrator
from app.geo.agent import QUERY_PROMPT_VERSION
from app.geo.analysis import compute_visibility_result, detect_business_mention, detect_competitor_mentions, extract_citations
from app.geo.schemas import AiRunMeta, RunGeoQueryRequest, RunGeoQueryResponse


async def run_geo_query(request: RunGeoQueryRequest, orchestrator: AIOrchestrator) -> RunGeoQueryResponse:
    result = await orchestrator.geo.ask(request.query)

    business_mentioned, confidence = detect_business_mention(
        result.answer, request.business.business_name, request.business.domain
    )
    competitor_mentions = detect_competitor_mentions(result.answer, request.business.competitors)
    citations = extract_citations(result.answer)
    visibility_result = compute_visibility_result(business_mentioned, citations, request.business.domain)

    return RunGeoQueryResponse(
        answer=result.answer,
        business_mentioned=business_mentioned,
        visibility_result=visibility_result,
        confidence=confidence,
        competitor_mentions=competitor_mentions,
        citations=citations,
        ai_run=AiRunMeta(
            provider=result.provider,
            model=result.model,
            prompt_version=QUERY_PROMPT_VERSION,
            input_tokens=result.input_tokens,
            output_tokens=result.output_tokens,
            latency_ms=result.latency_ms,
        ),
    )

"""Content Engine (spec §15): the two real AI calls in the pipeline
`Keyword -> Search Intent -> Topic -> Content Brief -> Draft -> SEO
Optimization -> Human Review -> Publish`.

"Keyword" is a user-supplied `primary_keyword` (spec §19's Keyword Module
-- ranking/volume tracking -- is Phase 8, so there's no tracked-keyword
list to pick from yet; a strategist typing a target keyword by hand is
normal content-ops practice regardless). "Search Intent" and "Topic" are
inferred by the agent as part of brief generation. "SEO Optimization" is
`compute_seo_check` below, applied right after the draft is generated.
"Human Review"/"Publish" are apps/api's `content_documents.status`
lifecycle (spec §17), not something this stateless service does.
"""

from __future__ import annotations

from app.agents.orchestrator import AIOrchestrator
from app.content.schemas import (
    AiRunMeta,
    GenerateBriefRequest,
    GenerateBriefResponse,
    GenerateDraftRequest,
    GenerateDraftResponse,
)
from app.content.seo_check import compute_seo_check


async def generate_brief(request: GenerateBriefRequest, orchestrator: AIOrchestrator) -> GenerateBriefResponse:
    result = await orchestrator.content.generate_brief(
        website_url=request.website_url,
        business=request.business,
        primary_keyword=request.primary_keyword,
        secondary_keywords=request.secondary_keywords,
        additional_instructions=request.additional_instructions,
        language=request.language,
        country=request.country,
    )

    return GenerateBriefResponse(
        brief=result.brief,
        ai_run=AiRunMeta(
            provider=result.provider,
            model=result.model,
            prompt_version=result.prompt_version,
            input_tokens=result.input_tokens,
            output_tokens=result.output_tokens,
            latency_ms=result.latency_ms,
        ),
    )


async def generate_draft(request: GenerateDraftRequest, orchestrator: AIOrchestrator) -> GenerateDraftResponse:
    result = await orchestrator.content.generate_draft(
        website_url=request.website_url,
        business=request.business,
        brief=request.brief,
        language=request.language,
    )

    seo_check = compute_seo_check(result.draft.body_html, result.draft.title, request.brief.primary_keyword)

    return GenerateDraftResponse(
        draft=result.draft,
        seo_check=seo_check,
        ai_run=AiRunMeta(
            provider=result.provider,
            model=result.model,
            prompt_version=result.prompt_version,
            input_tokens=result.input_tokens,
            output_tokens=result.output_tokens,
            latency_ms=result.latency_ms,
        ),
    )

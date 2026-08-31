"""AI content-generation endpoints (spec §15/§16). Stateless, like
/crawl, /analyze, and /opportunities -- apps/api's `GenerateContentBriefJob`
/`GenerateContentDraftJob` send already-loaded website/business context
and persist the result themselves (`content_briefs`/`content_documents`/
`ai_runs`). A fresh `AIOrchestrator` per request mirrors the rest of this
service (no shared mutable state between requests); its underlying HTTP
client is closed via `async with` regardless of outcome.
"""

from __future__ import annotations

import logging

from fastapi import APIRouter, HTTPException

from app.agents.orchestrator import AIOrchestrator
from app.ai.providers.base import AIProviderError, AIResponseSchemaError, AIUnavailableError
from app.content.engine import generate_brief, generate_draft
from app.content.schemas import (
    GenerateBriefRequest,
    GenerateBriefResponse,
    GenerateDraftRequest,
    GenerateDraftResponse,
)

logger = logging.getLogger(__name__)
router = APIRouter(tags=["content"])


@router.post("/content/brief", response_model=GenerateBriefResponse)
async def content_brief(request: GenerateBriefRequest) -> GenerateBriefResponse:
    logger.info(
        "content_brief_requested",
        extra={"website_url": request.website_url, "primary_keyword": request.primary_keyword},
    )

    try:
        async with AIOrchestrator() as orchestrator:
            result = await generate_brief(request, orchestrator)
    except AIUnavailableError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    except (AIResponseSchemaError, AIProviderError) as exc:
        logger.warning("content_brief_failed", extra={"website_url": request.website_url, "error": str(exc)})
        raise HTTPException(status_code=502, detail=str(exc)) from exc

    logger.info(
        "content_brief_completed",
        extra={"website_url": request.website_url, "provider": result.ai_run.provider, "model": result.ai_run.model},
    )
    return result


@router.post("/content/draft", response_model=GenerateDraftResponse)
async def content_draft(request: GenerateDraftRequest) -> GenerateDraftResponse:
    logger.info(
        "content_draft_requested",
        extra={"website_url": request.website_url, "primary_keyword": request.brief.primary_keyword},
    )

    try:
        async with AIOrchestrator() as orchestrator:
            result = await generate_draft(request, orchestrator)
    except AIUnavailableError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    except (AIResponseSchemaError, AIProviderError) as exc:
        logger.warning("content_draft_failed", extra={"website_url": request.website_url, "error": str(exc)})
        raise HTTPException(status_code=502, detail=str(exc)) from exc

    logger.info(
        "content_draft_completed",
        extra={
            "website_url": request.website_url,
            "provider": result.ai_run.provider,
            "model": result.ai_run.model,
            "seo_score": result.seo_check.score,
        },
    )
    return result

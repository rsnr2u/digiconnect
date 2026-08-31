"""GEO endpoint (spec §21). Stateless, like /content/brief and
/content/draft -- apps/api's `RunGeoQueryJob` sends already-loaded
website/competitor context and persists the response itself (`geo_runs`/
`geo_mentions`/`geo_citations`).
"""

from __future__ import annotations

import logging

from fastapi import APIRouter, HTTPException

from app.agents.orchestrator import AIOrchestrator
from app.ai.providers.base import AIProviderError, AIUnavailableError
from app.geo.engine import run_geo_query
from app.geo.schemas import RunGeoQueryRequest, RunGeoQueryResponse

logger = logging.getLogger(__name__)
router = APIRouter(tags=["geo"])


@router.post("/geo/query", response_model=RunGeoQueryResponse)
async def geo_query(request: RunGeoQueryRequest) -> RunGeoQueryResponse:
    logger.info("geo_query_requested", extra={"website_url": request.website_url})

    try:
        async with AIOrchestrator() as orchestrator:
            result = await run_geo_query(request, orchestrator)
    except AIUnavailableError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    except AIProviderError as exc:
        logger.warning("geo_query_failed", extra={"website_url": request.website_url, "error": str(exc)})
        raise HTTPException(status_code=502, detail=str(exc)) from exc

    logger.info(
        "geo_query_completed",
        extra={
            "website_url": request.website_url,
            "provider": result.ai_run.provider,
            "visibility_result": result.visibility_result,
        },
    )
    return result

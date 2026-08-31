"""Competitor Gap Report endpoint (spec §20). Stateless, deterministic
(no AI call) -- see app/competitors/engine.py's docstring.
"""

from __future__ import annotations

import logging

from fastapi import APIRouter

from app.competitors.engine import generate_gap_report
from app.competitors.schemas import CompetitorGapRequest, CompetitorGapResponse

logger = logging.getLogger(__name__)
router = APIRouter(tags=["competitors"])


@router.post("/competitors/gap-report", response_model=CompetitorGapResponse)
async def competitor_gap_report(request: CompetitorGapRequest) -> CompetitorGapResponse:
    logger.info(
        "competitor_gap_report_requested",
        extra={
            "website_url": request.website_url,
            "competitor": request.competitor_name,
            "website_page_count": len(request.website_pages),
            "competitor_page_count": len(request.competitor_pages),
        },
    )

    result = generate_gap_report(
        request.website_url,
        request.website,
        request.website_pages,
        request.competitor_name,
        request.competitor_url,
        request.competitor_pages,
    )

    logger.info(
        "competitor_gap_report_completed",
        extra={"website_url": request.website_url, "competitor": request.competitor_name, "gap_count": len(result.opportunities)},
    )
    return result

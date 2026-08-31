"""Internal Linking Engine endpoint (spec §18). Stateless, deterministic
(no AI call) -- see app/internal_links/engine.py's docstring.
"""

from __future__ import annotations

import logging

from fastapi import APIRouter

from app.internal_links.engine import discover_internal_links
from app.internal_links.schemas import DiscoverInternalLinksRequest, DiscoverInternalLinksResponse

logger = logging.getLogger(__name__)
router = APIRouter(tags=["internal-links"])


@router.post("/internal-links", response_model=DiscoverInternalLinksResponse)
async def internal_links(request: DiscoverInternalLinksRequest) -> DiscoverInternalLinksResponse:
    logger.info(
        "internal_links_requested",
        extra={"website_url": request.website_url, "page_count": len(request.pages)},
    )

    result = discover_internal_links(request.website_url, request.pages, request.max_suggestions_per_page)

    logger.info(
        "internal_links_completed",
        extra={"website_url": request.website_url, "suggestion_count": len(result.suggestions)},
    )
    return result

import logging

from fastapi import APIRouter

from app.opportunities.engine import discover_opportunities
from app.opportunities.schemas import DiscoverOpportunitiesRequest, DiscoverOpportunitiesResponse

router = APIRouter(tags=["opportunities"])
logger = logging.getLogger(__name__)


@router.post("/opportunities", response_model=DiscoverOpportunitiesResponse)
async def opportunities(request: DiscoverOpportunitiesRequest) -> DiscoverOpportunitiesResponse:
    """Stateless, like /crawl and /analyze (spec §12) -- apps/api's
    `DiscoverOpportunitiesJob` sends already-analyzed findings and
    persists the opportunities itself. See app/opportunities/engine.py
    and docs/opportunity-engine.md.
    """
    logger.info("opportunity_discovery_started", extra={"website_url": request.website_url, "finding_count": len(request.findings)})

    result = discover_opportunities(request.website_url, request.website, request.pages, request.findings)

    logger.info(
        "opportunity_discovery_finished",
        extra={"website_url": request.website_url, "opportunity_count": len(result.opportunities)},
    )

    return result

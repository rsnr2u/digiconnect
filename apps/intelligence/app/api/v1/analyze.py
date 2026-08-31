import logging

from fastapi import APIRouter

from app.seo.engine import analyze_website
from app.seo.schemas import AnalyzeRequest, AnalyzeResponse

router = APIRouter(tags=["seo"])
logger = logging.getLogger(__name__)


@router.post("/analyze", response_model=AnalyzeResponse)
async def analyze(request: AnalyzeRequest) -> AnalyzeResponse:
    """Stateless, like /crawl (spec §10) -- apps/api's `AnalyzeWebsiteJob`
    sends already-crawled page data and persists the findings/score
    itself. See app/seo/engine.py's SEOAnalyzer and docs/seo-engine.md.
    """
    logger.info("analysis_started", extra={"website_url": request.website_url, "page_count": len(request.pages)})

    result = analyze_website(request.website_url, request.pages, request.website)

    logger.info(
        "analysis_finished",
        extra={
            "website_url": request.website_url,
            "finding_count": len(result.findings),
            "growth_score": result.score.growth_score,
        },
    )

    return result

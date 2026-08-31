import logging

from fastapi import APIRouter

from app.crawler.engine import crawl_website
from app.crawler.schemas import CrawlRequest, CrawlResult

router = APIRouter(tags=["crawler"])
logger = logging.getLogger(__name__)


@router.post("/crawl", response_model=CrawlResult)
async def crawl(request: CrawlRequest) -> CrawlResult:
    """Stateless crawl (spec §9): this service does not persist anything
    itself -- apps/api's `CrawlWebsiteJob` calls this, then owns storing
    the result as `crawl_runs`/`crawled_pages` rows. Keeping the schema in
    exactly one place (Laravel's Postgres migrations) rather than this
    service also maintaining its own competing model layer for the same
    data (CLAUDE.md "one source of truth"). See docs/database.md.
    """
    logger.info("crawl_started", extra={"start_url": str(request.start_url), "max_pages": request.max_pages})

    result = await crawl_website(request)

    logger.info(
        "crawl_finished",
        extra={
            "start_url": result.start_url,
            "pages_crawled": result.pages_crawled,
            "duration_ms": result.duration_ms,
            "stopped_reason": result.stopped_reason,
        },
    )

    return result

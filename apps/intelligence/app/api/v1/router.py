from fastapi import APIRouter

from app.api.v1 import analyze, competitors, content, crawl, geo, health, internal_links, opportunities

router = APIRouter()
router.include_router(health.router)
router.include_router(crawl.router)
router.include_router(analyze.router)
router.include_router(opportunities.router)
router.include_router(content.router)
router.include_router(internal_links.router)
router.include_router(competitors.router)
router.include_router(geo.router)

# AEO (spec §22) has no dedicated endpoint of its own -- it's a
# deterministic analyzer wired into the existing /analyze (AeoAnalyzer,
# feeding the "aeo" score subscore) and /opportunities (AeoOpportunityDetector)
# endpoints, not a new AI-backed route. See docs/geo-aeo-engine.md.

"""OpportunityEngine (spec §12) -- runs every registered detector over
the site's findings/pages and combines the results.
"""

from __future__ import annotations

import logging

from app.opportunities.detectors.aeo import AeoOpportunityDetector
from app.opportunities.detectors.base import OpportunityDetector
from app.opportunities.detectors.internal_links import InternalLinkOpportunityDetector
from app.opportunities.detectors.local_seo import LocalSeoOpportunityDetector
from app.opportunities.detectors.schema_gaps import SchemaOpportunityDetector
from app.opportunities.detectors.weak_pages import WeakPageDetector
from app.opportunities.schemas import DiscoverOpportunitiesResponse, FindingInput, PageSummaryInput, WebsiteContext

logger = logging.getLogger(__name__)

_DETECTORS: list[OpportunityDetector] = [
    WeakPageDetector(),
    InternalLinkOpportunityDetector(),
    SchemaOpportunityDetector(),
    LocalSeoOpportunityDetector(),
    AeoOpportunityDetector(),
]


def discover_opportunities(
    website_url: str,
    website: WebsiteContext,
    pages: list[PageSummaryInput],
    findings: list[FindingInput],
) -> DiscoverOpportunitiesResponse:
    opportunities = []

    for detector in _DETECTORS:
        try:
            opportunities.extend(detector.detect(website_url, website, pages, findings))
        except Exception:  # noqa: BLE001 -- one detector failing must not take the others down
            logger.exception("detector_failed", extra={"detector": type(detector).__name__, "website_url": website_url})

    return DiscoverOpportunitiesResponse(opportunities=opportunities)

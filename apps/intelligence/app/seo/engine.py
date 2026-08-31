"""SEOAnalyzer (spec §10) -- runs every registered analyzer over the
whole crawled site and combines their findings into one score.
"""

from __future__ import annotations

import logging

from app.seo.analyzers.aeo import AeoAnalyzer
from app.seo.analyzers.base import Analyzer
from app.seo.analyzers.content import ContentAnalyzer
from app.seo.analyzers.headings import HeadingAnalyzer
from app.seo.analyzers.images import ImageAnalyzer
from app.seo.analyzers.links import LinkAnalyzer
from app.seo.analyzers.local_seo import LocalSeoAnalyzer
from app.seo.analyzers.metadata import MetadataAnalyzer
from app.seo.analyzers.schema_analyzer import SchemaAnalyzer
from app.seo.analyzers.technical import TechnicalAnalyzer
from app.seo.schemas import AnalyzeResponse, PageInput, WebsiteLocalContext
from app.seo.scoring import compute_score

logger = logging.getLogger(__name__)

_ANALYZERS: list[Analyzer] = [
    TechnicalAnalyzer(),
    MetadataAnalyzer(),
    ContentAnalyzer(),
    HeadingAnalyzer(),
    LinkAnalyzer(),
    ImageAnalyzer(),
    SchemaAnalyzer(),
    AeoAnalyzer(),
]

# Not part of the uniform _ANALYZERS list above -- LocalSeoAnalyzer needs
# an extra `website` argument the other analyzers don't take. See its
# own docstring for why.
_local_seo_analyzer = LocalSeoAnalyzer()


def analyze_website(
    website_url: str, pages: list[PageInput], website: WebsiteLocalContext | None = None
) -> AnalyzeResponse:
    findings = []

    for analyzer in _ANALYZERS:
        try:
            findings.extend(analyzer.analyze(website_url, pages))
        except Exception:  # noqa: BLE001 -- one analyzer failing must not take the others down
            logger.exception("analyzer_failed", extra={"analyzer": type(analyzer).__name__, "website_url": website_url})

    website = website or WebsiteLocalContext()

    try:
        findings.extend(_local_seo_analyzer.analyze(website_url, pages, website))
    except Exception:  # noqa: BLE001
        logger.exception("analyzer_failed", extra={"analyzer": "LocalSeoAnalyzer", "website_url": website_url})

    score = compute_score(findings, local_seo_available=website.business_type is not None)

    return AnalyzeResponse(findings=findings, score=score)

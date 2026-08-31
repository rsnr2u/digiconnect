"""Request/response contract for POST /api/v1/competitors/gap-report
(spec §20). Same stateless shape as the opportunity/internal-link
engines -- apps/api's `DiscoverCompetitorGapsJob` sends already-crawled
data (the tenant's own latest crawled pages, plus a competitor's just-
crawled pages) and persists the response as `opportunities` rows itself.

Reuses `app.opportunities.schemas.Opportunity` for the output shape
rather than inventing a parallel one -- a competitor gap IS an
opportunity (spec §12's `competitor_gap` type, defined but undetected
since Phase 6), not a different kind of object.
"""

from __future__ import annotations

from pydantic import BaseModel, Field

from app.opportunities.schemas import Opportunity


class WebsiteContext(BaseModel):
    business_type: str | None = None
    industry: str | None = None
    target_cities: list[str] = Field(default_factory=list)
    main_services: list[str] = Field(default_factory=list)


class PageSummary(BaseModel):
    """Just enough of a crawled page (tenant's own, or a competitor's) to
    compare topical/service/schema coverage -- not the full CrawledPage
    shape, which carries fields (links, images, ...) irrelevant here.
    """

    url: str
    normalized_url: str
    title: str | None = None
    meta_description: str | None = None
    headings: dict[str, list[str]] = Field(default_factory=dict)
    structured_data: list[dict] = Field(default_factory=list)
    word_count: int = 0


class CompetitorGapRequest(BaseModel):
    website_url: str
    website: WebsiteContext
    website_pages: list[PageSummary]
    competitor_name: str
    competitor_url: str
    competitor_pages: list[PageSummary]


class CompetitorGapResponse(BaseModel):
    opportunities: list[Opportunity]

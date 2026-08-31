"""Request/response contract for POST /api/v1/opportunities (spec §12).

Same "one place the shape is defined" reasoning as the crawler's and SEO
engine's schemas -- apps/api's `DiscoverOpportunitiesJob` maps its
already-persisted `seo_findings`/`crawled_pages`/website profile onto
these inputs and maps the response onto `opportunities` rows.
"""

from __future__ import annotations

from pydantic import BaseModel


class WebsiteContext(BaseModel):
    """Just enough of the website's own profile (spec §7/§23) to ground
    opportunities that depend on it -- e.g. Local SEO only applies to a
    business that says it's local, and entity-coverage (AEO) opportunities
    need the business's own declared services.
    """

    business_type: str | None = None
    industry: str | None = None
    target_cities: list[str] = []
    main_services: list[str] = []
    address: str | None = None
    phone: str | None = None
    opening_hours: dict[str, str] = {}
    service_areas: list[str] = []


class FindingInput(BaseModel):
    category: str
    severity: str
    page: str | None
    issue: str
    score_impact: int


class PageSummaryInput(BaseModel):
    url: str
    normalized_url: str
    depth: int
    status_code: int | None
    word_count: int
    is_indexable: bool
    structured_data: list[dict] = []
    headings: dict[str, list[str]] = {}


class DiscoverOpportunitiesRequest(BaseModel):
    website_url: str
    website: WebsiteContext
    pages: list[PageSummaryInput]
    findings: list[FindingInput]


class Opportunity(BaseModel):
    """Matches spec §12's field list exactly (ID/Website/Status/Created
    at are added by apps/api when it persists the row, not here)."""

    type: str
    title: str
    description: str
    evidence: list[str]
    priority: str
    impact: str
    difficulty: str
    estimated_effort: str
    recommended_action: str
    page_url: str | None = None


class DiscoverOpportunitiesResponse(BaseModel):
    opportunities: list[Opportunity]

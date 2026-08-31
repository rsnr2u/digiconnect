"""Request/response contract for POST /api/v1/analyze (spec §10/§11).

Same "one place the shape is defined" reasoning as the crawler's
`app.crawler.schemas` -- apps/api's `AnalyzeWebsiteJob` maps its
already-persisted `crawled_pages` rows onto `PageInput` and maps this
response onto `seo_findings`/`seo_scores` rows.
"""

from __future__ import annotations

from pydantic import BaseModel


class LinkInput(BaseModel):
    href: str
    text: str = ""
    is_internal: bool = False
    nofollow: bool = False


class ImageInput(BaseModel):
    src: str
    alt: str | None = None


class PageInput(BaseModel):
    """Mirrors `App\\Http\\Resources\\CrawledPageResource` -- this is
    already-extracted structured data (spec §9's crawler output), not raw
    HTML. The analyzers never re-fetch or re-parse a page.
    """

    id: str
    url: str
    normalized_url: str
    depth: int
    status_code: int | None
    response_time_ms: int | None
    title: str | None = None
    meta_description: str | None = None
    meta_robots: str | None = None
    x_robots_tag: str | None = None
    canonical_url: str | None = None
    headings: dict[str, list[str]] = {}
    word_count: int = 0
    images: list[ImageInput] = []
    links: list[LinkInput] = []
    structured_data: list[dict] = []
    open_graph: dict[str, str] = {}
    is_indexable: bool = False
    error: str | None = None


class WebsiteLocalContext(BaseModel):
    """Just enough of the website's own declared profile (spec §7/§23) to
    feed the Local SEO subscore (spec §11) -- optional and defaulted so
    existing callers that don't send it (none currently do besides
    `AnalyzeWebsiteJob` as of Phase 9) don't break.
    """

    business_type: str | None = None
    address: str | None = None
    phone: str | None = None
    opening_hours: dict[str, str] = {}
    service_areas: list[str] = []


class AnalyzeRequest(BaseModel):
    website_url: str
    pages: list[PageInput]
    website: WebsiteLocalContext = WebsiteLocalContext()


class Finding(BaseModel):
    """Matches spec §10's example shape exactly."""

    category: str
    severity: str
    page: str | None  # URL, or null for a site-wide finding (e.g. "12 pages missing titles")
    issue: str
    recommendation: str
    score_impact: int


class Subscore(BaseModel):
    key: str
    label: str
    value: float | None
    available: bool


class ScoreResult(BaseModel):
    score_version: str
    growth_score: float | None
    subscores: list[Subscore]


class AnalyzeResponse(BaseModel):
    findings: list[Finding]
    score: ScoreResult

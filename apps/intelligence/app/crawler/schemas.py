"""Request/response contract for POST /api/v1/crawl (spec §9). This is
the one place the shape is defined -- apps/api's `IntelligenceClient` and
`CrawlWebsiteJob` (Laravel) map onto exactly these field names when
persisting `crawled_pages` rows, so a field added here should be added to
that job's mapping too rather than silently dropped.
"""

from __future__ import annotations

from pydantic import BaseModel, Field, HttpUrl


class CrawlRequest(BaseModel):
    start_url: HttpUrl
    max_pages: int = Field(default=50, ge=1, le=500)
    max_depth: int = Field(default=3, ge=0, le=10)
    crawl_delay_seconds: float = Field(default=0.5, ge=0, le=30)
    timeout_seconds: float = Field(default=15.0, ge=1, le=60)
    user_agent: str = "DigiConnectBot/1.0 (+https://digiconnect.app/bot)"


class LinkResult(BaseModel):
    href: str
    text: str
    is_internal: bool
    nofollow: bool


class ImageResult(BaseModel):
    src: str
    alt: str | None


class HreflangResult(BaseModel):
    lang: str
    href: str


class CrawledPageResult(BaseModel):
    url: str
    normalized_url: str
    depth: int
    status_code: int | None
    redirect_chain: list[str] = []
    response_time_ms: int | None
    content_type: str | None
    title: str | None = None
    meta_description: str | None = None
    meta_robots: str | None = None
    x_robots_tag: str | None = None
    canonical_url: str | None = None
    headings: dict[str, list[str]] = {}
    word_count: int = 0
    images: list[ImageResult] = []
    links: list[LinkResult] = []
    structured_data: list[dict] = []
    open_graph: dict[str, str] = {}
    hreflang: list[HreflangResult] = []
    is_indexable: bool = False
    error: str | None = None


class CrawlResult(BaseModel):
    start_url: str
    pages: list[CrawledPageResult]
    pages_crawled: int
    pages_discovered: int
    robots_txt_found: bool
    robots_txt_disallow_count: int
    robots_blocked_count: int
    sitemap_urls: list[str]
    duration_ms: int
    stopped_reason: str

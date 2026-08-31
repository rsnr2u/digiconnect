"""Request/response contract for POST /api/v1/internal-links (spec §18).
Same stateless shape as the opportunity engine's schemas.py -- apps/api's
`DiscoverInternalLinksJob` sends already-crawled page data and persists
the suggestions into `internal_link_opportunities` rows itself.
"""

from __future__ import annotations

from pydantic import BaseModel, Field


class PageLinkInput(BaseModel):
    url: str
    normalized_url: str
    title: str | None = None
    meta_description: str | None = None
    headings: dict[str, list[str]] = Field(default_factory=dict)
    is_indexable: bool = True


class DiscoverInternalLinksRequest(BaseModel):
    website_url: str
    pages: list[PageLinkInput]
    max_suggestions_per_page: int = 5


class InternalLinkSuggestion(BaseModel):
    """Matches spec §18's field list ("source page, target page, anchor,
    relevance score, reason, status") minus status, which apps/api owns
    once persisted.
    """

    source_url: str
    target_url: str
    anchor_text: str
    relevance_score: float
    reason: str


class DiscoverInternalLinksResponse(BaseModel):
    suggestions: list[InternalLinkSuggestion]

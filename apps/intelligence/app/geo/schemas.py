"""Request/response contract for POST /api/v1/geo/query (spec §21).

Same "one place the shape is defined" reasoning as the content engine's
`app.content.schemas` -- apps/api's `RunGeoQueryJob` sends already-loaded
website/competitor context and persists the response as `geo_runs`/
`geo_mentions`/`geo_citations` rows.
"""

from __future__ import annotations

from pydantic import BaseModel


class CompetitorContext(BaseModel):
    """A competitor the tenant has declared (spec §20) -- just enough to
    check whether the model's answer happened to mention it."""

    name: str
    domain: str | None = None


class GeoBusinessContext(BaseModel):
    business_name: str | None = None
    domain: str
    competitors: list[CompetitorContext] = []


class RunGeoQueryRequest(BaseModel):
    website_url: str
    business: GeoBusinessContext
    query: str


class CompetitorMention(BaseModel):
    name: str
    excerpt: str


class Citation(BaseModel):
    domain: str
    url: str | None = None


class AiRunMeta(BaseModel):
    provider: str
    model: str
    prompt_version: str
    input_tokens: int | None
    output_tokens: int | None
    latency_ms: int


class RunGeoQueryResponse(BaseModel):
    """Matches spec §21's per-monitored-query field list: answer/business
    mentioned/competitor mentions/cited domains/cited URLs/visibility
    result/confidence. Query/model-provider/timestamp are added by
    apps/api when it persists the row (same "ID/Website/Created at added
    by the caller" pattern as the opportunity engine's response).
    """

    answer: str
    business_mentioned: bool
    visibility_result: str  # "mentioned" | "cited" | "not_mentioned"
    confidence: float
    competitor_mentions: list[CompetitorMention] = []
    citations: list[Citation] = []
    ai_run: AiRunMeta

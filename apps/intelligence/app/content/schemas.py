"""Request/response contract for POST /api/v1/content/brief and
/api/v1/content/draft (spec §15/§16). Same "one place the shape is
defined" reasoning as the SEO/opportunity engines' schemas -- apps/api's
`GenerateContentBriefJob`/`GenerateContentDraftJob` map already-persisted
website/organization data onto these inputs and map the response onto
`content_briefs`/`content_documents`/`ai_runs` rows.
"""

from __future__ import annotations

from pydantic import BaseModel

from app.agents.schemas import BusinessContext, ContentBrief, ContentDraft

__all__ = ["BusinessContext", "ContentBrief", "ContentDraft"]


class GenerateBriefRequest(BaseModel):
    website_url: str
    business: BusinessContext
    primary_keyword: str
    secondary_keywords: list[str] = []
    additional_instructions: str | None = None
    language: str = "en"
    country: str | None = None


class AiRunMeta(BaseModel):
    provider: str
    model: str
    prompt_version: str
    input_tokens: int | None
    output_tokens: int | None
    latency_ms: int


class GenerateBriefResponse(BaseModel):
    brief: ContentBrief
    ai_run: AiRunMeta


class GenerateDraftRequest(BaseModel):
    website_url: str
    business: BusinessContext
    brief: ContentBrief
    language: str = "en"


class SeoCheck(BaseModel):
    """A deterministic self-check of the generated draft (spec §17's
    editor needs "SEO score, keyword usage, heading analysis") -- not
    another AI call, so it's cheap, reliable, and testable without a
    live provider key.
    """

    word_count: int
    primary_keyword_count: int
    primary_keyword_in_title: bool
    primary_keyword_in_h1: bool
    heading_counts: dict[str, int]
    score: int


class GenerateDraftResponse(BaseModel):
    draft: ContentDraft
    seo_check: SeoCheck
    ai_run: AiRunMeta

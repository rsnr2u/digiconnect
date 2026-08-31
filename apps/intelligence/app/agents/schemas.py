"""Structured I/O for the Content Agent (spec §14 "Agents should
communicate through structured JSON schemas. Use strict validation.").

`BusinessContext` mirrors the subset of the `websites` table (spec §7)
that content generation is grounded in. `ContentBrief`/`ContentDraft`
match spec §15's brief field list and §16's generation requirements
one-for-one.
"""

from __future__ import annotations

from pydantic import BaseModel, Field


class BusinessContext(BaseModel):
    business_name: str | None = None
    industry: str | None = None
    business_type: str | None = None
    business_description: str | None = None
    target_audience: str | None = None
    target_countries: list[str] = Field(default_factory=list)
    target_cities: list[str] = Field(default_factory=list)
    target_languages: list[str] = Field(default_factory=list)
    main_services: list[str] = Field(default_factory=list)
    brand_voice: str | None = None


class HeadingPlan(BaseModel):
    level: str = Field(description="'h2' or 'h3'")
    text: str


class ContentBrief(BaseModel):
    primary_keyword: str
    secondary_keywords: list[str] = Field(default_factory=list)
    search_intent: str = Field(description="one of: informational, commercial, transactional, navigational")
    target_audience: str
    suggested_title: str
    meta_title: str
    meta_description: str
    h1: str
    heading_structure: list[HeadingPlan] = Field(default_factory=list)
    questions_to_answer: list[str] = Field(default_factory=list)
    entities: list[str] = Field(default_factory=list)
    internal_links: list[str] = Field(default_factory=list)
    external_references: list[str] = Field(default_factory=list)
    cta: str
    schema_recommendation: str


class ContentBriefGenerationResult(BaseModel):
    brief: ContentBrief
    provider: str
    model: str
    prompt_version: str
    input_tokens: int | None
    output_tokens: int | None
    latency_ms: int


class ContentDraft(BaseModel):
    title: str
    slug: str
    meta_title: str
    meta_description: str
    body_html: str = Field(description="Semantic HTML body only: h1/h2/h3/p/ul/ol/li, no <html>/<body> wrapper")


class ContentDraftGenerationResult(BaseModel):
    draft: ContentDraft
    provider: str
    model: str
    prompt_version: str
    input_tokens: int | None
    output_tokens: int | None
    latency_ms: int

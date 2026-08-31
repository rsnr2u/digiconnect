"""Content Agent (spec §14's "Content Agent" leaf, spec §15/§16) -- the
one specialized agent Phase 7 actually ships.

The rest of spec §14's diagram (SEO/Keyword/Competitor/GEO/AEO/Local SEO/
Reporting Agents) is deferred to the phases that own the data those
agents would need to reason over (Phase 8 keywords/competitors, Phase 9
GEO/AEO, Phase 11 reporting) -- an agent with no real data source would
either be a stub (spec §41: "do not create fake implementations") or
would invent facts (spec §16's own hard rule), so it isn't built until
its inputs are real. See docs/ai-content-engine.md.
"""

from __future__ import annotations

import json
import logging
from dataclasses import dataclass

from pydantic import BaseModel, ValidationError

from app.agents.schemas import (
    BusinessContext,
    ContentBrief,
    ContentBriefGenerationResult,
    ContentDraft,
    ContentDraftGenerationResult,
)
from app.ai.gateway import AIGateway
from app.ai.providers.base import AICompletionResult, AIMessage, AIResponseSchemaError
from app.ai.security import SYSTEM_PREAMBLE, wrap_untrusted

logger = logging.getLogger(__name__)

BRIEF_PROMPT_VERSION = "content-brief-v1"
DRAFT_PROMPT_VERSION = "content-draft-v1"

_NEVER_FABRICATE = (
    "Never invent factual business information -- statistics, customer "
    "testimonials, awards, certifications, prices, business locations, "
    "claims, or citations -- that is not present in the business profile "
    "above. Write around a missing fact rather than guessing one (spec §16)."
)


@dataclass
class _ParsedCompletion:
    parsed: BaseModel
    completion: AICompletionResult


def _business_block(business: BusinessContext) -> str:
    return wrap_untrusted("BUSINESS_PROFILE", business.model_dump_json(exclude_none=True))


def _strip_code_fences(text: str) -> str:
    stripped = text.strip()
    if stripped.startswith("```"):
        stripped = stripped.strip("`")
        if stripped[:4].lower() == "json":
            stripped = stripped[4:]
    return stripped.strip()


class ContentAgent:
    agent_type = "content"

    def __init__(self, gateway: AIGateway) -> None:
        self._gateway = gateway

    async def generate_brief(
        self,
        *,
        website_url: str,
        business: BusinessContext,
        primary_keyword: str,
        secondary_keywords: list[str],
        additional_instructions: str | None,
        language: str,
        country: str | None,
    ) -> ContentBriefGenerationResult:
        schema_json = json.dumps(ContentBrief.model_json_schema())
        instructions_block = (
            wrap_untrusted("ADDITIONAL_INSTRUCTIONS", additional_instructions) if additional_instructions else ""
        )
        locale = f"{language}/{country}" if country else language

        user_prompt = (
            f'Create an SEO content brief for the website {website_url} targeting the '
            f'primary keyword "{primary_keyword}" (secondary keywords: '
            f"{', '.join(secondary_keywords) or 'none supplied'}) for a {locale} audience.\n\n"
            f"Business profile:\n{_business_block(business)}\n\n"
            f"{instructions_block}\n\n"
            "Respond with ONLY a single JSON object matching this JSON Schema "
            f"(no prose, no markdown fences):\n{schema_json}\n\n{_NEVER_FABRICATE}"
        )

        messages = [AIMessage(role="system", content=SYSTEM_PREAMBLE), AIMessage(role="user", content=user_prompt)]
        result = await self._complete_with_schema(messages, ContentBrief)

        return ContentBriefGenerationResult(
            brief=result.parsed,
            provider=result.completion.provider,
            model=result.completion.model,
            prompt_version=BRIEF_PROMPT_VERSION,
            input_tokens=result.completion.input_tokens,
            output_tokens=result.completion.output_tokens,
            latency_ms=result.completion.latency_ms,
        )

    async def generate_draft(
        self,
        *,
        website_url: str,
        business: BusinessContext,
        brief: ContentBrief,
        language: str,
    ) -> ContentDraftGenerationResult:
        schema_json = json.dumps(ContentDraft.model_json_schema())
        brief_block = wrap_untrusted("CONTENT_BRIEF", brief.model_dump_json())

        user_prompt = (
            f"Write the full article for {website_url} as clean semantic HTML "
            "(h1/h2/h3/p/ul/ol/li only, no <html>/<body> wrapper) in "
            f"{language}, following this approved content brief exactly:\n\n{brief_block}\n\n"
            f"Business profile:\n{_business_block(business)}\n\n"
            "Respond with ONLY a single JSON object matching this JSON Schema "
            f"(no prose, no markdown fences):\n{schema_json}\n\n{_NEVER_FABRICATE}"
        )

        messages = [AIMessage(role="system", content=SYSTEM_PREAMBLE), AIMessage(role="user", content=user_prompt)]
        result = await self._complete_with_schema(messages, ContentDraft)

        return ContentDraftGenerationResult(
            draft=result.parsed,
            provider=result.completion.provider,
            model=result.completion.model,
            prompt_version=DRAFT_PROMPT_VERSION,
            input_tokens=result.completion.input_tokens,
            output_tokens=result.completion.output_tokens,
            latency_ms=result.completion.latency_ms,
        )

    async def _complete_with_schema(
        self, messages: list[AIMessage], schema_cls: type[BaseModel]
    ) -> _ParsedCompletion:
        """Calls the gateway and validates the output against `schema_cls`
        (spec §36 "output schemas ... validation ... model output
        sanitization"), with one corrective retry before giving up --
        never silently accepting or reshaping malformed output.
        """
        last_error: Exception | None = None

        for attempt in range(2):
            completion = await self._gateway.complete(messages, max_output_tokens=3000, temperature=0.4)
            cleaned = _strip_code_fences(completion.content)
            try:
                parsed = schema_cls.model_validate_json(cleaned)
                return _ParsedCompletion(parsed=parsed, completion=completion)
            except (ValidationError, json.JSONDecodeError) as exc:
                last_error = exc
                logger.warning(
                    "ai_output_schema_violation",
                    extra={"attempt": attempt, "schema": schema_cls.__name__},
                )
                messages = [
                    *messages,
                    AIMessage(
                        role="user",
                        content=(
                            "That response was not valid JSON matching the requested schema "
                            f"({exc}). Reply again with ONLY the corrected JSON object, "
                            "no prose, no markdown fences."
                        ),
                    ),
                ]

        raise AIResponseSchemaError(
            f"AI output did not match the {schema_cls.__name__} schema after one retry: {last_error}"
        )

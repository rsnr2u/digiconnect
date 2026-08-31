"""Competitor Gap Report (spec §20): "Produce: Competitor Gap Report."

Deterministic, like the opportunity/internal-link engines -- no AI call.
Both detectors below emit `type="competitor_gap"` (spec §12's already-
defined-but-undetected-until-now opportunity type, see
`app.opportunities.schemas.Opportunity`) rather than a bespoke shape, so
apps/api persists them into the existing `opportunities` table and they
show up in the existing opportunities UI for free.

Only 2 of spec §20's "Analyze: keywords, pages, content topics,
title/meta patterns, service coverage, content gaps, internal linking,
schema, visibility, authority signals" are built:

- **content topics / service coverage** -> `TopicGapDetector`
- **schema** -> `SchemaGapDetector`

The rest need data this product doesn't have yet: keyword rank/volume
comparison (keyword tracking exists as of this same phase, but volume is
never fabricated -- see `docs/keyword-competitor-engine.md`), internal
linking authority signals (needs a real link-graph/backlink data source,
not just an on-page crawl), and visibility/authority signals (domain
authority-style metrics need a paid third-party index this project
doesn't integrate). Building those now would mean inventing a score --
exactly what CLAUDE.md's "no invented precision" forbids.
"""

from __future__ import annotations

import logging

from app.competitors.schemas import CompetitorGapResponse, PageSummary, WebsiteContext
from app.opportunities.schemas import Opportunity
from app.shared.text import tokenize

logger = logging.getLogger(__name__)

MIN_PAGE_WORD_COUNT = 100
TOPIC_OVERLAP_THRESHOLD = 0.2
MAX_TOPIC_GAPS = 5


def _page_tokens(page: PageSummary) -> set[str]:
    parts = [
        page.title or "",
        " ".join(page.headings.get("h1", [])),
        " ".join(page.headings.get("h2", [])),
    ]
    return tokenize(" ".join(parts))


def _schema_types(page: PageSummary) -> set[str]:
    types: set[str] = set()
    for item in page.structured_data:
        value = item.get("@type")
        if isinstance(value, str):
            types.add(value)
        elif isinstance(value, list):
            types.update(v for v in value if isinstance(v, str))
    return types


class TopicGapDetector:
    """A substantial competitor page whose own topical words barely
    appear anywhere on the tenant's site is real, evidenced content the
    tenant may be missing -- not a guess at what "should" exist. Priority
    is boosted when the topic matches one of the website's own declared
    `main_services` (spec §7) -- a competitor visibly covering a service
    the business claims to offer is a sharper, more urgent gap than an
    unrelated topic.
    """

    def detect(
        self,
        website: WebsiteContext,
        website_pages: list[PageSummary],
        competitor_name: str,
        competitor_pages: list[PageSummary],
    ) -> list[Opportunity]:
        website_tokens: set[str] = set()
        for page in website_pages:
            website_tokens |= _page_tokens(page)

        service_tokens: set[str] = set()
        for service in website.main_services:
            service_tokens |= tokenize(service)

        candidates: list[tuple[float, PageSummary, set[str], bool]] = []
        for page in competitor_pages:
            if page.word_count < MIN_PAGE_WORD_COUNT:
                continue

            comp_tokens = _page_tokens(page)
            if not comp_tokens:
                continue

            overlap = len(comp_tokens & website_tokens) / len(comp_tokens)
            if overlap >= TOPIC_OVERLAP_THRESHOLD:
                continue

            matches_declared_service = bool(comp_tokens & service_tokens)
            candidates.append((overlap, page, comp_tokens - website_tokens, matches_declared_service))

        # Least-covered topics first; among ties, a declared-service match first.
        candidates.sort(key=lambda item: (item[0], not item[3]))

        opportunities = []
        for overlap, page, unique_terms, matches_declared_service in candidates[:MAX_TOPIC_GAPS]:
            terms = ", ".join(sorted(unique_terms)[:6])
            priority = "high" if matches_declared_service else "medium"
            opportunities.append(
                Opportunity(
                    type="competitor_gap",
                    title=f"{competitor_name} covers a topic you don't: {page.title or page.url}",
                    description=(
                        f"{competitor_name} has a {page.word_count}-word page on this topic "
                        f"(terms: {terms}) with little matching content on your site."
                    ),
                    evidence=[page.url],
                    priority=priority,
                    impact="high" if matches_declared_service else "medium",
                    difficulty="medium",
                    estimated_effort="medium",
                    recommended_action=f"Consider a dedicated page or content update covering: {terms}.",
                    page_url=None,
                )
            )

        return opportunities


class SchemaGapDetector:
    """Structured data types the competitor uses that the tenant's site
    doesn't -- evidenced by exactly which competitor page(s) use them.
    """

    def detect(
        self,
        website: WebsiteContext,
        website_pages: list[PageSummary],
        competitor_name: str,
        competitor_pages: list[PageSummary],
    ) -> list[Opportunity]:
        website_types: set[str] = set()
        for page in website_pages:
            website_types |= _schema_types(page)

        pages_by_type: dict[str, str] = {}
        for page in competitor_pages:
            for schema_type in _schema_types(page):
                if schema_type in website_types or schema_type in pages_by_type:
                    continue
                pages_by_type[schema_type] = page.url

        if not pages_by_type:
            return []

        missing_types = sorted(pages_by_type)
        evidence = [f"{t}: {pages_by_type[t]}" for t in missing_types]

        return [
            Opportunity(
                type="competitor_gap",
                title=f"{competitor_name} uses structured data you don't: {', '.join(missing_types)}",
                description=f"{competitor_name} marks up {len(missing_types)} schema.org type(s) not found anywhere on your site.",
                evidence=evidence,
                priority="low",
                impact="low",
                difficulty="easy",
                estimated_effort="low",
                recommended_action=f"Add {', '.join(missing_types)} structured data to relevant pages.",
                page_url=None,
            )
        ]


_DETECTORS: list[TopicGapDetector | SchemaGapDetector] = [TopicGapDetector(), SchemaGapDetector()]


def generate_gap_report(
    website_url: str,
    website: WebsiteContext,
    website_pages: list[PageSummary],
    competitor_name: str,
    competitor_url: str,
    competitor_pages: list[PageSummary],
) -> CompetitorGapResponse:
    opportunities: list[Opportunity] = []

    for detector in _DETECTORS:
        try:
            opportunities.extend(detector.detect(website, website_pages, competitor_name, competitor_pages))
        except Exception:  # noqa: BLE001 -- one detector failing must not take the others down
            logger.exception(
                "competitor_gap_detector_failed",
                extra={"detector": type(detector).__name__, "website_url": website_url, "competitor": competitor_name},
            )

    return CompetitorGapResponse(opportunities=opportunities)

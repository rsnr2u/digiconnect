"""Deterministic analysis of a GEO agent's raw answer text (spec §21).

Never another AI call -- extraction is plain regex/substring matching
over the model's own literal output, so it's cheap, reliable, and
testable without a live provider key (same reasoning as
`app.content.seo_check.compute_seo_check`). Confidence is derived from
*which kind* of match fired, not a model self-assessment (CLAUDE.md "no
invented precision"): an exact business-name match is the strongest
possible signal (1.0); a bare-domain-only match is weaker (0.7, the
model may be discussing the domain generically rather than recommending
the business); no match at all is 0.0.
"""

from __future__ import annotations

import re

from app.geo.schemas import Citation, CompetitorContext, CompetitorMention

_URL_RE = re.compile(r"https?://([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})(?:/[^\s)\]]*)?")
_BARE_DOMAIN_RE = re.compile(
    r"\b([a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)*\.(?:com|net|org|io|co|ai|dev|biz|info))\b", re.IGNORECASE
)

_EXCERPT_RADIUS = 60


def _normalize_domain(domain: str) -> str:
    return domain.lower().removeprefix("www.").rstrip("/")


def _word_boundary_match(haystack: str, needle: str) -> bool:
    needle = needle.strip()
    if not needle:
        return False
    return re.search(rf"\b{re.escape(needle)}\b", haystack, re.IGNORECASE) is not None


def _excerpt_around(text: str, term: str) -> str:
    match = re.search(re.escape(term), text, re.IGNORECASE)
    if not match:
        return ""
    start = max(0, match.start() - _EXCERPT_RADIUS)
    end = min(len(text), match.end() + _EXCERPT_RADIUS)
    return text[start:end].strip()


def detect_business_mention(answer: str, business_name: str | None, domain: str) -> tuple[bool, float]:
    """Returns (mentioned, confidence)."""
    if business_name and _word_boundary_match(answer, business_name):
        return True, 1.0
    if _word_boundary_match(answer, _normalize_domain(domain)):
        return True, 0.7
    return False, 0.0


def detect_competitor_mentions(answer: str, competitors: list[CompetitorContext]) -> list[CompetitorMention]:
    mentions: list[CompetitorMention] = []

    for competitor in competitors:
        if competitor.name and _word_boundary_match(answer, competitor.name):
            mentions.append(CompetitorMention(name=competitor.name, excerpt=_excerpt_around(answer, competitor.name)))
        elif competitor.domain and _word_boundary_match(answer, _normalize_domain(competitor.domain)):
            mentions.append(
                CompetitorMention(name=competitor.name, excerpt=_excerpt_around(answer, competitor.domain))
            )

    return mentions


def extract_citations(answer: str) -> list[Citation]:
    citations: list[Citation] = []
    seen: set[str] = set()

    for match in _URL_RE.finditer(answer):
        domain = _normalize_domain(match.group(1))
        if domain not in seen:
            seen.add(domain)
            citations.append(Citation(domain=domain, url=match.group(0)))

    for match in _BARE_DOMAIN_RE.finditer(answer):
        domain = _normalize_domain(match.group(1))
        if domain not in seen:
            seen.add(domain)
            citations.append(Citation(domain=domain, url=None))

    return citations


def compute_visibility_result(business_mentioned: bool, citations: list[Citation], domain: str) -> str:
    if business_mentioned:
        return "mentioned"
    normalized_domain = _normalize_domain(domain)
    if any(citation.domain == normalized_domain for citation in citations):
        return "cited"
    return "not_mentioned"

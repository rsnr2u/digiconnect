"""Internal Linking Engine (spec §18): "Analyze pages and recommend
internal links."

Built as a deterministic keyword/title-overlap scorer rather than an AI
agent -- see `app.agents.orchestrator`'s docstring for why. Two pages
that share enough significant words in their title/meta description/H1-H2
headings are considered topically related; the higher-relevance page's
own H1 (or title) becomes the suggested anchor text, and the shared terms
are the evidenced "reason" (spec: "Analyze pages and recommend internal
links" with anchor + relevance score + reason).
"""

from __future__ import annotations

from app.internal_links.schemas import (
    DiscoverInternalLinksResponse,
    InternalLinkSuggestion,
    PageLinkInput,
)
from app.shared.text import tokenize

RELEVANCE_THRESHOLD = 0.15


def _page_tokens(page: PageLinkInput) -> set[str]:
    parts = [page.title or "", page.meta_description or ""]
    for level in ("h1", "h2"):
        parts.extend(page.headings.get(level, []))
    return tokenize(" ".join(parts))


def _anchor_text(page: PageLinkInput) -> str:
    h1s = page.headings.get("h1") or []
    if h1s and h1s[0].strip():
        return h1s[0].strip()
    return page.title or page.url


def discover_internal_links(
    website_url: str,
    pages: list[PageLinkInput],
    max_suggestions_per_page: int = 5,
) -> DiscoverInternalLinksResponse:
    indexable = [p for p in pages if p.is_indexable]
    tokens_by_url = {p.normalized_url: _page_tokens(p) for p in indexable}

    suggestions: list[InternalLinkSuggestion] = []

    for source in indexable:
        source_tokens = tokens_by_url[source.normalized_url]
        if not source_tokens:
            continue

        candidates: list[tuple[float, set[str], PageLinkInput]] = []
        for target in indexable:
            if target.normalized_url == source.normalized_url:
                continue

            target_tokens = tokens_by_url[target.normalized_url]
            if not target_tokens:
                continue

            shared = source_tokens & target_tokens
            if not shared:
                continue

            score = len(shared) / len(source_tokens | target_tokens)
            if score < RELEVANCE_THRESHOLD:
                continue

            candidates.append((score, shared, target))

        candidates.sort(key=lambda item: item[0], reverse=True)

        for score, shared, target in candidates[:max_suggestions_per_page]:
            reason_terms = ", ".join(sorted(shared)[:5])
            suggestions.append(
                InternalLinkSuggestion(
                    # normalized_url, not url -- apps/api looks the
                    # suggestion back up against `crawled_pages` keyed by
                    # normalized_url (same convention DiscoverOpportunitiesJob
                    # uses for finding.page_url), so this must match that key
                    # exactly rather than the page's raw display URL.
                    source_url=source.normalized_url,
                    target_url=target.normalized_url,
                    anchor_text=_anchor_text(target),
                    relevance_score=round(score, 3),
                    reason=f"Shares topical terms ({reason_terms}) with {target.title or target.url}.",
                )
            )

    return DiscoverInternalLinksResponse(suggestions=suggestions)

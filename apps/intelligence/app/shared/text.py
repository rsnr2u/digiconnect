"""A small shared text-tokenization helper (CLAUDE.md "do not duplicate
business logic") -- used by both the Internal Linking Engine (Phase 7,
comparing a website's own pages to each other) and the Competitor Gap
engine (Phase 8, comparing a website's pages to a competitor's).
"""

from __future__ import annotations

import re

_WORD_RE = re.compile(r"[a-z0-9]+")

# Common English function/marketing words that would otherwise dominate
# every page's token set and make everything look "related"/"covered".
STOPWORDS = {
    "the", "a", "an", "and", "or", "for", "of", "to", "in", "on", "with",
    "is", "are", "how", "what", "why", "when", "where", "your", "our",
    "you", "we", "us", "at", "by", "from", "as", "it", "this", "that",
    "best", "top", "guide", "learn", "get", "new", "about", "vs", "into",
}


def tokenize(text: str) -> set[str]:
    """Lowercased, stopword-filtered, length>2 word tokens."""
    words = _WORD_RE.findall(text.lower())
    return {w for w in words if len(w) > 2 and w not in STOPWORDS}

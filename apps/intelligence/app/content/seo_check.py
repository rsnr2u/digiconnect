"""Deterministic SEO self-check of a generated draft (spec §17). Reuses
the same "parse HTML with BeautifulSoup, count/inspect real tags" shape
as Phase 5's heading/content analyzers (app/seo/analyzers/), just applied
to a generated draft's HTML rather than a crawled page's.
"""

from __future__ import annotations

from bs4 import BeautifulSoup

from app.content.schemas import SeoCheck


def compute_seo_check(body_html: str, title: str, primary_keyword: str) -> SeoCheck:
    soup = BeautifulSoup(body_html, "lxml")
    text = soup.get_text(" ", strip=True)
    word_count = len(text.split())

    keyword = primary_keyword.strip().lower()
    keyword_count = text.lower().count(keyword) if keyword else 0

    h1 = soup.find("h1")
    heading_counts = {tag: len(soup.find_all(tag)) for tag in ("h1", "h2", "h3")}

    score = 0
    if word_count >= 300:
        score += 30
    elif word_count >= 150:
        score += 15

    title_has_keyword = bool(keyword) and keyword in title.lower()
    if title_has_keyword:
        score += 20

    if keyword_count >= 2:
        score += 20
    elif keyword_count >= 1:
        score += 10

    if heading_counts["h2"] >= 2:
        score += 15

    if h1 is not None:
        score += 15

    h1_has_keyword = bool(keyword) and h1 is not None and keyword in h1.get_text(strip=True).lower()

    return SeoCheck(
        word_count=word_count,
        primary_keyword_count=keyword_count,
        primary_keyword_in_title=title_has_keyword,
        primary_keyword_in_h1=h1_has_keyword,
        heading_counts=heading_counts,
        score=min(score, 100),
    )

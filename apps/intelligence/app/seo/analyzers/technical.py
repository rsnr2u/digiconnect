from __future__ import annotations

from app.seo.schemas import Finding, PageInput

SLOW_RESPONSE_MS = 2000


class TechnicalAnalyzer:
    category = "technical"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []

        for page in pages:
            if page.error:
                findings.append(Finding(
                    category=self.category, severity="critical", page=page.url,
                    issue=f"Could not be fetched: {page.error}",
                    recommendation="Make sure the page is reachable and returns a normal HTTP response.",
                    score_impact=10,
                ))
                continue

            if page.status_code is not None and page.status_code >= 500:
                findings.append(Finding(
                    category=self.category, severity="critical", page=page.url,
                    issue=f"Server error (HTTP {page.status_code}).",
                    recommendation="Investigate the server error -- this page is likely broken for visitors too.",
                    score_impact=10,
                ))
            elif page.status_code is not None and page.status_code >= 400:
                findings.append(Finding(
                    category=self.category, severity="high", page=page.url,
                    issue=f"Broken page (HTTP {page.status_code}).",
                    recommendation="Fix or remove links to this page, or restore the page itself.",
                    score_impact=8,
                ))

            if not page.is_indexable and (page.status_code is None or page.status_code < 400):
                reason = "a noindex directive" if _has_noindex(page) else "robots.txt or another signal"
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue=f"Not indexable, due to {reason}.",
                    recommendation="If this page should rank, remove the directive blocking it from search engines.",
                    score_impact=5,
                ))

            if page.canonical_url and _normalize_for_compare(page.canonical_url) != _normalize_for_compare(page.url):
                findings.append(Finding(
                    category=self.category, severity="low", page=page.url,
                    issue=f"Canonical URL points elsewhere ({page.canonical_url}).",
                    recommendation="Confirm this is intentional -- an unintentional canonical hides this page from search results.",
                    score_impact=2,
                ))

            if page.response_time_ms is not None and page.response_time_ms > SLOW_RESPONSE_MS:
                findings.append(Finding(
                    category=self.category, severity="low", page=page.url,
                    issue=f"Slow response time ({page.response_time_ms}ms).",
                    recommendation="Investigate server/hosting performance -- slow pages hurt both rankings and conversions.",
                    score_impact=2,
                ))

        return findings


def _has_noindex(page: PageInput) -> bool:
    for signal in (page.meta_robots, page.x_robots_tag):
        if signal and "noindex" in signal.lower():
            return True
    return False


def _normalize_for_compare(url: str) -> str:
    return url.rstrip("/").lower()

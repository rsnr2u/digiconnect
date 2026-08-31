from __future__ import annotations

from urllib.parse import urlsplit, urlunsplit

from app.seo.schemas import Finding, PageInput

MANY_LINKS_THRESHOLD = 150


def _normalize(url: str) -> str:
    parts = urlsplit(url)
    path = parts.path.rstrip("/") or "/"
    return urlunsplit((parts.scheme.lower(), parts.netloc.lower(), path, "", ""))


class LinkAnalyzer:
    category = "links"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []

        by_normalized_url = {_normalize(page.url): page for page in pages}
        incoming: dict[str, int] = {key: 0 for key in by_normalized_url}

        for page in pages:
            internal_links = [link for link in page.links if link.is_internal]

            if len(internal_links) > MANY_LINKS_THRESHOLD:
                findings.append(Finding(
                    category=self.category, severity="low", page=page.url,
                    issue=f"Very high number of links on this page ({len(internal_links)}).",
                    recommendation="Consider trimming navigation/footer links so the important ones stand out.",
                    score_impact=1,
                ))

            for link in internal_links:
                target = _normalize(link.href)
                target_page = by_normalized_url.get(target)

                if target_page is None:
                    continue  # not among the crawled pages -- could just be past max_pages/max_depth, not necessarily broken

                if target != _normalize(page.url):
                    incoming[target] = incoming.get(target, 0) + 1

                if target_page.status_code is not None and target_page.status_code >= 400:
                    findings.append(Finding(
                        category=self.category, severity="high", page=page.url,
                        issue=f"Links to a broken page (HTTP {target_page.status_code}): {link.href}",
                        recommendation="Update or remove this link.",
                        score_impact=3,
                    ))

        for page in pages:
            if page.depth == 0:
                continue  # the crawl's own start page is reachable by definition
            key = _normalize(page.url)
            if incoming.get(key, 0) == 0:
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue="Orphan page -- no other crawled page links to it internally.",
                    recommendation="Link to this page from relevant content or navigation so search engines and visitors can find it.",
                    score_impact=3,
                ))

        return findings

from __future__ import annotations

from app.seo.schemas import Finding, PageInput

THIN_CONTENT_WORDS = 300
VERY_THIN_CONTENT_WORDS = 100


class ContentAnalyzer:
    category = "content"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []

        for page in pages:
            if page.error or (page.status_code and page.status_code >= 400):
                continue

            if page.word_count < VERY_THIN_CONTENT_WORDS:
                findings.append(Finding(
                    category=self.category, severity="high", page=page.url,
                    issue=f"Very little content ({page.word_count} words).",
                    recommendation="Add substantive, unique content -- thin pages rarely rank.",
                    score_impact=6,
                ))
            elif page.word_count < THIN_CONTENT_WORDS:
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue=f"Thin content ({page.word_count} words).",
                    recommendation=f"Expand this page's content -- aim for at least {THIN_CONTENT_WORDS} words of substantive text where the topic warrants it.",
                    score_impact=3,
                ))

        return findings

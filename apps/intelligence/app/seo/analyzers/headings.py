from __future__ import annotations

from app.seo.schemas import Finding, PageInput


class HeadingAnalyzer:
    category = "headings"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []

        for page in pages:
            if page.error or (page.status_code and page.status_code >= 400):
                continue

            h1s = page.headings.get("h1", [])

            if len(h1s) == 0:
                findings.append(Finding(
                    category=self.category, severity="high", page=page.url,
                    issue="Missing H1 heading.",
                    recommendation="Add exactly one H1 that describes the page's main topic.",
                    score_impact=4,
                ))
            elif len(h1s) > 1:
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue=f"{len(h1s)} H1 headings found -- should be exactly one.",
                    recommendation="Keep a single H1 and demote the others to H2/H3.",
                    score_impact=2,
                ))

            present_levels = [level for level in range(1, 7) if page.headings.get(f"h{level}")]
            for previous, current in zip(present_levels, present_levels[1:]):
                if current - previous > 1:
                    findings.append(Finding(
                        category=self.category, severity="low", page=page.url,
                        issue=f"Heading levels skip from H{previous} to H{current}.",
                        recommendation="Keep heading levels sequential (don't skip a level) for a clear document outline.",
                        score_impact=1,
                    ))
                    break  # one finding per page for this issue is enough signal

        return findings

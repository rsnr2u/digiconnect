from __future__ import annotations

from app.seo.schemas import Finding, PageInput


class ImageAnalyzer:
    category = "images"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []

        for page in pages:
            if not page.images:
                continue

            missing_alt = [img for img in page.images if not img.alt or not img.alt.strip()]

            if missing_alt:
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue=f"{len(missing_alt)} of {len(page.images)} image(s) missing alt text.",
                    recommendation="Add descriptive alt text -- it helps accessibility and lets search engines understand the image.",
                    score_impact=min(len(missing_alt), 5),
                ))

        return findings

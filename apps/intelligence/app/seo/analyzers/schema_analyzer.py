from __future__ import annotations

from app.seo.schemas import Finding, PageInput


class SchemaAnalyzer:
    category = "schema"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []

        for page in pages:
            if page.error or (page.status_code and page.status_code >= 400):
                continue

            if not page.structured_data:
                findings.append(Finding(
                    category=self.category, severity="low", page=page.url,
                    issue="No structured data (JSON-LD) found.",
                    recommendation="Add relevant schema.org markup (e.g. Organization, Article, Product) to help search engines and AI answer engines understand this page.",
                    score_impact=2,
                ))
            else:
                missing_type = [item for item in page.structured_data if not isinstance(item, dict) or not item.get("@type")]
                if missing_type:
                    findings.append(Finding(
                        category=self.category, severity="low", page=page.url,
                        issue="Structured data block is missing an \"@type\".",
                        recommendation="Every JSON-LD block should declare a valid schema.org @type.",
                        score_impact=1,
                    ))

        return findings

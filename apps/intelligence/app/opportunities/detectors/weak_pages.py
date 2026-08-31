from __future__ import annotations

from collections import defaultdict

from app.opportunities.schemas import FindingInput, Opportunity, PageSummaryInput, WebsiteContext

CRITICAL_THRESHOLD = 30
HIGH_THRESHOLD = 15
MEDIUM_THRESHOLD = 6


class WeakPageDetector:
    """A page with a pile of SEO findings is a real, evidenced "weak
    page" (spec §12) -- the evidence is exactly which findings, not a
    guess.
    """

    def detect(
        self,
        website_url: str,
        website: WebsiteContext,
        pages: list[PageSummaryInput],
        findings: list[FindingInput],
    ) -> list[Opportunity]:
        by_page: dict[str, list[FindingInput]] = defaultdict(list)
        for finding in findings:
            if finding.page:
                by_page[finding.page].append(finding)

        opportunities: list[Opportunity] = []

        for page_url, page_findings in by_page.items():
            total_impact = sum(f.score_impact for f in page_findings)

            if total_impact < MEDIUM_THRESHOLD:
                continue

            if total_impact >= CRITICAL_THRESHOLD:
                priority, impact = "critical", "high"
            elif total_impact >= HIGH_THRESHOLD:
                priority, impact = "high", "high"
            else:
                priority, impact = "medium", "medium"

            opportunities.append(Opportunity(
                type="weak_page",
                title=f"Strengthen {page_url}",
                description=f"This page has {len(page_findings)} SEO finding(s) totaling {total_impact} points of impact.",
                evidence=[f"[{f.severity}] {f.issue}" for f in page_findings],
                priority=priority,
                impact=impact,
                difficulty="medium",
                estimated_effort="medium",
                recommended_action="Work through this page's findings, starting with the highest-severity ones.",
                page_url=page_url,
            ))

        return opportunities

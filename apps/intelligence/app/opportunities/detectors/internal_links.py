from __future__ import annotations

from app.opportunities.schemas import FindingInput, Opportunity, PageSummaryInput, WebsiteContext


class InternalLinkOpportunityDetector:
    """Turns LinkAnalyzer's orphan-page findings (Phase 5) into an
    actionable opportunity -- an orphan page is exactly spec §12's
    "internal-link opportunity": real, already-evidenced, no new data
    needed.
    """

    def detect(
        self,
        website_url: str,
        website: WebsiteContext,
        pages: list[PageSummaryInput],
        findings: list[FindingInput],
    ) -> list[Opportunity]:
        orphan_findings = [
            f for f in findings
            if f.category == "links" and "Orphan page" in f.issue and f.page
        ]

        return [
            Opportunity(
                type="internal_link_opportunity",
                title=f"Link to {f.page} from relevant content",
                description="No other crawled page links to this one internally, so search engines and visitors may never find it.",
                evidence=[f.issue],
                priority="medium",
                impact="medium",
                difficulty="easy",
                estimated_effort="low",
                recommended_action="Add an internal link to this page from a relevant, already-linked page (navigation, a related article, or a hub page).",
                page_url=f.page,
            )
            for f in orphan_findings
        ]

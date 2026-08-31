from __future__ import annotations

from app.opportunities.schemas import FindingInput, Opportunity, PageSummaryInput, WebsiteContext

SITE_WIDE_THRESHOLD = 0.5  # if at least half the site is missing schema, one opportunity beats one per page
MAX_INDIVIDUAL_OPPORTUNITIES = 10


class SchemaOpportunityDetector:
    def detect(
        self,
        website_url: str,
        website: WebsiteContext,
        pages: list[PageSummaryInput],
        findings: list[FindingInput],
    ) -> list[Opportunity]:
        missing_schema = [
            f for f in findings
            if f.category == "schema" and "No structured data" in f.issue and f.page
        ]

        crawled_page_count = len([p for p in pages if p.status_code and p.status_code < 400])

        if not missing_schema or crawled_page_count == 0:
            return []

        if len(missing_schema) / crawled_page_count >= SITE_WIDE_THRESHOLD:
            return [Opportunity(
                type="schema_opportunity",
                title="Add structured data site-wide",
                description=f"{len(missing_schema)} of {crawled_page_count} crawled pages have no schema.org structured data.",
                evidence=[f.page for f in missing_schema[:MAX_INDIVIDUAL_OPPORTUNITIES] if f.page],
                priority="medium",
                impact="medium",
                difficulty="medium",
                estimated_effort="medium",
                recommended_action="Add relevant schema.org markup (Organization, Article, Product, LocalBusiness, ...) across templates so it applies site-wide.",
                page_url=None,
            )]

        return [
            Opportunity(
                type="schema_opportunity",
                title=f"Add structured data to {f.page}",
                description="This page has no schema.org structured data.",
                evidence=[f.issue],
                priority="low",
                impact="low",
                difficulty="easy",
                estimated_effort="low",
                recommended_action="Add relevant schema.org markup (e.g. Article, Product, FAQPage) to this page.",
                page_url=f.page,
            )
            for f in missing_schema[:MAX_INDIVIDUAL_OPPORTUNITIES]
        ]

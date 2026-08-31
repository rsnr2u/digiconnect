"""AeoOpportunityDetector (spec §12/§22) -- turns the same question-
heading/FAQ-schema signal `app.seo.analyzers.aeo.AeoAnalyzer` uses for
scoring into actionable `Opportunity` rows (type `ai_visibility_gap`,
reserved for exactly this since Phase 6 -- see `App\\Enums\\OpportunityType`).

Also covers spec §22's "entity coverage" recommendation: a business
service the website itself declares (spec §7 `main_services`) but that
never appears in any crawled page's headings is a real, evidenced content
gap for AI answer engines (which lean heavily on heading/entity structure
to decide what a page is "about").

Deterministic and rule-based, like every other detector in this package
-- no LLM call.
"""

from __future__ import annotations

from app.opportunities.schemas import FindingInput, Opportunity, PageSummaryInput, WebsiteContext
from app.seo.analyzers.aeo import is_question_heading

_QA_SCHEMA_TYPES = {"FAQPage", "QAPage", "HowTo"}


def _has_qa_schema(page: PageSummaryInput) -> bool:
    return any(isinstance(item, dict) and item.get("@type") in _QA_SCHEMA_TYPES for item in page.structured_data)


def _question_headings(page: PageSummaryInput) -> list[str]:
    return [
        heading
        for level_headings in page.headings.values()
        for heading in level_headings
        if is_question_heading(heading)
    ]


class AeoOpportunityDetector:
    """Spec §22: discover FAQ opportunities, missing structured answers,
    and entity-coverage gaps from already-crawled page data.
    """

    def detect(
        self,
        website_url: str,
        website: WebsiteContext,
        pages: list[PageSummaryInput],
        findings: list[FindingInput],
    ) -> list[Opportunity]:
        opportunities: list[Opportunity] = []

        any_question_content = False
        any_qa_schema = False

        for page in pages:
            questions = _question_headings(page)
            has_qa_schema = _has_qa_schema(page)

            if questions:
                any_question_content = True
            if has_qa_schema:
                any_qa_schema = True

            if questions and not has_qa_schema:
                opportunities.append(Opportunity(
                    type="ai_visibility_gap",
                    title="Add FAQ schema for existing question content",
                    description=(
                        f"This page already asks {len(questions)} question-shaped heading(s) but has no "
                        "FAQPage/QAPage/HowTo structured data, so AI answer engines can't reliably extract "
                        "the answers."
                    ),
                    evidence=questions[:5],
                    priority="high",
                    impact="high",
                    difficulty="easy",
                    estimated_effort="low",
                    recommended_action="Add FAQPage (or QAPage/HowTo) JSON-LD schema wrapping the existing question/answer content on this page.",
                    page_url=page.url,
                ))

        if not any_question_content and not any_qa_schema and pages:
            opportunities.append(Opportunity(
                type="ai_visibility_gap",
                title="No conversational/FAQ content found site-wide",
                description="No crawled page has a question-shaped heading or FAQ/QA structured data anywhere on this site.",
                evidence=["No question-shaped heading or FAQPage/QAPage/HowTo schema found on any crawled page."],
                priority="high",
                impact="high",
                difficulty="medium",
                estimated_effort="medium",
                recommended_action="Add an FAQ section with real, accurate answers to key pages, and mark it up with FAQPage schema (spec §22).",
                page_url=None,
            ))

        all_heading_text = " ".join(
            heading.lower()
            for page in pages
            for level_headings in page.headings.values()
            for heading in level_headings
        )

        for service in website.main_services:
            if service.strip() and service.strip().lower() not in all_heading_text:
                opportunities.append(Opportunity(
                    type="ai_visibility_gap",
                    title=f'Add entity coverage for "{service}"',
                    description=(
                        f'This business declares "{service}" as one of its main services, but no crawled '
                        "page's headings mention it -- AI answer engines lean on heading/entity structure to "
                        "understand what a page covers."
                    ),
                    evidence=[f'"{service}" does not appear in any crawled page heading.'],
                    priority="medium",
                    impact="medium",
                    difficulty="medium",
                    estimated_effort="medium",
                    recommended_action=f'Create or update a page with a clear heading covering "{service}" as its own topic.',
                    page_url=None,
                ))

        return opportunities

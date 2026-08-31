"""AeoAnalyzer (spec §11/§22) -- Answer Engine Optimization findings from
already-crawled page data: question-shaped headings and FAQ/QAPage/HowTo
structured data. Deterministic, like every other analyzer in this
package -- no LLM call, since detecting an existing heading/schema shape
needs no generation, only pattern matching over data the crawler already
extracted.

Distinct from `app.opportunities.detectors.aeo.AeoOpportunityDetector`,
which turns the same kind of signal into an actionable `Opportunity` row
-- this one produces per-page/site-wide findings that feed the "aeo"
score subscore, mirroring how SchemaAnalyzer (score) and
SchemaOpportunityDetector (opportunity) are two separate but related
pieces already in this codebase for schema.
"""

from __future__ import annotations

import re

from app.seo.schemas import Finding, PageInput

_QA_SCHEMA_TYPES = {"FAQPage", "QAPage", "HowTo"}
_QUESTION_WORDS = (
    "what", "why", "how", "when", "where", "who", "which",
    "can", "is", "are", "does", "do", "will", "should",
)


def is_question_heading(text: str) -> bool:
    stripped = text.strip()
    if not stripped:
        return False
    if stripped.endswith("?"):
        return True

    first_word = re.split(r"\s+", stripped, maxsplit=1)[0].lower().strip(".,:;!?")
    return first_word in _QUESTION_WORDS


def _has_qa_schema(page: PageInput) -> bool:
    return any(isinstance(item, dict) and item.get("@type") in _QA_SCHEMA_TYPES for item in page.structured_data)


def _question_headings(page: PageInput) -> list[str]:
    return [
        heading
        for level_headings in page.headings.values()
        for heading in level_headings
        if is_question_heading(heading)
    ]


class AeoAnalyzer:
    category = "aeo"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []
        site_has_question_content = False
        site_has_qa_schema = False
        any_valid_page = False

        for page in pages:
            if page.error or (page.status_code and page.status_code >= 400):
                continue

            any_valid_page = True
            questions = _question_headings(page)
            has_qa_schema = _has_qa_schema(page)

            if questions:
                site_has_question_content = True
            if has_qa_schema:
                site_has_qa_schema = True

            if questions and not has_qa_schema:
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue=f"This page has {len(questions)} question-shaped heading(s) but no FAQPage/QAPage/HowTo structured data.",
                    recommendation="Add FAQPage (or QAPage/HowTo) JSON-LD schema so AI answer engines can extract this content directly (spec §22).",
                    score_impact=3,
                ))

        # Never fires when every page was broken/skipped -- no legitimate
        # content was actually evaluated, so there's nothing honest to
        # conclude either way (same "don't score from zero real data"
        # reasoning as a zero-page crawl, see docs/seo-engine.md).
        if any_valid_page and not site_has_question_content and not site_has_qa_schema:
            findings.append(Finding(
                category=self.category, severity="high", page=None,
                issue="No page on this site has any question-shaped heading or FAQ/QA structured data.",
                recommendation="Add an FAQ section with real, accurate answers to at least one key page to improve visibility in AI-generated answers (spec §22).",
                score_impact=10,
            ))

        return findings

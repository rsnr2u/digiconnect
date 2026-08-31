from __future__ import annotations

from collections import defaultdict

from app.seo.schemas import Finding, PageInput

TITLE_MIN = 15
TITLE_MAX = 60
DESCRIPTION_MIN = 50
DESCRIPTION_MAX = 160


class MetadataAnalyzer:
    category = "metadata"

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]:
        findings: list[Finding] = []
        titles: dict[str, list[str]] = defaultdict(list)
        descriptions: dict[str, list[str]] = defaultdict(list)

        for page in pages:
            if not page.title:
                findings.append(Finding(
                    category=self.category, severity="high", page=page.url,
                    issue="Missing page title.",
                    recommendation="Add a unique, descriptive <title> tag.",
                    score_impact=6,
                ))
            else:
                length = len(page.title)
                titles[page.title.strip().lower()].append(page.url)
                if length < TITLE_MIN:
                    findings.append(Finding(
                        category=self.category, severity="low", page=page.url,
                        issue=f"Title is short ({length} characters).",
                        recommendation=f"Expand the title to describe the page (aim for {TITLE_MIN}-{TITLE_MAX} characters).",
                        score_impact=1,
                    ))
                elif length > TITLE_MAX:
                    findings.append(Finding(
                        category=self.category, severity="low", page=page.url,
                        issue=f"Title is long ({length} characters) and may be truncated in search results.",
                        recommendation=f"Shorten the title to under {TITLE_MAX} characters.",
                        score_impact=1,
                    ))

            if not page.meta_description:
                findings.append(Finding(
                    category=self.category, severity="medium", page=page.url,
                    issue="Missing meta description.",
                    recommendation="Create a unique meta description.",
                    score_impact=4,
                ))
            else:
                length = len(page.meta_description)
                descriptions[page.meta_description.strip().lower()].append(page.url)
                if length < DESCRIPTION_MIN:
                    findings.append(Finding(
                        category=self.category, severity="low", page=page.url,
                        issue=f"Meta description is short ({length} characters).",
                        recommendation=f"Expand it to summarize the page (aim for {DESCRIPTION_MIN}-{DESCRIPTION_MAX} characters).",
                        score_impact=1,
                    ))
                elif length > DESCRIPTION_MAX:
                    findings.append(Finding(
                        category=self.category, severity="low", page=page.url,
                        issue=f"Meta description is long ({length} characters) and may be truncated.",
                        recommendation=f"Shorten it to under {DESCRIPTION_MAX} characters.",
                        score_impact=1,
                    ))

        findings.extend(_duplicate_findings(titles, "title", self.category))
        findings.extend(_duplicate_findings(descriptions, "meta description", self.category))

        return findings


def _duplicate_findings(groups: dict[str, list[str]], label: str, category: str) -> list[Finding]:
    findings: list[Finding] = []
    for urls in groups.values():
        if len(urls) > 1:
            findings.append(Finding(
                category=category, severity="medium", page=None,
                issue=f"{len(urls)} pages share the same {label}: {', '.join(urls)}.",
                recommendation=f"Give each page a unique {label} describing that specific page.",
                score_impact=3,
            ))
    return findings

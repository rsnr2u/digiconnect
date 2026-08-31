from app.opportunities.detectors.schema_gaps import SchemaOpportunityDetector
from tests.opportunities.conftest import make_finding, make_page, make_website


def test_emits_one_site_wide_opportunity_when_most_pages_lack_schema():
    detector = SchemaOpportunityDetector()
    pages = [make_page(url=f"https://acme.com/{i}", status_code=200) for i in range(4)]
    findings = [
        make_finding(category="schema", page=p.url, issue="No structured data (JSON-LD) found.")
        for p in pages[:3]
    ]

    opportunities = detector.detect("https://acme.com/", make_website(), pages, findings)

    assert len(opportunities) == 1
    assert opportunities[0].page_url is None
    assert "site-wide" in opportunities[0].title.lower()


def test_emits_one_opportunity_per_page_when_only_a_few_are_missing_schema():
    detector = SchemaOpportunityDetector()
    pages = [make_page(url=f"https://acme.com/{i}", status_code=200) for i in range(10)]
    findings = [make_finding(category="schema", page=pages[0].url, issue="No structured data (JSON-LD) found.")]

    opportunities = detector.detect("https://acme.com/", make_website(), pages, findings)

    assert len(opportunities) == 1
    assert opportunities[0].page_url == pages[0].url


def test_no_opportunities_when_nothing_is_missing_schema():
    detector = SchemaOpportunityDetector()

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], [])

    assert opportunities == []

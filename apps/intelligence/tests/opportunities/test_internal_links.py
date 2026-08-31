from app.opportunities.detectors.internal_links import InternalLinkOpportunityDetector
from tests.opportunities.conftest import make_finding, make_page, make_website


def test_flags_an_orphan_page():
    detector = InternalLinkOpportunityDetector()
    findings = [make_finding(category="links", page="https://acme.com/orphan", issue="Orphan page -- no other crawled page links to it internally.")]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert len(opportunities) == 1
    assert opportunities[0].type == "internal_link_opportunity"
    assert opportunities[0].page_url == "https://acme.com/orphan"


def test_ignores_unrelated_link_findings():
    detector = InternalLinkOpportunityDetector()
    findings = [make_finding(category="links", page="https://acme.com/a", issue="Links to a broken page.")]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert opportunities == []


def test_ignores_findings_from_other_categories():
    detector = InternalLinkOpportunityDetector()
    findings = [make_finding(category="content", page="https://acme.com/a", issue="Orphan page mentioned in passing.")]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert opportunities == []

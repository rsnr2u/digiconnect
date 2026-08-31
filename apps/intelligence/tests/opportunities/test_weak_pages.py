from app.opportunities.detectors.weak_pages import WeakPageDetector
from tests.opportunities.conftest import make_finding, make_page, make_website


def test_flags_a_page_with_enough_accumulated_impact():
    detector = WeakPageDetector()
    findings = [
        make_finding(page="https://acme.com/a", score_impact=4),
        make_finding(page="https://acme.com/a", score_impact=6),
    ]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert len(opportunities) == 1
    assert opportunities[0].page_url == "https://acme.com/a"
    assert len(opportunities[0].evidence) == 2


def test_does_not_flag_a_page_with_minor_findings():
    detector = WeakPageDetector()
    findings = [make_finding(page="https://acme.com/a", score_impact=2)]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert opportunities == []


def test_escalates_priority_with_impact():
    detector = WeakPageDetector()
    findings = [make_finding(page="https://acme.com/a", score_impact=35)]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert opportunities[0].priority == "critical"


def test_ignores_site_wide_findings_with_no_page():
    detector = WeakPageDetector()
    findings = [make_finding(page=None, score_impact=50)]

    opportunities = detector.detect("https://acme.com/", make_website(), [make_page()], findings)

    assert opportunities == []

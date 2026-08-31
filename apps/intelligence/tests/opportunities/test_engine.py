from app.opportunities.engine import discover_opportunities
from tests.opportunities.conftest import make_finding, make_page, make_website


def test_combines_opportunities_from_multiple_detectors():
    website = make_website(business_type="local_business")
    pages = [make_page(structured_data=[])]
    findings = [make_finding(category="schema", page="https://acme.com/", issue="No structured data (JSON-LD) found.")]

    result = discover_opportunities("https://acme.com/", website, pages, findings)

    types = {o.type for o in result.opportunities}
    assert "schema_opportunity" in types
    assert "local_seo_opportunity" in types


def test_a_clean_site_has_no_opportunities():
    # FAQPage schema included so AeoOpportunityDetector (Phase 9) doesn't
    # flag "no conversational content site-wide" -- this fixture is meant
    # to be clean across every registered detector.
    page = make_page(structured_data=[{"@type": "FAQPage"}])

    result = discover_opportunities("https://acme.com/", make_website(), [page], [])

    assert result.opportunities == []


def test_one_broken_detector_does_not_prevent_the_others_from_running(monkeypatch):
    from app.opportunities import engine as engine_module

    def boom(*args, **kwargs):
        raise RuntimeError("broken detector")

    monkeypatch.setattr(engine_module._DETECTORS[0], "detect", boom)
    website = make_website(business_type="local_business")

    result = discover_opportunities("https://acme.com/", website, [make_page(structured_data=[])], [])

    assert any(o.type == "local_seo_opportunity" for o in result.opportunities)

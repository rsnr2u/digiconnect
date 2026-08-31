from app.opportunities.detectors.aeo import AeoOpportunityDetector
from tests.opportunities.conftest import make_page, make_website


def test_flags_a_page_with_question_headings_but_no_faq_schema():
    detector = AeoOpportunityDetector()
    website = make_website()
    page = make_page(headings={"h2": ["How much does this cost?"]}, structured_data=[])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    per_page = [o for o in opportunities if o.page_url == page.url]
    assert len(per_page) == 1
    assert per_page[0].type == "ai_visibility_gap"
    assert "How much does this cost?" in per_page[0].evidence


def test_does_not_flag_a_page_with_question_headings_and_faq_schema():
    detector = AeoOpportunityDetector()
    website = make_website()
    page = make_page(headings={"h2": ["How much does this cost?"]}, structured_data=[{"@type": "FAQPage"}])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    assert opportunities == []


def test_flags_site_wide_when_no_question_content_exists_anywhere():
    detector = AeoOpportunityDetector()
    website = make_website()
    page = make_page(headings={"h1": ["Welcome"]}, structured_data=[])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    site_wide = [o for o in opportunities if o.page_url is None and "site-wide" in o.title.lower()]
    assert len(site_wide) == 1


def test_flags_a_declared_service_not_covered_by_any_heading():
    detector = AeoOpportunityDetector()
    website = make_website(main_services=["Web Design", "SEO Consulting"])
    page = make_page(headings={"h1": ["Web Design in Austin"]}, structured_data=[{"@type": "FAQPage"}])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    entity_gaps = {o.title for o in opportunities if "entity coverage" in o.title.lower()}
    assert 'Add entity coverage for "SEO Consulting"' in entity_gaps
    assert 'Add entity coverage for "Web Design"' not in entity_gaps


def test_no_entity_gap_opportunities_when_no_services_are_declared():
    detector = AeoOpportunityDetector()
    website = make_website(main_services=[])
    page = make_page(headings={"h1": ["Welcome"]}, structured_data=[{"@type": "FAQPage"}])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    assert not any("entity coverage" in o.title.lower() for o in opportunities)

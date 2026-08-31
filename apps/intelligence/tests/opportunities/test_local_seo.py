from app.opportunities.detectors.local_seo import LocalSeoOpportunityDetector
from tests.opportunities.conftest import make_page, make_website


def test_flags_a_local_business_with_no_business_schema():
    detector = LocalSeoOpportunityDetector()
    # NAP fields declared so only the schema-presence opportunity fires,
    # isolating this test's original assertion (see test_complete_nap
    # tests below for the NAP-completeness checks added in Phase 9).
    website = make_website(
        business_type="local_business", address="123 Main St", phone="+1-555-0100", opening_hours={"mon": "9-5"},
    )

    opportunities = detector.detect("https://acme.com/", website, [make_page(structured_data=[])], [])

    assert len(opportunities) == 1
    assert opportunities[0].type == "local_seo_opportunity"
    assert "structured data" in opportunities[0].title.lower()


def test_does_not_flag_a_local_business_that_already_has_business_schema_and_complete_nap():
    detector = LocalSeoOpportunityDetector()
    website = make_website(
        business_type="local_business", address="123 Main St", phone="+1-555-0100", opening_hours={"mon": "9-5"},
    )
    page = make_page(structured_data=[{"@type": "LocalBusiness", "name": "Acme"}])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    assert opportunities == []


def test_flags_incomplete_nap_information():
    detector = LocalSeoOpportunityDetector()
    website = make_website(business_type="local_business", address=None, phone="+1-555-0100", opening_hours={})
    page = make_page(structured_data=[{"@type": "LocalBusiness", "name": "Acme"}])

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    assert len(opportunities) == 1
    assert "NAP" in opportunities[0].title
    assert "address" in opportunities[0].description
    assert "opening hours" in opportunities[0].description


def test_flags_a_declared_service_area_with_no_matching_page():
    detector = LocalSeoOpportunityDetector()
    website = make_website(
        business_type="local_business", address="123 Main St", phone="+1-555-0100",
        opening_hours={"mon": "9-5"}, service_areas=["Austin"],
    )
    page = make_page(structured_data=[{"@type": "LocalBusiness", "name": "Acme"}], headings={"h1": ["Welcome"]})

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    assert len(opportunities) == 1
    assert "Austin" in opportunities[0].title


def test_does_not_flag_a_service_area_that_already_has_a_matching_page():
    detector = LocalSeoOpportunityDetector()
    website = make_website(
        business_type="local_business", address="123 Main St", phone="+1-555-0100",
        opening_hours={"mon": "9-5"}, service_areas=["Austin"],
    )
    page = make_page(
        structured_data=[{"@type": "LocalBusiness", "name": "Acme"}],
        headings={"h1": ["Web Design in Austin"]},
    )

    opportunities = detector.detect("https://acme.com/", website, [page], [])

    assert opportunities == []


def test_never_fires_for_a_non_local_business():
    detector = LocalSeoOpportunityDetector()
    website = make_website(business_type="saas")

    opportunities = detector.detect("https://acme.com/", website, [make_page(structured_data=[])], [])

    assert opportunities == []


def test_never_fires_when_business_type_is_unset():
    # Never invented (spec §23) -- no guessing "this looks local".
    detector = LocalSeoOpportunityDetector()
    website = make_website(business_type=None)

    opportunities = detector.detect("https://acme.com/", website, [make_page(structured_data=[])], [])

    assert opportunities == []

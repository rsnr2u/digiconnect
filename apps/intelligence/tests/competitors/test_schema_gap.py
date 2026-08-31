from app.competitors.engine import SchemaGapDetector
from tests.competitors.conftest import make_page, make_website


def test_flags_a_schema_type_the_website_never_uses():
    detector = SchemaGapDetector()
    website_pages = [make_page(structured_data=[{"@type": "Organization"}])]
    competitor_pages = [
        make_page(url="https://rival.com/faq", structured_data=[{"@type": "FAQPage"}]),
    ]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert len(opportunities) == 1
    assert "FAQPage" in opportunities[0].title
    assert opportunities[0].evidence == ["FAQPage: https://rival.com/faq"]


def test_does_not_flag_a_type_the_website_already_uses():
    detector = SchemaGapDetector()
    website_pages = [make_page(structured_data=[{"@type": "FAQPage"}])]
    competitor_pages = [make_page(url="https://rival.com/faq", structured_data=[{"@type": "FAQPage"}])]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert opportunities == []


def test_handles_a_list_valued_type():
    detector = SchemaGapDetector()
    website_pages = [make_page(structured_data=[])]
    competitor_pages = [make_page(url="https://rival.com/product", structured_data=[{"@type": ["Product", "Offer"]}])]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert len(opportunities) == 1
    assert "Product" in opportunities[0].title
    assert "Offer" in opportunities[0].title


def test_returns_nothing_when_there_is_no_structured_data_anywhere():
    detector = SchemaGapDetector()
    website_pages = [make_page(structured_data=[])]
    competitor_pages = [make_page(structured_data=[])]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert opportunities == []

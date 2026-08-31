from app.competitors.engine import TopicGapDetector
from tests.competitors.conftest import make_page, make_website


def test_flags_a_substantial_competitor_page_with_no_matching_content():
    detector = TopicGapDetector()
    website_pages = [make_page(title="Acme Home", headings={"h1": ["Welcome to Acme"]})]
    competitor_pages = [
        make_page(
            url="https://rival.com/ecommerce-development",
            title="Ecommerce Development Services",
            headings={"h1": ["Ecommerce Development Services"]},
            word_count=500,
        )
    ]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert len(opportunities) == 1
    assert opportunities[0].type == "competitor_gap"
    assert "Rival Co" in opportunities[0].title
    assert opportunities[0].evidence == ["https://rival.com/ecommerce-development"]


def test_does_not_flag_a_topic_the_website_already_covers():
    detector = TopicGapDetector()
    website_pages = [make_page(title="Ecommerce Development", headings={"h1": ["Ecommerce Development Services"]})]
    competitor_pages = [
        make_page(
            url="https://rival.com/ecommerce-development",
            title="Ecommerce Development Services",
            headings={"h1": ["Ecommerce Development Services"]},
            word_count=500,
        )
    ]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert opportunities == []


def test_ignores_thin_competitor_pages():
    detector = TopicGapDetector()
    website_pages = [make_page()]
    competitor_pages = [make_page(url="https://rival.com/thin", title="Thin Page", word_count=20)]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert opportunities == []


def test_boosts_priority_when_the_gap_matches_a_declared_service():
    detector = TopicGapDetector()
    website = make_website(main_services=["Ecommerce Development"])
    website_pages = [make_page()]
    competitor_pages = [
        make_page(
            url="https://rival.com/ecommerce-development",
            title="Ecommerce Development Services",
            headings={"h1": ["Ecommerce Development Services"]},
            word_count=500,
        )
    ]

    opportunities = detector.detect(website, website_pages, "Rival Co", competitor_pages)

    assert opportunities[0].priority == "high"
    assert opportunities[0].impact == "high"


def test_caps_the_number_of_gaps_returned():
    detector = TopicGapDetector()
    website_pages = [make_page()]
    competitor_pages = [
        make_page(
            url=f"https://rival.com/topic-{i}",
            normalized_url=f"https://rival.com/topic-{i}",
            title=f"Unique Topic Number {i} Zephyr",
            headings={"h1": [f"Unique Topic Number {i} Zephyr"]},
            word_count=300,
        )
        for i in range(10)
    ]

    opportunities = detector.detect(make_website(), website_pages, "Rival Co", competitor_pages)

    assert len(opportunities) == 5

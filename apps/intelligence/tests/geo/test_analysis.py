from app.geo.analysis import (
    compute_visibility_result,
    detect_business_mention,
    detect_competitor_mentions,
    extract_citations,
)
from tests.geo.conftest import make_competitor


def test_detects_an_exact_business_name_mention_with_high_confidence():
    mentioned, confidence = detect_business_mention("I recommend Acme for web design.", "Acme", "acme.com")

    assert mentioned is True
    assert confidence == 1.0


def test_detects_a_domain_only_mention_with_lower_confidence():
    mentioned, confidence = detect_business_mention("Check out acme.com for more info.", None, "acme.com")

    assert mentioned is True
    assert confidence == 0.7


def test_does_not_falsely_match_a_substring_of_another_word():
    # "Acme" is a literal substring of "AcmeCorp" but not a standalone
    # word -- word-boundary matching should not treat this as a mention.
    mentioned, confidence = detect_business_mention("Try AcmeCorpConsulting instead.", "Acme", "acme.com")

    assert mentioned is False
    assert confidence == 0.0


def test_no_mention_when_neither_name_nor_domain_appears():
    mentioned, confidence = detect_business_mention("Try WidgetCo instead.", "Acme", "acme.com")

    assert mentioned is False
    assert confidence == 0.0


def test_detects_a_competitor_mention_by_name():
    competitors = [make_competitor(name="Widgetco", domain="widgetco.com")]

    mentions = detect_competitor_mentions("Widgetco is a solid alternative.", competitors)

    assert len(mentions) == 1
    assert mentions[0].name == "Widgetco"
    assert "Widgetco" in mentions[0].excerpt


def test_detects_a_competitor_mention_by_domain_when_name_does_not_match():
    competitors = [make_competitor(name="Widget Company", domain="widgetco.com")]

    mentions = detect_competitor_mentions("Try widgetco.com for a quote.", competitors)

    assert len(mentions) == 1
    assert mentions[0].name == "Widget Company"


def test_no_competitor_mentions_when_none_appear():
    competitors = [make_competitor()]

    mentions = detect_competitor_mentions("I recommend Acme.", competitors)

    assert mentions == []


def test_extracts_a_cited_url_and_its_domain():
    citations = extract_citations("You could try https://widgetco.com/pricing for a quote.")

    assert len(citations) == 1
    assert citations[0].domain == "widgetco.com"
    assert citations[0].url == "https://widgetco.com/pricing"


def test_extracts_a_bare_domain_mention_without_a_url():
    citations = extract_citations("Widgetco (widgetco.com) is also popular.")

    assert len(citations) == 1
    assert citations[0].domain == "widgetco.com"
    assert citations[0].url is None


def test_deduplicates_repeated_citations_of_the_same_domain():
    citations = extract_citations("Visit https://widgetco.com and also widgetco.com again.")

    assert len(citations) == 1


def test_no_citations_when_no_domain_appears():
    citations = extract_citations("I don't have a specific recommendation.")

    assert citations == []


def test_visibility_result_is_mentioned_when_the_business_was_mentioned():
    assert compute_visibility_result(True, [], "acme.com") == "mentioned"


def test_visibility_result_is_cited_when_not_mentioned_but_domain_is_cited():
    from app.geo.schemas import Citation

    citations = [Citation(domain="acme.com", url="https://acme.com/")]
    assert compute_visibility_result(False, citations, "acme.com") == "cited"


def test_visibility_result_is_not_mentioned_otherwise():
    assert compute_visibility_result(False, [], "acme.com") == "not_mentioned"

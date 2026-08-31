from app.seo.engine import analyze_website
from app.seo.schemas import WebsiteLocalContext
from tests.seo.conftest import make_page


def test_a_clean_single_page_site_has_no_findings_and_a_perfect_score():
    # Includes an FAQPage entry alongside the default Organization one so
    # AeoAnalyzer (Phase 9) doesn't flag "no conversational/FAQ content
    # site-wide" -- this fixture is meant to be clean across every
    # registered analyzer, not just the pre-Phase-9 ones.
    page = make_page(structured_data=[{"@type": "Organization", "name": "Acme"}, {"@type": "FAQPage"}])

    result = analyze_website("https://acme.com/", [page])

    assert result.findings == []
    assert result.score.growth_score == 100.0


def test_combines_findings_from_multiple_analyzers():
    page = make_page(title=None, word_count=10, headings={"h1": [], "h2": [], "h3": [], "h4": [], "h5": [], "h6": []})

    result = analyze_website("https://acme.com/", [page])

    categories = {f.category for f in result.findings}
    assert "metadata" in categories
    assert "content" in categories
    assert "headings" in categories


def test_one_broken_analyzer_does_not_prevent_the_others_from_running(monkeypatch):
    from app.seo import engine as engine_module

    def boom(*args, **kwargs):
        raise RuntimeError("broken analyzer")

    monkeypatch.setattr(engine_module._ANALYZERS[0], "analyze", boom)
    page = make_page(title=None)

    result = analyze_website("https://acme.com/", [page])

    assert any(f.category == "metadata" for f in result.findings)


def test_local_seo_subscore_is_unavailable_when_business_type_is_unset():
    page = make_page(structured_data=[{"@type": "Organization", "name": "Acme"}, {"@type": "FAQPage"}])

    result = analyze_website("https://acme.com/", [page])

    local_seo = next(s for s in result.score.subscores if s.key == "local_seo")
    assert local_seo.available is False
    assert local_seo.value is None
    assert not any(f.category == "local_seo" for f in result.findings)


def test_local_seo_subscore_is_computed_when_business_type_is_declared():
    page = make_page(structured_data=[{"@type": "Organization", "name": "Acme"}, {"@type": "FAQPage"}])
    website = WebsiteLocalContext(business_type="local_business")  # no address/phone/hours/service_areas declared

    result = analyze_website("https://acme.com/", [page], website)

    local_seo = next(s for s in result.score.subscores if s.key == "local_seo")
    assert local_seo.available is True
    assert local_seo.value is not None
    assert local_seo.value < 100.0  # missing address/phone/hours all deduct
    assert any(f.category == "local_seo" for f in result.findings)


def test_local_seo_subscore_is_perfect_when_everything_is_declared_and_present():
    page = make_page(structured_data=[
        {"@type": "Organization", "name": "Acme"},
        {"@type": "FAQPage"},
        {"@type": "LocalBusiness", "name": "Acme"},
    ])
    website = WebsiteLocalContext(
        business_type="local_business", address="123 Main St", phone="+1-555-0100",
        opening_hours={"mon": "9-5"}, service_areas=["Austin"],
    )
    page = page.model_copy(update={"url": "https://acme.com/austin"})

    result = analyze_website("https://acme.com/", [page], website)

    local_seo = next(s for s in result.score.subscores if s.key == "local_seo")
    assert local_seo.value == 100.0

from app.seo.analyzers.headings import HeadingAnalyzer
from tests.seo.conftest import make_page


def test_flags_a_missing_h1():
    analyzer = HeadingAnalyzer()
    page = make_page(headings={"h1": [], "h2": [], "h3": [], "h4": [], "h5": [], "h6": []})

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("Missing H1" in f.issue for f in findings)


def test_flags_multiple_h1s():
    analyzer = HeadingAnalyzer()
    page = make_page(headings={"h1": ["One", "Two"], "h2": [], "h3": [], "h4": [], "h5": [], "h6": []})

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("2 H1 headings" in f.issue for f in findings)


def test_flags_a_heading_level_skip():
    analyzer = HeadingAnalyzer()
    page = make_page(headings={"h1": ["Title"], "h2": [], "h3": ["Sub"], "h4": [], "h5": [], "h6": []})

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("skip from H1 to H3" in f.issue for f in findings)


def test_a_well_structured_page_has_no_findings():
    analyzer = HeadingAnalyzer()
    page = make_page(headings={"h1": ["Title"], "h2": ["Sub"], "h3": [], "h4": [], "h5": [], "h6": []})

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []

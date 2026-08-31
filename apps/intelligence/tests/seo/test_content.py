from app.seo.analyzers.content import ContentAnalyzer
from tests.seo.conftest import make_page


def test_flags_very_thin_content():
    analyzer = ContentAnalyzer()
    page = make_page(word_count=50)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any(f.severity == "high" for f in findings)


def test_flags_thin_content():
    analyzer = ContentAnalyzer()
    page = make_page(word_count=200)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any(f.severity == "medium" for f in findings)


def test_does_not_flag_substantial_content():
    analyzer = ContentAnalyzer()
    page = make_page(word_count=800)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []


def test_skips_broken_pages():
    analyzer = ContentAnalyzer()
    page = make_page(word_count=10, status_code=404)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []

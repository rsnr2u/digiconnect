from app.seo.analyzers.technical import TechnicalAnalyzer
from tests.seo.conftest import make_page


def test_flags_a_fetch_error():
    analyzer = TechnicalAnalyzer()
    page = make_page(status_code=None, error="Connection timed out")

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("Could not be fetched" in f.issue for f in findings)


def test_flags_a_broken_page():
    analyzer = TechnicalAnalyzer()
    page = make_page(status_code=404)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any(f.severity == "high" and "Broken page" in f.issue for f in findings)


def test_flags_a_server_error_as_critical():
    analyzer = TechnicalAnalyzer()
    page = make_page(status_code=500)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any(f.severity == "critical" for f in findings)


def test_flags_non_indexable_pages():
    analyzer = TechnicalAnalyzer()
    page = make_page(is_indexable=False, meta_robots="noindex, follow")

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("noindex" in f.issue for f in findings)


def test_does_not_flag_an_indexable_healthy_page():
    analyzer = TechnicalAnalyzer()
    page = make_page()

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []


def test_flags_a_mismatched_canonical():
    analyzer = TechnicalAnalyzer()
    page = make_page(url="https://acme.com/a", canonical_url="https://acme.com/b")

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("Canonical" in f.issue for f in findings)


def test_flags_a_slow_response():
    analyzer = TechnicalAnalyzer()
    page = make_page(response_time_ms=5000)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("Slow response" in f.issue for f in findings)

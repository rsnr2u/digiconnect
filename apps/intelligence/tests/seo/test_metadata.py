from app.seo.analyzers.metadata import MetadataAnalyzer
from tests.seo.conftest import make_page


def test_flags_a_missing_title():
    analyzer = MetadataAnalyzer()
    page = make_page(title=None)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("Missing page title" in f.issue for f in findings)


def test_flags_a_missing_description():
    analyzer = MetadataAnalyzer()
    page = make_page(meta_description=None)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("Missing meta description" in f.issue for f in findings)


def test_flags_a_too_long_title():
    analyzer = MetadataAnalyzer()
    page = make_page(title="A" * 90)

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("long" in f.issue for f in findings)


def test_flags_duplicate_titles_across_pages():
    analyzer = MetadataAnalyzer()
    pages = [
        make_page(url="https://acme.com/a", title="Same Title Same Title"),
        make_page(url="https://acme.com/b", title="Same Title Same Title"),
    ]

    findings = analyzer.analyze("https://acme.com/", pages)

    duplicate_findings = [f for f in findings if "share the same title" in f.issue]
    assert len(duplicate_findings) == 1
    assert duplicate_findings[0].page is None  # site-wide finding, not tied to one page


def test_a_well_formed_page_has_no_findings():
    analyzer = MetadataAnalyzer()
    page = make_page()

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []

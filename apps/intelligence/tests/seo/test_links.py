from app.seo.analyzers.links import LinkAnalyzer
from tests.seo.conftest import make_link, make_page


def test_flags_a_link_to_a_broken_page():
    analyzer = LinkAnalyzer()
    home = make_page(url="https://acme.com/", depth=0, links=[make_link(href="https://acme.com/gone")])
    gone = make_page(url="https://acme.com/gone", depth=1, status_code=404)

    findings = analyzer.analyze("https://acme.com/", [home, gone])

    assert any("broken page" in f.issue for f in findings)


def test_flags_an_orphan_page():
    analyzer = LinkAnalyzer()
    home = make_page(url="https://acme.com/", depth=0, links=[])
    orphan = make_page(url="https://acme.com/orphan", depth=1)

    findings = analyzer.analyze("https://acme.com/", [home, orphan])

    assert any("Orphan page" in f.issue and f.page == "https://acme.com/orphan" for f in findings)


def test_a_page_linked_from_the_homepage_is_not_an_orphan():
    analyzer = LinkAnalyzer()
    home = make_page(url="https://acme.com/", depth=0, links=[make_link(href="https://acme.com/about")])
    about = make_page(url="https://acme.com/about", depth=1)

    findings = analyzer.analyze("https://acme.com/", [home, about])

    assert not any("Orphan" in f.issue for f in findings)


def test_the_start_page_itself_is_never_flagged_as_an_orphan():
    analyzer = LinkAnalyzer()
    home = make_page(url="https://acme.com/", depth=0, links=[])

    findings = analyzer.analyze("https://acme.com/", [home])

    assert findings == []


def test_a_link_to_a_page_outside_the_crawled_set_is_not_flagged_as_broken():
    # Could just be past max_pages/max_depth -- not evidence of a real 404.
    analyzer = LinkAnalyzer()
    home = make_page(url="https://acme.com/", depth=0, links=[make_link(href="https://acme.com/uncrawled")])

    findings = analyzer.analyze("https://acme.com/", [home])

    assert findings == []

from app.internal_links.engine import discover_internal_links
from app.internal_links.schemas import PageLinkInput


def make_page(**overrides) -> PageLinkInput:
    defaults = dict(
        url="https://acme.com/",
        normalized_url="https://acme.com/",
        title=None,
        meta_description=None,
        headings={},
        is_indexable=True,
    )
    defaults.update(overrides)
    return PageLinkInput(**defaults)


def test_suggests_a_link_between_topically_related_pages():
    blog = make_page(
        url="https://acme.com/blog/web-development-guide",
        normalized_url="https://acme.com/blog/web-development-guide",
        title="The Complete Web Development Guide",
        headings={"h1": ["Web Development Guide"]},
    )
    service = make_page(
        url="https://acme.com/services/web-development",
        normalized_url="https://acme.com/services/web-development",
        title="Web Development Services",
        headings={"h1": ["Professional Web Development Services"]},
    )

    result = discover_internal_links("https://acme.com/", [blog, service])

    pair = next(s for s in result.suggestions if s.source_url == blog.url and s.target_url == service.url)
    assert pair.anchor_text == "Professional Web Development Services"
    assert pair.relevance_score > 0
    assert "web" in pair.reason.lower() or "development" in pair.reason.lower()


def test_does_not_suggest_a_link_to_itself():
    page = make_page(title="Web Development Services", headings={"h1": ["Web Development Services"]})

    result = discover_internal_links("https://acme.com/", [page])

    assert result.suggestions == []


def test_ignores_non_indexable_pages():
    a = make_page(
        url="https://acme.com/a", normalized_url="https://acme.com/a",
        title="Web Development Guide", headings={"h1": ["Web Development Guide"]},
    )
    b = make_page(
        url="https://acme.com/b", normalized_url="https://acme.com/b",
        title="Web Development Services", headings={"h1": ["Web Development Services"]},
        is_indexable=False,
    )

    result = discover_internal_links("https://acme.com/", [a, b])

    assert result.suggestions == []


def test_unrelated_pages_are_not_linked():
    a = make_page(
        url="https://acme.com/a", normalized_url="https://acme.com/a",
        title="Web Development Guide", headings={"h1": ["Web Development Guide"]},
    )
    b = make_page(
        url="https://acme.com/b", normalized_url="https://acme.com/b",
        title="Refund Policy", headings={"h1": ["Our Refund Policy"]},
    )

    result = discover_internal_links("https://acme.com/", [a, b])

    assert result.suggestions == []


def test_caps_suggestions_per_page():
    source = make_page(
        url="https://acme.com/source", normalized_url="https://acme.com/source",
        title="Web Development Guide", headings={"h1": ["Web Development Guide"]},
    )
    targets = [
        make_page(
            url=f"https://acme.com/t{i}", normalized_url=f"https://acme.com/t{i}",
            title="Web Development Services", headings={"h1": ["Web Development Services"]},
        )
        for i in range(10)
    ]

    result = discover_internal_links("https://acme.com/", [source, *targets], max_suggestions_per_page=3)

    from_source = [s for s in result.suggestions if s.source_url == source.url]
    assert len(from_source) == 3

from app.seo.schemas import ImageInput, LinkInput, PageInput


def make_page(**overrides) -> PageInput:
    defaults = dict(
        id="p1",
        url="https://acme.com/",
        normalized_url="https://acme.com/",
        depth=0,
        status_code=200,
        response_time_ms=100,
        title="Acme -- Widgets for everyone",
        meta_description="Acme sells high-quality widgets for homes and businesses everywhere.",
        meta_robots=None,
        x_robots_tag=None,
        canonical_url="https://acme.com/",
        headings={"h1": ["Welcome to Acme"], "h2": [], "h3": [], "h4": [], "h5": [], "h6": []},
        word_count=500,
        images=[],
        links=[],
        structured_data=[{"@type": "Organization", "name": "Acme"}],
        open_graph={},
        is_indexable=True,
        error=None,
    )
    defaults.update(overrides)
    return PageInput(**defaults)


def make_link(**overrides) -> LinkInput:
    defaults = dict(href="https://acme.com/about", text="About", is_internal=True, nofollow=False)
    defaults.update(overrides)
    return LinkInput(**defaults)


def make_image(**overrides) -> ImageInput:
    defaults = dict(src="https://acme.com/hero.jpg", alt="Hero image")
    defaults.update(overrides)
    return ImageInput(**defaults)

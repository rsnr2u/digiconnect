from app.competitors.schemas import PageSummary, WebsiteContext


def make_website(**overrides) -> WebsiteContext:
    defaults = dict(business_type=None, industry=None, target_cities=[], main_services=[])
    defaults.update(overrides)
    return WebsiteContext(**defaults)


def make_page(**overrides) -> PageSummary:
    defaults = dict(
        url="https://acme.com/",
        normalized_url="https://acme.com/",
        title="Acme -- Widgets",
        meta_description=None,
        headings={"h1": ["Welcome to Acme"]},
        structured_data=[],
        word_count=200,
    )
    defaults.update(overrides)
    return PageSummary(**defaults)

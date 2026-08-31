from app.opportunities.schemas import FindingInput, PageSummaryInput, WebsiteContext


def make_website(**overrides) -> WebsiteContext:
    defaults = dict(
        business_type=None, industry=None, target_cities=[], main_services=[],
        address=None, phone=None, opening_hours={}, service_areas=[],
    )
    defaults.update(overrides)
    return WebsiteContext(**defaults)


def make_page(**overrides) -> PageSummaryInput:
    defaults = dict(
        url="https://acme.com/",
        normalized_url="https://acme.com/",
        depth=0,
        status_code=200,
        word_count=500,
        is_indexable=True,
        structured_data=[],
        headings={},
    )
    defaults.update(overrides)
    return PageSummaryInput(**defaults)


def make_finding(**overrides) -> FindingInput:
    defaults = dict(category="metadata", severity="medium", page="https://acme.com/", issue="Missing meta description.", score_impact=4)
    defaults.update(overrides)
    return FindingInput(**defaults)

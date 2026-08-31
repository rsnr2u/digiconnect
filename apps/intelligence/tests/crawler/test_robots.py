import httpx2 as httpx

from app.crawler.fetcher import SafeFetcher
from app.crawler.robots import fetch_robots
from tests.crawler.conftest import fake_resolver

ROBOTS_TXT = """
User-agent: *
Disallow: /admin/
Disallow: /private/
Crawl-delay: 2

Sitemap: https://acme.com/sitemap.xml
"""


def _fetcher(handler) -> SafeFetcher:
    return SafeFetcher(user_agent="TestBot/1.0", transport=httpx.MockTransport(handler), resolver=fake_resolver())


async def test_parses_disallow_rules_crawl_delay_and_sitemaps():
    def handler(request: httpx.Request) -> httpx.Response:
        assert request.url.path == "/robots.txt"
        return httpx.Response(200, text=ROBOTS_TXT)

    async with _fetcher(handler) as fetcher:
        robots = await fetch_robots(fetcher, "https://acme.com/", user_agent="TestBot/1.0")

    assert robots.found is True
    assert robots.disallow_count == 2
    assert robots.crawl_delay == 2.0
    assert robots.sitemap_urls == ["https://acme.com/sitemap.xml"]
    assert robots.can_fetch("TestBot/1.0", "https://acme.com/admin/secret") is False
    assert robots.can_fetch("TestBot/1.0", "https://acme.com/about") is True


async def test_a_missing_robots_txt_allows_everything():
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(404)

    async with _fetcher(handler) as fetcher:
        robots = await fetch_robots(fetcher, "https://acme.com/", user_agent="TestBot/1.0")

    assert robots.found is False
    assert robots.can_fetch("TestBot/1.0", "https://acme.com/anything") is True


async def test_a_robots_txt_on_a_private_address_is_treated_as_not_found_not_an_error():
    def handler(request: httpx.Request) -> httpx.Response:
        raise AssertionError("should never reach the transport -- SSRF guard should stop it first")

    fetcher = SafeFetcher(
        user_agent="TestBot/1.0",
        transport=httpx.MockTransport(handler),
        resolver=fake_resolver({"internal.example": ["10.0.0.5"]}),
    )
    async with fetcher:
        robots = await fetch_robots(fetcher, "https://internal.example/", user_agent="TestBot/1.0")

    assert robots.found is False

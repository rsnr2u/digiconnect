import httpx2 as httpx

from app.crawler.fetcher import SafeFetcher
from app.crawler.robots import RobotsInfo
from app.crawler.sitemap import discover_sitemap_urls
from tests.crawler.conftest import fake_resolver

URLSET_XML = """<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://acme.com/</loc></url>
  <url><loc>https://acme.com/about</loc></url>
</urlset>
"""

SITEMAP_INDEX_XML = """<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap><loc>https://acme.com/sitemap-pages.xml</loc></sitemap>
</sitemapindex>
"""


def _fetcher(handler) -> SafeFetcher:
    return SafeFetcher(user_agent="TestBot/1.0", transport=httpx.MockTransport(handler), resolver=fake_resolver())


async def test_parses_a_plain_urlset():
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(200, text=URLSET_XML, headers={"content-type": "application/xml"})

    robots = RobotsInfo(found=True, disallow_count=0, crawl_delay=None, sitemap_urls=["https://acme.com/sitemap.xml"])

    async with _fetcher(handler) as fetcher:
        urls = await discover_sitemap_urls(fetcher, "https://acme.com/", robots)

    assert urls == ["https://acme.com/", "https://acme.com/about"]


async def test_recurses_into_a_sitemap_index():
    def handler(request: httpx.Request) -> httpx.Response:
        if request.url.path == "/sitemap.xml":
            return httpx.Response(200, text=SITEMAP_INDEX_XML)
        return httpx.Response(200, text=URLSET_XML)

    robots = RobotsInfo(found=True, disallow_count=0, crawl_delay=None, sitemap_urls=["https://acme.com/sitemap.xml"])

    async with _fetcher(handler) as fetcher:
        urls = await discover_sitemap_urls(fetcher, "https://acme.com/", robots)

    assert urls == ["https://acme.com/", "https://acme.com/about"]


async def test_falls_back_to_sitemap_xml_when_robots_lists_none():
    def handler(request: httpx.Request) -> httpx.Response:
        assert request.url.path == "/sitemap.xml"
        return httpx.Response(200, text=URLSET_XML)

    robots = RobotsInfo(found=False, disallow_count=0, crawl_delay=None, sitemap_urls=[])

    async with _fetcher(handler) as fetcher:
        urls = await discover_sitemap_urls(fetcher, "https://acme.com/", robots)

    assert urls == ["https://acme.com/", "https://acme.com/about"]


async def test_a_missing_sitemap_returns_no_urls_not_an_error():
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(404)

    robots = RobotsInfo(found=False, disallow_count=0, crawl_delay=None, sitemap_urls=[])

    async with _fetcher(handler) as fetcher:
        urls = await discover_sitemap_urls(fetcher, "https://acme.com/", robots)

    assert urls == []


async def test_malformed_xml_is_skipped_not_raised():
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(200, text="<not valid xml")

    robots = RobotsInfo(found=False, disallow_count=0, crawl_delay=None, sitemap_urls=[])

    async with _fetcher(handler) as fetcher:
        urls = await discover_sitemap_urls(fetcher, "https://acme.com/", robots)

    assert urls == []

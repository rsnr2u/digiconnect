import httpx2 as httpx

from app.crawler.engine import crawl_website
from app.crawler.fetcher import SafeFetcher
from app.crawler.schemas import CrawlRequest
from tests.crawler.conftest import fake_resolver

HOME_HTML = """
<html><head><title>Home</title></head>
<body><a href="/about">About</a><a href="/contact">Contact</a></body></html>
"""
ABOUT_HTML = "<html><head><title>About</title></head><body>About us.</body></html>"
CONTACT_HTML = "<html><head><title>Contact</title></head><body>Contact us.</body></html>"


def _site_handler(robots_text: str = "User-agent: *\nAllow: /\n"):
    def handler(request: httpx.Request) -> httpx.Response:
        path = request.url.path
        if path == "/robots.txt":
            return httpx.Response(200, text=robots_text)
        if path == "/sitemap.xml":
            return httpx.Response(404)
        if path in ("/", ""):
            return httpx.Response(200, text=HOME_HTML, headers={"content-type": "text/html"})
        if path == "/about":
            return httpx.Response(200, text=ABOUT_HTML, headers={"content-type": "text/html"})
        if path == "/contact":
            return httpx.Response(200, text=CONTACT_HTML, headers={"content-type": "text/html"})
        return httpx.Response(404)

    return handler


def _fetcher(handler, resolver=None) -> SafeFetcher:
    return SafeFetcher(user_agent="TestBot/1.0", transport=httpx.MockTransport(handler), resolver=resolver or fake_resolver())


async def test_crawls_the_start_page_and_its_internal_links():
    fetcher = _fetcher(_site_handler())
    request = CrawlRequest(start_url="https://acme.com/", max_pages=10, max_depth=3, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    urls = {page.url for page in result.pages}
    assert "https://acme.com/" in urls
    assert "https://acme.com/about" in urls
    assert "https://acme.com/contact" in urls
    assert result.pages_crawled == 3
    assert result.stopped_reason == "completed"
    assert result.robots_txt_found is True


async def test_stops_at_max_pages():
    fetcher = _fetcher(_site_handler())
    request = CrawlRequest(start_url="https://acme.com/", max_pages=1, max_depth=3, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    assert result.pages_crawled == 1
    assert result.stopped_reason == "max_pages"


async def test_does_not_follow_links_past_max_depth():
    fetcher = _fetcher(_site_handler())
    request = CrawlRequest(start_url="https://acme.com/", max_pages=10, max_depth=0, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    assert result.pages_crawled == 1
    assert result.pages[0].url == "https://acme.com/"


async def test_respects_robots_txt_disallow():
    fetcher = _fetcher(_site_handler(robots_text="User-agent: *\nDisallow: /about\n"))
    request = CrawlRequest(start_url="https://acme.com/", max_pages=10, max_depth=3, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    urls = {page.url for page in result.pages}
    assert "https://acme.com/about" not in urls
    assert result.robots_blocked_count == 1


async def test_does_not_crawl_external_links():
    def handler(request: httpx.Request) -> httpx.Response:
        if request.url.path == "/robots.txt":
            return httpx.Response(404)
        if request.url.path == "/sitemap.xml":
            return httpx.Response(404)
        return httpx.Response(200, text='<html><body><a href="https://external.example/page">External</a></body></html>', headers={"content-type": "text/html"})

    fetcher = _fetcher(handler)
    request = CrawlRequest(start_url="https://acme.com/", max_pages=10, max_depth=3, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    assert result.pages_crawled == 1
    assert result.pages[0].links[0].is_internal is False


async def test_records_a_fetch_error_instead_of_crashing_the_crawl():
    def handler(request: httpx.Request) -> httpx.Response:
        if request.url.path in ("/robots.txt", "/sitemap.xml"):
            return httpx.Response(404)
        raise httpx.ConnectError("boom", request=request)

    fetcher = _fetcher(handler)
    request = CrawlRequest(start_url="https://acme.com/", max_pages=5, max_depth=1, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    assert result.pages_crawled == 1
    assert result.pages[0].status_code is None
    assert result.pages[0].error is not None
    assert result.pages[0].is_indexable is False


async def test_a_page_that_resolves_to_a_private_address_is_refused_not_crawled():
    fetcher = _fetcher(_site_handler(), resolver=fake_resolver({"internal.example": ["10.0.0.5"]}))
    request = CrawlRequest(start_url="https://internal.example/", max_pages=5, max_depth=1, crawl_delay_seconds=0)

    result = await crawl_website(request, fetcher=fetcher)

    assert result.pages_crawled == 1
    assert result.pages[0].status_code is None
    assert "non-public address" in result.pages[0].error

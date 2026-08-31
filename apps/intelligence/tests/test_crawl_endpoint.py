from fastapi.testclient import TestClient

from app.crawler.schemas import CrawlResult
from app.main import app

client = TestClient(app)


def test_crawl_endpoint_validates_the_request_body():
    response = client.post("/api/v1/crawl", json={})

    assert response.status_code == 422


def test_crawl_endpoint_returns_the_crawl_result(monkeypatch):
    canned = CrawlResult(
        start_url="https://acme.com/",
        pages=[],
        pages_crawled=0,
        pages_discovered=1,
        robots_txt_found=False,
        robots_txt_disallow_count=0,
        robots_blocked_count=0,
        sitemap_urls=[],
        duration_ms=5,
        stopped_reason="completed",
    )

    async def fake_crawl_website(request):
        assert str(request.start_url) == "https://acme.com/"
        return canned

    monkeypatch.setattr("app.api.v1.crawl.crawl_website", fake_crawl_website)

    response = client.post("/api/v1/crawl", json={"start_url": "https://acme.com/", "max_pages": 5})

    assert response.status_code == 200
    body = response.json()
    assert body["start_url"] == "https://acme.com/"
    assert body["stopped_reason"] == "completed"


def test_crawl_endpoint_rejects_max_pages_above_the_hard_cap():
    response = client.post("/api/v1/crawl", json={"start_url": "https://acme.com/", "max_pages": 10000})

    assert response.status_code == 422

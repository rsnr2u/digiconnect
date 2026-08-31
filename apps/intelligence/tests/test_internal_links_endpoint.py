from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_internal_links_endpoint_validates_the_request_body():
    response = client.post("/api/v1/internal-links", json={})
    assert response.status_code == 422


def test_internal_links_endpoint_returns_suggestions():
    response = client.post("/api/v1/internal-links", json={
        "website_url": "https://acme.com/",
        "pages": [
            {
                "url": "https://acme.com/blog/web-development-guide",
                "normalized_url": "https://acme.com/blog/web-development-guide",
                "title": "The Complete Web Development Guide",
                "headings": {"h1": ["Web Development Guide"]},
                "is_indexable": True,
            },
            {
                "url": "https://acme.com/services/web-development",
                "normalized_url": "https://acme.com/services/web-development",
                "title": "Web Development Services",
                "headings": {"h1": ["Professional Web Development Services"]},
                "is_indexable": True,
            },
        ],
    })

    assert response.status_code == 200
    body = response.json()
    assert len(body["suggestions"]) >= 1

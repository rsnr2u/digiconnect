from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_opportunities_endpoint_validates_the_request_body():
    response = client.post("/api/v1/opportunities", json={})

    assert response.status_code == 422


def test_opportunities_endpoint_returns_discovered_opportunities():
    response = client.post("/api/v1/opportunities", json={
        "website_url": "https://acme.com/",
        "website": {"business_type": "local_business", "industry": None, "target_cities": []},
        "pages": [{
            "url": "https://acme.com/",
            "normalized_url": "https://acme.com/",
            "depth": 0,
            "status_code": 200,
            "word_count": 500,
            "is_indexable": True,
            "structured_data": [],
        }],
        "findings": [],
    })

    assert response.status_code == 200
    body = response.json()
    assert any(o["type"] == "local_seo_opportunity" for o in body["opportunities"])

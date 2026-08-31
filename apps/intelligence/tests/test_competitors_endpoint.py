from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_competitor_gap_report_endpoint_validates_the_request_body():
    response = client.post("/api/v1/competitors/gap-report", json={})
    assert response.status_code == 422


def test_competitor_gap_report_endpoint_returns_gaps():
    response = client.post("/api/v1/competitors/gap-report", json={
        "website_url": "https://acme.com/",
        "website": {"business_type": "b2b_services", "industry": None, "target_cities": [], "main_services": []},
        "website_pages": [{
            "url": "https://acme.com/", "normalized_url": "https://acme.com/",
            "title": "Acme Home", "headings": {"h1": ["Welcome to Acme"]}, "structured_data": [], "word_count": 200,
        }],
        "competitor_name": "Rival Co",
        "competitor_url": "https://rival.com/",
        "competitor_pages": [{
            "url": "https://rival.com/ecommerce-development", "normalized_url": "https://rival.com/ecommerce-development",
            "title": "Ecommerce Development Services", "headings": {"h1": ["Ecommerce Development Services"]},
            "structured_data": [{"@type": "FAQPage"}], "word_count": 500,
        }],
    })

    assert response.status_code == 200
    body = response.json()
    assert len(body["opportunities"]) == 2
    assert {o["type"] for o in body["opportunities"]} == {"competitor_gap"}

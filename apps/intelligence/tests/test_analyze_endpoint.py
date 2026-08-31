from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_analyze_endpoint_validates_the_request_body():
    response = client.post("/api/v1/analyze", json={})

    assert response.status_code == 422


def test_analyze_endpoint_returns_findings_and_score():
    response = client.post("/api/v1/analyze", json={
        "website_url": "https://acme.com/",
        "pages": [{
            "id": "p1",
            "url": "https://acme.com/",
            "normalized_url": "https://acme.com/",
            "depth": 0,
            "status_code": 200,
            "response_time_ms": 50,
            "title": None,
            "word_count": 500,
            "headings": {"h1": ["Welcome"]},
            "is_indexable": True,
        }],
    })

    assert response.status_code == 200
    body = response.json()
    assert any(f["issue"] == "Missing page title." for f in body["findings"])
    assert body["score"]["score_version"] == "1.1"
    assert body["score"]["growth_score"] is not None

from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_health_endpoint_reports_ok() -> None:
    response = client.get("/api/v1/health")

    assert response.status_code == 200
    body = response.json()
    assert body["status"] == "ok"
    assert body["service"] == "digiconnect-intelligence"
    assert body["version"] == "v1"
    assert "timestamp" in body


def test_unknown_route_returns_404() -> None:
    response = client.get("/api/v1/does-not-exist")

    assert response.status_code == 404

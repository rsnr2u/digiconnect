from fastapi.testclient import TestClient

from app.core.config import get_settings
from app.main import app

client = TestClient(app)


def test_content_brief_endpoint_validates_the_request_body():
    response = client.post("/api/v1/content/brief", json={})
    assert response.status_code == 422


def test_content_brief_endpoint_returns_503_when_no_provider_is_configured(monkeypatch):
    monkeypatch.setenv("AI_PROVIDER", "none")
    get_settings.cache_clear()
    try:
        response = client.post("/api/v1/content/brief", json={
            "website_url": "https://acme.com/",
            "business": {},
            "primary_keyword": "web design hyderabad",
        })
        assert response.status_code == 503
        assert "unavailable" in response.json()["detail"].lower()
    finally:
        get_settings.cache_clear()


def test_content_brief_and_draft_endpoints_work_with_the_echo_dev_provider(monkeypatch):
    monkeypatch.setenv("AI_PROVIDER", "echo")
    monkeypatch.setenv("ENVIRONMENT", "testing")
    get_settings.cache_clear()

    try:
        brief_response = client.post("/api/v1/content/brief", json={
            "website_url": "https://acme.com/",
            "business": {"business_name": "Acme", "industry": "Web Design"},
            "primary_keyword": "web design hyderabad",
            "secondary_keywords": ["website development hyderabad"],
        })
        assert brief_response.status_code == 200
        brief_body = brief_response.json()
        assert brief_body["ai_run"]["provider"] == "echo"
        assert brief_body["brief"]["h1"]

        draft_response = client.post("/api/v1/content/draft", json={
            "website_url": "https://acme.com/",
            "business": {"business_name": "Acme"},
            "brief": brief_body["brief"],
        })
        assert draft_response.status_code == 200
        draft_body = draft_response.json()
        assert draft_body["ai_run"]["provider"] == "echo"
        assert "seo_check" in draft_body
        assert draft_body["draft"]["body_html"]
    finally:
        get_settings.cache_clear()


def test_echo_provider_is_refused_outside_local_and_testing_environments(monkeypatch):
    monkeypatch.setenv("AI_PROVIDER", "echo")
    monkeypatch.setenv("ENVIRONMENT", "production")
    get_settings.cache_clear()

    try:
        response = client.post("/api/v1/content/brief", json={
            "website_url": "https://acme.com/",
            "business": {},
            "primary_keyword": "web design hyderabad",
        })
        assert response.status_code == 503
    finally:
        get_settings.cache_clear()

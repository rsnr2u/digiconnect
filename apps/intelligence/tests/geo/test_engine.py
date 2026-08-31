from app.agents.orchestrator import AIOrchestrator
from app.geo.engine import run_geo_query
from app.geo.schemas import RunGeoQueryRequest
from tests.geo.conftest import gateway_with, make_business, make_competitor


async def test_run_geo_query_combines_the_agent_answer_with_deterministic_analysis():
    gateway, _ = gateway_with("Acme is a top choice, alongside Widgetco (widgetco.com).")
    orchestrator = AIOrchestrator(gateway)
    request = RunGeoQueryRequest(
        website_url="https://acme.com/",
        business=make_business(business_name="Acme", domain="acme.com", competitors=[make_competitor()]),
        query="Best web design companies?",
    )

    result = await run_geo_query(request, orchestrator)

    assert result.business_mentioned is True
    assert result.visibility_result == "mentioned"
    assert result.confidence == 1.0
    assert len(result.competitor_mentions) == 1
    assert result.competitor_mentions[0].name == "Widgetco"
    assert any(c.domain == "widgetco.com" for c in result.citations)
    assert result.ai_run.provider == "scripted"
    assert result.ai_run.prompt_version == "geo-query-v1"


async def test_run_geo_query_reports_not_mentioned_when_the_business_is_absent():
    gateway, _ = gateway_with("I'd suggest checking a local directory.")
    orchestrator = AIOrchestrator(gateway)
    request = RunGeoQueryRequest(
        website_url="https://acme.com/", business=make_business(), query="Best web design companies?",
    )

    result = await run_geo_query(request, orchestrator)

    assert result.business_mentioned is False
    assert result.visibility_result == "not_mentioned"
    assert result.confidence == 0.0

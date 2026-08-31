import httpx2 as httpx
import pytest

from app.ai.providers.anthropic import AnthropicProvider
from app.ai.providers.base import AIMessage, AIProviderError


def _provider(handler) -> AnthropicProvider:
    return AnthropicProvider(
        api_key="sk-ant-test",
        base_url="https://api.anthropic.example",
        model="test-model",
        transport=httpx.MockTransport(handler),
    )


async def test_completes_and_maps_usage_fields():
    def handler(request: httpx.Request) -> httpx.Response:
        assert request.headers["x-api-key"] == "sk-ant-test"
        return httpx.Response(200, json={
            "model": "test-model",
            "content": [{"type": "text", "text": "hello"}],
            "usage": {"input_tokens": 20, "output_tokens": 5},
            "stop_reason": "end_turn",
        })

    provider = _provider(handler)
    result = await provider.complete(
        [AIMessage(role="system", content="be nice"), AIMessage(role="user", content="hi")],
        max_output_tokens=100,
        temperature=0.2,
    )

    assert result.content == "hello"
    assert result.provider == "anthropic"
    assert result.input_tokens == 20
    assert result.output_tokens == 5
    assert result.finish_reason == "end_turn"
    await provider.aclose()


async def test_raises_on_non_2xx():
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(400, json={"error": "bad request"})

    provider = _provider(handler)

    with pytest.raises(AIProviderError):
        await provider.complete([AIMessage(role="user", content="hi")], max_output_tokens=100, temperature=0.2)

    await provider.aclose()

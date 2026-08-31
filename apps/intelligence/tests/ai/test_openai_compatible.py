import httpx2 as httpx
import pytest

from app.ai.providers.base import AIMessage, AIProviderError
from app.ai.providers.openai_compatible import OpenAICompatibleProvider


def _provider(handler) -> OpenAICompatibleProvider:
    return OpenAICompatibleProvider(
        api_key="sk-test",
        base_url="https://api.openai.example/v1",
        model="test-model",
        transport=httpx.MockTransport(handler),
    )


async def test_completes_and_maps_usage_fields():
    def handler(request: httpx.Request) -> httpx.Response:
        assert request.headers["authorization"] == "Bearer sk-test"
        return httpx.Response(200, json={
            "model": "test-model",
            "choices": [{"message": {"content": "hello"}, "finish_reason": "stop"}],
            "usage": {"prompt_tokens": 12, "completion_tokens": 3},
        })

    provider = _provider(handler)
    result = await provider.complete(
        [AIMessage(role="user", content="hi")], max_output_tokens=100, temperature=0.2
    )

    assert result.content == "hello"
    assert result.provider == "openai"
    assert result.model == "test-model"
    assert result.input_tokens == 12
    assert result.output_tokens == 3
    assert result.finish_reason == "stop"
    await provider.aclose()


async def test_raises_on_non_2xx():
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(401, json={"error": "invalid api key"})

    provider = _provider(handler)

    with pytest.raises(AIProviderError):
        await provider.complete([AIMessage(role="user", content="hi")], max_output_tokens=100, temperature=0.2)

    await provider.aclose()

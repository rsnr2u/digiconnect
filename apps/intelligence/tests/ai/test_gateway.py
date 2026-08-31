import pytest

from app.ai.gateway import AIGateway, build_provider
from app.ai.providers.anthropic import AnthropicProvider
from app.ai.providers.base import AIMessage, AIUnavailableError
from app.ai.providers.echo import EchoProvider
from app.ai.providers.openai_compatible import OpenAICompatibleProvider
from app.core.config import Settings


def _settings(**overrides) -> Settings:
    return Settings(**overrides)


def test_build_provider_returns_none_when_unconfigured():
    assert build_provider(_settings(ai_provider="none")) is None


def test_build_provider_returns_none_when_openai_selected_without_a_key():
    assert build_provider(_settings(ai_provider="openai", openai_api_key=None)) is None


def test_build_provider_returns_openai_adapter_when_configured():
    provider = build_provider(_settings(ai_provider="openai", openai_api_key="sk-test"))
    assert isinstance(provider, OpenAICompatibleProvider)


def test_build_provider_returns_anthropic_adapter_when_configured():
    provider = build_provider(_settings(ai_provider="anthropic", anthropic_api_key="sk-ant-test"))
    assert isinstance(provider, AnthropicProvider)


def test_build_provider_refuses_echo_in_production():
    assert build_provider(_settings(ai_provider="echo", environment="production")) is None


def test_build_provider_allows_echo_in_local():
    provider = build_provider(_settings(ai_provider="echo", environment="local"))
    assert isinstance(provider, EchoProvider)


async def test_gateway_raises_ai_unavailable_when_no_provider():
    gateway = AIGateway(None)

    with pytest.raises(AIUnavailableError):
        await gateway.complete([AIMessage(role="user", content="hi")])


async def test_gateway_delegates_to_the_configured_provider():
    gateway = AIGateway(EchoProvider())

    result = await gateway.complete([AIMessage(role="user", content="hi, no schema here")])

    assert result.provider == "echo"

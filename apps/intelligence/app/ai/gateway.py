"""AI Gateway (spec §3/§14): the one place that knows which LLM vendor is
configured and how to reach it.

```text
DIGICONNECT AI Gateway
        |
        +-- OpenAICompatibleProvider
        +-- AnthropicProvider
        +-- (none configured -> AIUnavailableError)
```

Agents call `AIGateway.complete(...)` and never import a provider class
directly -- switching `AI_PROVIDER=openai` to `AI_PROVIDER=anthropic` (or
unsetting it entirely) doesn't touch a single line of agent code.
"""

from __future__ import annotations

import logging

from app.ai.providers.anthropic import AnthropicProvider
from app.ai.providers.base import AICompletionResult, AIMessage, AIProvider, AIUnavailableError
from app.ai.providers.echo import EchoProvider
from app.ai.providers.openai_compatible import OpenAICompatibleProvider
from app.core.config import Settings, get_settings

logger = logging.getLogger(__name__)


def build_provider(settings: Settings) -> AIProvider | None:
    if settings.ai_provider == "openai":
        if not settings.openai_api_key:
            logger.warning("ai_provider_misconfigured", extra={"provider": "openai", "reason": "missing_api_key"})
            return None
        return OpenAICompatibleProvider(
            api_key=settings.openai_api_key,
            base_url=settings.openai_base_url,
            model=settings.openai_model,
            timeout_seconds=settings.ai_request_timeout_seconds,
        )

    if settings.ai_provider == "anthropic":
        if not settings.anthropic_api_key:
            logger.warning("ai_provider_misconfigured", extra={"provider": "anthropic", "reason": "missing_api_key"})
            return None
        return AnthropicProvider(
            api_key=settings.anthropic_api_key,
            base_url=settings.anthropic_base_url,
            model=settings.anthropic_model,
            timeout_seconds=settings.ai_request_timeout_seconds,
        )

    if settings.ai_provider == "echo":
        if settings.environment not in ("local", "testing"):
            logger.error("ai_echo_provider_refused_outside_dev", extra={"environment": settings.environment})
            return None
        return EchoProvider()

    return None


class AIGateway:
    """Thin wrapper the agents depend on. Constructed fresh per request
    (stateless, same as every other endpoint in this service) and closed
    by the caller when done -- see `app.api.v1.content`'s `async with`.
    """

    def __init__(self, provider: AIProvider | None) -> None:
        self._provider = provider

    @classmethod
    def from_settings(cls, settings: Settings | None = None) -> AIGateway:
        return cls(build_provider(settings or get_settings()))

    async def aclose(self) -> None:
        if self._provider is not None:
            await self._provider.aclose()

    async def __aenter__(self) -> AIGateway:
        return self

    async def __aexit__(self, *exc: object) -> None:
        await self.aclose()

    async def complete(
        self,
        messages: list[AIMessage],
        *,
        max_output_tokens: int = 2000,
        temperature: float = 0.4,
    ) -> AICompletionResult:
        if self._provider is None:
            raise AIUnavailableError(
                "No AI provider is configured or reachable (AI_PROVIDER is unset, or the "
                "selected provider is missing its API key). Content generation is "
                "unavailable until one is configured -- see apps/intelligence/.env.example. "
                "The rest of DIGICONNECT keeps working without it."
            )

        return await self._provider.complete(
            messages, max_output_tokens=max_output_tokens, temperature=temperature
        )

"""The AI provider contract (spec §3 "LLM provider abstraction" / §14 AI
Agent Architecture). Every vendor adapter (OpenAI-compatible, Anthropic,
...) implements this same shape so `app.ai.gateway.AIGateway` -- and
everything above it -- never imports a vendor SDK/class directly.
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import Protocol


class AIProviderError(Exception):
    """Base class for any AI provider failure (network, non-2xx, bad
    payload). Callers (the content engine endpoints) turn this into an
    honest HTTP 502, never a fabricated fallback response."""


class AIUnavailableError(AIProviderError):
    """No provider is configured/reachable. CLAUDE.md: "AI is an
    accelerator, never load-bearing" -- callers must treat this as a
    graceful degrade signal (the feature is off), not a crash."""


class AIResponseSchemaError(AIProviderError):
    """The model's output didn't parse as the requested structured
    schema, even after one corrective retry (spec §36: "output schemas
    ... validation ... model output sanitization")."""


@dataclass(frozen=True)
class AIMessage:
    role: str  # "system" | "user"
    content: str


@dataclass(frozen=True)
class AICompletionResult:
    content: str
    provider: str
    model: str
    input_tokens: int | None
    output_tokens: int | None
    latency_ms: int
    finish_reason: str | None = None


class AIProvider(Protocol):
    name: str

    async def complete(
        self,
        messages: list[AIMessage],
        *,
        max_output_tokens: int,
        temperature: float,
    ) -> AICompletionResult: ...

    async def aclose(self) -> None: ...

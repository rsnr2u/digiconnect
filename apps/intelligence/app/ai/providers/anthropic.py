"""Anthropic Messages API adapter -- deliberately a *different* wire
format from OpenAICompatibleProvider (system prompt is a top-level field,
not a "system" message; token usage keys differ; response content is a
list of typed blocks) so the provider abstraction (spec §3/§14) is proven
against two genuinely different vendors, not just OpenAI under two names.
"""

from __future__ import annotations

import time

import httpx2 as httpx

from app.ai.providers.base import AICompletionResult, AIMessage, AIProviderError


class AnthropicProvider:
    name = "anthropic"

    def __init__(
        self,
        api_key: str,
        base_url: str,
        model: str,
        timeout_seconds: float = 60.0,
        anthropic_version: str = "2023-06-01",
        transport: httpx.AsyncBaseTransport | None = None,
    ) -> None:
        self._model = model
        self._client = httpx.AsyncClient(
            base_url=base_url.rstrip("/"),
            timeout=timeout_seconds,
            headers={
                "x-api-key": api_key,
                "anthropic-version": anthropic_version,
                "content-type": "application/json",
            },
            transport=transport,
        )

    async def aclose(self) -> None:
        await self._client.aclose()

    async def complete(
        self,
        messages: list[AIMessage],
        *,
        max_output_tokens: int,
        temperature: float,
    ) -> AICompletionResult:
        system_parts = [m.content for m in messages if m.role == "system"]
        conversation = [{"role": m.role, "content": m.content} for m in messages if m.role != "system"]

        start = time.monotonic()
        try:
            response = await self._client.post(
                "/v1/messages",
                json={
                    "model": self._model,
                    "system": "\n\n".join(system_parts) if system_parts else None,
                    "messages": conversation,
                    "max_tokens": max_output_tokens,
                    "temperature": temperature,
                },
            )
        except httpx.HTTPError as exc:
            raise AIProviderError(f"Anthropic request failed: {exc}") from exc

        elapsed_ms = int((time.monotonic() - start) * 1000)

        if response.status_code >= 400:
            raise AIProviderError(f"Anthropic provider returned HTTP {response.status_code}: {response.text}")

        body = response.json()
        content = "".join(
            block.get("text", "") for block in body.get("content", []) if block.get("type") == "text"
        )
        usage = body.get("usage") or {}

        return AICompletionResult(
            content=content,
            provider=self.name,
            model=body.get("model", self._model),
            input_tokens=usage.get("input_tokens"),
            output_tokens=usage.get("output_tokens"),
            latency_ms=elapsed_ms,
            finish_reason=body.get("stop_reason"),
        )

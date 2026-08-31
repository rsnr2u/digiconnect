"""OpenAI-compatible chat-completions adapter (spec §3: "OpenAI-compatible
provider interface"). Talks the `/chat/completions` contract that real
OpenAI and most self-hosted/third-party gateways (Azure OpenAI,
OpenRouter, vLLM, ...) all mirror -- only base_url/api_key/model change
per vendor, so this one adapter covers more than "one provider" in
practice. AnthropicProvider (a genuinely different wire format) is the
second adapter that proves the abstraction isn't just OpenAI with a
different name -- see gateway.py.
"""

from __future__ import annotations

import time

import httpx2 as httpx

from app.ai.providers.base import AICompletionResult, AIMessage, AIProviderError


class OpenAICompatibleProvider:
    name = "openai"

    def __init__(
        self,
        api_key: str,
        base_url: str,
        model: str,
        timeout_seconds: float = 60.0,
        transport: httpx.AsyncBaseTransport | None = None,
    ) -> None:
        self._model = model
        self._client = httpx.AsyncClient(
            base_url=base_url.rstrip("/"),
            timeout=timeout_seconds,
            headers={"Authorization": f"Bearer {api_key}", "Content-Type": "application/json"},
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
        start = time.monotonic()
        try:
            response = await self._client.post(
                "/chat/completions",
                json={
                    "model": self._model,
                    "messages": [{"role": m.role, "content": m.content} for m in messages],
                    "max_tokens": max_output_tokens,
                    "temperature": temperature,
                },
            )
        except httpx.HTTPError as exc:
            raise AIProviderError(f"OpenAI-compatible request failed: {exc}") from exc

        elapsed_ms = int((time.monotonic() - start) * 1000)

        if response.status_code >= 400:
            raise AIProviderError(
                f"OpenAI-compatible provider returned HTTP {response.status_code}: {response.text}"
            )

        body = response.json()
        choices = body.get("choices") or [{}]
        choice = choices[0]
        content = (choice.get("message") or {}).get("content", "")
        usage = body.get("usage") or {}

        return AICompletionResult(
            content=content,
            provider=self.name,
            model=body.get("model", self._model),
            input_tokens=usage.get("prompt_tokens"),
            output_tokens=usage.get("completion_tokens"),
            latency_ms=elapsed_ms,
            finish_reason=choice.get("finish_reason"),
        )

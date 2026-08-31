"""A local-development fixture, NOT a fourth vendor adapter.

Every real feature (content generation) is fully implemented against real
providers (OpenAICompatibleProvider/AnthropicProvider) -- this class exists
only so a developer without a real OpenAI/Anthropic API key can still
exercise the *entire* pipeline live against the real Docker stack (Laravel
job -> this service -> agent -> gateway -> Laravel persistence -> frontend
render) and see real plumbing work end to end, the same way tests use a
mocked transport but reusable outside pytest.

Every value it returns is prefixed "[DEV ECHO]" so it can never be
mistaken for real generated content (CLAUDE.md: "demo/sample data is
unmistakably labeled"). `app.ai.gateway.build_provider` refuses to
construct this when `ENVIRONMENT=production`.
"""

from __future__ import annotations

import json
import time

from app.ai.providers.base import AICompletionResult, AIMessage


def _stub_value(schema: dict, definitions: dict, depth: int = 0) -> object:
    if "$ref" in schema:
        ref_name = schema["$ref"].rsplit("/", 1)[-1]
        return _stub_value(definitions.get(ref_name, {}), definitions, depth)

    json_type = schema.get("type")

    if json_type == "object" or "properties" in schema:
        props = schema.get("properties", {})
        return {
            name: _stub_value(sub_schema, definitions, depth + 1)
            for name, sub_schema in props.items()
        } if depth < 6 else {}

    if json_type == "array":
        item_schema = schema.get("items", {})
        return [_stub_value(item_schema, definitions, depth + 1)] if depth < 6 else []

    if json_type == "integer":
        return 0
    if json_type == "number":
        return 0.0
    if json_type == "boolean":
        return False

    # Default: string (also covers untyped/"anyOf" leaves).
    title = schema.get("title") or "value"
    return f"[DEV ECHO] {title}"


def _stub_from_prompt(text: str) -> dict:
    """`content_agent.py` always embeds the target Pydantic model's JSON
    Schema in the prompt (spec §36 structured output) after the phrase
    "JSON Schema" -- extracted here with plain brace-counting rather than
    a regex, since more prompt text (the "never fabricate" rule) follows
    the schema object and a `.*$`-anchored regex can't see past it.
    """
    marker = text.find("JSON Schema")
    if marker == -1:
        return {"note": "[DEV ECHO] no JSON Schema found in prompt"}

    start = text.find("{", marker)
    if start == -1:
        return {"note": "[DEV ECHO] no JSON Schema object found in prompt"}

    depth = 0
    end = None
    for i in range(start, len(text)):
        if text[i] == "{":
            depth += 1
        elif text[i] == "}":
            depth -= 1
            if depth == 0:
                end = i
                break

    if end is None:
        return {"note": "[DEV ECHO] JSON Schema object was not closed"}

    try:
        schema = json.loads(text[start : end + 1])
    except json.JSONDecodeError:
        return {"note": "[DEV ECHO] JSON Schema block did not parse"}

    definitions = schema.get("$defs", {})
    return _stub_value(schema, definitions)


class EchoProvider:
    name = "echo"

    async def aclose(self) -> None:
        return None

    async def complete(
        self,
        messages: list[AIMessage],
        *,
        max_output_tokens: int,
        temperature: float,
    ) -> AICompletionResult:
        start = time.monotonic()
        prompt_text = "\n".join(m.content for m in messages if m.role == "user")
        stub = _stub_from_prompt(prompt_text)
        content = json.dumps(stub)
        elapsed_ms = int((time.monotonic() - start) * 1000)

        return AICompletionResult(
            content=content,
            provider=self.name,
            model="echo-dev-fixture",
            input_tokens=None,
            output_tokens=None,
            latency_ms=elapsed_ms,
            finish_reason="stop",
        )

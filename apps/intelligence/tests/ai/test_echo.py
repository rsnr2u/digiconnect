import json

from app.agents.schemas import ContentBrief
from app.ai.providers.base import AIMessage
from app.ai.providers.echo import EchoProvider


async def test_echo_returns_a_note_when_no_schema_is_present():
    result = await EchoProvider().complete(
        [AIMessage(role="user", content="just say hi")], max_output_tokens=10, temperature=0
    )

    body = json.loads(result.content)
    assert "[DEV ECHO]" in body["note"]
    assert result.provider == "echo"


async def test_echo_stubs_every_field_of_an_embedded_json_schema():
    schema_json = json.dumps(ContentBrief.model_json_schema())
    prompt = f"Respond with ONLY a JSON object matching this JSON Schema (no prose):\n{schema_json}\n\nNever invent facts."

    result = await EchoProvider().complete([AIMessage(role="user", content=prompt)], max_output_tokens=10, temperature=0)

    stub = json.loads(result.content)
    brief = ContentBrief.model_validate(stub)  # must validate against the real schema
    assert "[DEV ECHO]" in brief.primary_keyword
    assert "[DEV ECHO]" in brief.h1
    assert len(brief.heading_structure) == 1
    assert "[DEV ECHO]" in brief.heading_structure[0].text

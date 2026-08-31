from app.geo.agent import QUERY_PROMPT_VERSION, GeoQueryAgent
from tests.geo.conftest import gateway_with


async def test_ask_sends_the_query_directly_and_returns_the_raw_answer():
    gateway, provider = gateway_with("Acme is a great choice for web design in Hyderabad.")
    agent = GeoQueryAgent(gateway)

    result = await agent.ask("Best web development companies in Hyderabad")

    assert result.answer == "Acme is a great choice for web design in Hyderabad."
    assert result.provider == "scripted"
    assert len(provider.calls) == 1


async def test_the_query_is_sent_verbatim_as_the_user_message_not_wrapped_or_altered():
    gateway, provider = gateway_with("some answer")
    agent = GeoQueryAgent(gateway)

    await agent.ask("Best web development companies in Hyderabad")

    sent_messages = provider.calls[0]
    user_message = next(m for m in sent_messages if m.role == "user")
    assert user_message.content == "Best web development companies in Hyderabad"
    # Deliberately NOT wrapped in <<<UNTRUSTED_*>>> delimiters -- see
    # app/geo/agent.py's docstring for why (the query IS the task, like
    # ContentAgent's primary_keyword, not incidental context).
    assert "<<<UNTRUSTED" not in user_message.content


async def test_does_not_use_the_shared_system_preamble():
    """The shared SYSTEM_PREAMBLE announces the model is a 'specialized
    agent inside the DIGICONNECT AI growth platform', which would
    contaminate the naturalness of the answer being measured -- see
    app/geo/agent.py's docstring."""
    gateway, provider = gateway_with("some answer")
    agent = GeoQueryAgent(gateway)

    await agent.ask("Best web development companies in Hyderabad")

    system_message = next(m for m in provider.calls[0] if m.role == "system")
    assert "DIGICONNECT" not in system_message.content


async def test_prompt_version_is_stable():
    assert QUERY_PROMPT_VERSION == "geo-query-v1"

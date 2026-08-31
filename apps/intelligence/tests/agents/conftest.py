from app.agents.schemas import BusinessContext
from app.ai.gateway import AIGateway
from app.ai.providers.base import AICompletionResult, AIMessage


class ScriptedProvider:
    """Returns each entry of `responses` in order, one per call -- lets a
    test exercise the "bad output, then a good one on retry" path without
    any real network I/O.
    """

    name = "scripted"

    def __init__(self, responses: list[str]) -> None:
        self._responses = list(responses)
        self.calls: list[list[AIMessage]] = []

    async def aclose(self) -> None:
        return None

    async def complete(self, messages: list[AIMessage], *, max_output_tokens: int, temperature: float) -> AICompletionResult:
        self.calls.append(messages)
        content = self._responses.pop(0)
        return AICompletionResult(
            content=content, provider=self.name, model="scripted-model",
            input_tokens=10, output_tokens=5, latency_ms=1,
        )


def gateway_with(*responses: str) -> tuple[AIGateway, ScriptedProvider]:
    provider = ScriptedProvider(list(responses))
    return AIGateway(provider), provider


def make_business(**overrides) -> BusinessContext:
    defaults = dict(business_name="Acme", industry="Web Design", business_type="b2b_services",
                     business_description="Acme builds websites.", target_audience="small businesses",
                     target_countries=["IN"], target_cities=["Hyderabad"], target_languages=["en"],
                     main_services=["Web Design", "SEO"], brand_voice="Friendly and direct")
    defaults.update(overrides)
    return BusinessContext(**defaults)

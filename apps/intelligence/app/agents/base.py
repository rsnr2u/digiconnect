"""Marker protocol for a specialized agent (spec §14). Each agent's real
methods are intentionally NOT forced into one uniform signature here --
a brief-generation call and a draft-generation call are genuinely
different shapes, and spec §14 asks for "specialized agents", not one
generic `run(payload)` interface that hides what each agent actually
does. `agent_type` is what `AiRun.agent_type` (apps/api) records for
observability (spec §37).
"""

from __future__ import annotations

from typing import Protocol


class Agent(Protocol):
    agent_type: str

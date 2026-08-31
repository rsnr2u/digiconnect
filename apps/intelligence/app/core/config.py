"""Typed application configuration.

Pydantic Settings reads from the process environment (and a local .env
file in development), so every setting has one editable place and a
declared type/default instead of scattered `os.environ.get(...)` calls
(spec §41: "Python: use typed models, Pydantic, ... structured logging").
"""

from functools import lru_cache
from typing import Literal

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
    )

    service_name: str = "digiconnect-intelligence"
    environment: Literal["local", "testing", "staging", "production"] = "local"
    debug: bool = True
    log_level: Literal["DEBUG", "INFO", "WARNING", "ERROR"] = "INFO"

    api_version: str = "v1"

    # Reserved for later phases (crawler, SEO/AI engines) -- not used yet in
    # Phase 1, but declared now so the category exists from the start
    # (mirrors the .env category convention used by the Laravel app).
    database_url: str | None = Field(default=None)
    redis_url: str | None = Field(default=None)

    cors_allowed_origins: list[str] = ["http://localhost:3000"]

    # AI Gateway (spec §3/§14, Phase 7). `ai_provider` selects the active
    # adapter; "none" (the default) means the gateway raises
    # AIUnavailableError for every call -- content generation degrades to
    # "unavailable", it never fabricates a fake draft (CLAUDE.md "AI is
    # an accelerator, never load-bearing"). "echo" is a local-dev-only
    # fixture (see app/ai/providers/echo.py) refused outside `local`/
    # `testing` environments. Model IDs below are illustrative examples
    # only, NOT verified-current vendor defaults (CLAUDE.md "no invented
    # precision") -- set the real one you intend to bill against via env.
    ai_provider: Literal["none", "openai", "anthropic", "echo"] = "none"
    openai_api_key: str | None = None
    openai_base_url: str = "https://api.openai.com/v1"
    openai_model: str = "gpt-4o-mini"
    anthropic_api_key: str | None = None
    anthropic_base_url: str = "https://api.anthropic.com"
    anthropic_model: str = "claude-3-5-haiku-20241022"
    ai_request_timeout_seconds: float = 60.0
    ai_max_output_tokens: int = 3000


@lru_cache
def get_settings() -> Settings:
    """Cached so settings are parsed once per process, not per request."""
    return Settings()

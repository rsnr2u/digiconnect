"""A GET client the crawler uses for every outbound request (pages,
robots.txt, sitemaps). Wraps httpx2 (see requirements.txt for why not
plain `httpx`) with the SSRF guard from `app.crawler.safety` applied to
the initial URL *and every redirect hop* -- `follow_redirects=False` on
the underlying client is deliberate; redirects are followed manually here
so a redirect to an internal address can't bypass the check.
"""

from __future__ import annotations

import time
from collections.abc import Callable
from dataclasses import dataclass, field
from urllib.parse import urljoin

import httpx2 as httpx

from app.crawler.safety import assert_public_url, resolve_addresses

REDIRECT_STATUS_CODES = {301, 302, 303, 307, 308}


class TooManyRedirectsError(Exception):
    pass


@dataclass
class FetchResult:
    status_code: int
    headers: httpx.Headers
    text: str
    elapsed_ms: int
    final_url: str
    redirect_chain: list[str] = field(default_factory=list)


class SafeFetcher:
    def __init__(
        self,
        user_agent: str,
        timeout_seconds: float = 15.0,
        max_redirects: int = 5,
        transport: httpx.AsyncBaseTransport | None = None,
        resolver: Callable[[str], list[str]] = resolve_addresses,
    ) -> None:
        # `transport`/`resolver` are only ever overridden in tests
        # (httpx2.MockTransport + a fake DNS resolver) -- production
        # always uses the real network transport and real DNS.
        self._client = httpx.AsyncClient(
            follow_redirects=False,
            timeout=timeout_seconds,
            headers={"User-Agent": user_agent},
            transport=transport,
        )
        self._max_redirects = max_redirects
        self._resolver = resolver

    async def aclose(self) -> None:
        await self._client.aclose()

    async def __aenter__(self) -> "SafeFetcher":
        return self

    async def __aexit__(self, *exc: object) -> None:
        await self.aclose()

    async def get(self, url: str) -> FetchResult:
        redirect_chain: list[str] = []
        current = url
        start = time.monotonic()

        for _ in range(self._max_redirects + 1):
            assert_public_url(current, self._resolver)
            response = await self._client.get(current)

            if response.status_code in REDIRECT_STATUS_CODES:
                location = response.headers.get("location")
                if not location:
                    break
                redirect_chain.append(current)
                current = urljoin(str(response.url), location)
                continue

            elapsed_ms = int((time.monotonic() - start) * 1000)
            return FetchResult(
                status_code=response.status_code,
                headers=response.headers,
                text=response.text,
                elapsed_ms=elapsed_ms,
                final_url=str(response.url),
                redirect_chain=redirect_chain,
            )

        raise TooManyRedirectsError(f"Too many redirects starting at {url}")

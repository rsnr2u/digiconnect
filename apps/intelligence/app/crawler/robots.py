"""robots.txt discovery and compliance (spec §9: "Respect robots.txt,
crawl delay where applicable").

Uses the stdlib `urllib.robotparser` rather than a third-party robots
parser -- it already does exactly what's needed (allow/disallow rules,
`Crawl-delay`, `Sitemap:` directives) with no extra dependency.
"""

from __future__ import annotations

from dataclasses import dataclass, field
from urllib.parse import urljoin
from urllib.robotparser import RobotFileParser

from app.crawler.fetcher import SafeFetcher, TooManyRedirectsError
from app.crawler.safety import UnsafeUrlError


@dataclass
class RobotsInfo:
    found: bool
    disallow_count: int
    crawl_delay: float | None
    sitemap_urls: list[str] = field(default_factory=list)
    _parser: RobotFileParser | None = None

    def can_fetch(self, user_agent: str, url: str) -> bool:
        if self._parser is None:
            return True
        return self._parser.can_fetch(user_agent, url)


def _not_found() -> RobotsInfo:
    return RobotsInfo(found=False, disallow_count=0, crawl_delay=None, sitemap_urls=[], _parser=None)


async def fetch_robots(fetcher: SafeFetcher, root_url: str, user_agent: str) -> RobotsInfo:
    robots_url = urljoin(root_url, "/robots.txt")

    try:
        result = await fetcher.get(robots_url)
    except (UnsafeUrlError, TooManyRedirectsError):
        return _not_found()
    except Exception:  # noqa: BLE001 -- any transport failure means "no robots.txt", not a crawl-ending error
        return _not_found()

    if result.status_code != 200:
        return _not_found()

    lines = result.text.splitlines()
    parser = RobotFileParser()
    parser.parse(lines)

    disallow_count = sum(1 for line in lines if line.strip().lower().startswith("disallow:"))

    return RobotsInfo(
        found=True,
        disallow_count=disallow_count,
        crawl_delay=parser.crawl_delay(user_agent),
        sitemap_urls=list(parser.site_maps() or []),
        _parser=parser,
    )

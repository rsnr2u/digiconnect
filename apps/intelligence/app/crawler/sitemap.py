"""Sitemap discovery (spec §9: "sitemap.xml"). Follows `Sitemap:` entries
from robots.txt when present, falling back to `/sitemap.xml`; handles a
sitemap *index* (a sitemap of sitemaps) by recursing into it, bounded so
a malicious or huge sitemap tree can't turn into an unbounded fetch loop
(spec §9: "Do not create an uncontrolled crawler").
"""

from __future__ import annotations

import xml.etree.ElementTree as ET
from collections import deque
from urllib.parse import urljoin

from app.crawler.fetcher import SafeFetcher, TooManyRedirectsError
from app.crawler.robots import RobotsInfo
from app.crawler.safety import UnsafeUrlError


def _local_tag(tag: str) -> str:
    """Strips the XML namespace off a tag, e.g. '{http://.../0.9}urlset' -> 'urlset'."""
    return tag.rsplit("}", 1)[-1].lower()


async def discover_sitemap_urls(
    fetcher: SafeFetcher,
    root_url: str,
    robots: RobotsInfo,
    max_sitemaps: int = 5,
    max_urls: int = 500,
) -> list[str]:
    candidates: deque[str] = deque(robots.sitemap_urls or [urljoin(root_url, "/sitemap.xml")])
    seen: set[str] = set()
    urls: list[str] = []

    while candidates and len(seen) < max_sitemaps:
        sitemap_url = candidates.popleft()
        if sitemap_url in seen:
            continue
        seen.add(sitemap_url)

        try:
            result = await fetcher.get(sitemap_url)
        except (UnsafeUrlError, TooManyRedirectsError):
            continue
        except Exception:  # noqa: BLE001 -- a broken sitemap shouldn't end the crawl
            continue

        if result.status_code != 200:
            continue

        try:
            root = ET.fromstring(result.text)  # noqa: S314 -- stdlib ET, no external entity resolution to disable
        except ET.ParseError:
            continue

        tag = _local_tag(root.tag)

        if tag == "sitemapindex":
            for loc in root.iter():
                if _local_tag(loc.tag) == "loc" and loc.text:
                    candidates.append(loc.text.strip())
        elif tag == "urlset":
            for loc in root.iter():
                if _local_tag(loc.tag) == "loc" and loc.text:
                    urls.append(loc.text.strip())
                    if len(urls) >= max_urls:
                        return urls

    return urls

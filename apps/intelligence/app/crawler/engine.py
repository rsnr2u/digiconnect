"""Crawl orchestration (spec §9): breadth-first from the start URL plus
sitemap-discovered URLs, bounded by max pages/depth, respecting
robots.txt and its crawl-delay, retrying transient failures a limited
number of times, never retrying a permanent one.

"Do not create an uncontrolled crawler" (spec §9) is the load-bearing
constraint here: every loop has an explicit bound (max_pages, max_depth,
max redirects in the fetcher, max sitemap fan-out in `sitemap.py`) --
none of them can run away.
"""

from __future__ import annotations

import asyncio
import logging
import time
from collections import deque

from app.crawler.fetcher import SafeFetcher, TooManyRedirectsError
from app.crawler.normalize import normalize_url, site_host
from app.crawler.parser import parse_page
from app.crawler.robots import fetch_robots
from app.crawler.safety import UnsafeUrlError
from app.crawler.sitemap import discover_sitemap_urls
from app.crawler.schemas import (
    CrawledPageResult,
    CrawlRequest,
    CrawlResult,
    HreflangResult,
    ImageResult,
    LinkResult,
)

logger = logging.getLogger(__name__)

_RETRYABLE_ATTEMPTS = 2  # one retry after the first failed attempt
_RETRY_BACKOFF_SECONDS = 1.0


async def _fetch_with_retries(fetcher: SafeFetcher, url: str):
    last_error: Exception | None = None

    for attempt in range(_RETRYABLE_ATTEMPTS):
        try:
            return await fetcher.get(url), None
        except UnsafeUrlError as error:
            # Permanent -- retrying won't make an internal address public.
            return None, str(error)
        except TooManyRedirectsError as error:
            return None, str(error)
        except Exception as error:  # noqa: BLE001 -- connection/timeout errors are the retryable case
            last_error = error
            if attempt < _RETRYABLE_ATTEMPTS - 1:
                await asyncio.sleep(_RETRY_BACKOFF_SECONDS)

    return None, str(last_error) if last_error else "Unknown fetch error"


def _is_indexable(status_code: int | None, meta_robots: str | None, x_robots_tag: str | None) -> bool:
    if status_code != 200:
        return False
    for signal in (meta_robots, x_robots_tag):
        if signal and "noindex" in signal.lower():
            return False
    return True


async def crawl_website(request: CrawlRequest, fetcher: SafeFetcher | None = None) -> CrawlResult:
    start = time.monotonic()
    own_fetcher = fetcher is None
    fetcher = fetcher or SafeFetcher(user_agent=request.user_agent, timeout_seconds=request.timeout_seconds)

    try:
        root_url = normalize_url(str(request.start_url))
        root_host = site_host(root_url)

        robots = await fetch_robots(fetcher, root_url, request.user_agent)
        sitemap_urls: list[str] = []
        try:
            sitemap_urls = await discover_sitemap_urls(fetcher, root_url, robots)
        except Exception:  # noqa: BLE001 -- a broken sitemap is a "found nothing", not a crawl-ending error
            logger.warning("sitemap_discovery_failed", extra={"start_url": root_url})

        queue: deque[tuple[str, int]] = deque([(root_url, 0)])
        for sitemap_page in sitemap_urls:
            queue.append((sitemap_page, 1))

        visited: set[str] = set()
        pages: list[CrawledPageResult] = []
        robots_blocked_count = 0
        pages_discovered = 1 + len(sitemap_urls)
        stopped_reason = "completed"

        while queue:
            if len(pages) >= request.max_pages:
                stopped_reason = "max_pages"
                break

            url, depth = queue.popleft()
            normalized = normalize_url(url)

            if normalized in visited:
                continue
            visited.add(normalized)

            if depth > request.max_depth:
                continue

            if not robots.can_fetch(request.user_agent, url):
                robots_blocked_count += 1
                continue

            if pages:  # no delay before the very first request
                await asyncio.sleep(max(request.crawl_delay_seconds, robots.crawl_delay or 0))

            fetched, error = await _fetch_with_retries(fetcher, url)

            if fetched is None:
                pages.append(CrawledPageResult(
                    url=url,
                    normalized_url=normalized,
                    depth=depth,
                    status_code=None,
                    response_time_ms=None,
                    content_type=None,
                    is_indexable=False,
                    error=error,
                ))
                continue

            content_type = fetched.headers.get("content-type", "")
            x_robots_tag = fetched.headers.get("x-robots-tag")

            if "html" not in content_type.lower():
                # Non-HTML resource discovered via a link (PDF, image, ...)
                # -- recorded, not parsed as a page.
                pages.append(CrawledPageResult(
                    url=url,
                    normalized_url=normalized,
                    depth=depth,
                    status_code=fetched.status_code,
                    redirect_chain=fetched.redirect_chain,
                    response_time_ms=fetched.elapsed_ms,
                    content_type=content_type or None,
                    x_robots_tag=x_robots_tag,
                    is_indexable=_is_indexable(fetched.status_code, None, x_robots_tag),
                ))
                continue

            parsed = parse_page(fetched.text, base_url=fetched.final_url, root_site_host=root_host)

            pages.append(CrawledPageResult(
                url=url,
                normalized_url=normalized,
                depth=depth,
                status_code=fetched.status_code,
                redirect_chain=fetched.redirect_chain,
                response_time_ms=fetched.elapsed_ms,
                content_type=content_type or None,
                title=parsed.title,
                meta_description=parsed.meta_description,
                meta_robots=parsed.meta_robots,
                x_robots_tag=x_robots_tag,
                canonical_url=parsed.canonical_url,
                headings=parsed.headings,
                word_count=parsed.word_count,
                images=[ImageResult(src=i.src, alt=i.alt) for i in parsed.images],
                links=[LinkResult(href=link_result.href, text=link_result.text, is_internal=link_result.is_internal, nofollow=link_result.nofollow) for link_result in parsed.links],
                structured_data=parsed.structured_data,
                open_graph=parsed.open_graph,
                hreflang=[HreflangResult(lang=h.lang, href=h.href) for h in parsed.hreflang],
                is_indexable=_is_indexable(fetched.status_code, parsed.meta_robots, x_robots_tag),
            ))

            if depth < request.max_depth:
                for link in parsed.links:
                    if not link.is_internal:
                        continue
                    normalized_link = normalize_url(link.href)
                    if normalized_link not in visited:
                        queue.append((link.href, depth + 1))
                        pages_discovered += 1

        return CrawlResult(
            start_url=root_url,
            pages=pages,
            pages_crawled=len(pages),
            pages_discovered=pages_discovered,
            robots_txt_found=robots.found,
            robots_txt_disallow_count=robots.disallow_count,
            robots_blocked_count=robots_blocked_count,
            sitemap_urls=sitemap_urls,
            duration_ms=int((time.monotonic() - start) * 1000),
            stopped_reason=stopped_reason,
        )
    finally:
        if own_fetcher:
            await fetcher.aclose()

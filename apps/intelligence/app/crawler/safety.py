"""SSRF protection for the crawler (spec §35's "IMPORTANT: the crawler
must be designed to prevent SSRF" -- and "do not allow arbitrary internal
network access").

A website's crawl target is user-supplied (the `url` a customer entered
when creating the website, apps/api Phase 3), so every fetch here --
robots.txt, sitemaps, pages, and every hop of a redirect chain -- is
resolved and checked against the public IP range *before* the request is
made. This mirrors `App\\Services\\Http\\SafeUrlFetcher` on the Laravel
side (apps/api, used for website verification); the two are independent
implementations in different languages but the same policy, and this is
the one that matters most since the crawler is designed to fetch many
pages automatically, not a single one-off check.
"""

from __future__ import annotations

import ipaddress
import socket
from collections.abc import Callable
from urllib.parse import urlsplit


class UnsafeUrlError(Exception):
    """A URL was refused because it isn't a plain public http(s) URL."""


def resolve_addresses(host: str) -> list[str]:
    """Every A/AAAA address a host resolves to. Empty if it doesn't resolve.

    The default, real resolver -- tests inject a fake one (see
    tests/crawler/conftest.py) instead of depending on real DNS/network
    access, the same reasoning as apps/api's `DnsResolverContract`.
    """
    try:
        ipaddress.ip_address(host)
        return [host]
    except ValueError:
        pass

    try:
        infos = socket.getaddrinfo(host, None)
    except socket.gaierror:
        return []

    return sorted({info[4][0] for info in infos})


def assert_public_url(url: str, resolver: Callable[[str], list[str]] = resolve_addresses) -> None:
    """Raises UnsafeUrlError unless `url` is http(s) and every address its
    host resolves to is a globally routable, non-private/reserved address.
    """
    parts = urlsplit(url)

    if parts.scheme not in ("http", "https") or not parts.hostname:
        raise UnsafeUrlError(f'Refusing to fetch {url}: only plain http(s) URLs are allowed.')

    addresses = resolver(parts.hostname)

    if not addresses:
        raise UnsafeUrlError(f'Refusing to fetch {url}: "{parts.hostname}" does not resolve.')

    for address in addresses:
        if not ipaddress.ip_address(address).is_global:
            raise UnsafeUrlError(f'Refusing to fetch {url}: "{parts.hostname}" resolves to a non-public address.')

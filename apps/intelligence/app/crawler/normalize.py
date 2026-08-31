"""URL normalization and same-site comparison (spec §9's "URL
normalization, duplicate prevention"). One canonical form so
`https://x.com/a`, `https://X.COM/a/`, and `https://x.com/a?b=1&a=2` vs.
`?a=2&b=1` all dedupe to the same visited-set entry.
"""

from __future__ import annotations

from urllib.parse import parse_qsl, urlencode, urlsplit, urlunsplit

_DEFAULT_PORTS = {"http": 80, "https": 443}


def normalize_url(url: str) -> str:
    parts = urlsplit(url)
    scheme = (parts.scheme or "https").lower()
    host = (parts.hostname or "").lower()
    port = parts.port
    netloc = host if port is None or port == _DEFAULT_PORTS.get(scheme) else f"{host}:{port}"

    path = parts.path or "/"
    if len(path) > 1 and path.endswith("/"):
        path = path.rstrip("/") or "/"

    query = ""
    if parts.query:
        query = urlencode(sorted(parse_qsl(parts.query, keep_blank_values=True)))

    # No fragment -- #anchors don't identify a different page to crawl.
    return urlunsplit((scheme, netloc, path, query, ""))


def site_host(url: str) -> str:
    """The comparison key for "is this link on the same site as the
    website being crawled" -- `www.` is stripped so a site that mixes
    `example.com`/`www.example.com` links isn't treated as leaving the
    site (a real, common pattern, not an edge case).
    """
    host = (urlsplit(url).hostname or "").lower()
    return host.removeprefix("www.")


def is_same_site(url: str, root_site_host: str) -> bool:
    return site_host(url) == root_site_host

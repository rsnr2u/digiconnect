"""Extracts spec §9's per-page discovery fields (title, meta description,
H1-H6, images, alt text, links, structured data, Open Graph, hreflang,
word count) from a fetched page's HTML.
"""

from __future__ import annotations

import json
from dataclasses import dataclass, field
from urllib.parse import urljoin, urlsplit

from bs4 import BeautifulSoup

from app.crawler.normalize import is_same_site

_SKIPPED_LINK_SCHEMES = ("mailto:", "tel:", "javascript:", "#")


@dataclass
class LinkInfo:
    href: str
    text: str
    is_internal: bool
    nofollow: bool


@dataclass
class ImageInfo:
    src: str
    alt: str | None


@dataclass
class HreflangInfo:
    lang: str
    href: str


@dataclass
class ParsedPage:
    title: str | None
    meta_description: str | None
    meta_robots: str | None
    canonical_url: str | None
    headings: dict[str, list[str]]
    word_count: int
    images: list[ImageInfo] = field(default_factory=list)
    links: list[LinkInfo] = field(default_factory=list)
    structured_data: list[dict] = field(default_factory=list)
    open_graph: dict[str, str] = field(default_factory=dict)
    hreflang: list[HreflangInfo] = field(default_factory=list)


def _meta_content(soup: BeautifulSoup, name: str) -> str | None:
    tag = soup.find("meta", attrs={"name": name})
    content = tag.get("content") if tag else None
    return content.strip() if isinstance(content, str) and content.strip() else None


def parse_page(html: str, base_url: str, root_site_host: str) -> ParsedPage:
    soup = BeautifulSoup(html, "lxml")

    title = soup.title.get_text(strip=True) if soup.title else None
    canonical_tag = soup.find("link", rel="canonical")
    canonical_href = canonical_tag.get("href") if canonical_tag else None
    canonical_url = urljoin(base_url, canonical_href) if isinstance(canonical_href, str) and canonical_href else None

    headings = {
        f"h{level}": [h.get_text(strip=True) for h in soup.find_all(f"h{level}")]
        for level in range(1, 7)
    }

    images: list[ImageInfo] = []
    for img in soup.find_all("img"):
        src = img.get("src")
        if not isinstance(src, str) or not src:
            continue
        alt = img.get("alt")
        images.append(ImageInfo(src=urljoin(base_url, src), alt=alt if isinstance(alt, str) else None))

    links: list[LinkInfo] = []
    for a in soup.find_all("a", href=True):
        href = a["href"]
        if not isinstance(href, str) or href.startswith(_SKIPPED_LINK_SCHEMES):
            continue
        absolute = urljoin(base_url, href)
        if not urlsplit(absolute).hostname:
            continue
        rel = a.get("rel") or []
        links.append(LinkInfo(
            href=absolute,
            text=a.get_text(strip=True)[:255],
            is_internal=is_same_site(absolute, root_site_host),
            nofollow="nofollow" in rel,
        ))

    structured_data: list[dict] = []
    for script in soup.find_all("script", type="application/ld+json"):
        raw = script.string
        if not raw:
            continue
        try:
            parsed = json.loads(raw)
        except json.JSONDecodeError:
            continue
        structured_data.extend(parsed if isinstance(parsed, list) else [parsed])

    open_graph: dict[str, str] = {}
    for meta in soup.find_all("meta", property=True):
        prop = meta.get("property")
        content = meta.get("content")
        if isinstance(prop, str) and prop.startswith("og:") and isinstance(content, str):
            open_graph[prop] = content

    hreflang: list[HreflangInfo] = []
    for link in soup.find_all("link", rel="alternate", hreflang=True):
        href = link.get("href")
        lang = link.get("hreflang")
        if isinstance(href, str) and isinstance(lang, str):
            hreflang.append(HreflangInfo(lang=lang, href=urljoin(base_url, href)))

    body_text = soup.get_text(separator=" ", strip=True)

    return ParsedPage(
        title=title,
        meta_description=_meta_content(soup, "description"),
        meta_robots=_meta_content(soup, "robots"),
        canonical_url=canonical_url,
        headings=headings,
        word_count=len(body_text.split()),
        images=images,
        links=links,
        structured_data=structured_data,
        open_graph=open_graph,
        hreflang=hreflang,
    )

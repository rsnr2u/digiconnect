from app.crawler.parser import HreflangInfo, parse_page

SAMPLE_HTML = """
<html>
<head>
  <title>Acme Widgets — Home</title>
  <meta name="description" content="We make the best widgets.">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="/canonical-page">
  <link rel="alternate" hreflang="de" href="/de/">
  <meta property="og:title" content="Acme Widgets">
  <meta property="og:type" content="website">
  <script type="application/ld+json">{"@type": "Organization", "name": "Acme"}</script>
</head>
<body>
  <h1>Welcome to Acme</h1>
  <h2>Our products</h2>
  <p>Some body copy about widgets and more widgets.</p>
  <img src="/hero.jpg" alt="Hero image">
  <img src="/no-alt.jpg">
  <a href="/about">About us</a>
  <a href="https://other-site.example/partner" rel="nofollow">Partner</a>
  <a href="mailto:hello@acme.com">Email us</a>
  <a href="#top">Back to top</a>
</body>
</html>
"""


def test_extracts_title_description_and_robots_meta():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    assert parsed.title == "Acme Widgets — Home"
    assert parsed.meta_description == "We make the best widgets."
    assert parsed.meta_robots == "index, follow"


def test_resolves_canonical_and_hreflang_to_absolute_urls():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    assert parsed.canonical_url == "https://acme.com/canonical-page"
    assert parsed.hreflang == [HreflangInfo(lang="de", href="https://acme.com/de/")]


def test_extracts_headings_by_level():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    assert parsed.headings["h1"] == ["Welcome to Acme"]
    assert parsed.headings["h2"] == ["Our products"]
    assert parsed.headings["h3"] == []


def test_extracts_images_with_and_without_alt_text():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    assert {"src": "https://acme.com/hero.jpg", "alt": "Hero image"} in [{"src": i.src, "alt": i.alt} for i in parsed.images]
    assert any(i.src == "https://acme.com/no-alt.jpg" and i.alt is None for i in parsed.images)


def test_classifies_internal_vs_external_links_and_skips_mailto_and_anchors():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    hrefs = {link.href: link for link in parsed.links}
    assert hrefs["https://acme.com/about"].is_internal is True
    assert hrefs["https://other-site.example/partner"].is_internal is False
    assert hrefs["https://other-site.example/partner"].nofollow is True
    assert "mailto:hello@acme.com" not in hrefs
    assert not any(href.startswith("#") for href in hrefs)


def test_extracts_open_graph_and_json_ld_structured_data():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    assert parsed.open_graph["og:title"] == "Acme Widgets"
    assert parsed.structured_data == [{"@type": "Organization", "name": "Acme"}]


def test_word_count_reflects_visible_body_text():
    parsed = parse_page(SAMPLE_HTML, base_url="https://acme.com/", root_site_host="acme.com")

    assert parsed.word_count > 0


def test_tolerates_malformed_json_ld_without_raising():
    html = '<html><head><script type="application/ld+json">{not valid json</script></head><body></body></html>'

    parsed = parse_page(html, base_url="https://acme.com/", root_site_host="acme.com")

    assert parsed.structured_data == []

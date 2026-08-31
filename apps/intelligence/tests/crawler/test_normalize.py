from app.crawler.normalize import is_same_site, normalize_url, site_host


def test_lowercases_scheme_and_host():
    assert normalize_url("https://EXAMPLE.com/Path") == "https://example.com/Path"


def test_strips_default_port():
    assert normalize_url("https://example.com:443/a") == "https://example.com/a"
    assert normalize_url("http://example.com:80/a") == "http://example.com/a"


def test_keeps_non_default_port():
    assert normalize_url("https://example.com:8443/a") == "https://example.com:8443/a"


def test_strips_trailing_slash_except_root():
    assert normalize_url("https://example.com/a/") == "https://example.com/a"
    assert normalize_url("https://example.com/") == "https://example.com/"
    assert normalize_url("https://example.com") == "https://example.com/"


def test_drops_fragment():
    assert normalize_url("https://example.com/a#section") == "https://example.com/a"


def test_sorts_query_params_for_stable_deduplication():
    assert normalize_url("https://example.com/a?b=1&a=2") == normalize_url("https://example.com/a?a=2&b=1")


def test_site_host_strips_www():
    assert site_host("https://www.example.com/a") == "example.com"
    assert site_host("https://example.com/a") == "example.com"


def test_is_same_site_treats_www_and_bare_domain_as_the_same_site():
    assert is_same_site("https://www.example.com/a", "example.com") is True
    assert is_same_site("https://blog.example.com/a", "example.com") is False
    assert is_same_site("https://example.org/a", "example.com") is False

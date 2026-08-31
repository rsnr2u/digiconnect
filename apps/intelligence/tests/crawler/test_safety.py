import pytest

from app.crawler.safety import UnsafeUrlError, assert_public_url, resolve_addresses


def test_a_public_address_is_allowed():
    assert_public_url("https://example.com", resolver=lambda host: ["93.184.216.34"])


def test_a_private_address_is_refused():
    with pytest.raises(UnsafeUrlError, match="non-public address"):
        assert_public_url("http://internal.example", resolver=lambda host: ["10.0.0.5"])


def test_loopback_is_refused():
    with pytest.raises(UnsafeUrlError, match="non-public address"):
        assert_public_url("http://localhost", resolver=lambda host: ["127.0.0.1"])


def test_a_link_local_metadata_address_is_refused():
    # 169.254.169.254 -- the cloud-provider instance metadata endpoint,
    # the classic real-world SSRF target (spec §35's example list).
    with pytest.raises(UnsafeUrlError, match="non-public address"):
        assert_public_url("http://169.254.169.254/latest/meta-data/", resolver=lambda host: ["169.254.169.254"])


def test_a_non_resolving_host_is_refused():
    with pytest.raises(UnsafeUrlError, match="does not resolve"):
        assert_public_url("https://does-not-exist.invalid", resolver=lambda host: [])


def test_a_non_http_scheme_is_refused():
    with pytest.raises(UnsafeUrlError, match="only plain http"):
        assert_public_url("ftp://example.com/file", resolver=lambda host: ["93.184.216.34"])


def test_real_resolver_treats_a_literal_ip_as_its_own_address_without_a_dns_lookup():
    # The real resolver special-cases this (no socket call needed for an
    # address that's already an IP) -- verified via the actual default
    # resolver, not a fake, since this behavior belongs to it specifically.
    assert resolve_addresses("8.8.8.8") == ["8.8.8.8"]


def test_a_literal_private_ip_is_refused():
    with pytest.raises(UnsafeUrlError, match="non-public address"):
        assert_public_url("http://127.0.0.1/", resolver=resolve_addresses)

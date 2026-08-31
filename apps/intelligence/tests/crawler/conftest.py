"""A fake DNS resolver so crawler tests never touch real DNS/network --
same reasoning as apps/api's `Tests\\Support\\FakeDnsResolver`.
"""

from collections.abc import Callable


def fake_resolver(public_hosts: dict[str, list[str]] | None = None) -> Callable[[str], list[str]]:
    """Resolves any host in `public_hosts` to its mapped IPs, and every
    other host to one public IP by default -- override a specific host to
    a private/reserved address to exercise the SSRF guard.
    """
    public_hosts = public_hosts or {}

    def resolve(host: str) -> list[str]:
        return public_hosts.get(host, ["93.184.216.34"])

    return resolve

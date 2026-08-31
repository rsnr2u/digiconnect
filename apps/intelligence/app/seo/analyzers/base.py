"""Independent analyzers (spec §10):

    SEOAnalyzer (app/seo/engine.py)
        |
        +-- TechnicalAnalyzer
        +-- MetadataAnalyzer
        +-- ContentAnalyzer
        +-- HeadingAnalyzer
        +-- LinkAnalyzer
        +-- ImageAnalyzer
        +-- SchemaAnalyzer

Each analyzer sees the *whole* crawled site (not one page at a time) --
several real checks are inherently cross-page (duplicate titles, orphan
pages), and a single-page-only analyzer couldn't find those. Every
analyzer is independent: one throwing or finding nothing never affects
another (`engine.py` isolates them).

**Scope decision for Phase 5** (see docs/seo-engine.md): spec §10's
diagram also names `IndexabilityAnalyzer`/`MobileAnalyzer`/
`PerformanceAnalyzer`, which Phase 5 deliberately does not build as
separate classes --
  - indexability is folded into TechnicalAnalyzer (it's already a field
    on every crawled page, not a new capability);
  - a real MobileAnalyzer needs device-viewport rendering the crawler
    doesn't do (Phase 4's own scope decision: static HTML only, no
    Playwright);
  - a real PerformanceAnalyzer needs actual performance measurement
    (Core Web Vitals/Lighthouse-grade data), which this crawler does not
    collect -- the one real, measured timing value we do have
    (`response_time_ms`, a single fetch's wall-clock time) is folded into
    TechnicalAnalyzer as a "slow response" check instead of being
    inflated into a full "Performance" subsystem it doesn't back up
    (CLAUDE.md "never fabricate SEO metrics").
"""

from __future__ import annotations

from typing import Protocol

from app.seo.schemas import Finding, PageInput


class Analyzer(Protocol):
    category: str

    def analyze(self, website_url: str, pages: list[PageInput]) -> list[Finding]: ...

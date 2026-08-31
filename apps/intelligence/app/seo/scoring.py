"""The DIGICONNECT Growth Score (spec §11).

"Do NOT pretend these scores are official Google metrics. Clearly label
them as DIGICONNECT's internal scoring system. Score calculation must be
deterministic and versioned."

- **Deterministic**: a pure function of `findings` -- same findings in,
  same score out, every time. No randomness, no external calls.
- **Versioned**: `SCORE_VERSION` is returned on every result. A future
  change to the point-deduction rules bumps this constant so a
  historically-stored score is never silently reinterpreted under new
  rules -- apps/api stores whatever version accompanied a given score.

Spec §11 names 11 subscores. Phase 5 only had data to honestly compute 5
of them (technical/on-page/content/internal-linking/schema, from that
phase's own analyzers). Phase 9 (spec §21/§22/§23) adds two more real,
computable-from-here subscores: `aeo` (AeoAnalyzer, from crawled page
data) and `local_seo` (LocalSeoAnalyzer, from the website's own declared
local-business fields) -- `SCORE_VERSION` bumps to "1.1" accordingly
(CLAUDE.md's versioning rule: "bump version... if the calculation shape
genuinely changes" -- 7 of 11 subscores are now honestly available where
5 were before, a real shape change even though the 5 original ones'
calculations are untouched).

`geo` and `ai_visibility` are NOT computed here -- they need historical
`geo_runs` data that only exists in apps/api's Postgres database, which
this stateless service has no access to (same "stateless Python, Laravel
owns the schema" split as everywhere else in this project). `App\\Jobs\\
AnalyzeWebsiteJob` (apps/api) enriches those two subscores itself, from
`App\\Services\\Geo\\GeoMetricsService`, after receiving this response --
see docs/geo-aeo-engine.md. They stay `available: false`/`value: null`
here, and only flip to available once real GEO run data exists for that
website (never a fabricated 0).

`authority`/`keyword_coverage` remain unavailable -- still no
backlink/domain-authority index or meaningfully non-null keyword
*volume* data (Phase 8 tracks keywords, but volume is honestly null most
of the time with no provider configured), so nothing new can honestly be
computed for either yet.
"""

from __future__ import annotations

from app.seo.schemas import Finding, ScoreResult, Subscore

SCORE_VERSION = "1.1"

# category -> subscore key. Multiple categories can feed one subscore
# (metadata + headings both describe on-page signals).
_CATEGORY_TO_SUBSCORE = {
    "technical": "technical_seo",
    "metadata": "on_page_seo",
    "headings": "on_page_seo",
    "content": "content",
    "images": "content",
    "links": "internal_linking",
    "schema": "schema",
    "aeo": "aeo",
    "local_seo": "local_seo",
}

# Every subscore spec §11 names, in its order. `available=False` ones stay
# null until real data exists to back them (geo/ai_visibility are flipped
# to available by apps/api's AnalyzeWebsiteJob when geo_runs data exists;
# authority/keyword_coverage have no phase that supplies real data yet).
# `local_seo`'s availability isn't a static True/False like the others --
# see the `local_seo_available` parameter below.
_ALL_SUBSCORES: list[tuple[str, str, bool]] = [
    ("technical_seo", "Technical SEO", True),
    ("on_page_seo", "On-Page SEO", True),
    ("content", "Content", True),
    ("internal_linking", "Internal Linking", True),
    ("schema", "Schema", True),
    ("local_seo", "Local SEO", False),
    ("authority", "Authority", False),
    ("keyword_coverage", "Keyword Coverage", False),
    ("aeo", "AEO", True),
    ("geo", "GEO", False),
    ("ai_visibility", "AI Visibility", False),
]


def compute_score(findings: list[Finding], local_seo_available: bool = False) -> ScoreResult:
    """`local_seo_available` is True only when `LocalSeoAnalyzer` actually
    ran real checks (the website declared a `business_type`) -- otherwise
    `LocalSeoAnalyzer.analyze()` returns zero findings not because the
    business is flawless, but because nothing was evaluated at all, and
    treating that as a perfect 100 would be exactly the vacuous
    "score computed from zero real checks" CLAUDE.md's scoring rules rule
    out (the same reasoning `AnalyzeWebsiteJob` applies to a zero-page
    crawl -- see docs/seo-engine.md).
    """
    impact_by_subscore: dict[str, int] = {}
    for finding in findings:
        subscore_key = _CATEGORY_TO_SUBSCORE.get(finding.category)
        if subscore_key is None:
            continue
        impact_by_subscore[subscore_key] = impact_by_subscore.get(subscore_key, 0) + finding.score_impact

    subscores: list[Subscore] = []
    available_values: list[float] = []

    for key, label, available in _ALL_SUBSCORES:
        if key == "local_seo":
            available = local_seo_available

        if not available:
            subscores.append(Subscore(key=key, label=label, value=None, available=False))
            continue

        value = max(0.0, 100.0 - impact_by_subscore.get(key, 0))
        subscores.append(Subscore(key=key, label=label, value=value, available=True))
        available_values.append(value)

    growth_score = round(sum(available_values) / len(available_values), 1) if available_values else None

    return ScoreResult(score_version=SCORE_VERSION, growth_score=growth_score, subscores=subscores)

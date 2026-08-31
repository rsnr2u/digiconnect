from app.seo.schemas import Finding
from app.seo.scoring import SCORE_VERSION, compute_score


def test_a_clean_site_scores_100_on_every_available_subscore():
    result = compute_score([])

    assert result.growth_score == 100.0
    for subscore in result.subscores:
        if subscore.available:
            assert subscore.value == 100.0


def test_unavailable_subscores_are_null_not_zero():
    result = compute_score([])

    unavailable = [s for s in result.subscores if not s.available]
    # local_seo is unavailable here because local_seo_available defaults
    # to False (no business_type declared) -- see
    # test_local_seo_becomes_available_when_the_website_declared_a_business_type.
    assert len(unavailable) == 5  # local_seo, authority, keyword_coverage, geo, ai_visibility
    for subscore in unavailable:
        assert subscore.value is None


def test_local_seo_becomes_available_when_the_website_declared_a_business_type():
    result = compute_score([], local_seo_available=True)

    local_seo = next(s for s in result.subscores if s.key == "local_seo")
    assert local_seo.available is True
    assert local_seo.value == 100.0


def test_findings_deduct_points_from_their_mapped_subscore():
    findings = [
        Finding(category="technical", severity="high", page="https://acme.com/", issue="x", recommendation="y", score_impact=10),
    ]

    result = compute_score(findings)

    technical = next(s for s in result.subscores if s.key == "technical_seo")
    assert technical.value == 90.0


def test_a_subscore_never_drops_below_zero():
    findings = [
        Finding(category="technical", severity="critical", page=None, issue="x", recommendation="y", score_impact=60)
        for _ in range(3)
    ]

    result = compute_score(findings)

    technical = next(s for s in result.subscores if s.key == "technical_seo")
    assert technical.value == 0.0


def test_growth_score_averages_only_available_subscores():
    findings = [
        Finding(category="technical", severity="high", page=None, issue="x", recommendation="y", score_impact=100),
    ]

    result = compute_score(findings)

    # technical=0, on_page=100, content=100, internal_linking=100, schema=100,
    # aeo=100 -> mean 500/6 = 83.3
    assert result.growth_score == 83.3


def test_the_score_is_versioned():
    result = compute_score([])

    assert result.score_version == SCORE_VERSION


def test_score_computation_is_deterministic():
    findings = [
        Finding(category="metadata", severity="medium", page="https://acme.com/a", issue="x", recommendation="y", score_impact=4),
    ]

    first = compute_score(findings)
    second = compute_score(findings)

    assert first == second

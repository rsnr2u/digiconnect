from app.content.seo_check import compute_seo_check

GOOD_HTML = (
    "<h1>Web Design in Hyderabad</h1>"
    "<p>Acme offers web design in Hyderabad for local businesses. "
    + "Our web design process is fast and modern. " * 40
    + "</p>"
    "<h2>Our Web Design Process</h2><p>We plan, design, and launch.</p>"
    "<h2>Pricing</h2><p>Contact us for a quote.</p>"
)


def test_scores_a_well_optimized_draft_highly():
    check = compute_seo_check(GOOD_HTML, "Web Design in Hyderabad | Acme", "web design")

    assert check.word_count > 150
    assert check.primary_keyword_in_title is True
    assert check.primary_keyword_in_h1 is True
    assert check.primary_keyword_count >= 2
    assert check.heading_counts == {"h1": 1, "h2": 2, "h3": 0}
    assert check.score == 100


def test_scores_a_thin_draft_low():
    check = compute_seo_check("<p>Hello world.</p>", "Untitled", "web design")

    assert check.word_count == 2
    assert check.primary_keyword_in_title is False
    assert check.primary_keyword_count == 0
    assert check.score < 30


def test_handles_an_empty_primary_keyword_without_crashing():
    check = compute_seo_check(GOOD_HTML, "Web Design in Hyderabad", "")

    assert check.primary_keyword_count == 0
    assert check.primary_keyword_in_title is False

from app.seo.analyzers.aeo import AeoAnalyzer, is_question_heading
from tests.seo.conftest import make_page


def test_is_question_heading_detects_a_question_mark():
    assert is_question_heading("How much does this cost?") is True


def test_is_question_heading_detects_a_leading_question_word():
    assert is_question_heading("Why choose Acme") is True


def test_is_question_heading_rejects_a_statement():
    assert is_question_heading("Our services") is False


def test_is_question_heading_rejects_empty_text():
    assert is_question_heading("   ") is False


def test_flags_a_page_with_a_question_heading_but_no_qa_schema():
    page = make_page(
        headings={"h1": ["Welcome"], "h2": ["How much does web design cost?"], "h3": [], "h4": [], "h5": [], "h6": []},
        structured_data=[{"@type": "Organization"}],
    )

    findings = AeoAnalyzer().analyze("https://acme.com/", [page])

    per_page = [f for f in findings if f.page == page.url]
    assert len(per_page) == 1
    assert per_page[0].category == "aeo"


def test_does_not_flag_a_page_with_a_question_heading_and_faq_schema():
    page = make_page(
        headings={"h1": ["Welcome"], "h2": ["How much does web design cost?"], "h3": [], "h4": [], "h5": [], "h6": []},
        structured_data=[{"@type": "FAQPage"}],
    )

    findings = AeoAnalyzer().analyze("https://acme.com/", [page])

    assert findings == []


def test_flags_site_wide_when_no_page_has_any_question_content():
    page = make_page(
        headings={"h1": ["Welcome"], "h2": [], "h3": [], "h4": [], "h5": [], "h6": []},
        structured_data=[{"@type": "Organization"}],
    )

    findings = AeoAnalyzer().analyze("https://acme.com/", [page])

    site_wide = [f for f in findings if f.page is None]
    assert len(site_wide) == 1
    assert "no page" in site_wide[0].issue.lower()


def test_does_not_flag_site_wide_when_a_qa_schema_exists_even_without_question_headings():
    page = make_page(
        headings={"h1": ["Welcome"], "h2": [], "h3": [], "h4": [], "h5": [], "h6": []},
        structured_data=[{"@type": "FAQPage"}],
    )

    findings = AeoAnalyzer().analyze("https://acme.com/", [page])

    assert findings == []


def test_skips_broken_pages():
    page = make_page(status_code=500, error="Server error")

    findings = AeoAnalyzer().analyze("https://acme.com/", [page])

    assert findings == []

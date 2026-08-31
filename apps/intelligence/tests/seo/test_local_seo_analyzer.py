from app.seo.analyzers.local_seo import LocalSeoAnalyzer
from app.seo.schemas import WebsiteLocalContext
from tests.seo.conftest import make_page


def test_never_fires_when_business_type_is_unset():
    findings = LocalSeoAnalyzer().analyze("https://acme.com/", [make_page()], WebsiteLocalContext())

    assert findings == []


def test_flags_every_missing_nap_field_when_business_type_is_declared():
    website = WebsiteLocalContext(business_type="local_business")

    findings = LocalSeoAnalyzer().analyze("https://acme.com/", [make_page(structured_data=[])], website)

    issues = {f.issue for f in findings}
    assert any("address" in i for i in issues)
    assert any("phone" in i for i in issues)
    assert any("opening hours" in i for i in issues)
    assert any("LocalBusiness" in i for i in issues)


def test_no_findings_when_everything_is_declared_and_present():
    website = WebsiteLocalContext(
        business_type="local_business", address="123 Main St", phone="+1-555-0100",
        opening_hours={"mon": "9-5"}, service_areas=["Austin"],
    )
    page = make_page(structured_data=[{"@type": "LocalBusiness", "name": "Acme"}])

    findings = LocalSeoAnalyzer().analyze("https://acme.com/", [page], website)

    assert findings == []


def test_missing_service_areas_is_a_low_severity_finding():
    website = WebsiteLocalContext(
        business_type="local_business", address="123 Main St", phone="+1-555-0100", opening_hours={"mon": "9-5"},
    )
    page = make_page(structured_data=[{"@type": "LocalBusiness", "name": "Acme"}])

    findings = LocalSeoAnalyzer().analyze("https://acme.com/", [page], website)

    assert len(findings) == 1
    assert findings[0].severity == "low"
    assert "service areas" in findings[0].issue

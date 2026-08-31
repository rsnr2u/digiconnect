from app.seo.analyzers.schema_analyzer import SchemaAnalyzer
from tests.seo.conftest import make_page


def test_flags_missing_structured_data():
    analyzer = SchemaAnalyzer()
    page = make_page(structured_data=[])

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("No structured data" in f.issue for f in findings)


def test_flags_a_structured_data_block_missing_a_type():
    analyzer = SchemaAnalyzer()
    page = make_page(structured_data=[{"name": "Acme"}])

    findings = analyzer.analyze("https://acme.com/", [page])

    assert any("@type" in f.issue for f in findings)


def test_does_not_flag_well_formed_structured_data():
    analyzer = SchemaAnalyzer()
    page = make_page(structured_data=[{"@type": "Organization", "name": "Acme"}])

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []

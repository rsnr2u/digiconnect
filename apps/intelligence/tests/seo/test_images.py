from app.seo.analyzers.images import ImageAnalyzer
from tests.seo.conftest import make_image, make_page


def test_flags_images_missing_alt_text():
    analyzer = ImageAnalyzer()
    page = make_page(images=[make_image(alt=None), make_image(alt="")])

    findings = analyzer.analyze("https://acme.com/", [page])

    assert len(findings) == 1
    assert "2 of 2" in findings[0].issue


def test_does_not_flag_images_with_alt_text():
    analyzer = ImageAnalyzer()
    page = make_page(images=[make_image(alt="A good description")])

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []


def test_a_page_with_no_images_has_no_findings():
    analyzer = ImageAnalyzer()
    page = make_page(images=[])

    findings = analyzer.analyze("https://acme.com/", [page])

    assert findings == []

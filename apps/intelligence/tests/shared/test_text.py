from app.shared.text import tokenize


def test_tokenize_lowercases_and_drops_short_and_stopwords():
    tokens = tokenize("The Best Web Development Guide for Your Business")

    assert "web" in tokens
    assert "development" in tokens
    assert "guide" not in tokens  # stopword
    assert "the" not in tokens
    assert "for" not in tokens


def test_tokenize_handles_empty_string():
    assert tokenize("") == set()

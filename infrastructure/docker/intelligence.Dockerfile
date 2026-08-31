# Development image for the Python intelligence service (apps/intelligence).
#
# NOTE: Playwright system dependencies are deliberately NOT installed here
# yet. The crawler (which needs Playwright for JS-rendered pages, spec §9)
# is explicitly out of scope for Phase 1 (spec §53: "Do NOT implement the
# complete SEO crawler yet"). Adding Playwright now would be a large,
# unused image-size cost for a foundation-only phase -- it's added in
# Phase 4. See docs/crawler.md.
FROM python:3.12-slim

WORKDIR /app

COPY requirements.txt requirements-dev.txt ./
RUN pip install --no-cache-dir -r requirements-dev.txt

COPY . .

EXPOSE 8001

CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001", "--reload"]

# Production image for the Python intelligence service (apps/intelligence)
# -- Phase 13 production hardening. Differs from the dev image
# (intelligence.Dockerfile) in the two ways that matter for production:
# no --reload (a dev-only file-watcher, real overhead with no benefit
# once the code isn't changing under it), and only the production
# dependency set (requirements.txt, not requirements-dev.txt's added
# pytest/etc).
#
# Playwright is still deliberately not installed here -- same disclosed
# gap as the dev image, see docs/crawler.md.
FROM python:3.12-slim

WORKDIR /app

COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt

COPY . .
RUN rm -rf tests

EXPOSE 8001

# Multiple worker processes for real concurrency -- the dev image's
# single `--reload` process is a debugging convenience this project
# accepted for local dev (spec §52), not something a production
# deployment should share.
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001", "--workers", "4"]

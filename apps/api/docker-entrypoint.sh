#!/bin/sh
set -e

# Config/route caching (spec §52 "choose the simplest production-safe
# option") only makes sense at container start, not build time -- the
# image is built without a real .env (secrets aren't baked into images),
# so config:cache would freeze in placeholder/missing values if it ran
# during `docker build` instead of here.
php artisan config:cache
php artisan route:cache

# Migrations are NOT run here automatically -- spec's own "schema
# changes only via versioned migration, applied in order" (CLAUDE.md)
# implies a deliberate, auditable step, not an implicit side effect of
# every container restart racing every other replica's entrypoint
# against the same database. Run `php artisan migrate --force` as its
# own explicit deploy step (see docs/deployment.md).

exec "$@"

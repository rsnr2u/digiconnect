#!/usr/bin/env bash
# Creates the separate database apps/api/phpunit.xml points tests at, so
# `php artisan test` never touches the dev database's data. Owned by the
# same app user/credentials as the dev database -- this is local-only dev
# infrastructure, not a production credential.
set -euo pipefail

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-EOSQL
    CREATE DATABASE ${POSTGRES_DB}_testing OWNER ${POSTGRES_USER};
EOSQL

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "${POSTGRES_DB}_testing" <<-EOSQL
    CREATE EXTENSION IF NOT EXISTS vector;
EOSQL

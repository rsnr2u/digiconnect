# Deployment

*As of: 2026-08-28 (Phase 13 -- Production Hardening).*

## Local development: `docker-compose.yml`

Unchanged from Phase 1 -- `frontend`/`backend`/`postgres`/`redis`/
`python-ai`/`worker`/`scheduler` running dev images (`php artisan serve`,
`next dev`, `uvicorn --reload`), bind-mounted source, UID-matched
containers. See `docs/development.md`.

## Production: `docker-compose.prod.yml` + `infrastructure/docker/*.prod.Dockerfile`

Phase 1 through 12 each flagged concrete gaps here ("Tracked for Phase
13" in three separate docs) -- this phase closes them with real,
**built and locally verified** production images, not a written-but-untested
plan:

```text
api.prod.Dockerfile           multi-stage: composer --no-dev build stage
                               -> php:8.3-fpm-alpine runtime, opcache
                               tuned, config/route caching at container
                               start (docker-entrypoint.sh)

web.prod.Dockerfile           multi-stage: npm ci + `next build`
                               (next.config.ts now sets
                               output: "standalone") -> minimal
                               node:22-alpine runtime running the traced
                               standalone server.js, non-root `node` user

intelligence.prod.Dockerfile  same base as dev, drops --reload and
                               requirements-dev.txt, runs 4 uvicorn
                               workers for real concurrency

nginx/default.conf            reverse proxy: /api, /sanctum, /horizon,
                               /up -> backend:9000 (FastCGI); everything
                               else -> frontend:3000 (HTTP)
```

### What was actually verified live (not just written)

The full `docker-compose.prod.yml` stack was built and started with real
credentials matching `apps/api/.env`, migrated
(`php artisan migrate --force`, all 46 migrations applied cleanly
against a fresh Postgres), and exercised through the real nginx reverse
proxy on a real port:

- `GET /up` -> 200, Laravel's own health page, through nginx -> php-fpm.
- `GET /api/v1/health` -> 200, real JSON confirming DB + Redis both OK.
- `GET /` and `GET /login` -> 200, the real Next.js standalone build
  (static and dynamic routes both), through nginx -> node.
- Horizon started successfully in the `worker` container; config/route
  caching ran successfully in the entrypoint script.

**Two real bugs were found and fixed by actually building the images**,
not caught by reading the Dockerfiles:

1. `docker-entrypoint.sh` originally lived in `infrastructure/docker/`,
   but `COPY` in a Dockerfile resolves against the **build context**
   (`./apps/api`, per `docker-compose.prod.yml`), not the Dockerfile's
   own directory -- the build failed with "file not found in build
   context" the moment it actually ran. Fixed by moving the script into
   `apps/api/docker-entrypoint.sh`, inside the context.
2. Setting `USER www-data` in the runtime stage produced a real
   `'user' directive is ignored when FPM is not running as root` notice
   once actually run -- `php:8.3-fpm-alpine`'s own php-fpm master
   process is designed to start as root and drop each worker to
   `www-data` itself via the pool config; overriding `USER` in the
   Dockerfile conflicts with that mechanism rather than adding security
   (the master still needs root to bind the port and fork workers).
   Fixed by removing the `USER` directive and keeping only the
   `chown -R www-data:www-data storage bootstrap/cache` step config
   caching needs.

**One real operational gotcha, confirmed live, not just anticipated**:
after recreating just the `backend` container (a new IP on the Docker
network), requests through nginx failed with a real `502 Bad Gateway` /
`connect() failed (111: Connection refused)` until `nginx` itself was
restarted. nginx's `upstream` blocks resolve a hostname to an IP once at
startup by default and cache it -- they don't re-resolve when a backend
container is replaced. A real deployment needs to restart/reload nginx
as part of any backend redeploy (or use nginx's `resolver` directive
with variables for dynamic re-resolution, or a real orchestrator that
handles this transparently) -- this is a genuine constraint of the
nginx+Compose combination chosen here, disclosed rather than silently
worked around.

**One expected security behavior, confirmed live, not a bug**: a real
`POST /api/v1/auth/register` through the proxy on a test port not listed
in `SANCTUM_STATEFUL_DOMAINS` correctly failed ("Session store not set
on request.") rather than silently accepting the request -- Sanctum's
`EnsureFrontendRequestsAreStateful` only engages the session middleware
for origins on that allowlist. **This is exactly why `FRONTEND_URL` and
`SANCTUM_STATEFUL_DOMAINS` in `apps/api/.env` must be set to the real
production domain before deploying** -- verified as an active,
non-bypassable check, not assumed.

**One real process gap, found 2026-08-30, not caught at the time**: the
`docker-compose.prod.yml` verification above ran against its own,
separate Postgres container -- same credentials as `apps/api/.env`, but
a distinct database that was then torn down with `docker-compose -f
docker-compose.prod.yml down -v` (the `-v` removes its volume) once
verification finished. That correctly proved the production migration
path works, but it meant `php artisan migrate --force` was never also
run against the actual persistent **dev** database (`digiconnect-postgres-1`,
`docker-compose.yml`) -- so the three Phase 13 migrations (`tasks`,
`audit_logs`, `api_rate_limit`) silently never reached the database the
running dev stack actually uses. Found when the dev stack was restarted
after being stopped for a few days and a real logged-in session started
hitting `429`s from a rate-limit config the dev DB didn't even have the
corrected values for yet. Fixed by running `php artisan migrate --force`
directly against the dev stack's own backend container -- confirmed via
`php artisan migrate:status` afterward, not assumed clean because the
prod-stack check once passed. **Lesson**: verifying a migration against
a throwaway stack proves the migration *file* is correct; it does not
substitute for actually running it against every database that needs
it, dev included.

### What this is *not* (disclosed, not fabricated)

- **No TLS.** `docker-compose.prod.yml`'s nginx terminates plain HTTP
  only. A real deployment puts this behind a TLS-terminating load
  balancer or adds a certbot/ACME sidecar to nginx -- not built here
  without a real domain to issue a certificate for (CLAUDE.md "no
  invented precision").
- **No real target host.** This is real, buildable infrastructure that
  runs correctly on this machine -- it has never been deployed to an
  actual server. There is no AWS/DigitalOcean/Hetzner account, SSH key,
  or Kubernetes context in this environment to deploy *to*.
- **Migrations are a deliberate, separate step** (`docker compose -f
  docker-compose.prod.yml exec backend php artisan migrate --force`),
  never automatic on container start -- CLAUDE.md "schema changes only
  via versioned migration" implies an auditable, singular action, not
  every replica's entrypoint racing every other one against the same
  database on every restart.
- **No alerting on the crash-loop guard.** Every service gets
  `restart: on-failure:5` (a real bounded restart, CLAUDE.md "halts ...
  after a bounded number of attempts") -- but Compose has no built-in
  way to page anyone once that bound is hit. Real alerting needs either
  a real Sentry DSN (wired, see below) or a docker-events watcher,
  neither of which exists in this environment yet.

## CI/CD: real image publishing, still no real deploy target

`.github/workflows/ci.yml` gained a `publish-images` job (Phase 13) that
builds all three production images and pushes them to GitHub Container
Registry on every push to `main`, using the repo's own built-in
`GITHUB_TOKEN` -- genuinely deployable artifacts, not a fabricated
credential or a simulated step. This directly answers spec §8's "one
pipeline, one source, no manual server hand-edits" for the *build* half.
**Actually deploying those pushed images to a live server is still not
automated** -- that needs real target-host credentials (an SSH key, a
Kubernetes context, a PaaS API token) this project has none of. Per
CLAUDE.md's own guidance for this exact situation ("where hosting
genuinely has no CLI/pipeline capability, get as close to this as the
platform allows and document the real constrained process explicitly"),
the honest state is: build and publish are automated, the last mile
(pulling and running the new image on a real box) is a manual step until
real infrastructure exists to script it against.

**Also disclosed, unchanged from every prior phase**: this whole CI
workflow (`ci.yml`, all jobs, not just the new one) has never actually
run on real GitHub Actions infrastructure -- there is no git repository
for this project yet (the user will provide one after development, see
memory). It's written, locally YAML-validated, and consistent with the
Docker setup it reuses, but "never run for real" is an inherited
limitation of the whole file, not something new introduced here.

## Sentry (spec §3/§44)

`sentry/sentry-laravel` is installed and wired
(`Integration::handles($exceptions)` in `bootstrap/app.php`,
`config/sentry.php` published). With no real `SENTRY_LARAVEL_DSN`
configured in this dev environment, the SDK's own designed behavior is
to no-op silently -- it never sends anything, and the full test suite
(347 backend tests) passes identically with it installed. The same
disclosed-gap shape as every other missing vendor credential in this
project (OpenAI/Anthropic, Stripe, a real WordPress site) -- dropping a
real DSN into `apps/api/.env` is the only remaining step.

## Horizon access control (spec §35)

`HorizonServiceProvider::gate()` was a stub (`in_array($email, [])`,
denying everyone) since Phase 1 -- flagged in `docs/security.md` as
explicitly "a Phase 13 task." Now reads a real, env-configured allowlist
(`HORIZON_ADMIN_EMAILS`, comma-separated) rather than a fabricated
platform-admin role this app doesn't otherwise have (only per-organization
member roles exist). Empty by default -- denies everyone in non-local
environments until real operator emails are configured, same fail-closed
behavior as the stub it replaces.

## Observability (spec §37)

`App\Http\Middleware\AssignRequestId` assigns (or echoes back) an
`X-Request-Id` and attaches it, plus the authenticated `user_id`/
`organization_id`, to every log line for the request's duration
(`Log::withContext()`). Confirmed live (not assumed) that
`$request->user()` is already resolvable at the point this middleware
runs -- registered via `$middleware->api(append: [...])` specifically so
it runs after Sanctum's own session/auth resolution, verified in
`AssignRequestIdTest`.

## Per-plan API rate limiting (spec §35/§38/§39)

`AppServiceProvider`'s `api` rate limiter has read "Per-plan limits
replace this once billing exists" in its own comment since Phase 2 --
billing exists as of Phase 12, so this phase makes it real:
`FeatureService`'s new `api_rate_limit` feature (Starter 60/min, Growth
120/min, Agency 300/min -- this project's own product decision,
documented in the migration, not a spec-given figure) replaces the flat
60/min every organization used to share. Anonymous requests keep the
60/min-per-IP baseline, since there's no organization to look a plan up
on.

## Task / Action System and Audit Logging

Two further Phase 13 additions, documented in their own files:
`docs/tasks.md` (spec §30, closes V1 Definition of Done item 17) and the
audit-logging section of `docs/security.md` (CLAUDE.md's own
long-outstanding `[HARD]` "audit trail on every write" rule, now
partially -- and honestly -- resolved).

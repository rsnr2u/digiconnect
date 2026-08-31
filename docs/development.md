# Development

*As of: 2026-08-27 (Phase 6 -- Opportunity + Recommendation Engine).*

## Prerequisites

- Docker + the standalone `docker-compose` binary. This environment does **not** have the `docker compose` plugin installed -- every command below uses `docker-compose`, not `docker compose`. If your machine has the plugin instead, substitute accordingly.
- Node.js 22+, PHP 8.3+, Python 3.12+ if you want to run an app outside Docker (not required for normal dev).

## Quick start (Docker, recommended)

```bash
git clone <repo>
cd digiconnect

cp .env.example .env                              # docker-compose's own vars (Postgres/Redis creds, host ports)
cp apps/web/.env.example apps/web/.env.local
cp apps/api/.env.example apps/api/.env
cp apps/intelligence/.env.example apps/intelligence/.env

# apps/api/.env needs a real APP_KEY -- generate one after the backend
# image is built (next step), or run `php artisan key:generate` locally
# if you have PHP installed.

docker-compose build
docker-compose up -d

# First run only: apply migrations (not automatic -- see "Why migrations
# aren't automatic on container start" below).
docker-compose exec backend php artisan key:generate   # if APP_KEY is still empty
docker-compose exec backend php artisan migrate
```

Then:

- Frontend: http://localhost:3000 (or `$FRONTEND_PORT` if you changed it)
- API: http://localhost:8000/api/v1/health (or `$BACKEND_PORT`)
- Intelligence service: http://localhost:8001/api/v1/health (or `$PYTHON_AI_PORT`), interactive docs at `/docs`
- Horizon dashboard (queue monitoring): http://localhost:8000/horizon (once authenticated -- Horizon's own gate applies)

### Port conflicts

Every host-side port is overridable in the root `.env` (`POSTGRES_PORT`, `REDIS_PORT`, `BACKEND_PORT`, `FRONTEND_PORT`, `PYTHON_AI_PORT`) -- only the host-side mapping changes; containers always reach each other on the standard internal ports regardless. This matters on a shared dev machine: during this project's own setup, the default Redis (6379) and backend (8000) ports were already taken by unrelated local processes, and were remapped to 6380/8010 in this checkout's `.env` without touching how the containers talk to each other.

### Why migrations aren't automatic on container start

`backend`, `worker`, and `scheduler` all start from the same image/source. Auto-running `php artisan migrate` from a container's startup command risks three containers racing to migrate simultaneously, and silently running migrations against a not-yet-fully-ready database. Run it explicitly instead -- it's one command, and it's what you want direct control over anyway before it touches a shared database.

## Running tests

**Backend** (needs Postgres/Redis reachable -- run inside the container, or point `apps/api/phpunit.xml`'s env at wherever you're running Postgres):
```bash
docker-compose exec backend php artisan test
docker-compose exec backend vendor/bin/pint --test   # style check; drop --test to auto-fix
```

**Python intelligence service**:
```bash
docker-compose exec python-ai python -m pytest -v
```

**Frontend**:
```bash
cd apps/web
npm run lint
npm run typecheck
npm test
npm run build
```

## Running an app outside Docker

Each app can run standalone if you have the toolchain installed -- see each app's `.env.example` for the config it expects. The frontend and Python service work fine pointed at a Dockerized Postgres/Redis; the Laravel API needs `pdo_pgsql`, which many host PHP installs don't have by default (this dev machine's host PHP only had `pdo_mysql` -- Docker is the path that's guaranteed to work).

## Known environment quirks (so you don't re-debug them)

- **npm registry**: if `npm ci`/`npm install` fails with `Invalid Version:` while resolving an obscure optional platform package (e.g. `@rolldown/binding-*`), it's very likely a bad packument from a third-party npm mirror, not this project. Regenerate the lockfile against the official registry: `npm install --registry=https://registry.npmjs.org/`.
- **Frontend test timing**: this stack's combination of React 19.2 + Vitest 4 + jsdom 30 does not reliably surface a react-hook-form state update (from an async Zod resolver) to `@testing-library/dom`'s `waitFor`/`findBy*` polling, even with a generous timeout -- but the state is there on the very next check after a real timer tick. `apps/web/src/test/utils.ts` exports a `wait()` helper used instead of `waitFor` for this specific case. If a future dependency bump fixes the underlying interop, feel free to switch back to `waitFor`.
- **Next.js 16 / shadcn "base-nova" style**: this project's shadcn style (`components.json`) is built on `@base-ui/react`, not Radix. The shadcn "form" registry component isn't published for this style yet -- `apps/web/src/components/ui/form.tsx` is a hand-adapted equivalent using `@base-ui/react/field`'s `Field.Root`/`Field.Label` for structure, and a plain `React.cloneElement` (not `Field.Control`) for the input itself, because `Field.Control` owns the input's value/onChange internally and fights with react-hook-form for control of the same element. Composable components elsewhere in this style use a `render` prop, not Radix's `asChild`.
- **`useSearchParams()` needs a Suspense boundary**: any page using it (login/register read `?redirect=`) fails `next build` with "should be wrapped in a suspense boundary" otherwise. Wrap the page's content in `<Suspense>` (see `apps/web/src/app/(auth)/login/page.tsx`) -- `AuthFormSkeleton` is the shared fallback.
- **Docker bind-mount ownership**: containers here run as `${HOST_UID}:${HOST_GID}` (default 1000:1000, see root `.env.example`) specifically so files written into a bind-mounted source directory (Laravel's `php artisan make:*`, Next's generated files) come out host-editable instead of root-owned. If you ever see `EACCES`/`Permission denied` on a file under `apps/*` after `docker-compose` touched it, it's almost always a container that was created before this UID mapping existed (or before your `HOST_UID` matched) still owning something as root -- `docker-compose exec -u root <service> chown -R $(id -u):$(id -g) <path>` fixes it in place. Related: **never mount a fresh named volume at a subpath a non-root container needs to write to** -- Docker always creates a brand-new named volume's mount point as root-owned regardless of the container's `user:`, which is why `.next` is a plain bind-mount subpath here, not a named volume like `vendor`/`node_modules` (which only need to be *read* at runtime, not written).
- **`docker-compose`'s `env_file:` can silently break test isolation**: see `docs/database.md`'s note on `DatabaseConnectionTest` -- don't reintroduce `env_file:` on `backend`/`worker`/`scheduler` without re-reading that.
- **`config/horizon.php` changes need a `worker` container restart**: Horizon reads its supervisor config once at boot (`php artisan horizon`, the `worker` service's command) -- editing `config/horizon.php` (e.g. Phase 4's dedicated `crawl` queue supervisor) has no effect on an already-running container. `docker-compose restart worker`, then confirm with `docker-compose exec backend php artisan horizon:list`.
- **Eloquent's `hasOne(...)->latestOfMany()` doesn't work on a UUID-primary-keyed table**: it always additionally aggregates `MAX(<primary key>)`, and Postgres has no `MAX()` for the `uuid` type. Use a plain ordered query instead (`Website::latestCrawlRun()`) -- see `docs/crawler.md`.
- **A `sync` queue connection (the default in `phpunit.xml`, and usable locally without Horizon) executes a dispatched job inline and re-throws on failure** -- correct/intended Laravel behavior for local visibility, but it means an HTTP-layer test that dispatches a job and expects a clean response can fail in a way a real (redis) queue never would. Test the job's own behavior directly (call `handle()`/`failed()`), and test the HTTP endpoint's contract behind `Queue::fake()` -- see `tests/Feature/CrawlWebsiteJobTest.php` vs. `WebsiteCrawlTest.php`.
- **A job dispatched from inside another job also runs inline under `sync`, including in a direct `handle()` test call**: `CrawlWebsiteJob` dispatching `AnalyzeWebsiteJob` on success means any test calling `CrawlWebsiteJob::handle()` directly needs `Queue::fake([AnalyzeWebsiteJob::class])` first, or the chained job executes for real (hitting `/api/v1/analyze` unmocked) right inside that test.
- **PHP's `json_encode` can't tell an empty associative array from an empty list** -- when building a request body for a Pydantic endpoint that types a field as `dict[str, ...]` (not `list[...]`), an unguarded `$value ?? []` sends a JSON array for an empty PHP array and Pydantic rejects it ("Input should be a valid dictionary"). Cast to `(object)` before sending: `(object) ($value ?? [])`. Found for real via a live crawl of a page with no Open Graph tags -- see `docs/seo-engine.md`.
- **The crawl→analyze→opportunities chain is now 3 jobs deep** (Phase 6) -- under `sync`, testing `CrawlWebsiteJob::handle()` directly with no `Queue::fake()` executes all three for real in sequence. `Http::fake()` with only one URL pattern registered still fakes *every* request during the test (unmatched URLs get a generic empty 200, not a real network call), which is why Phase 4/5's existing tests didn't break when Phase 6 added a third hop -- but it also means those tests weren't actually asserting anything about the third hop. Test each job's own behavior directly instead of relying on that fallback.
- **Smoke-testing AI content generation locally without a real vendor key** (Phase 7): set `AI_PROVIDER=echo` in `apps/intelligence/.env`, then `docker-compose restart python-ai worker`. Every agent call returns a deterministic, clearly-labeled (`"[DEV ECHO] ..."`) stub built from the request's own JSON Schema instead of calling out to a real LLM -- lets you exercise the full brief/draft generation pipeline live (real Horizon `ai`-queue job, real HTTP call, real persisted rows) with zero cost and no key. `AIGateway.build_provider()` refuses to construct this provider whenever `ENVIRONMENT=production`, so it's dev-only by construction, not just by convention. Revert (`AI_PROVIDER` commented out again) and restart both containers when done -- don't leave it enabled.
- **`config/horizon.php`'s new `ai` queue supervisor needs the same `worker` restart** as the `crawl` one above -- same reasoning, Horizon reads supervisors once at boot.
- **npm install inside the `frontend` container can fail with `EACCES` renaming a package in `node_modules`**: `node_modules` is a named volume (see the bind-mount-vs-named-volume note above) -- Docker always creates a fresh named volume mount point as root-owned regardless of the container's `user:`, so a first `npm install` of a brand-new dependency (e.g. Phase 7's Tiptap packages) can hit this even though the volume has existed for a while, if something previously touched it as root. Fix: `docker-compose exec -u root frontend chown -R 1000:1000 /app/node_modules`, then retry the install.

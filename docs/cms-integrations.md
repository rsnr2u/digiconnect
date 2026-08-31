# CMS Integrations

*As of: 2026-08-28 (Phase 10 -- CMS Integrations).*

## WordPress (spec §25)

### Architecture

```text
CmsPublisherInterface (apps/api/app/Contracts) -- one interface every
        |                                          CMS provider implements
        v
WordPressPublisher (apps/api/app/Services/Cms) -- the only real
        |                                          implementation as of
        |                                          Phase 10
        v
SafeUrlFetcher::send() -- the SAME SSRF protection the crawler and
                           website verification use (spec §35), extended
                           with a generic authenticated method/headers/
                           body call for this phase (see docs/security.md)
        |
        v
WordPress's own REST API: {site_url}/wp-json/wp/v2/{posts,media,users/me}
```

`CmsPublisherResolver` picks the right implementation for a
`CmsConnection`'s `provider` (currently only `wordpress`) -- neither the
job nor the controllers ever branch on provider themselves.

### Authentication: Application Passwords, not OAuth

Spec §24 ("Google Integrations") says "Use OAuth" -- that's about Google.
Spec §25 ("CMS Integrations") doesn't specify a mechanism, and a
self-hosted WordPress site has no OAuth authorization server of its own
to use. **WordPress Application Passwords** (WP core 5.6+, a site's own
Users → Profile → Application Passwords screen) are WordPress's own
recommended mechanism for exactly this "a third-party app publishes on
my behalf" use case -- a real, working, revocable credential, sent as
HTTP Basic Auth on every REST call. This is a deliberate, disclosed
choice, not a workaround for a missing OAuth implementation.

`cms_connections.application_password` is stored via Eloquent's
`encrypted` cast (CLAUDE.md "crypto over policy" / spec §35 "encrypted
secrets") and is `#[Hidden]` on the model on top of that -- it's never
returned in any API response, checked directly in
`WebsiteCmsConnectionTest`.

### Connect / test / push / publish (spec §25's feature bullets)

```text
POST   .../cms-connections            connect (or reconnect -- one row
                                       per (website, provider), a second
                                       POST for the same provider updates
                                       the existing row's credentials via
                                       updateOrCreate, never a duplicate)
POST   .../cms-connections/{id}/test  ACTUALLY calls {site_url}/wp-json/
                                       wp/v2/users/me -- a connection is
                                       never marked `connected` just
                                       because credentials were saved
                                       (CLAUDE.md "never claim an
                                       integration works without actually
                                       testing it")
PUT    .../cms-connections/{id}       rotate credentials (resets status
                                       to `pending` -- re-test required)
DELETE .../cms-connections/{id}       disconnect

POST   .../content-documents/{id}/cms-publications
       { cms_connection_id, action: "push" | "publish" }
```

`action` collapses spec's "create post / update post / publish post"
into two user choices -- **create vs. update is never a user decision**:
`PublishContentToCmsJob` looks up the document's own
`latestSuccessfulCmsPublication()` for that connection and calls
`updatePost()` if one already recorded a `remote_post_id`, `createPost()`
otherwise. This is the idempotency guarantee that keeps a re-push from
creating a duplicate WordPress post. `push` creates/updates the post as a
WordPress **draft**; `publish` does the same then also flips the
WordPress post's own status to `publish` -- these are independent of
this project's own `content_documents.status` editorial workflow (spec
§17), which still gates whether a push is allowed at all (Approved or
Published required, checked in `CmsPublicationController` for an
immediate 422, and again in the job itself in case the status changed
between queuing and running).

**Featured image** (spec §25's fifth bullet): `content_documents` gained
a `featured_image_url` column -- a plain user-pasted URL, not an
AI-generated asset (no image-generation capability exists in this
project, so fabricating one would violate CLAUDE.md "no invented
precision"). If set, every push fetches it (through the same
`SafeUrlFetcher`, since it's attacker-influenced input too), uploads the
bytes to `{site_url}/wp-json/wp/v2/media`, and attaches the returned
media ID to the post via `featured_media`.

**"Update metadata where supported"** (spec §25's last bullet): WordPress
core has no standard `meta_description` REST field -- that's owned by
whichever SEO plugin (Yoast, RankMath, ...) a given site happens to run,
each with its own undocumented-from-here REST shape this project has no
way to verify against. `meta_description` maps onto WordPress core's own
`excerpt` field instead (a real, standard field many themes already
render as a meta description) rather than guessing at a specific
plugin's schema. A disclosed, deliberate scope decision -- full
per-plugin SEO-meta support is future work if a specific target plugin
is ever named.

### Every push is a recorded attempt, not just a status flag

`cms_publications` is one row per push/publish call (action, status,
`remote_post_id`, `remote_url`, `featured_image_uploaded`, `error`,
`requested_by`, timestamps) -- an audit trail of what was actually sent
and when (CLAUDE.md "audit trail on every write"), not only the latest
outcome. Rows are created `pending` and updated in place to their
terminal status, the same shape as `ai_runs`/`crawl_runs` -- not
append-only in the ledger sense, since this isn't financial data.

### No automatic retry -- deliberately

`PublishContentToCmsJob` sets `$tries = 1`. This makes a real write to a
customer's live WordPress site; Laravel's normal retry-on-failure would
risk silently creating a duplicate post if an earlier attempt actually
succeeded on WordPress's side but the response was lost before the job
could record it (CLAUDE.md "no silent automation with ... physical
consequence" -- a duplicate live post is exactly that kind of
consequence). A failed push is surfaced with the real error message and
the user retries deliberately from the UI.

### Its own Horizon queue

`cms` is a new Horizon queue/supervisor (`config/horizon.php`), same
cost/latency-isolation reasoning as `crawl`/`ai` -- a slow or unreachable
customer WordPress site can't starve either of those, and vice versa.

### Live-verified, with a disclosed limitation

No real WordPress installation exists in this dev environment (same
class of gap as Phase 7/9's "no real OpenAI/Anthropic key"). What *was*
verified live, against real infrastructure, not mocks:

- **SSRF refusal against a real internal Docker hostname**: `SafeUrlFetcher::send('GET', 'http://backend:8000/...')` through real DNS resolution correctly refused with "resolves to a non-public address" -- not a `FakeDnsResolver`-based unit test, an actual `gethostbyname`-backed lookup inside the Docker network.
- **A real outbound WordPress REST call**: `WordPressPublisher::testConnection()` against `https://example.com` (a real, reachable, non-WordPress site) made a genuine HTTP request and correctly recorded a real `HTTP 404` failure -- proving the request/response/error-parsing path actually round-trips over the network, not just against a mocked transport.

What this does *not* prove: a successful create/update/publish/media-
upload against a real WordPress instance, or the `excerpt`-as-meta-
description mapping rendering correctly in a real theme. Those need an
actual WordPress site, which the automated test suite covers with
`Http::fake()` against WordPress's documented, real REST response shapes
(`PublishContentToCmsJobTest`), not fabricated ones.

## Shopify, Webflow, custom REST API: not built

Spec §25's own "Future:" list. `CmsPublisherInterface` and `CmsProvider`
exist specifically so adding either is a new enum case plus one new class
implementing the interface -- `CmsPublisherResolver`,
`PublishContentToCmsJob`, and every controller are already written to not
care which provider they're talking to.

## API (spec §33)

```text
GET    /api/v1/websites/{website}/cms-connections                          list (usually 0 or 1 row)
POST   /api/v1/websites/{website}/cms-connections                          connect/reconnect (Manager+)
PUT    /api/v1/websites/{website}/cms-connections/{cmsConnection}          rotate credentials (Manager+)
POST   /api/v1/websites/{website}/cms-connections/{cmsConnection}/test     test connection (Manager+, throttled 10/min)
DELETE /api/v1/websites/{website}/cms-connections/{cmsConnection}          disconnect (Manager+)

GET    /api/v1/websites/{website}/content-documents/{contentDocument}/cms-publications        history
POST   /api/v1/websites/{website}/content-documents/{contentDocument}/cms-publications         push/publish (Manager+, throttled 10/min)
```

## Frontend

`/dashboard/integrations` lists every website in the org with its
WordPress connection card (connect/test/edit/disconnect) -- CMS
connections are per-website, unlike Google integrations (spec §24, still
not built) which would be org- or website-level depending on which
Google product. The content editor
(`/dashboard/websites/[id]/content/[documentId]`) gained a "Publish to
WordPress" panel replacing the old "not built yet" banner -- shows
connection state, push/publish buttons (disabled until the document is
Approved and a connection exists, mirroring the server-side gate), the
latest push's status, and a link to the live WordPress post once one
exists.

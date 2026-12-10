# Architecture

## Layout

```
advercio-seo.php        Bootstrap: constants, autoloader, activation hooks, template tags
uninstall.php           Opt-in data removal (off by default)
src/
  Plugin.php            Kernel: loads modules (filter: advercio_seo_modules)
  autoload.php          PSR-4 autoloader (no runtime Composer dependency)
  Core/                 Module contract, Settings, Capabilities, Installer (DB), Logger, Cron, Conflicts
  Meta/                 Post/term meta keys, sanitisation, REST registration
  Frontend/             Context (resolver), Head (tags), Template, Breadcrumbs, RobotsTxt
  Schema/               GraphBuilder (piece registry), SchemaOutput, Validator (pure)
  Sitemaps/             Sitemaps (routing, queries, cache), Xml (pure renderer)
  Redirects/            Matcher (pure), Repository (DB), RedirectHandler (frontend)
  Monitor/              NotFoundMonitor, Issues, Auditor
  Analysis/             Text (Unicode utilities), ContentAnalyzer (pure)
  Newsroom/             Newsroom (history, duplicates), EditorialChecklist (pure)
  Rest/                 REST API advercio-seo/v1
  Admin/                Menu & handlers, Pages, Ui helpers, MetaBox, TermFields, Inspector
assets/                 Admin-only CSS/JS (vanilla, no build step). No frontend assets.
```

## Principles

- **Modules.** Each feature implements `Core\Module` (`id()`, `is_active()`, `register()`). Admin modules are only instantiated when `is_admin()`. Frontend modules check `Conflicts::should_output()`.
- **Pure cores.** The matching, analysis, validation and XML logic has no WordPress dependency, so it is unit-tested without WordPress.
- **One resolver.** `Frontend\Context` computes title, description, canonical, robots and image once per request. Head, schema and breadcrumbs all share it, so the outputs can't disagree.
- **Precedence.** Per-object manual value → settings template/default → WordPress default.
- **Performance.** Head output adds no queries beyond post meta, which is already primed. Sitemaps are cached in transients (12 h) and invalidated by a version token on content changes. Exact redirects use an indexed lookup, and pattern redirects are cached. Each 404 request costs one indexed upsert, under a global write budget. Audits run from WP-Cron with a lock and bounded batches.

## Data model

Settings: the option `advercio_seo_settings` (one array; schema in `Core\Settings::schema()`).

Post meta (prefix `_advercio_seo_`): `title, description, focus_keyword, related_keywords, canonical, robots_index, robots_follow, og_title, og_description, og_image, twitter_title, twitter_description, schema_type, breadcrumb_title, news_exclude, correction_note`, plus `_advercio_seo_update_history`.

Term meta: `title, description, canonical, robots_index`.

### Tables (DB version 5)

| Table | Purpose | Key indexes |
|---|---|---|
| `{prefix}advercio_seo_redirects` | Redirect rules | `source(191)`, `(enabled, match_type)` |
| `{prefix}advercio_seo_404` | 404 aggregation | unique `url_hash`, `last_seen`, `status` |
| `{prefix}advercio_seo_issues` | Audit and monitor findings lifecycle. `issue_hash` is md5(type, object type, object id), or md5(type, URL) for `object_type = 'url'` | unique `issue_hash`, `(status, severity)`, `(object_type, object_id)` |
| `{prefix}advercio_seo_issue_events` | Finding history: `opened`, `reopened`, `resolved`, `ignored`, with the acting user (0 = automatic) | `issue_id` |
| `{prefix}advercio_seo_log` | Activity / audit log (secrets redacted) | `created_at`, `channel` |
| `{prefix}advercio_seo_migration` | Migration change journal: old and new value of every write, per run | `run_id`, `(object_type, object_id)` |
| `{prefix}advercio_seo_links` | Links found in published content and their last check result (one row per post + URL) | unique `(post_id, url_hash)`, `url_hash`, `checked_at`, `status_code` |
| `{prefix}advercio_seo_gsc_totals` | Search Console site totals per day | primary `(property, date)` |
| `{prefix}advercio_seo_gsc_pages` | Search Console clicks/impressions/position per page per day | primary `(property, date, url_hash)`, `url_hash` |
| `{prefix}advercio_seo_gsc_queries` | Per page + query per day (Google omits anonymised queries) | primary `(property, date, url_hash, query_hash)`, `query_hash` |
| `{prefix}advercio_seo_gsc_dims` | Hash → URL / query / landing-page text lookup (shared with GA4) | primary `hash` |
| `{prefix}advercio_seo_ga4_totals` | GA4 Organic Search sessions, engaged sessions, engagement seconds, key events per day | primary `(property, date)` |
| `{prefix}advercio_seo_ga4_pages` | The same per landing page per day | primary `(property, date, url_hash)`, `url_hash` |

Migration runs are stored in the option `advercio_seo_migration_runs`; link index progress in `advercio_seo_links_state`.

### Schema changes

To change the schema, bump `ADVERCIO_SEO_DB_VERSION`, edit `Installer::create_tables()` (dbDelta is additive), and record the change here. `Installer::maybe_upgrade()` runs on `init` when the stored version differs.

| DB version | Plugin version | Change |
|---|---|---|
| 1 | 0.1.0 (dev) | Initial tables |
| 2 | 0.1.0 | `migration` and `links` tables |
| 3 | 0.2.0 | Search Console tables |
| 4 | 0.2.0 | GA4 tables |
| 5 | 0.2.0 | `issue_events` table |

## Scheduled jobs

| Hook | Frequency | Work |
|---|---|---|
| `advercio_seo_audit` | daily | `Monitor\Auditor::run()`: site checks plus up to 500 recently modified posts. Resolves findings that are no longer observed. |
| `advercio_seo_daily` | daily | Prunes the 404 log (retention setting), the activity log (90 days) and history of closed findings (365 days) |
| `advercio_seo_availability` | hourly | `Monitor\Availability::run()` when `availability_enabled`: robots.txt, sitemap index, homepage, then up to 3 child sitemaps and the important URLs in rotation; at most 12 requests (each retried once on network error or 5xx); own host only, no redirects followed. Outages are reported after two consecutive failed runs; if nothing answers, one `monitor_loopback` warning is raised and URL findings are left alone. Results are kept in the option `advercio_seo_availability`. |
| `advercio_seo_gsc_sync` | hourly | `Gsc\Sync::run()` when Search Console is connected: recent 4 days at most every 6 hours, then 7 older days per run until the chosen history is complete; one-hour backoff after 429/5xx; prunes data older than 490 days |
| `advercio_seo_ga4_sync` | hourly | `Ga4\Sync::run()` when GA4 is connected: same scheduler (recent 3 days every 6 hours, then backfill), two runReport requests per day |
| `advercio_seo_links` | hourly | `Links\LinkMonitor::run()`: indexes 100 more posts until the site is fully indexed, then (only if `link_check_enabled`) checks up to 25 due URLs, 3 per host, skipping hosts that answered 429/503 in the last hour |

## Migration safety

`Migration\Migrator` reads a `Migration\Source` (Yoast, Rank Math, or one added with the `advercio_seo_migration_sources` filter). Sources only read. Each write is sanitised with `Meta::sanitize()`, skipped when Advercio already has a value (unless overwrite was chosen), and journalled with its previous value. `verify()` compares the journal with current values; `rollback()` restores previous values only where the current value still equals what the migration wrote, so edits made afterwards survive.

## Google integrations (Search Console, GA4)

Shared layer in `Google\`:

- `OAuth` (pure): authorisation URL for one scope, PKCE (S256), token request bodies, response parsing (the requested scope must be granted), Search Console property matching.
- `Client`: the site owner's OAuth client, from `ADVERCIO_SEO_GOOGLE_CLIENT_ID` / `ADVERCIO_SEO_GOOGLE_CLIENT_SECRET` or the option `advercio_seo_google` (secret encrypted). Changing the client ID disconnects every service. The redirect URI is `admin-post.php?action=advercio_seo_google_callback` for every service.
- `Grant`: one authorization per service (option `advercio_seo_gsc` or `advercio_seo_ga4`). The refresh token is encrypted with `Security\Crypto` (sodium secretbox; key from `ADVERCIO_SEO_ENCRYPTION_KEY` or the `auth` salt; changing the key means connecting again) and the access token is cached encrypted in a transient. The `state` is random, single-use, bound to the user who started the flow, expires after 10 minutes, and tells the callback which service started it. `invalid_grant` switches the grant to "connect again".
- `Http`: authenticated JSON requests; one retry with a refreshed token on 401.
- `SyncBase`: per-property sync state, recent-days refresh, backfill budget, one-hour backoff on 429/5xx/network errors, retention pruning, chunked inserts.

Search Console (`Gsc\`): `Api` (`sites`, `searchAnalytics/query`, type `web`); `Sync` stores totals by date, rows by page and by page + query (up to 50,000 per day); `Reports` / `Metrics`: CTR is clicks ÷ impressions over the period, position is impression-weighted, opportunities and declines are rule-based and labelled so.

GA4 (`Ga4\`): `Api` (Admin API `accountSummaries`, Data API `runReport`); `Report` (pure) builds requests filtered to `sessionDefaultChannelGroup = Organic Search` and parses responses; `Sync` stores site totals and landing pages per day; `Reports`: engagement rate = engaged sessions ÷ sessions, average engagement time = engagement seconds ÷ sessions. GA4 figures are never combined with Search Console figures.

Each day's rows are replaced on re-fetch, so syncing is idempotent. Data is keyed by a hash of the property; changing the property starts a new history. Nothing is fabricated or estimated: screens show an empty or "not connected" state until synced data exists.

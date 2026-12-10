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
  Analysis/             Text (Unicode utilities, stopwords, keywords), ContentAnalyzer (pure)
  Intelligence/         Intent and Entities (pure, rule-based), Clusters (topic clusters)
  Links/                LinkMonitor (index + checker), Extractor and Linker (pure), InternalLinks (graph, opportunities, approved insertion)
  Planner/              Tasks (editorial tasks), Recommendations (rule-based)
  Ai/                   Provider contract, AnthropicProvider, Assistant (consent, key, limits, prompts)
  Newsroom/             Newsroom (history, duplicates), EditorialChecklist (pure)
  SiteKit/              Read-only bridge to Site Kit by Google: SiteKit (REST calls, cache), Status and Parse (pure)
  Import/               CSV import: Csv (pure parser/validator), Datasets (storage, duplicates, totals)
  Google/ Gsc/ Ga4/     Direct OAuth module and sync (disabled by default; future Advercio-managed connection)
  Rest/                 REST API advercio-seo/v1
  Admin/                Menu & handlers, Pages, GoogleScreens, SearchPanel, Ui helpers, MetaBox, TermFields, Inspector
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

User meta (author profile): `_advercio_seo_job_title`, `_advercio_seo_same_as` (one URL per line, max 10), `_advercio_seo_knows_about` (comma-separated, max 10).

Options added in DB v7 work: `advercio_seo_ai_key` (encrypted API key), `advercio_seo_ai_consent` (provider, user, time), `advercio_seo_ai_usage` (today's request and token counts; no content). Transient `advercio_seo_clusters` (6 h, cleared on post save).

### Tables (DB version 7)

| Table | Purpose | Key indexes |
|---|---|---|
| `{prefix}advercio_seo_redirects` | Redirect rules | `source(191)`, `(enabled, match_type)` |
| `{prefix}advercio_seo_404` | 404 aggregation | unique `url_hash`, `last_seen`, `status` |
| `{prefix}advercio_seo_issues` | Audit and monitor findings lifecycle. `issue_hash` is md5(type, object type, object id), or md5(type, URL) for `object_type = 'url'` | unique `issue_hash`, `(status, severity)`, `(object_type, object_id)` |
| `{prefix}advercio_seo_issue_events` | Finding history: `opened`, `reopened`, `resolved`, `ignored`, with the acting user (0 = automatic) | `issue_id` |
| `{prefix}advercio_seo_log` | Activity / audit log (secrets redacted) | `created_at`, `channel` |
| `{prefix}advercio_seo_migration` | Migration change journal: old and new value of every write, per run | `run_id`, `(object_type, object_id)` |
| `{prefix}advercio_seo_links` | Links found in published content and their last check result (one row per post + URL). `target_id` = the post an internal link resolves to (0 = external or not a tracked post) | unique `(post_id, url_hash)`, `url_hash`, `target_id`, `checked_at`, `status_code` |
| `{prefix}advercio_seo_gsc_totals` | Search Console site totals per day | primary `(property, date)` |
| `{prefix}advercio_seo_gsc_pages` | Search Console clicks/impressions/position per page per day | primary `(property, date, url_hash)`, `url_hash` |
| `{prefix}advercio_seo_gsc_queries` | Per page + query per day (Google omits anonymised queries) | primary `(property, date, url_hash, query_hash)`, `query_hash` |
| `{prefix}advercio_seo_gsc_dims` | Hash → URL / query / landing-page text lookup (shared with GA4) | primary `hash` |
| `{prefix}advercio_seo_ga4_totals` | GA4 Organic Search sessions, engaged sessions, engagement seconds, key events per day | primary `(property, date)` |
| `{prefix}advercio_seo_ga4_pages` | The same per landing page per day | primary `(property, date, url_hash)`, `url_hash` |
| `{prefix}advercio_seo_import_sets` | One row per manually imported CSV dataset: source (`gsc`, `ga4_landing`, `ga4_organic`), dimension, reporting period, file name, SHA-256, metric columns found, importing user and time | `(source, period_end)`, `file_hash` |
| `{prefix}advercio_seo_import_gsc` | Search Console rows of imported datasets (clicks, impressions, position) | `(set_id, key_hash)` |
| `{prefix}advercio_seo_import_ga4` | GA4 rows of imported datasets (sessions; engaged sessions, engagement rate, key events, average engagement time, active users are NULL when not in the file) | `(set_id, key_hash)` |
| `{prefix}advercio_seo_tasks` | Content planner tasks: post, type, title, note, assignee, status (`open`, `in_progress`, `done`), due date, creator | `(status, due_date)`, `(assignee, status)`, `post_id` |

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
| 6 | 0.3.0 | `import_sets`, `import_gsc`, `import_ga4` tables (CSV import) |
| 7 | unreleased | `links.target_id` + index, `tasks` table. Upgrading from < 7 resets the link index so targets are resolved in the hourly batches |

## Scheduled jobs

| Hook | Frequency | Work |
|---|---|---|
| `advercio_seo_audit` | daily | `Monitor\Auditor::run()`: site checks plus up to 500 recently modified posts. Resolves findings that are no longer observed. |
| `advercio_seo_daily` | daily | Prunes the 404 log (retention setting), the activity log (90 days) and history of closed findings (365 days) |
| `advercio_seo_availability` | hourly | `Monitor\Availability::run()` when `availability_enabled`: robots.txt, sitemap index, homepage, then up to 3 child sitemaps and the important URLs in rotation; at most 12 requests (each retried once on network error or 5xx); own host only, no redirects followed. Outages are reported after two consecutive failed runs; if nothing answers, one `monitor_loopback` warning is raised and URL findings are left alone. Results are kept in the option `advercio_seo_availability`. |
| `advercio_seo_gsc_sync` | hourly | Direct connection only (disabled by default; no-op unless switched on). `Gsc\Sync::run()` when Search Console is connected: recent 4 days at most every 6 hours, then 7 older days per run until the chosen history is complete; one-hour backoff after 429/5xx; prunes data older than 490 days |
| `advercio_seo_ga4_sync` | hourly | Direct connection only (disabled by default). `Ga4\Sync::run()` when GA4 is connected: same scheduler (recent 3 days every 6 hours, then backfill), two runReport requests per day |
| `advercio_seo_links` | hourly | `Links\LinkMonitor::run()`: indexes up to 1,000 more posts (20-second budget, runtime cache flushed between batches of 100) until the site is fully indexed; internal link targets are resolved to post ids (`target_id`), then (only if `link_check_enabled`) checks up to 25 due URLs, 3 per host, skipping hosts that answered 429/503 in the last hour |

## Internal links, planner and intelligence

- `LinkMonitor::index_post()` resolves each internal URL with `url_to_postid()` (the front page by `page_on_front`) into `target_id`, also for rows that already exist, so a changed permalink is picked up on the next save or re-index. Links in menus, widgets and templates are not seen.
- `Linker` (pure) splits HTML into tags, comments and text; text inside `a`, headings, `code`/`pre`, `button`, form fields, `figcaption`, `script`/`style`, `iframe`/`svg` and media/caption/code shortcodes is never matched. Matching is case-insensitive with Unicode word boundaries (letters, digits and combining marks), so Hindi matras don't break words. `InternalLinks::apply()` checks `edit_post` on the source, that it doesn't already link to the target and that the phrase is still linkable, then saves with `wp_update_post()` (kses and revisions apply).
- `Tasks::can_assign()`: assignees need `edit_post` on the task's post (or `edit_posts`). Planners (`advercio_seo_edit_meta`) create and delete; assignees may change the status of their own tasks.
- `Intent`, `Entities` and `Clusters::cluster()` are pure and unit-tested. Clusters use single-link clustering (Jaccard ≥ 0.34 on title/keyword words plus tag ids; a shared focus keyword always joins) over the 2,000 newest items.

## AI assistant

`Ai\Assistant::suggest()` runs only when `blocker()` is empty: `ai_enabled`, a provider from `advercio_seo_ai_providers`, consent recorded for that provider id, and a stored key. The user needs `advercio_seo_edit_meta` and `edit_post`. Limits: `ai_daily_limit` (site) and `ai_user_daily_limit` per UTC day; failed requests are not counted. The prompt puts the article in `<article>` tags and tells the model to treat it as data. Only the title and plain text (max 6,000 characters) are sent. The Anthropic provider posts to `https://api.anthropic.com/v1/messages` with `anthropic-version: 2026-10-21`, `output_config.effort = low`, server-side refusal fallbacks (`fallbacks: "default"`, beta `server-side-fallback-2026-07-01`) and no sampling parameters; error types map to plain messages and `stop_reason: refusal` is reported as declined. The log records field, post, model and token counts only.

## Migration safety

`Migration\Migrator` reads a `Migration\Source` (Yoast, Rank Math, or one added with the `advercio_seo_migration_sources` filter). Sources only read. Each write is sanitised with `Meta::sanitize()`, skipped when Advercio already has a value (unless overwrite was chosen), and journalled with its previous value. `verify()` compares the journal with current values; `rollback()` restores previous values only where the current value still equals what the migration wrote, so edits made afterwards survive.

## Google data (Search Console, GA4)

Three sources, kept apart and labelled on every screen: live data through Site Kit (badge *Live · via Site Kit*), manually imported CSV datasets (*Manually imported*), and a direct OAuth connection that is disabled by default. Figures from different sources, and from different imported datasets, are never added together.

### Site Kit bridge (`SiteKit\`)

Verified against Site Kit 1.194.0 source (December 2026). Site Kit documents no data API for other plugins; its only documented third-party integration is Sign in with Google (`docs/Sign-in-with-Google-for-third-party-plugins.md` in its repository). The owner chose (2026-12-10) to read data through the REST routes that Site Kit's own dashboard uses, clearly labelled as undocumented and failing safe.

- `SiteKit::environment()`: installed / active / version from WordPress only (`GOOGLESITEKIT_VERSION`, the plugin file `google-site-kit/google-site-kit.php`). Filter `advercio_seo_sitekit_environment`.
- `SiteKit::get()`: `rest_do_request()` on `google-site-kit/v1/…` as the current user. The response is JSON-encoded and decoded exactly as the REST server does for Site Kit's JavaScript. Errors keep Site Kit's code and message and get a `kind`: `forbidden`, `no_route`, `not_connected`, `reauth`, `error`.
- Routes used (all `GET`):

| Route | Site Kit permission | Used for |
|---|---|---|
| `core/modules/data/list` | `googlesitekit_view_splash` or `googlesitekit_view_dashboard` | module `active` / `connected` / `shareable` for `search-console` and `analytics-4` |
| `core/site/data/connection` | `googlesitekit_setup` (admins) | `setupCompleted`; a 403 means "not visible to this user" |
| `core/user/data/authentication` | view splash or dashboard | `authenticated`, `needsReauthentication` |
| `modules/{slug}/data/settings` | view splash or dashboard; non-admins get only view-only keys (no `propertyID`) | selected property, when visible |
| `modules/search-console/data/searchanalytics` | `googlesitekit_view_posts_insights` or dashboard sharing (shareable datapoint) | `startDate`, `endDate`, `dimensions` (`page`, `query`, `date`), `limit`, `url`; Site Kit scopes domain properties to the site URL |
| `modules/analytics-4/data/report` | same (shareable datapoint) | `metrics=sessions,engagedSessions,engagementRate,keyEvents,averageSessionDuration`, `dimensionFilters[sessionDefaultChannelGroup]=Organic Search`, optional `dimensionFilters[landingPage]`, `dimensions=landingPage`, `orderby`, `limit`; Site Kit adds a `hostName` filter |

- Never used: `core/user/data/get-token` (it hands out an access token), Site Kit options, its database tables, its PHP classes.
- `Status` (pure) turns the facts into one state per service: `plugin_missing`, `plugin_inactive`, `setup_incomplete`, `no_access`, `unsupported`, `module_inactive`, `not_connected`, `needs_reauth`, `error`, `connected`. Only `connected` (Site Kit reports the module connected) allows data requests.
- `Parse` (pure) builds request parameters and parses rows. GA4 metrics are read by name from `metricHeaders`; a missing metric is `null`, never `0`. Only metrics on Site Kit's shared allow-list (`googlesitekit_shareable_analytics_4_metrics`) are requested, so view-only users work too. If `keyEvents` is rejected (`invalid_analytics_4_report_metrics`), the report is retried without it.
- Caching: successful responses only, in transients keyed by user + route + parameters (default 1 hour, filter `advercio_seo_sitekit_cache_ttl`), with a per-user key index for **Refresh live data**. One user's cache is never served to another user.
- No background sync: WP-Cron has no current user, so Site Kit would refuse the request. Data is fetched when a screen opens. The editor **Search** tab loads through `GET advercio-seo/v1/search-panel/{id}` (needs *View reports* and `edit_post`) on first open, so live requests never slow down the editor.

### CSV import (`Import\`)

- `Csv` (pure): BOM and delimiter detection (comma, semicolon, tab), GA4 comment metadata (`# Start date`, `# End date`, `# Property`), first table only, header aliases per report type, wrong-report detection, per-row type and range validation, Organic Search filtering, in-file duplicate detection, reporting-period resolution (file dates win; a conflicting selection is an error), 50,000-row cap. Numbers: `1,234`, `1.234.567`, `1.234,5`, `3,5`, percentages, `1m 05s` / `00:01:05` durations. A lone `1.234` is a decimal, not thousands.
- `Datasets`: preview stash (transient bound to the uploader, 30 minutes), conflict detection (same SHA-256, or same source + dimension with an overlapping period), import with optional replacement, totals (Search Console: summed clicks and impressions, derived CTR, impression-weighted position; GA4: sums; engagement rate from engaged ÷ sessions when known, else the session-weighted mean; a metric missing in any row stays `null`), per-URL lookup for the editor tab, delete. Every import and removal is written to the activity log.
- Admin handlers (`admin-post.php`, *Manage integrations* + nonce): `import_upload` (5 MB, `.csv`/`.txt`/`.tsv`), `import_confirm`, `import_cancel`, `import_delete`.

### Direct OAuth module (`Google\`, `Gsc\`, `Ga4\`) — disabled

The v0.2.0 bring-your-own-client connection without its settings UI. `Google\Client::is_enabled()` is false unless `ADVERCIO_SEO_DIRECT_OAUTH` is `true` (or filter `advercio_seo_direct_oauth_enabled`) **and** a client is configured server-side (`ADVERCIO_SEO_GOOGLE_CLIENT_ID` / `_SECRET` or filter `advercio_seo_direct_oauth_client`). While disabled, `Grant::begin()` refuses, `SyncBase::run()` does nothing, and the connect/property/sync/callback handlers redirect with a notice. The client secret is only read server-side and is never stored in the database, printed or sent to the browser.

- `OAuth` (pure): authorisation URL for one scope, PKCE (S256), token request bodies, response parsing (the requested scope must be granted), Search Console property matching.
- `Grant`: one authorization per service (option `advercio_seo_gsc` or `advercio_seo_ga4`). The refresh token is encrypted with `Security\Crypto` (sodium secretbox; key from `ADVERCIO_SEO_ENCRYPTION_KEY` or the `auth` salt) and the access token is cached encrypted in a transient. The `state` is random, single-use, bound to the user, expires after 10 minutes and identifies the service. `invalid_grant` switches the grant to "connect again". Disconnect revokes at Google.
- `Http`, `SyncBase`, `Gsc\*`, `Ga4\*`: unchanged from v0.2.0 (quota-aware day sync, idempotent day replacement, retention pruning, Organic Search filter for GA4).
- Legacy cleanup: `Client::has_legacy()` detects a v0.2.0 client option or grant data. `Client::forget()` revokes and deletes every grant and the client option. The Integrations screen offers this as **Remove old connection**, with optional deletion of synced data.

**Open constraints before Advercio can ship a central OAuth client** (not decided yet):

1. Redirect URIs: a Google *Web application* client only accepts pre-registered redirect URIs, and every customer site has its own URL. Options are a fixed Advercio-hosted redirect page that forwards `code` and `state` to the customer site in the browser (with PKCE the code is useless without the verifier stored on the site), or a token broker. A token broker would see tokens, which the product rule "never send tokens to Advercio servers" forbids.
2. Client secret: a secret shipped in a distributed plugin is not confidential. Google's guidance for such apps, and whether a Web client with PKCE is acceptable, has to be confirmed before launch.
3. Google OAuth app verification for the `webmasters.readonly` and `analytics.readonly` scopes (sensitive scopes) is required before public use.
4. GA4 property selection uses the Admin API `accountSummaries` (already in `Ga4\Api`), and Search Console uses `sites` (in `Gsc\Api`).

Data model for all sources: nothing is fabricated or estimated. Screens show an empty, "not connected" or "unavailable" state instead.

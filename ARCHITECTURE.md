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

### Tables (DB version 2)

| Table | Purpose | Key indexes |
|---|---|---|
| `{prefix}advercio_seo_redirects` | Redirect rules | `source(191)`, `(enabled, match_type)` |
| `{prefix}advercio_seo_404` | 404 aggregation | unique `url_hash`, `last_seen`, `status` |
| `{prefix}advercio_seo_issues` | Audit findings lifecycle | unique `issue_hash`, `(status, severity)`, `(object_type, object_id)` |
| `{prefix}advercio_seo_log` | Activity / audit log (secrets redacted) | `created_at`, `channel` |
| `{prefix}advercio_seo_migration` | Migration change journal: old and new value of every write, per run | `run_id`, `(object_type, object_id)` |
| `{prefix}advercio_seo_links` | Links found in published content and their last check result (one row per post + URL) | unique `(post_id, url_hash)`, `url_hash`, `checked_at`, `status_code` |

Migration runs are stored in the option `advercio_seo_migration_runs`; link index progress in `advercio_seo_links_state`.

### Schema changes

To change the schema, bump `ADVERCIO_SEO_DB_VERSION`, edit `Installer::create_tables()` (dbDelta is additive), and record the change here. `Installer::maybe_upgrade()` runs on `init` when the stored version differs.

| DB version | Plugin version | Change |
|---|---|---|
| 1 | 0.1.0 (dev) | Initial tables |
| 2 | 0.1.0 | `migration` and `links` tables |

## Scheduled jobs

| Hook | Frequency | Work |
|---|---|---|
| `advercio_seo_audit` | daily | `Monitor\Auditor::run()`: site checks plus up to 500 recently modified posts. Resolves findings that are no longer observed. |
| `advercio_seo_daily` | daily | Prunes the 404 log (retention setting) and the activity log (90 days) |
| `advercio_seo_links` | hourly | `Links\LinkMonitor::run()`: indexes 100 more posts until the site is fully indexed, then (only if `link_check_enabled`) checks up to 25 due URLs, 3 per host, skipping hosts that answered 429/503 in the last hour |

## Migration safety

`Migration\Migrator` reads a `Migration\Source` (Yoast, Rank Math, or one added with the `advercio_seo_migration_sources` filter). Sources only read. Each write is sanitised with `Meta::sanitize()`, skipped when Advercio already has a value (unless overwrite was chosen), and journalled with its previous value. `verify()` compares the journal with current values; `rollback()` restores previous values only where the current value still equals what the migration wrote, so edits made afterwards survive.

# API reference

## REST (`/wp-json/advercio-seo/v1`)

| Route | Method | Capability | Description |
|---|---|---|---|
| `/analyze` | POST | `advercio_seo_edit_meta` (+ `edit_post` when `post_id` given) | Rule-based analysis. Body: `post_id, title, description, content, keyword, slug`. Returns `checks[]` (`id, group, status: good\|ok\|problem, message, source: rule`), `summary`, `stats`, `source: "rule-based"`. |
| `/checklist/{id}` | GET | edit SEO for post | Newsroom checklist items (`status: pass\|warn\|fail`, `basis: google-doc\|best-practice`) and update history |
| `/issues` | GET | `advercio_seo_view_reports` | Audit findings. Params: `status`, `severity`, `page`. Includes `counts`. |
| `/audit` | POST | `advercio_seo_run_audits` | Runs the audit now. Returns 409 if one is already running. |

Post and term SEO meta are also exposed through the core REST API (`meta._advercio_seo_*`) with the same permission checks.

## Template tags

- `advercio_seo_breadcrumbs( bool $display = true ): string`
- Shortcode `[advercio_breadcrumbs]`
- `advercio_seo()` returns the `Plugin` instance (`->settings()`, `->module( $id )`).

## Actions

- `advercio_seo_loaded( Plugin $plugin )`: after modules are registered.
- `advercio_seo_audit`, `advercio_seo_daily`, `advercio_seo_links`, `advercio_seo_gsc_sync`, `advercio_seo_ga4_sync`, `advercio_seo_availability`: cron hooks.

## Filters

| Filter | Arguments |
|---|---|
| `advercio_seo_modules` | `string[] $classes` |
| `advercio_seo_post_types` / `advercio_seo_taxonomies` | `string[]` |
| `advercio_seo_title`, `advercio_seo_description`, `advercio_seo_canonical` | `string` |
| `advercio_seo_robots` | `array{index:bool,follow:bool}` |
| `advercio_seo_head_tags` | `string[]` escaped HTML tags |
| `advercio_seo_schema_pieces` | `array<string, callable>`, `GraphBuilder` |
| `advercio_seo_schema_graph` | `array` final graph |
| `advercio_seo_breadcrumbs` | `array{name,url}[]` |
| `advercio_seo_sitemap_post_urls` | `array $urls, string $type, int $page` |
| `advercio_seo_conflicting_plugins` | `string[]` detected plugin labels |
| `advercio_seo_frontend_output` | `bool` |
| `advercio_seo_migration_sources` | `array<string, Migration\Source>` keyed by id |
| `advercio_seo_google_redirect_uri` | `string` OAuth redirect URI for Search Console and GA4 (must match the Google client) |
| `advercio_seo_availability_max_requests` | `int` HTTP requests per availability run (default 12, clamped to 1–50) |
| `advercio_seo_gsc_max_query_rows` | `int` page + query rows stored per day (default 50,000; each 25,000 is one API request) |

## Constants (`wp-config.php`)

| Constant | Purpose |
|---|---|
| `ADVERCIO_SEO_GOOGLE_CLIENT_ID`, `ADVERCIO_SEO_GOOGLE_CLIENT_SECRET` | Google OAuth client (Search Console and GA4) instead of entering it in admin |
| `ADVERCIO_SEO_ENCRYPTION_KEY` | Key for encrypting stored secrets (default: derived from `AUTH_SALT`) |

## WP-CLI

| Command | Description |
|---|---|
| `wp advercio-seo migrate <yoast\|rankmath> [--dry-run] [--overwrite] [--skip-terms] [--skip-redirects] [--batch=<n>] [--yes]` | Preview or run a migration. Prints the run id. |
| `wp advercio-seo rollback <run-id> [--yes]` | Roll back a run; values edited since the run are kept. |
| `wp advercio-seo backup <file>` | Write a JSON backup of all Advercio SEO data. |
| `wp advercio-seo audit` | Run the technical audit now. |
| `wp advercio-seo flush-sitemaps` | Clear the sitemap cache. |

# API reference

## REST (`/wp-json/advercio-seo/v1`)

| Route | Method | Capability | Description |
|---|---|---|---|
| `/analyze` | POST | `advercio_seo_edit_meta` (+ `edit_post` when `post_id` given) | Rule-based analysis. Body: `post_id, title, description, content, keyword, slug`. Returns `checks[]` (`id, group, status: good\|ok\|problem, message, source: rule`), `summary`, `stats`, `source: "rule-based"`. |
| `/checklist/{id}` | GET | edit SEO for post | Newsroom checklist items (`status: pass\|warn\|fail`, `basis: google-doc\|best-practice`) and update history |
| `/search-panel/{id}` | GET | `advercio_seo_view_reports` + `edit_post` | HTML of the editor **Search** tab for a published post: live Site Kit data for the current user, else imported page-level datasets (or the direct connection when switched on). |
| `/ai/suggest` | POST | `advercio_seo_edit_meta` + `edit_post` | AI suggestions for one field. Body: `post_id`, `field` (`title`, `description`, `focus_keyword`), optional unsaved `title` and `content`. Returns `suggestions[]` (max 3), `model`, `provider`. 409 when AI is not set up, 429 at the daily limit. Nothing is saved. |
| `/post-seo/{id}` | GET | `advercio_seo_edit_meta` + `edit_post` | Resolved SEO values of a post as its page prints them: `post_id, title, description, canonical` (empty when noindex), `robots{index,follow}`, `image{url,width,height,alt}\|null`, `output_active`. For builders and previews. |
| `/issues` | GET | `advercio_seo_view_reports` | Audit findings. Params: `status`, `severity`, `page`. Includes `counts`. |
| `/audit` | POST | `advercio_seo_run_audits` | Runs the audit now. Returns 409 if one is already running. |

Post and term SEO meta are also exposed through the core REST API (`meta._advercio_seo_*`) with the same permission checks.

## Template tags

- `advercio_seo_breadcrumbs( bool $display = true ): string`
- Shortcode `[advercio_breadcrumbs]`
- `advercio_seo()` returns the `Plugin` instance (`->settings()`, `->module( $id )`).
- `advercio_seo_output_active(): bool` whether head tags, schema and sitemaps are printed (false while another SEO plugin is active, unless output is forced).
- `advercio_seo_get_post_seo( int|WP_Post|null $post = null ): array` resolved `title`, `description`, `canonical`, `robots`, `image` of a post, independent of the current query (empty array for a missing post).

## Theme support

- `add_theme_support( 'advercio-seo', array( 'breadcrumbs' => bool, 'schema' => bool ) )`: the theme leaves SEO tags to Advercio SEO; `breadcrumbs` means it prints `advercio_seo_breadcrumbs()` itself, `schema` that it prints no structured data of its own. Shown on the Integrations screen.

## Actions

- `advercio_seo_loaded( Plugin $plugin )`: after modules are registered.
- `advercio_seo_audit`, `advercio_seo_daily`, `advercio_seo_links`, `advercio_seo_gsc_sync`, `advercio_seo_ga4_sync` (direct connection only), `advercio_seo_availability`: cron hooks.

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
| `advercio_seo_ai_providers` | `array<string, string>` provider id => class implementing `Advercio\SEO\Ai\Provider` |
| `advercio_seo_integrations` | `array<string, array{label:string, version?:string, description?:string, url?:string}>` products announcing an integration (shown under Integrations → Advercio products; `url` must point into this admin) |
| `advercio_seo_conflicting_plugins` | `string[]` detected plugin labels |
| `advercio_seo_frontend_output` | `bool` |
| `advercio_seo_migration_sources` | `array<string, Migration\Source>` keyed by id |
| `advercio_seo_sitekit_environment` | `array{installed:bool, active:bool, version:string}` what Advercio knows about Site Kit (tests, unusual installs) |
| `advercio_seo_sitekit_cache_ttl` | `int` seconds Site Kit data is cached per user (default 3600) |
| `advercio_seo_direct_oauth_enabled` | `bool` switch the direct Google OAuth connection on (default off) |
| `advercio_seo_direct_oauth_client` | `array{id:string, secret:string}` server-side OAuth client for the direct connection |
| `advercio_seo_google_redirect_uri` | `string` OAuth redirect URI of the direct connection (must match the Google client) |
| `advercio_seo_availability_max_requests` | `int` HTTP requests per availability run (default 12, clamped to 1–50) |
| `advercio_seo_gsc_max_query_rows` | `int` page + query rows stored per day (default 50,000; each 25,000 is one API request) |

## Constants (`wp-config.php`)

| Constant | Purpose |
|---|---|
| `ADVERCIO_SEO_DIRECT_OAUTH` | `true` switches the (future, Advercio-managed) direct Google connection on. Off by default |
| `ADVERCIO_SEO_GOOGLE_CLIENT_ID`, `ADVERCIO_SEO_GOOGLE_CLIENT_SECRET` | OAuth client for the direct connection (server-side only; ignored unless `ADVERCIO_SEO_DIRECT_OAUTH` is true) |
| `ADVERCIO_SEO_ENCRYPTION_KEY` | Key for encrypting stored secrets (default: derived from `AUTH_SALT`) |

## WP-CLI

| Command | Description |
|---|---|
| `wp advercio-seo migrate <yoast\|rankmath> [--dry-run] [--overwrite] [--skip-terms] [--skip-redirects] [--batch=<n>] [--yes]` | Preview or run a migration. Prints the run id. |
| `wp advercio-seo rollback <run-id> [--yes]` | Roll back a run; values edited since the run are kept. |
| `wp advercio-seo backup <file>` | Write a JSON backup of all Advercio SEO data. |
| `wp advercio-seo audit` | Run the technical audit now. |
| `wp advercio-seo flush-sitemaps` | Clear the sitemap cache. |

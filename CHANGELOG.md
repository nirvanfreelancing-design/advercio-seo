# Changelog

All notable changes follow [Keep a Changelog](https://keepachangelog.com/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.5.1] - 2026-12-11

### Fixed
- **WordPress updates now work.** The plugin is published as GitHub releases, not on wordpress.org, and had no update source, so Dashboard → Updates never offered new versions and auto-updates could not run. The plugin header now has `Update URI: https://github.com/nirvanfreelancing-design/advercio-seo`, and the new `Core\Updater` module answers WordPress's update check with the latest GitHub release and its `advercio-seo.zip` (cached for 6 hours, refreshed by **Check again**). "View details" shows the release notes. An update keeps the plugin in its current folder even if it was first installed from a differently named ZIP. Opt out with the `advercio_seo_github_updates` filter.

## [0.5.0] - 2026-12-11

### Added
- **Theme compatibility** (Phase 9): Integrations → Theme compatibility shows the active theme, its `title-tag` support and whether it declares `advercio-seo` support, and **Check theme output** fetches the homepage, newest post and newest page and reports SEO tags printed more than once (title, description, canonical, meta robots, `og:title`) or Advercio SEO tags missing.
- The availability monitor reports **Page prints some SEO tags more than once** (`page_duplicate_tags`) for the homepage and important URLs, and the URL inspector lists duplicated tags. Inline SVG `<title>` elements are no longer counted as document titles.
- **Integration contract for Advercio products** (Phase 9): `advercio_seo_output_active()`, `advercio_seo_get_post_seo()` and REST `GET advercio-seo/v1/post-seo/{id}` (resolved title, description, canonical, robots and image of any post), `add_theme_support( 'advercio-seo', … )`, and the `advercio_seo_integrations` filter with an **Advercio products** card on the Integrations screen.
- Theme matrix in CI (job `themes`, not a required check): whole pages rendered with Twenty Twenty-Five, Twenty Twenty-One, Astra, GeneratePress, Kadence, OceanWP, Hello Elementor, ColorMag and Newsup; `bin/install-compat-theme.sh`.

### Changed
- Integrations → Other services shows the real AI Assistant status instead of "Phase 5", and says keyword volumes need a licensed provider.

## [0.4.0] - 2026-12-10

### Added
- **Internal Linking** screen (Phase 8): orphan items (no incoming links from other content), most-linked items, per-item incoming/outgoing counts, link opportunities (other published items that mention the item's focus keyword, related keywords or short title in linkable text) with **Add link**: after approval the first safe occurrence is wrapped in a link (never inside headings, existing links, captions, code or shortcodes), saved as a normal update with a revision, re-indexed and logged. Related items by shared categories/tags and keywords.
- **Content Growth Planner** (Phase 8): editorial tasks (type, post, assignee, due date, note) where a task about a post can only be assigned to someone who may edit it; content calendar grouped by week with overdue and unscheduled; completed list; assignees can update their own tasks. Rule-based **Recommendations** (overlapping focus keywords, orphan items, missing descriptions, content not updated for a year) with **Add to plan**. **Topic clusters** from focus keywords, keyword words and tags, with pillar and internal link counts.
- **Search intent** (Phase 5): rule-based informational / commercial / transactional / navigational hint from English, Hindi and Hinglish cue words, shown in the keyword map and the editor.
- **Entities and key phrases** (Phase 5): capitalised names and acronyms, and repeated phrases in any script, in the editor's new **Insights** tab with intent and internal links.
- **AI Assistant** (Phase 5), off by default: provider interface (`Ai\Provider`, filter `advercio_seo_ai_providers`) with an Anthropic provider (Messages API, API version 2026-10-21, default model `claude-opus-5-5`). Requires a stored key (encrypted), a recorded site-manager consent bound to the provider, and the switch; per-site and per-user daily request limits; usage and token counts shown; logs never contain content. Editor buttons suggest titles, descriptions and focus keywords, labelled AI-generated, used only when picked and saved. REST `POST advercio-seo/v1/ai/suggest`.
- **Video SEO** (Phase 8, setting `video_seo`, off by default): `/video-sitemap.xml` (listed in the sitemap index) and `VideoObject` schema for posts embedding YouTube, Vimeo or self-hosted video. Nothing is fetched from video platforms; Vimeo and self-hosted videos need a featured image for the thumbnail.
- **Author profile fields** (Phase 4): job title, profile links and areas of expertise on the user profile, output as `jobTitle`, `sameAs` and `knowsAbout` (plus the biography as `description`) in the author Person schema.
- Compatibility suite against real Yoast SEO and Rank Math installs (`tests/compat`, CI job), and `bin/install-compat-plugins.sh`.
- DB version 7: `links.target_id` (internal link targets) and the `tasks` table. Existing sites re-index their links after upgrading.

### Changed
- The hourly link job indexes up to 1,000 posts per run (was 100), within a 20-second budget.
- Automatic descriptions skip embed URLs, iframes, video/audio and scripts.
- Accessibility: higher-contrast muted text; labels for the redirect CSV upload and search fields.

### Fixed
- The translation template (`languages/advercio-seo.pot`) now includes the strings added in 0.3.0 and 0.4.0 (it had not been regenerated since 0.2.0).

## [0.3.0] - 2026-12-10

### Removed
- The Google Cloud Console setup steps and the OAuth client ID / client secret fields on the Integrations screen. Site owners no longer need a Google Cloud project, OAuth credentials or billing details. The client is no longer stored in the database (`advercio_seo_google` option).

### Added
- Site Kit by Google integration (preferred Google connection). It detects whether Site Kit is installed and active, whether its setup is finished, and whether Search Console and GA4 are each connected. Each service gets its own status, property (when Site Kit shows it to the user), sign-in state and step-by-step guidance with links to install, activate or configure Site Kit. Live figures are read through Site Kit's own REST routes as the signed-in user, so Site Kit's permissions, authentication and dashboard sharing apply. No second Google connection, and no reading of Site Kit options or tokens. Search Console: clicks, impressions, CTR, average position, top pages and queries. GA4: Organic Search sessions, engaged sessions, engagement rate, key events and average session duration, plus top landing pages. Results are cached per user for an hour, with a **Refresh live data** button. Site Kit documents no data API for other plugins, so this is labelled as relying on undocumented routes. Missing routes show "unsupported" and point to CSV import.
- CSV import as the alternative: Search Console performance exports (queries, pages, dates, countries, devices), GA4 landing-page reports and GA4 Organic Search reports (Traffic acquisition, or a report filtered to Organic Search). It validates headers and data types, takes a reporting period (taken from the file when stated), previews before import, detects duplicate rows, re-imported files and overlapping datasets, offers replace or keep both, and keeps an import history with removal. Every dataset records source, dimension, period, file name, hash, user and time, and is shown as **Manually imported**. Search Console and GA4 rows are stored in separate tables and never mixed. Metrics missing from a file are shown as unavailable, never as zero.
- Search Performance shows a live section (Site Kit) and an imported section (dataset picker). The Overview card uses live Search Console data, or else the latest imported Search Console dataset.
- The editor **Search** tab loads on first open through the new REST route `GET advercio-seo/v1/search-panel/{id}`. It uses live per-URL Site Kit data, or else imported page-level datasets.
- Badges *Live · via Site Kit* and *Manually imported*.
- **Remove old connection** for sites that connected their own OAuth client in v0.2.0: it revokes access at Google, deletes the stored client and tokens, and can also delete synced data.
- DB version 6: `import_sets`, `import_gsc`, `import_ga4` tables.
- Filters `advercio_seo_sitekit_environment`, `advercio_seo_sitekit_cache_ttl`, `advercio_seo_direct_oauth_enabled`, `advercio_seo_direct_oauth_client`. Constant `ADVERCIO_SEO_DIRECT_OAUTH`.

### Changed
- The v0.2.0 direct OAuth connection (`Google\Grant`, `Gsc\Sync`, `Ga4\Sync`) is kept as a module for a future Advercio-managed "Connect Google" option. It is disabled unless `ADVERCIO_SEO_DIRECT_OAUTH` is true and a client is configured server-side. While disabled, no authorization can start and the hourly sync jobs do nothing.

## [0.2.0] - 2026-12-10

### Added
- Availability monitor (Technical SEO → Availability, hourly job `advercio_seo_availability`): checks robots.txt (reachable, not blocking all crawlers, lists a sitemap), the sitemap index and its child sitemaps in rotation (reachable, valid sitemap XML, entry counts), the homepage and up to 20 important URLs set by the site owner (status, redirects, noindex in meta robots or `X-Robots-Tag`, canonical pointing elsewhere, structured data errors, server response time). Requests only go to the site's own host, at most 12 per run (filter `advercio_seo_availability_max_requests`). A failing URL is retried once and reported only after failing on two runs in a row; a server that can't reach itself gets one loopback warning instead of false outages. Results are cached and shown with their check time; "Check now" runs it on demand. Never changes anything on the site.
- Audit checks: duplicate meta descriptions, custom canonicals that are not absolute URLs, point to another domain, or point to an unpublished or noindex page.
- Issue resolution history: every finding records when it was detected, reopened, resolved or ignored, and by whom (`issue_events` table), shown per finding on Technical SEO. Resolved findings show their resolution date. History of closed findings is pruned after a year.
- Settings `availability_enabled` (on by default) and `monitor_urls`.
- DB version 5: `issue_events` table.
- Google Search Console connection (Integrations screen): bring-your-own Google Cloud OAuth client, read-only `webmasters.readonly` scope, PKCE, single-use state bound to the user, refresh token and client secret encrypted at rest (sodium), automatic token refresh, re-authorisation prompt when Google revokes access, property picker with automatic match to the site URL, disconnect with token revocation and optional data deletion.
- Quota-aware hourly sync: re-fetches the last 4 days every 6 hours (Search Console revises recent data) and backfills older days 7 per run up to the chosen history (28 days to 16 months); backs off for an hour on 429/5xx; keeps 490 days.
- Search Performance screen: 7 days to 16 months, clicks/impressions/CTR/position with change against the previous period, daily line charts with keyboard-accessible tooltips and a table view, top pages, top queries, rule-based low-CTR opportunities (against the site's own CTR at similar positions) and pages losing clicks. Every figure is labelled with its source and dates.
- Search Console figures on the Overview screen and a **Search** tab in the post editor meta box (last 28 days for that URL, top queries).
- Google Analytics 4 (optional): separate read-only grant (`analytics.readonly`) through the same Google OAuth client and redirect URI, property picker (auto-selected when only one), hourly sync of sessions, engaged sessions, engagement time and key events from the **Organic Search** channel, per day and landing page. Shown in its own section of Search Performance (tiles with period comparison, daily chart, top organic landing pages) and in the editor Search tab, never merged with Search Console figures.
- Shared Google layer: `Google\Client` (one OAuth client), `Google\Grant` (one authorization per service), `Google\Http`, `Google\SyncBase` (quota-aware day scheduler used by both services).
- `Security\Crypto` helper; `ADVERCIO_SEO_ENCRYPTION_KEY`, `ADVERCIO_SEO_GOOGLE_CLIENT_ID`, `ADVERCIO_SEO_GOOGLE_CLIENT_SECRET` constants; filters `advercio_seo_google_redirect_uri` and `advercio_seo_gsc_max_query_rows`.
- DB version 4: `gsc_totals`, `gsc_pages`, `gsc_queries`, `gsc_dims`, `ga4_totals`, `ga4_pages` tables.

### Changed
- Findings about a URL (rather than a post) are keyed by issue type and URL.

## [0.1.0] - 2026-12-10

### Added
- Plugin foundation: modular kernel, PSR-4 autoloader, typed settings, capabilities and SEO Manager role, DB installer (4 tables), activity logger with secret redaction, WP-Cron jobs with locking, SEO-plugin conflict detection.
- Core SEO: title templates, meta descriptions, canonical, robots (wp_robots API), Open Graph, Twitter cards, breadcrumbs (template tag + shortcode), robots.txt rules.
- JSON-LD graph: Organization/Person, WebSite, WebPage, ImageObject, BreadcrumbList, author, Article/NewsArticle/BlogPosting; validator.
- Sitemaps: index, post type, taxonomy, image extension, Google News; core sitemap replaced and redirected.
- Hindi-aware rule-based content analysis with live editor integration (REST).
- Newsroom: editorial checklist with documented vs best-practice labels, duplicate headline detection, update history, correction notes, freshness view.
- Redirect manager (301/302/307/308/410, exact/prefix/regex, query modes, chain/loop detection, CSV import/export).
- 404 monitor, technical audit with issue lifecycle, URL inspector.
- Admin: 19 screens, editor meta box with snippet preview, term fields.
- Migration from Yoast SEO and Rank Math: dry-run preview, JSON backup download, batched import with a change journal, verification, rollback that keeps values edited after the migration; WP-CLI `migrate`, `rollback`, `backup`, `audit`, `flush-sitemaps` commands.
- Bulk metadata editor (Content Optimization → Bulk editor).
- Outgoing link index and opt-in broken-link checker (batched, per-host limits, backoff, `wp_safe_remote_*`).
- Translation template `languages/advercio-seo.pot`.
- DB version 2: `advercio_seo_migration` and `advercio_seo_links` tables.
- Uninstall handles multisite networks per site and removes all `advercio_seo_*` options and transients when the site opted in.
- CI: syntax matrix, PHPCS/WPCS, PHPCompatibility, PHPStan, unit + WordPress integration tests (SQLite, MySQL 8.0, MariaDB 10.6), security checks, ZIP packaging; manual release workflow.

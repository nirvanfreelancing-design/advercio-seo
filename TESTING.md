# Testing

| Layer | Command | Environment |
|---|---|---|
| PHP syntax | `composer lint` | Any PHP 7.4–8.3 |
| Coding standards & PHP 7.4+ compatibility | `vendor/bin/phpcs` | WPCS 3 (WordPress-Extra, WordPress-Docs, PHPCompatibilityWP) |
| Static analysis | `vendor/bin/phpstan analyse -c phpstan.neon.dist` | CI only (installed in the workflow) |
| Unit tests | `vendor/bin/phpunit --testsuite unit` | No WordPress needed |
| Integration tests | `ADVERCIO_WP_DIR=… vendor/bin/phpunit --testsuite integration` | Real WordPress on SQLite, MySQL or MariaDB |
| Compatibility with real Yoast SEO / Rank Math | `bin/install-compat-plugins.sh <wp-dir> wordpress-seo` then `vendor/bin/phpunit -c phpunit-compat.xml.dist` | CI job `compat` (MySQL 8.0); tests skip when the plugin isn't active |
| Theme matrix | `bin/install-compat-theme.sh <wp-dir> <theme-slug>` then `vendor/bin/phpunit -c phpunit-compat.xml.dist --filter ThemesTest` | CI job `themes`: Twenty Twenty-Five, Twenty Twenty-One, Astra, GeneratePress, Kadence, OceanWP, Hello Elementor, ColorMag, Newsup on the latest WordPress (SQLite). Renders whole pages with the theme's templates and checks there is exactly one title, description, canonical and JSON-LD block, with Advercio SEO's values, and no PHP notices from the plugin |
| Package | `bin/build.sh` | Checks version consistency, lints the package, verifies the ZIP |

## Integration environment

`bin/setup-wp-tests.sh <dir> [wp-version]` clones WordPress core and the official SQLite Database Integration (pinned `v2.2.15`), links this plugin, installs a site at `http://example.org` with `/%postname%/` permalinks, and activates the plugin. MySQL isn't required. To use MySQL or MariaDB instead, set `DB_ENGINE=mysql` with `DB_NAME`, `DB_USER`, `DB_PASSWORD` and `DB_HOST` (the script drops existing `wp_` tables in that database). CI runs SQLite (WP 6.2/PHP 7.4, WP 6.7.1/PHP 8.2), MySQL 8.0 (WP 6.7.1/PHP 8.1) and MariaDB 10.6 (WP 6.2/PHP 7.4).

## Manual / browser checks

To check a running site, serve the integration install with PHP's built-in server. The URL inspector makes loopback requests, so start the server with `PHP_CLI_SERVER_WORKERS=4`. Use Playwright to log in and visit every admin screen. See DEVELOPMENT_STATUS.md for the most recent results.

Site Kit is tested against a fake Site Kit in `tests/integration/SiteKitTest.php`: real WordPress REST routes under `google-site-kit/v1` with Site Kit 1.194.0's request and response shapes, called through `rest_do_request()` like the real plugin. It covers missing and inactive plugin, setup incomplete, connected (live totals, rows, Organic Search filter, per-user cache and refresh), disconnected services reported separately, permissions per user (no access, then shared with a role), unavailable data (empty rows, Site Kit errors not cached, `keyEvents` rejected), routes missing, the editor Search tab REST route, and an Integrations screen with no OAuth credential fields. State evaluation and response parsing have unit tests in `tests/unit/SiteKitTest.php`. CSV parsing and validation are unit-tested in `tests/unit/CsvImportTest.php`, and dataset storage, duplicates, replace/remove and Search Console/GA4 separation in `tests/integration/ImportTest.php`.

The disabled direct OAuth module is tested against a fake Google (`pre_http_request`) in `tests/integration/SearchConsoleTest.php`: token exchange with PKCE, user-bound single-use state, encrypted storage, refresh, `invalid_grant` → re-authorise, 429 backoff, idempotent re-sync, backfill and disconnect with revocation. `tests/integration/Ga4Test.php` covers GA4 the same way: separate grants on one client and callback, scope check, legacy removal revoking both, Organic Search filter, sync, reports, quota backoff and revocation.

The availability monitor is tested against a fake site in `tests/integration/AvailabilityTest.php`: healthy run, retry on 5xx, two-strike reporting and resolution with history, re-opening, robots.txt rules, invalid and removed sitemaps, important-URL rotation and the request cap, foreign URLs ignored, loopback failure, the on/off setting, manual status changes with the acting user, and the duplicate-description and canonical audit checks. Robots.txt and sitemap parsing (including external entities) have unit tests in `tests/unit/AvailabilityTest.php`.

Internal linking, the planner and AI are covered by `tests/unit/IntelligenceTest.php` (Linker safety rules, intent, entities, clusters), `tests/integration/GrowthTest.php` (target resolution, orphans, opportunities, insertion with revision and permission checks, tasks and assignment rules, recommendations) and `tests/unit/AiTest.php` / `tests/integration/AiTest.php` (request body, error and refusal handling, consent bound to provider, limits, permissions, no content in logs) with a fake Anthropic API via `pre_http_request`.

Accessibility: run axe-core (WCAG 2 A/AA tags) with Playwright against every admin screen of the integration site. Performance: seed a separate install with 20,000 posts and time the link index, reports, clusters and sitemaps (results in DEVELOPMENT_STATUS.md).

## Not yet covered

- Site Kit against a real Site Kit install connected to real Google accounts. The fake reproduces Site Kit 1.194.0's routes from its source, but has to be checked on a real site by the owner.
- Third-party themes are covered by the `themes` CI job only (the session network can't download them); locally the bundled default themes can be checked. Real Yoast and Rank Math installs are covered by the `compat` CI job (migration and detection), not by local runs.
- Advercio's own products (theme, Visual Builder, Story Studio, VSK News Core) aren't available to test against; their integration contract is tested with fakes in `tests/integration/ThemeCompatTest.php`.
- The AI Assistant with a real API key.
- Multisite is verified by a manual script (network activation creates tables on every site, sites created later get them on first load, uninstall removes data only on sites that opted in), not by an automated test.
- Accessibility audit with assistive technology.

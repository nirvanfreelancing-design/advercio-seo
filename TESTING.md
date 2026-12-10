# Testing

| Layer | Command | Environment |
|---|---|---|
| PHP syntax | `composer lint` | Any PHP 7.4–8.3 |
| Coding standards & PHP 7.4+ compatibility | `vendor/bin/phpcs` | WPCS 3 (WordPress-Extra, WordPress-Docs, PHPCompatibilityWP) |
| Static analysis | `vendor/bin/phpstan analyse -c phpstan.neon.dist` | CI only (installed in the workflow) |
| Unit tests | `vendor/bin/phpunit --testsuite unit` | No WordPress needed |
| Integration tests | `ADVERCIO_WP_DIR=… vendor/bin/phpunit --testsuite integration` | Real WordPress on SQLite, MySQL or MariaDB |
| Package | `bin/build.sh` | Checks version consistency, lints the package, verifies the ZIP |

## Integration environment

`bin/setup-wp-tests.sh <dir> [wp-version]` clones WordPress core and the official SQLite Database Integration (pinned `v2.2.15`), links this plugin, installs a site at `http://example.org` with `/%postname%/` permalinks, and activates the plugin. MySQL isn't required. To use MySQL or MariaDB instead, set `DB_ENGINE=mysql` with `DB_NAME`, `DB_USER`, `DB_PASSWORD` and `DB_HOST` (the script drops existing `wp_` tables in that database). CI runs SQLite (WP 6.2/PHP 7.4, WP 6.7.1/PHP 8.2), MySQL 8.0 (WP 6.7.1/PHP 8.1) and MariaDB 10.6 (WP 6.2/PHP 7.4).

## Manual / browser checks

To check a running site, serve the integration install with PHP's built-in server. The URL inspector makes loopback requests, so start the server with `PHP_CLI_SERVER_WORKERS=4`. Use Playwright to log in and visit every admin screen. See DEVELOPMENT_STATUS.md for the most recent results.

Search Console is tested against a fake Google (`pre_http_request`) in `tests/integration/SearchConsoleTest.php`: token exchange with PKCE, user-bound single-use state, encrypted storage, refresh, `invalid_grant` → re-authorise, 429 backoff, idempotent re-sync, backfill and disconnect with revocation. `tests/integration/Ga4Test.php` covers GA4 the same way: separate grants on one client and callback, scope check, client change disconnecting both, Organic Search filter, sync, reports, quota backoff and revocation.

The availability monitor is tested against a fake site in `tests/integration/AvailabilityTest.php`: healthy run, retry on 5xx, two-strike reporting and resolution with history, re-opening, robots.txt rules, invalid and removed sitemaps, important-URL rotation and the request cap, foreign URLs ignored, loopback failure, the on/off setting, manual status changes with the acting user, and the duplicate-description and canonical audit checks. Robots.txt and sitemap parsing (including external entities) have unit tests in `tests/unit/AvailabilityTest.php`.

## Not yet covered

- Search Console and GA4 against the real Google APIs: needs an OAuth client and a verified property, so it has to be checked on a real site by the owner.
- Theme compatibility against third-party themes, and conflict testing with real Yoast and Rank Math installs. Detection is tested through the `advercio_seo_conflicting_plugins` filter.
- Multisite is verified by a manual script (network activation creates tables on every site, sites created later get them on first load, uninstall removes data only on sites that opted in), not by an automated test.
- Accessibility audit with assistive technology.

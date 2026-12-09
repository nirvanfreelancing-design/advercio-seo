# Testing

| Layer | Command | Environment |
|---|---|---|
| PHP syntax | `composer lint` | Any PHP 7.4–8.3 |
| Coding standards & PHP 7.4+ compatibility | `vendor/bin/phpcs` | WPCS 3 (WordPress-Extra, WordPress-Docs, PHPCompatibilityWP) |
| Static analysis | `vendor/bin/phpstan analyse -c phpstan.neon.dist` | CI only (installed in the workflow) |
| Unit tests | `vendor/bin/phpunit --testsuite unit` | No WordPress needed |
| Integration tests | `ADVERCIO_WP_DIR=… vendor/bin/phpunit --testsuite integration` | Real WordPress + SQLite drop-in |
| Package | `bin/build.sh` | Checks version consistency, lints the package, verifies the ZIP |

## Integration environment

`bin/setup-wp-tests.sh <dir> [wp-version]` clones WordPress core and the official SQLite Database Integration (pinned `v2.2.15`), links this plugin, installs a site at `http://example.org` with `/%postname%/` permalinks, and activates the plugin. MySQL isn't required. CI runs WordPress 6.2 on PHP 7.4 and WordPress 6.7.1 on PHP 8.2.

## Manual / browser checks

To check a running site, serve the integration install with PHP's built-in server. The URL inspector makes loopback requests, so start the server with `PHP_CLI_SERVER_WORKERS=4`. Use Playwright to log in and visit every admin screen. See DEVELOPMENT_STATUS.md for the most recent results.

## Not yet covered

- MySQL/MariaDB-specific behaviour (CI uses SQLite). Run a MySQL matrix before 1.0.
- Theme compatibility against third-party themes, and conflict testing with real Yoast and Rank Math installs. Detection is tested through the `advercio_seo_conflicting_plugins` filter.
- Multisite network activation. The code path exists but is untested.
- Accessibility audit with assistive technology.

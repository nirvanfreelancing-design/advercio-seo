# Development Status

_Last updated: 2026-12-11_

| Item | Value |
|---|---|
| Current version | `0.5.0`, prepared on `develop`, not released yet (plugin header, `ADVERCIO_SEO_VERSION`, readme Stable tag, CHANGELOG, POT) |
| DB version | `7` (unchanged in 0.5.0 and 0.5.1); `7` in v0.4.0 (links `target_id`, `tasks` table); `6` in v0.3.0, `5` in v0.2.0 |
| Release process | Release PR `develop` → `main` (needs the required CI checks), then the Release workflow on `main`, both only with the owner's approval |
| Current branch | `develop` (GitHub updater merged in #19; 0.5.1 release prep in its own PR) |
| Latest feature commit | see `git log` (migration, bulk editor, link checker, release hardening) |
| Current phase | Phases 1–4 and 6–9 ✅ (Phase 9's Advercio integration contract is untested against the real Advercio products). Phase 5 done except licensed keyword data; 10 done except items that need outside people (see DEVELOPMENT_PLAN.md). |
| Latest release | **v0.4.0**, published 2026-12-10 14:32 UTC from `main` at `a74e95b` by the Release workflow (run 48568875574), after release PR #14. Earlier: **v0.3.0** at `6aac12e`, **v0.2.0** at `d4a938c`, **v0.1.0** at `6e2fea2`. The assets of all four (`advercio-seo.zip`, `advercio-seo.zip.sha256`) were downloaded and checked: checksums match, versions match, no development files. v0.4.0 ZIP SHA-256 starts `b281d1a3d26df61d`. |

## GitHub repository status

- Remote: `https://github.com/nirvanfreelancing-design/advercio-seo`.
- Branches: `main` (default branch) and `develop`. Feature work arrives in `develop` through pull requests from `claude/*` branches.
- `main` is protected by the "Protect main" ruleset: no deletion or force-push, changes only through pull requests, and seven required CI checks (unit tests on PHP 7.4 and 8.3, standards and static analysis, SQLite and MySQL integration, security checks, package).
- Tags and GitHub releases: `v0.1.0` (`6e2fea2`), `v0.2.0` (`d4a938c`), `v0.3.0` (`6aac12e`), `v0.4.0` (`a74e95b`).
- Dependabot PRs #1–#5 are merged or closed; their updates are in `develop`.
- **Still the owner's to decide in GitHub settings:** required reviewers on the `production` environment (this session can't read environment settings) and whether the repository should be private (it is public).
- Actions use version tags, not commit SHAs; Dependabot now proposes updates.

## Completed

- Foundation: kernel and modules, settings schema, capabilities and SEO Manager role, installer (4 tables), logger, cron with locks, conflict detection.
- Core SEO: titles, descriptions, canonical, robots, Open Graph, Twitter cards, breadcrumbs, robots.txt.
- Schema graph, validator and URL inspector.
- Sitemaps: index, post types, taxonomies, images, Google News. Core sitemap replaced and redirected.
- Hindi-aware content analysis and live editor integration.
- Newsroom: checklist, history, duplicates, corrections, freshness.
- Redirect manager, 404 monitor, technical audit and issue lifecycle.
- 19 admin screens (real data or honest "not connected/planned" states), meta box, term fields.
- CI, packaging (`bin/build.sh`), release workflow, documentation set.
- Migration from Yoast SEO and Rank Math: dry run, JSON backup, batched journalled import, verification, rollback that keeps later edits; WP-CLI commands.
- Bulk metadata editor with per-post permission checks.
- Outgoing link index and opt-in broken-link checker.
- Technical monitoring (unreleased): availability monitor for robots.txt, sitemaps, the homepage and important URLs; duplicate-description and canonical audit checks; issue resolution history.
- Search Console and GA4 (unreleased): shared OAuth client, separate encrypted grants with PKCE, quota-aware sync, Search Performance dashboard (GA4 in its own section), Overview figures, editor Search tab.
- Google data without Google Cloud setup (unreleased): the OAuth client ID/secret UI is removed. Live Search Console and GA4 data come through Google Site Kit (its own permission-checked REST routes, run as the signed-in user; Site Kit documents no data API for other plugins, so this is labelled and fails safe to "unavailable"). Separate status per service. CSV import of Search Console performance, GA4 landing-page and GA4 Organic Search reports with validation, preview, duplicate detection, replace and remove. The direct OAuth code stays behind `ADVERCIO_SEO_DIRECT_OAUTH` until an Advercio-managed app is production-ready.
- Phases 4, 5 and 8 (unreleased): author profile fields; video sitemap and VideoObject; internal-link graph with orphans, opportunities and approved one-click insertion; content planner with tasks, calendar, recommendations and topic clusters; search intent, entities and key phrases; AI Assistant with consent, encrypted key and limits.
- Phase 9 (unreleased): theme compatibility card and live duplicate-tag check, `page_duplicate_tags` monitoring, integration contract for Advercio products (`advercio_seo_output_active()`, `advercio_seo_get_post_seo()`, `post-seo` REST route, `advercio-seo` theme support, `advercio_seo_integrations`), theme matrix CI job.
- MySQL 8.0 and MariaDB 10.6 CI jobs; multisite activation/uninstall verified; translation template; Dependabot for Actions and Composer; readme.txt with FAQ and privacy notes.

## Tests executed (Site Kit / CSV import round, Linux, PHP 8.3)

| Test | Result |
|---|---|
| PHP lint (all files), JS syntax | ✅ pass |
| PHPCS (WordPress-Extra, Docs, PHPCompatibilityWP 7.4+) | ✅ 0 errors, 0 warnings |
| PHPStan level 5 (PHPStan 2.4 with phpstan-wordpress 2.0.5) | ✅ no errors |
| PHPUnit unit suite | ✅ 89 tests, 348 assertions |
| PHPUnit integration suite on WordPress 6.7.1 + SQLite (includes Site Kit missing / inactive / disconnected / no-access / reauth / connected / unavailable-data states against fake Site Kit routes, and the import flow) | ✅ 65 tests, 427 assertions |
| Browser (Playwright/Chromium): Integrations with Site Kit missing (install guidance, no client ID/secret fields); GSC CSV upload → preview → import; duplicate file warning; GA4 landing CSV import; import history; Performance and Overview with imported data; Integrations, Performance and editor Search tab with a simulated connected Site Kit; no PHP notices | ✅ |
| PHP 7.4 / WordPress 6.2, MySQL 8.0, MariaDB in CI | ⏳ see the PR's GitHub Actions run |

Bugs found in this round: the CSV number parser read `0.666` as a thousands-grouped number (fixed: dot grouping only when unambiguous).

## Tests executed (phases 4, 5, 8 round, Linux, PHP 8.3)

| Test | Result |
|---|---|
| PHPCS | ✅ 0 errors, 0 warnings |
| PHPUnit unit suite | ✅ 107 tests, 426 assertions |
| PHPUnit integration suite (WordPress + SQLite; AI with fake HTTP, link insertion, planner permissions, video sitemap, author schema) | ✅ 84 tests, 567 assertions |
| Compatibility suite with real Yoast SEO / Rank Math | ⏳ CI job `compat` (the session network can't download plugins) |
| axe-core WCAG 2 A/AA on every admin screen, the editor and the profile | ✅ 0 violations after fixing muted-text contrast and four unlabelled inputs |
| 20,000 posts on SQLite | full link index 112 s (hourly job does 1,000 posts in under a second, 32 MB); internal-link reports 19–137 ms; clusters 203 ms; recommendations 61 ms; video sitemap 35 ms |
| PHPStan, PHP 7.4 / WP 6.2, MySQL, MariaDB | ⏳ CI |

## Tests executed (Phase 9 round, Linux, PHP 8.3)

| Test | Result |
|---|---|
| PHPCS | ✅ 0 errors, 0 warnings |
| PHPUnit unit suite | ✅ 108 tests |
| PHPUnit integration suite (WordPress 6.7.1 + SQLite; theme support, live theme check with fake HTTP, integration registry, post SEO API and REST permissions, duplicate-tag monitoring) | ✅ 90 tests |
| Theme matrix (`ThemesTest`, whole pages rendered in a separate process) with bundled Twenty Twenty-Five, -Four, -Three, Twenty Twenty-One, Twenty Twenty, Twenty Seventeen | ✅ 5 tests each |
| CI (PR #16): PHPStan, PHP 7.4 / WP 6.2, MySQL 8.0, MariaDB 10.6, compat (Yoast, Rank Math), theme matrix with Astra 4.14.4, GeneratePress, Kadence, OceanWP, Hello Elementor, ColorMag, Newsup, Twenty Twenty-Five, Twenty Twenty-One on the latest WordPress | ✅ all green |

Finding: Twenty Ten (not in the matrix) hard-codes its title through `wp_title()`, so Advercio titles can't apply; the Theme compatibility card now says so for such themes.

## Known issues / limitations

- Migration is tested with seeded Yoast/Rank Math meta, options and tables in their documented formats, not with the real plugins installed. Yoast Premium redirects are read from `wpseo-premium-redirects-base`; Rank Math redirects from `{prefix}rank_math_redirections`.
- Template variables without an Advercio equivalent (for example `%%primary_category%%`, custom fields) are removed during migration and counted in the preview.
- Not yet tested: themes beyond the nine in the CI matrix, the real Advercio theme and products, very large sites (100k+ posts) for migration and link indexing speed.
- The meta box is a classic meta box (works in the block editor); a native block-editor sidebar panel is a later enhancement.
- Site Kit is tested against simulated Site Kit REST routes (shapes taken from Site Kit 1.194.0 source), not a real Site Kit install connected to Google. Those routes are internal to Site Kit and could change in a future Site Kit release; the plugin then shows "unavailable" and the CSV import still works.
- Non-admin users who see Site Kit's shared dashboard get data but no property ID (Site Kit hides it from them).
- Site Kit data is fetched per user on page view (cached for an hour); there is no background sync because WP-Cron has no signed-in user.
- The AI Assistant is tested against a fake Anthropic API, not with a real key. Keyword volume/difficulty providers aren't implemented; the screen says so.
- Internal links in menus, widgets and theme templates aren't indexed (only post content). Orphans are listed only after the first full index.
- Clusters and recommendations are rule-based and use the 2,000 newest items.

## Remaining tasks

See DEVELOPMENT_PLAN.md → "Next tasks".

## Exact next action

Owner: approve the 0.5.1 release (release PR `develop` → `main`, then the Release workflow with version `0.5.1`), and install 0.5.1 by hand once on each site; later versions arrive through Dashboard → Updates. Then install it on a staging site and check the upgrade from the version it ran before, and run **Integrations → Check theme output** with the site's real theme. Then add an AI API key on that site, test Site Kit connected to Search Console and GA4, and check the availability monitor (some hosts block loopback requests). After that, the items in DEVELOPMENT_PLAN.md → "Next tasks".

# Development Status

_Last updated: 2026-12-10_

| Item | Value |
|---|---|
| Current version | `0.3.0` (Site Kit and CSV import; released from `main`) |
| DB version | `6` (adds the CSV import tables; `5` in v0.2.0) |
| Release | v0.3.0 via release PR develop → main, approved by the owner on 2026-12-10 |
| Current branch | `claude/project-thread-65xwtn` (Site Kit integration, PR into `develop`) |
| Latest feature commit | see `git log` (migration, bulk editor, link checker, release hardening) |
| Current phase | Phases 1–3, 6 and 7 ✅ (6 and 7 unreleased, in the PR into `develop`). Phases 4, 5, 8, 9 and 10 partial (see DEVELOPMENT_PLAN.md). |
| Latest release | **v0.1.0**, published 2026-12-10 from `main` at `6e2fea2` by the Release workflow (run 48486494627). Assets: `advercio-seo.zip` (SHA-256 `11b6ad1f…dbcf`, verified after download) and `advercio-seo.zip.sha256`. |

## GitHub repository status

- Remote: `https://github.com/nirvanfreelancing-design/advercio-seo`.
- Branches: `main` and `develop` created on 2026-12-10 at `6e2fea2` (owner approved). `claude/confident-heisenberg-vdbvc7` is the cloud session branch.
- Tag `v0.1.0` and the GitHub release point at `6e2fea2`.
- **Still the owner's to do in GitHub settings** (this session can't change repository settings): set `main` as the default branch (it is still `claude/confident-heisenberg-vdbvc7`), protect `main`, add required reviewers to the `production` environment, and make the repository private if wanted (it is public).
- Five Dependabot PRs are open against the old default branch. Retarget or close them once `main` is the default.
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

## Known issues / limitations

- Migration is tested with seeded Yoast/Rank Math meta, options and tables in their documented formats, not with the real plugins installed. Yoast Premium redirects are read from `wpseo-premium-redirects-base`; Rank Math redirects from `{prefix}rank_math_redirections`.
- Template variables without an Advercio equivalent (for example `%%primary_category%%`, custom fields) are removed during migration and counted in the preview.
- Not yet tested: third-party theme matrix, real Yoast/Rank Math coexistence, very large sites (100k+ posts) for migration and link indexing speed.
- The meta box is a classic meta box (works in the block editor); a native block-editor sidebar panel is a later enhancement.
- Site Kit is tested against simulated Site Kit REST routes (shapes taken from Site Kit 1.194.0 source), not a real Site Kit install connected to Google. Those routes are internal to Site Kit and could change in a future Site Kit release; the plugin then shows "unavailable" and the CSV import still works.
- Non-admin users who see Site Kit's shared dashboard get data but no property ID (Site Kit hides it from them).
- Site Kit data is fetched per user on page view (cached for an hour); there is no background sync because WP-Cron has no signed-in user.
- AI and keyword providers aren't implemented. Their screens say so explicitly.

## Remaining tasks

See DEVELOPMENT_PLAN.md → "Next tasks".

## Exact next action

Owner: review the Site Kit / CSV import PR into `develop`. Then test it on a real site with Site Kit connected to Search Console and GA4, and with real CSV exports from both tools.

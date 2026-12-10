# Development Status

_Last updated: 2026-12-10_

| Item | Value |
|---|---|
| Current version | `0.2.0`, prepared and not released (plugin header, `ADVERCIO_SEO_VERSION`, readme Stable tag, CHANGELOG) |
| DB version | `5` (`2` in v0.1.0) |
| Current branch | `claude/confident-heisenberg-vdbvc7` (the cloud session branch; see "GitHub repository status") |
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
- MySQL 8.0 and MariaDB 10.6 CI jobs; multisite activation/uninstall verified; translation template; Dependabot for Actions and Composer; readme.txt with FAQ and privacy notes.

## Tests executed (this session, Linux, PHP 8.3)

| Test | Result |
|---|---|
| PHP lint (all files), JS syntax | ✅ pass |
| PHPCS (WordPress-Extra, Docs, PHPCompatibilityWP 7.4+) | ✅ 0 errors, 0 warnings |
| PHPStan level 5 (PHPStan 2.4 with phpstan-wordpress 2.0.5, as in CI) | ✅ no errors |
| PHPUnit unit suite | ✅ 64 tests, 217 assertions |
| PHPUnit integration suite on WordPress 6.7.1 + SQLite | ✅ 49 tests, 314 assertions |
| PHPUnit integration suite on WordPress 6.7.1 + MariaDB 10.11 (local) | ✅ 49 tests, 314 assertions |
| Multisite (MariaDB, manual script): network activation creates all 6 tables on every site, a site created later gets them on first load, uninstall drops data only on the site that opted in and keeps the other site's data | ✅ |
| WP-CLI 3.0.1: `migrate --dry-run`, `migrate --yes`, `rollback`, `backup`, `audit`, `flush-sitemaps` | ✅ |
| Browser (Playwright/Chromium): all 19 screens with no PHP notices; migration dry run → start → verification → rollback; backup download; bulk edit with Hindi text saved; link re-index, enabling checks, batch check, broken-link list | ✅ |
| Browser: Integrations (Google account, Search Console and GA4 cards), Search Performance (all ranges, both sections, chart tooltips), Overview card and editor Search tab with seeded Search Console and GA4 data | ✅ |
| Browser: Technical SEO availability card with real loopback requests (robots.txt, sitemap index and children, homepage, a missing important URL reported on the second run, a foreign URL skipped), finding history, Automation Center job list | ✅ |
| Package build (version consistency, ZIP contents) | ✅ |
| Earlier session: live HTTP checks of sitemaps, robots.txt, redirects, 404 logging, head tags and JSON-LD | ✅ (unchanged code paths) |
| PHP 7.4 / WordPress 6.2, MySQL 8.0 in CI | ⏳ see the latest GitHub Actions run |

Bugs found by these tests in this round: phpcbf rewrote `%sep%`/`%sitename%` placeholders in new help text again (fixed by passing variables through `sprintf`); WP-CLI rejected `--yes` until it was declared in the command docs; translator comments missing on three strings.

## Known issues / limitations

- Migration is tested with seeded Yoast/Rank Math meta, options and tables in their documented formats, not with the real plugins installed. Yoast Premium redirects are read from `wpseo-premium-redirects-base`; Rank Math redirects from `{prefix}rank_math_redirections`.
- Template variables without an Advercio equivalent (for example `%%primary_category%%`, custom fields) are removed during migration and counted in the preview.
- Not yet tested: third-party theme matrix, real Yoast/Rank Math coexistence, very large sites (100k+ posts) for migration and link indexing speed.
- The meta box is a classic meta box (works in the block editor); a native block-editor sidebar panel is a later enhancement.
- Search Console and GA4 are tested against simulated Google APIs only. They have not been run against real Google yet.
- AI and keyword providers aren't implemented. Their screens say so explicitly.

## Remaining tasks

See DEVELOPMENT_PLAN.md → "Next tasks".

## Exact next action

Owner: review the pull request into `develop` (Phases 6 and 7, version 0.2.0). After it is merged, and only with the owner's approval: merge `develop` into `main`, tag `v0.2.0` and run the Release workflow. Before or after release, test Search Console and GA4 on a real site with a Google OAuth client, and check the availability monitor on a real host (some hosts block loopback requests; the monitor then shows one warning).

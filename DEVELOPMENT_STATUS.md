# Development Status

_Last updated: 2026-12-09_

| Item | Value |
|---|---|
| Current version | `0.1.0` (plugin header, `ADVERCIO_SEO_VERSION`, readme Stable tag, CHANGELOG) |
| DB version | `2` |
| Current branch | `claude/confident-heisenberg-vdbvc7` (the cloud session branch; see "GitHub repository status") |
| Latest feature commit | see `git log` (migration, bulk editor, link checker, release hardening) |
| Current phase | Phases 1–3 ✅. Phases 4, 5, 7, 8, 9 and 10 partial; Phase 6 not started (see DEVELOPMENT_PLAN.md). |
| Release readiness | 0.1.0 is release-ready as a code package (all checks below pass). Publishing needs the owner's go-ahead: create `main`, merge, then run the release workflow. |

## GitHub repository status

- Remote: `https://github.com/nirvanfreelancing-design/advercio-seo`, push verified.
- **Visibility is currently PUBLIC.** The project brief asks for private. Changing it needs the owner's decision (Settings → General → Danger Zone → Change visibility).
- The repository was empty, so the first pushed branch (`claude/confident-heisenberg-vdbvc7`) became the default branch. `main` and `develop` have **not** been created yet; they need owner approval. Suggested setup: create `develop` and `main` from this branch, set `main` as the default, and protect `main`.
- CI workflow: `.github/workflows/ci.yml` runs on push to develop/main/release/feature/fix/claude branches and on PRs. Release workflow: manual, `main` only, `production` environment.
- Actions use version tags (`@v4`, `@v2`). Pinning to verified commit SHAs is still to do; this session couldn't verify upstream SHAs.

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
- MySQL 8.0 and MariaDB 10.6 CI jobs; multisite activation/uninstall verified; translation template; Dependabot for Actions and Composer; readme.txt with FAQ and privacy notes.

## Tests executed (this session, Linux, PHP 8.3)

| Test | Result |
|---|---|
| PHP lint (all files), JS syntax | ✅ pass |
| PHPCS (WordPress-Extra, Docs, PHPCompatibilityWP 7.4+) | ✅ 0 errors, 0 warnings |
| PHPStan level 5 | ✅ no errors |
| PHPUnit unit suite | ✅ 44 tests, 131 assertions |
| PHPUnit integration suite on WordPress 6.7.1 + SQLite | ✅ 33 tests, 161 assertions |
| PHPUnit integration suite on WordPress 6.7.1 + MariaDB 10.11 (local) | ✅ 33 tests, 161 assertions |
| Multisite (MariaDB, manual script): network activation creates all 6 tables on every site, a site created later gets them on first load, uninstall drops data only on the site that opted in and keeps the other site's data | ✅ |
| WP-CLI 3.0.1: `migrate --dry-run`, `migrate --yes`, `rollback`, `backup`, `audit`, `flush-sitemaps` | ✅ |
| Browser (Playwright/Chromium): all 19 screens with no PHP notices; migration dry run → start → verification → rollback; backup download; bulk edit with Hindi text saved; link re-index, enabling checks, batch check, broken-link list | ✅ |
| Package build (version consistency, ZIP contents) | ✅ |
| Earlier session: live HTTP checks of sitemaps, robots.txt, redirects, 404 logging, head tags and JSON-LD | ✅ (unchanged code paths) |
| PHP 7.4 / WordPress 6.2, MySQL 8.0 in CI | ⏳ see the latest GitHub Actions run |

Bugs found by these tests in this round: phpcbf rewrote `%sep%`/`%sitename%` placeholders in new help text again (fixed by passing variables through `sprintf`); WP-CLI rejected `--yes` until it was declared in the command docs; translator comments missing on three strings.

## Known issues / limitations

- Migration is tested with seeded Yoast/Rank Math meta, options and tables in their documented formats, not with the real plugins installed. Yoast Premium redirects are read from `wpseo-premium-redirects-base`; Rank Math redirects from `{prefix}rank_math_redirections`.
- Template variables without an Advercio equivalent (for example `%%primary_category%%`, custom fields) are removed during migration and counted in the preview.
- Not yet tested: third-party theme matrix, real Yoast/Rank Math coexistence, very large sites (100k+ posts) for migration and link indexing speed.
- The meta box is a classic meta box (works in the block editor); a native block-editor sidebar panel is a later enhancement.
- Search Console, GA4, AI and keyword providers aren't implemented. Their screens say so explicitly.

## Remaining tasks

See DEVELOPMENT_PLAN.md → "Next tasks".

## Exact next action

Owner decisions first (see "GitHub repository status"): make the repository private if wanted, approve creating `develop` and `main`, then merge and run the release workflow for `v0.1.0`. Development then continues with Phase 6 (Search Console OAuth), per DEVELOPMENT_PLAN.md → "Next tasks".

# Development Status

_Last updated: 2026-12-09_

| Item | Value |
|---|---|
| Current version | `0.1.0` (plugin header, `ADVERCIO_SEO_VERSION`, readme Stable tag, CHANGELOG) |
| DB version | `1` |
| Current branch | `claude/confident-heisenberg-vdbvc7` (the cloud session branch; see "GitHub repository status") |
| Latest feature commit | `e2cb2eb` feat: initialize Advercio SEO foundation and core SEO engine (0.1.0) |
| Current phase | Phase 1 ✅, Phase 2 ✅. Phases 3, 4, 7 and 8 partially done (see DEVELOPMENT_PLAN.md). |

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

## Tests executed (this session, Linux, PHP 8.3)

| Test | Result |
|---|---|
| PHP lint (all files) | ✅ pass |
| PHPCS (WordPress-Extra, Docs, PHPCompatibilityWP 7.4+) | ✅ 0 errors, 0 warnings |
| Security sniffs and dangerous-function grep, `composer audit` | ✅ pass, no advisories |
| PHPUnit unit suite | ✅ 35 tests, 103 assertions |
| PHPUnit integration suite: real WordPress 6.7.1 + SQLite | ✅ 25 tests, 105 assertions |
| HTTP checks on a live server (`php -S`): sitemap index, post sitemap with images, news sitemap, robots.txt, 301 redirect, `/wp-sitemap.xml` 301, 404 logging, head tags and JSON-LD on a Hindi post | ✅ |
| Browser (Playwright/Chromium): login, all 19 admin screens with no PHP notices, audit run, URL inspector, settings save, block-editor meta box with live Hindi analysis | ✅ |
| Package build: version consistency, ZIP integrity, no dev files | ✅ |
| PHPStan | ⏳ CI only (download blocked in this sandbox) |
| PHP 7.4 / WordPress 6.2 runtime | ⏳ CI only |
| GitHub Actions | See the latest run on the branch |

Bugs found and fixed by these tests: sitemap cache not invalidated within the same second; relative image URLs in the image sitemap; `/wp-sitemap.xml` returning 404; paragraphs merged in auto descriptions; textdomain loaded too early (WP 6.7 notice); placeholder corruption in help text; block-editor snippet preview missing the post title.

## Known issues / limitations

- Integration tests run on SQLite. MySQL/MariaDB still needs to be tested (Phase 10).
- Not yet tested: multisite network activation, third-party theme matrix, real Yoast/Rank Math coexistence.
- The meta box is a classic meta box (works in the block editor); a native block-editor sidebar panel is a later enhancement.
- Search Console, GA4, AI and keyword providers aren't implemented. Their screens say so explicitly.

## Remaining tasks

See DEVELOPMENT_PLAN.md → "Next tasks".

## Exact next action

Start **Phase 9 migration**: add `src/Migration/` with a `Source` interface plus `YoastSource` and `RankMathSource`, field mapping to `_advercio_seo_*`, a dry-run preview screen under Settings, a JSON backup export, batched migration via an admin-post handler, verification counts and rollback from the backup. Then add integration tests that seed Yoast/Rank Math meta.

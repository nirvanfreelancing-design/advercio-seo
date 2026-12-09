# Changelog

All notable changes follow [Keep a Changelog](https://keepachangelog.com/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] - 2026-12-09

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

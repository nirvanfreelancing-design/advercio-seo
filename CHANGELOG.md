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
- CI: syntax matrix, PHPCS/WPCS, PHPCompatibility, PHPStan, unit + WordPress integration tests, security checks, ZIP packaging; manual release workflow.

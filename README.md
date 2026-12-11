# Advercio SEO

SEO intelligence, newsroom growth and technical monitoring platform for WordPress, built for digital news portals, Hindi and regional-language publishers, bloggers, editorial teams and business sites.

**Status:** `0.5.1`. Phases 1–4 and 6–9 complete; Phase 5 complete except licensed keyword data; Phase 10 complete except items that need outside testers. See [DEVELOPMENT_STATUS.md](DEVELOPMENT_STATUS.md).

## Principles

- **No fake metrics.** Every number is labelled *Measured*, *Rule-based*, *User-provided* or *AI-generated*. Modules that need an external data source show a “Not connected” or “Planned” state, never placeholder data.
- **No guarantees.** Advercio SEO never promises rankings, indexing or Google Discover placement.
- **Manual values win.** Defaults never overwrite metadata that an editor set.
- **No duplicate output.** If Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO or Squirrly is active, frontend output pauses automatically. Admin tools keep working.
- **Independent.** There is no dependency on any Advercio theme or plugin, and output survives a theme change.

## What works today (v0.5.1)

| Area | Features |
|---|---|
| Metadata | SEO title templates, meta description (manual or auto excerpt), canonical, index/noindex and follow/nofollow per post and term, Open Graph, Twitter/X cards, `max-image-preview:large` |
| Schema | One connected JSON-LD `@graph`: Organization/Person, WebSite (+SearchAction), WebPage/CollectionPage, ImageObject, BreadcrumbList, author Person, Article / NewsArticle / BlogPosting with eligibility checks. Extensible via `advercio_seo_schema_pieces`. |
| Sitemaps | Sitemap index, post-type and taxonomy sitemaps with image extension, Google News sitemap (48 h window). Excludes noindex, password-protected and canonicalised-away content. Replaces the core sitemap and 301-redirects `/wp-sitemap.xml`. |
| robots.txt | Validated custom rules and sitemap lines. Respects “Discourage search engines”. |
| Breadcrumbs | `advercio_seo_breadcrumbs()` and `[advercio_breadcrumbs]`, accessible markup, BreadcrumbList schema |
| Content analysis | Rule-based and Unicode-aware for Hindi, English and mixed text: grapheme-accurate lengths, danda (।) sentence splitting, keyword placement and density, headings, readability, links, image alt text. Live in the editor via REST. |
| Newsroom | NewsArticle schema, News sitemap, editorial checklist with each item labelled *Google documentation* or *Best practice*, duplicate-headline detection, update history, correction notes, freshness view |
| Redirects | 301/302/307/308/410; exact, prefix and regex matching; query-string modes; chain and loop detection; CSV import/export with formula-injection protection; hit counts; open-redirect protection for regex captures |
| Monitoring | 404 log with aggregated hits and rate limiting; daily technical audit (site and content checks, duplicate titles and descriptions, canonical problems) with severity, suggested fix, open/resolved/ignored lifecycle and resolution history; hourly availability monitor for robots.txt, sitemaps, the homepage and important URLs (retries, two-strike reporting, request cap); live URL inspector with schema validation |
| Migration | Import from **Yoast SEO** and **Rank Math** (post and term fields, template variables, robots, schema type, focus keywords, redirects). Dry-run preview, JSON backup, batched runs with a change journal, verification and rollback that keeps later edits. The other plugin's data is never changed. Also available as `wp advercio-seo migrate`. |
| Bulk editor | Inline editing of SEO title, description, focus keyword and indexing for many posts at once, with per-post permission checks; only changed fields are saved |
| Broken links | Index of links in published content (updated on save), opt-in HTTP checking that is batched, rate-limited per host and backs off from throttling hosts; never edits content |
| Search Console & GA4 | No Google Cloud project or OAuth credentials needed. Live data through **Site Kit by Google**: separate Search Console and GA4 statuses, clicks, impressions, CTR, average position, top pages and queries, plus GA4 Organic Search sessions, engagement and key events. Site Kit's permissions apply. Alternatively, **CSV import** of Search Console and GA4 exports with validation, preview, duplicate detection and import history. Live and imported data are labelled and never mixed. Per-post figures appear in the editor. Setup: [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md). |
| Themes & integrations | Theme compatibility check (title-tag support, SEO tags printed twice on live pages) and duplicate-tag monitoring; tested in CI with nine popular themes. Integration points for Advercio products and builders: `advercio_seo_output_active()`, `advercio_seo_get_post_seo()`, REST `post-seo/{id}`, `advercio-seo` theme support, `advercio_seo_integrations` registry. See [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md). |
| WP-CLI | `wp advercio-seo migrate | rollback | backup | audit | flush-sitemaps` |
| Admin | 19-screen dashboard, Organic Growth Command Center, automation center, activity log, roles (incl. **SEO Manager**), granular capabilities |

Planned work (AI providers, keyword data, internal linking suggestions and more) is listed in [DEVELOPMENT_PLAN.md](DEVELOPMENT_PLAN.md).

## Install

Download `advercio-seo.zip` from the latest CI run's artifacts (or build it with `bin/build.sh`). Then go to **Plugins → Add New → Upload Plugin**.

Requirements: WordPress 6.2+ and PHP 7.4+ (tested on 7.4–8.3).

## Development

```bash
composer install
vendor/bin/phpunit --testsuite unit
vendor/bin/phpcs
bin/setup-wp-tests.sh /tmp/advercio-wp      # real WordPress + SQLite (DB_ENGINE=mysql for MySQL/MariaDB)
ADVERCIO_WP_DIR=/tmp/advercio-wp vendor/bin/phpunit --testsuite integration
bin/build.sh                                 # dist/advercio-seo.zip
```

On Windows, run these commands in Git Bash.

For more, see [ARCHITECTURE.md](ARCHITECTURE.md), [TESTING.md](TESTING.md), [SECURITY.md](SECURITY.md), [docs/API.md](docs/API.md) and [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md).

## License

GPL-2.0-or-later.

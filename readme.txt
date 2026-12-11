=== Advercio SEO ===
Contributors: advercio
Tags: seo, schema, news sitemap, redirects, hindi
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 0.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SEO, newsroom optimization and technical monitoring for publishers, with first-class Hindi support.

== Description ==

Advercio SEO provides:

* Titles, meta descriptions, canonical URLs, index/follow controls, Open Graph and Twitter/X cards.
* One connected JSON-LD schema graph (Organization, WebSite, WebPage, BreadcrumbList, Article / NewsArticle / BlogPosting).
* XML sitemaps with images, and a Google News sitemap.
* A redirect manager (301, 302, 307, 308, 410; exact, prefix and regex) with chain and loop detection and CSV import/export.
* A 404 log, a daily technical audit with resolution history, an hourly availability monitor for robots.txt, sitemaps and important URLs, a URL inspector and a broken-link checker for links in your content.
* Rule-based, Unicode-aware content analysis for Hindi, English and mixed text.
* Newsroom tools: editorial checklist, duplicate headlines, update history and correction notes.
* A bulk metadata editor.
* Migration from Yoast SEO and Rank Math with preview, backup, verification and rollback.
* WP-CLI commands.

Advercio SEO never fabricates metrics. Every figure is labelled as measured, rule-based, user-provided or AI-generated. Features that need external data show a clear "not connected" state. It does not guarantee rankings, indexing or Google Discover placement.

== Installation ==

1. Upload the plugin ZIP in Plugins → Add New → Upload Plugin, then activate it. Later versions then show up in Dashboard → Updates like any other plugin, and you can turn on auto-updates on the Plugins screen.
2. Open Advercio SEO → SEO Settings to set your title format and organization details.
3. Coming from Yoast SEO or Rank Math? Go to Advercio SEO → Settings → Import, backup & migration, run a dry run, download a backup, then migrate. Deactivate the old plugin when you are happy with the result.

While another SEO plugin is active, Advercio SEO pauses its frontend output (titles, meta tags, schema, sitemaps) so nothing is duplicated.

== Frequently Asked Questions ==

= Does the migration change my Yoast or Rank Math data? =

No. It only reads that data. Values already set in Advercio SEO are kept unless you choose to overwrite them, and every run can be rolled back.

= Does Advercio SEO contact external services? =

Only when you turn it on. The broken-link checker is off by default; when enabled it sends HEAD/GET requests to the URLs linked from your published content. The URL inspector requests pages on your own site only. If you connect Google Search Console or GA4, the site talks to Google (oauth2.googleapis.com, www.googleapis.com, analyticsadmin.googleapis.com, analyticsdata.googleapis.com) with your own OAuth client to read that data; nothing is sent to Google about your visitors. No data is sent to Advercio.

The optional AI Assistant is off by default. It only works after a site manager stores an API key and records consent on the AI Assistant screen. Then, when an editor clicks a "Suggest" button, the post title and up to 6,000 characters of its text are sent to the chosen provider (Anthropic, api.anthropic.com, by default) under that provider's terms and privacy policy (https://www.anthropic.com/legal/privacy). Nothing is sent automatically.

Updates: like WordPress itself, the plugin checks for new versions when WordPress checks for plugin updates (about twice a day). It asks GitHub (api.github.com) for the latest Advercio SEO release and downloads the update ZIP from github.com. Only the plugin version and the standard request headers WordPress sends are included. Add `add_filter( 'advercio_seo_github_updates', '__return_false' );` to turn this off.

= Is my data deleted when I uninstall? =

Only if you enable "Delete all Advercio SEO data when the plugin is uninstalled" in Settings. On multisite this choice is per site.

== Privacy ==

Advercio SEO stores 404 request data (URL, referrer, user agent; no IP addresses) for the retention period you choose, and an activity log of administrative actions with secrets redacted. It sets no cookies on the frontend. When Search Console or GA4 is connected it stores Google's aggregated figures (Search Console pages, queries, clicks, impressions, positions; GA4 organic-search sessions, engagement and key events per landing page) for up to 490 days, and encrypted Google authorizations that you can revoke by disconnecting. No visitor-level data is stored. If the AI Assistant is set up, its API key is stored encrypted, and only request counts and token totals are kept (never the content sent). Author profile fields (job title, profile links, areas of expertise) are stored as user meta and published in the author's structured data.

== Changelog ==

= 0.5.1 =
* WordPress now finds new Advercio SEO versions: updates come from the plugin's GitHub releases, so Dashboard → Updates and auto-updates work. Install 0.5.1 by hand once; later versions update through WordPress.

= 0.5.0 =
* Theme compatibility: Integrations shows whether the theme lets Advercio SEO set titles and checks live pages for SEO tags printed twice; the hourly monitor reports duplicates too.
* Integration points for Advercio products and builders: advercio_seo_output_active(), advercio_seo_get_post_seo(), a post-seo REST route, advercio-seo theme support and an integrations registry.
* Tested with nine popular themes (including Astra, GeneratePress, Kadence and OceanWP) on every change.

= 0.4.0 =
* Internal Linking: orphan items, most-linked items, link opportunities with one-click approved insertion, related items.
* Content Growth Planner: tasks with assignment that follows WordPress permissions, calendar, rule-based recommendations, topic clusters.
* Optional AI Assistant (off by default): title, description and focus keyword suggestions with consent, encrypted key and daily limits.
* Video sitemap and VideoObject schema (opt-in), author profile fields in Person schema, search intent and entity hints in the editor.

= 0.3.0 =
* Google Search Console and Google Analytics 4 (organic search) reporting through Site Kit by Google, or from imported CSV exports. No Google Cloud project or OAuth credentials needed.
* The OAuth client ID / secret setup is removed. Sites that used it in 0.2.0 can remove the old connection from Integrations.

= 0.2.0 =
* Google Search Console and Google Analytics 4 (organic search) reporting with your own Google OAuth client.
* Availability monitor for robots.txt, sitemaps, the homepage and important URLs; duplicate-description and canonical audit checks; issue resolution history.

= 0.1.0 =
* Initial release. See CHANGELOG.md for details.

# Integrations

Advercio SEO has **no hard dependencies**. Integrations use only the hooks in [API.md](API.md).

## Advercio products (theme, Visual Builder, Story Studio, VSK News Core)

Advercio SEO doesn't depend on any of these products, and they shouldn't depend on it. The contract below lets them work together when both are installed.

- **Detect** the plugin with `function_exists( 'advercio_seo' )` or the `advercio_seo_loaded` action.
- **Leave SEO tags to it.** While `advercio_seo_output_active()` returns `true`, a theme or builder should not print its own `<title>`, `<meta name="description">`, canonical, Open Graph or JSON-LD. Themes must use `add_theme_support( 'title-tag' )` rather than a hard-coded `<title>`.
- **Declare theme support** so the Integrations screen can say so:

```php
add_theme_support( 'advercio-seo', array(
	'breadcrumbs' => true, // the theme calls advercio_seo_breadcrumbs() itself
	'schema'      => true, // the theme prints no JSON-LD or microdata of its own
) );
```

- **Breadcrumbs:** `advercio_seo_breadcrumbs()` (template tag) or the `[advercio_breadcrumbs]` shortcode.
- **Read the SEO values of a post** (for builder previews, story editors and so on): `advercio_seo_get_post_seo( $post )` in PHP, or `GET /wp-json/advercio-seo/v1/post-seo/{id}` (needs `advercio_seo_edit_meta` and permission to edit the post). Both return the values the post's own page prints: `title`, `description`, `canonical` (empty for noindex posts), `robots` (`index`, `follow`) and `image`. The REST route adds `post_id` and `output_active`.
- **Announce the integration** so site owners can see it under **Integrations → Advercio products**:

```php
add_filter( 'advercio_seo_integrations', function ( $items ) {
	$items['story-studio'] = array(
		'label'       => 'Story Studio',
		'version'     => STORY_STUDIO_VERSION,
		'description' => 'Web story schema and sitemap entries',
		'url'         => admin_url( 'admin.php?page=story-studio' ), // optional, links inside this admin only
	);
	return $items;
} );
```

## Theme compatibility

**Integrations → Theme compatibility** shows the active theme, whether it lets plugins set the title (`title-tag` support) and whether it declares `advercio-seo` support. **Check theme output** fetches the homepage, the newest post and the newest page from the server and reports any SEO tag printed more than once (title, description, canonical, meta robots, `og:title`) and pages where Advercio SEO's tags are missing (the theme doesn't call `wp_head()`, or a cache served an old page). The result is kept until the theme or its version changes. Inline SVG `<title>` elements are ignored.

The availability monitor (Technical SEO) checks the same duplicates on the homepage and important URLs every hour and opens a **Page prints some SEO tags more than once** issue, which resolves itself when the theme is fixed. The URL inspector lists duplicates for any page.

Tested themes (CI job `themes`, latest versions from wordpress.org, latest WordPress): Twenty Twenty-Five, Twenty Twenty-One, Astra, GeneratePress, Kadence, OceanWP, Hello Elementor, ColorMag and Newsup.
- Custom content types (for example, web stories) can add schema pieces:

```php
add_filter( 'advercio_seo_schema_pieces', function ( $pieces ) {
	$pieces['story'] = function () {
		return is_singular( 'web-story' ) ? array( '@type' => 'Article', /* ... */ ) : null;
	};
	return $pieces;
} );
```

## Other SEO plugins

When Yoast SEO, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO or Squirrly is active, the Advercio SEO head tags, schema and sitemaps pause automatically. Redirects, 404 monitoring, audits and admin tools keep running. After migrating, deactivate the other plugin (or enable **Settings → Compatibility → Force output**). To move existing data across, use **Tools → Migration** (or `wp advercio-seo migrate`).

## Google Search Console and Google Analytics 4

You don't need a Google Cloud project, OAuth credentials, API keys or billing details. There are two ways to get Google data into Advercio SEO, and the plugin labels every figure with where it came from. Live and imported data are never combined.

### 1. Site Kit by Google (recommended)

[Site Kit by Google](https://wordpress.org/plugins/google-site-kit/) is Google's official WordPress plugin. Advercio SEO reads Search Console and GA4 figures through it, so there is no second Google sign-in.

1. Install and activate **Site Kit by Google** (Plugins → Add New → search "Site Kit").
2. Run Site Kit's setup and sign in with the Google account that can access your Search Console property.
3. For GA4: in **Site Kit → Settings → Connect more services**, connect Google Analytics and choose the property.
4. Open **Advercio SEO → Integrations**. The Search Console and GA4 cards each show their own status: Site Kit installed or active, the service connected, the property (if your account may see it), and whether you are signed in to Site Kit. Each card also shows the last 28 days.

What Advercio SEO shows from Site Kit:

| Service | Figures | Where |
|---|---|---|
| Search Console | Clicks, impressions, CTR (clicks ÷ impressions), average position (impression-weighted); top pages and queries; per-URL figures and top queries | Integrations, Search Performance, Overview, editor **Search** tab |
| GA4 | Sessions, engaged sessions, engagement rate, key events and average session duration, filtered to the **Organic Search** channel (all search engines); top landing pages; per-landing-page figures | Integrations, Search Performance, editor **Search** tab |

**How it works, and its limits.** Site Kit doesn't document a PHP or data API for other plugins. Its only documented third-party integration is Sign in with Google. Site Kit's own dashboard loads data through REST routes under `google-site-kit/v1`, and Advercio SEO calls those same routes inside WordPress (`rest_do_request()`), as the signed-in user. As a result:

- Site Kit's own permission checks, Google authentication and dashboard-sharing rules apply. A user sees data only if Site Kit lets that user see it: either they signed in to Site Kit, or an admin shared the service with their role (Site Kit dashboard → **Share**). Shared users may not see which property is connected; Site Kit only reveals that to its admins.
- A property is never assumed to be connected because Site Kit is installed. The card says "Connected" only when Site Kit itself reports the service as connected.
- Advercio SEO never reads Site Kit's options or database tables, never reads its OAuth tokens, and never starts its own Google connection.
- Because the routes aren't a documented public contract, a Site Kit update could change them. If a route is missing or answers in an unexpected way, Advercio SEO shows "This Site Kit version does not provide the data Advercio SEO reads" and you can use CSV import instead.
- Data is fetched when a screen opens and cached per user for an hour (filter `advercio_seo_sitekit_cache_ttl`). **Refresh live data** on Search Performance clears your cache. Nothing is synced in the background, because WP-Cron runs without a signed-in user and so has no Site Kit permissions.
- Only GA4 metrics and dimensions that Site Kit allows for shared (view-only) users are requested. If an older Site Kit rejects the `keyEvents` metric, key events are shown as unavailable rather than zero.

### 2. CSV import (alternative)

On **Integrations → Alternative data import**, upload an export from Google:

| Report type | Export from | Required columns |
|---|---|---|
| Search Console performance | Search Console → Performance → Search results → Export → CSV. Import `Queries.csv`, `Pages.csv`, `Dates.csv`, `Countries.csv` or `Devices.csv`, one at a time | one dimension column + `Clicks`, `Impressions`, `Position` (`CTR` is checked if present) |
| GA4 landing pages | GA4 → Reports → Engagement → Landing page → Share → Download CSV | `Landing page` (or `Landing page + query string`) + `Sessions`; optional `Engaged sessions`, `Engagement rate`, `Key events`, `Average engagement time per session`, `Active users` |
| GA4 Organic Search | GA4 → Reports → Acquisition → Traffic acquisition → Download CSV (only the `Organic Search` row is kept), optionally with a `Date` column. Or a Landing page / Date report you filtered to *Session default channel group = Organic Search*, with the confirmation box ticked | `Session default channel group` (or the confirmation) + `Sessions` |

What the import does:

- **Validates** headers (missing, duplicated or wrong-report columns), numbers (whole numbers for clicks, impressions and sessions; CTR and engagement rate between 0 and 1; non-negative position; clicks ≤ impressions; engaged sessions ≤ sessions) and dates (`YYYY-MM-DD` or GA4's `YYYYMMDD`). It reports problems by row. A file with errors can't be imported.
- **Reporting period.** Search Console exports don't include their dates, so you choose the period. GA4 exports state it (`# Start date` / `# End date`), and a different selection is rejected. For daily reports, the period comes from the dates in the file, and a selected range leaves out rows outside it.
- **Preview.** It shows the report type, dimension, period, the first 20 rows, skipped rows and warnings before anything is saved. Previews expire after 30 minutes and only the uploader can see them.
- **Duplicates.** Identical rows within a file are ignored, with a warning. Conflicting rows are an error. Re-importing the same file is refused unless you choose to replace the earlier dataset. A different file for the same report and an overlapping period is flagged, and you can replace the old dataset or keep both.
- **Labelling.** Every dataset stores its report type, dimension, period, file name, SHA-256, importing user and time. It is shown with the **Manually imported** badge and "Not live data".
- **Separation.** Search Console rows and GA4 rows live in separate tables with separate columns. Each dataset is shown on its own and datasets are never added together. A metric that wasn't in the file is stored as unavailable, never as zero.
- **History.** The import history lists every dataset with a **Remove** button. To replace a dataset, upload the new export: the preview offers to replace the overlapping one.

Imported page-level datasets also feed the editor **Search** tab when there is no live connection.

### Future: direct "Connect Google" (disabled)

The direct OAuth code from v0.2.0 (`Google\Grant`, `Google\OAuth`, `Gsc\Sync`, `Ga4\Sync`) is kept as a module for a future Google OAuth application managed by Advercio. It stays switched off until Advercio's application is production-ready, and the settings screen doesn't ask for client credentials. For development it can only be switched on in code: `define( 'ADVERCIO_SEO_DIRECT_OAUTH', true );` plus a client in `ADVERCIO_SEO_GOOGLE_CLIENT_ID` / `ADVERCIO_SEO_GOOGLE_CLIENT_SECRET` (or the `advercio_seo_direct_oauth_enabled` / `advercio_seo_direct_oauth_client` filters). Tokens are encrypted and stay on the site, and nothing is sent to Advercio. See ARCHITECTURE.md for the open design constraints.

**Upgrading from v0.2.0.** If you connected your own OAuth client in v0.2.0, that connection is no longer used. The Integrations screen offers **Remove old connection**, which revokes access at Google, deletes the stored client and tokens and, if you tick the box, deletes the data it synced.

## External services (planned)

| Service | Phase | Notes |
|---|---|---|
| AI providers | 5 | Provider-independent and opt-in. No content leaves the site without consent. |
| Keyword data providers | 5 | Licensed APIs only. Volumes are never estimated. |

# Integrations

Advercio SEO has **no hard dependencies**. Integrations use only the hooks in [API.md](API.md).

## Advercio products (theme, Visual Builder, Story Studio, VSK News Core)

- Detect the plugin with `function_exists( 'advercio_seo' )` or the `advercio_seo_loaded` action.
- Themes should print breadcrumbs with `advercio_seo_breadcrumbs()` and should not output their own `<meta name="description">`, canonical or JSON-LD while Advercio SEO is active (check `apply_filters( 'advercio_seo_frontend_output', true )`).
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

When Yoast SEO, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO or Squirrly is active, the Advercio SEO head tags, schema and sitemaps pause automatically. Redirects, 404 monitoring, audits and admin tools keep running. After migrating, deactivate the other plugin (or enable **Settings → Compatibility → Force output**). Migration tooling is Phase 9.

## Google Search Console

Advercio SEO connects with **your own** Google Cloud OAuth client, so no data passes through Advercio servers.

1. In [Google Cloud Console](https://console.cloud.google.com/), create or pick a project and enable the **Google Search Console API**.
2. Configure the OAuth consent screen. While the app is in *Testing*, add the Google accounts that will connect as test users.
3. Create an OAuth client ID of type **Web application**. Add the redirect URI shown on **Advercio SEO → Integrations** (it is `https://your-site/wp-admin/admin-post.php?action=advercio_seo_gsc_callback`).
4. Enter the client ID and secret on the Integrations screen, or define them in `wp-config.php`:

```php
define( 'ADVERCIO_SEO_GSC_CLIENT_ID', '…apps.googleusercontent.com' );
define( 'ADVERCIO_SEO_GSC_CLIENT_SECRET', '…' );
```

5. Click **Connect Search Console**, approve read-only access, and pick the property (Advercio pre-selects the one matching the site URL).

The first sync runs within the hour; history is fetched a few days per hour to stay inside Google's quota. Search Console data is usually 2–3 days behind. Only users with *Manage integrations* can connect or disconnect; *View reports* is enough to see the data. Disconnecting revokes the token at Google; tick *Also delete synced data* to remove the stored figures too.

The client secret and refresh token are encrypted on the site. Define `ADVERCIO_SEO_ENCRYPTION_KEY` in `wp-config.php` to use a dedicated key instead of the `AUTH_SALT`-derived one (if the key or salts change, connect again). Never share the client secret in chats, tickets or screenshots.

## External services (planned)

| Service | Phase | Notes |
|---|---|---|
| Google Analytics 4 | 6 | Optional and kept separate from Search Console data |
| AI providers | 5 | Provider-independent and opt-in. No content leaves the site without consent. |
| Keyword data providers | 5 | Licensed APIs only. Volumes are never estimated. |

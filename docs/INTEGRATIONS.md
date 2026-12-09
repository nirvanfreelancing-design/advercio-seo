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

## External services (planned)

| Service | Phase | Notes |
|---|---|---|
| Google Search Console | 6 | OAuth 2.0, read-only scope, metrics labelled with source and date |
| Google Analytics 4 | 6 | Optional and kept separate from Search Console data |
| AI providers | 5 | Provider-independent and opt-in. No content leaves the site without consent. |
| Keyword data providers | 5 | Licensed APIs only. Volumes are never estimated. |

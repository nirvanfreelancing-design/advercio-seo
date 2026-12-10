#!/usr/bin/env bash
# Install and activate real third-party SEO plugins next to Advercio SEO in a test
# site made by bin/setup-wp-tests.sh, for the compatibility suite (tests/compat).
#
# Usage: bin/install-compat-plugins.sh <wp-dir> <slug> [<slug>...]
#   slug: wordpress-seo (Yoast SEO) | seo-by-rank-math (Rank Math)
# Set <SLUG>_VERSION (e.g. WORDPRESS_SEO_VERSION=24.0) to pin a release; default is the latest stable.
set -euo pipefail

TARGET="${1:?WordPress directory required}"
shift
declare -A MAIN=( [wordpress-seo]="wordpress-seo/wp-seo.php" [seo-by-rank-math]="seo-by-rank-math/rank-math.php" )

for SLUG in "$@"; do
	[[ -n "${MAIN[$SLUG]:-}" ]] || { echo "Unknown plugin: $SLUG" >&2; exit 1; }
	VAR="$(echo "$SLUG" | tr 'a-z-' 'A-Z_')_VERSION"
	VERSION="${!VAR:-latest-stable}"
	ZIP="$SLUG.$VERSION.zip"
	[[ "$VERSION" == "latest-stable" ]] && ZIP="$SLUG.latest-stable.zip"
	curl -fsSL "https://downloads.wordpress.org/plugin/$ZIP" -o "/tmp/$SLUG.zip"
	rm -rf "$TARGET/wp-content/plugins/$SLUG"
	unzip -q "/tmp/$SLUG.zip" -d "$TARGET/wp-content/plugins/"
done

php -d display_errors=1 -r '
$_SERVER["HTTP_HOST"] = "example.org"; $_SERVER["SERVER_NAME"] = "example.org"; $_SERVER["REQUEST_URI"] = "/";
require $argv[1] . "/wp-load.php";
require_once ABSPATH . "wp-admin/includes/plugin.php";
wp_set_current_user( 1 );
foreach ( array_slice( $argv, 2 ) as $main ) {
	$result = activate_plugin( $main );
	if ( is_wp_error( $result ) ) {
		fwrite( STDERR, $main . ": " . $result->get_error_message() . "\n" );
		exit( 1 );
	}
	$data = get_plugin_data( WP_PLUGIN_DIR . "/" . $main, false, false );
	echo "Activated " . $data["Name"] . " " . $data["Version"] . "\n";
}
' "$TARGET" $(for s in "$@"; do echo "${MAIN[$s]}"; done)

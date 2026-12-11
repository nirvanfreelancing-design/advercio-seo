#!/usr/bin/env bash
# Install (if needed) and activate a theme in a test site made by bin/setup-wp-tests.sh,
# for the theme matrix (tests/compat/ThemesTest.php).
#
# Usage: bin/install-compat-theme.sh <wp-dir> <slug>
#   slug: any theme on wordpress.org (twentytwentyfive, astra, generatepress, ...).
#   Themes already in wp-content/themes (the bundled default themes) are not downloaded.
# Set THEME_VERSION to pin a release; default is the latest version on wordpress.org.
set -euo pipefail

TARGET="${1:?WordPress directory required}"
SLUG="${2:?theme slug required}"
[[ "$SLUG" =~ ^[a-z0-9-]+$ ]] || { echo "Invalid theme slug: $SLUG" >&2; exit 1; }
THEMES="$TARGET/wp-content/themes"

if [[ ! -f "$THEMES/$SLUG/style.css" ]]; then
	if [[ -n "${THEME_VERSION:-}" ]]; then
		URL="https://downloads.wordpress.org/theme/$SLUG.$THEME_VERSION.zip"
	else
		URL="$(curl -fsSL "https://api.wordpress.org/themes/info/1.2/?action=theme_information&request%5Bslug%5D=$SLUG" | php -r '$d = json_decode( stream_get_contents( STDIN ), true ); echo is_array( $d ) && ! empty( $d["download_link"] ) ? $d["download_link"] : "";')"
		[[ -n "$URL" ]] || { echo "Theme not found on wordpress.org: $SLUG" >&2; exit 1; }
	fi
	curl -fsSL "$URL" -o "/tmp/theme-$SLUG.zip"
	unzip -q -o "/tmp/theme-$SLUG.zip" -d "$THEMES/"
fi

php -d display_errors=1 -r '
$_SERVER["HTTP_HOST"] = "example.org"; $_SERVER["SERVER_NAME"] = "example.org"; $_SERVER["REQUEST_URI"] = "/";
require $argv[1] . "/wp-load.php";
$theme = wp_get_theme( $argv[2] );
if ( ! $theme->exists() || $theme->errors() ) {
	fwrite( STDERR, $argv[2] . ": " . ( $theme->errors() ? $theme->errors()->get_error_message() : "not installed" ) . "\n" );
	exit( 1 );
}
if ( $theme->parent() === false && $theme->get( "Template" ) && $theme->get( "Template" ) !== $theme->get_stylesheet() ) {
	fwrite( STDERR, $argv[2] . ": parent theme missing\n" );
	exit( 1 );
}
switch_theme( $theme->get_stylesheet() );
echo "Activated theme " . $theme->get( "Name" ) . " " . $theme->get( "Version" ) . "\n";
' "$TARGET" "$SLUG"

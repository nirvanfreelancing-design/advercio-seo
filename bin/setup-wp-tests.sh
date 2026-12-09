#!/usr/bin/env bash
# Prepare a disposable WordPress install for integration tests.
#
# Usage: bin/setup-wp-tests.sh <target-dir> [wp-version]
# Default engine is SQLite (needs pdo_sqlite): clones WordPress core and the
# official SQLite Database Integration drop-in, links this plugin and installs.
# Set DB_ENGINE=mysql (plus DB_NAME, DB_USER, DB_PASSWORD, DB_HOST) to install on
# MySQL/MariaDB instead. The database must exist and is wiped by the install.
set -euo pipefail

TARGET="${1:?target dir required}"
WP_VERSION="${2:-6.7.1}"
PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"

mkdir -p "$TARGET"
if [ ! -f "$TARGET/wp-load.php" ]; then
	git clone -q --depth 1 --branch "$WP_VERSION" https://github.com/WordPress/WordPress.git "$TARGET"
fi
DB_ENGINE="${DB_ENGINE:-sqlite}"
if [ "$DB_ENGINE" = "sqlite" ]; then
	SQLITE_DIR="$TARGET/wp-content/plugins/sqlite-database-integration"
	if [ ! -d "$SQLITE_DIR" ]; then
		git clone -q --depth 1 --branch "${SQLITE_VERSION:-v2.2.15}" https://github.com/WordPress/sqlite-database-integration.git "$SQLITE_DIR"
	fi
	sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE_DIR#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
		"$SQLITE_DIR/db.copy" > "$TARGET/wp-content/db.php"
	DB_NAME=wp DB_USER= DB_PASSWORD= DB_HOST=
else
	rm -f "$TARGET/wp-content/db.php"
	: "${DB_NAME:?DB_NAME required for mysql}" "${DB_USER:?DB_USER required for mysql}" "${DB_HOST:?DB_HOST required for mysql}"
	DB_PASSWORD="${DB_PASSWORD:-}"
	php -r '
$h = explode( ":", $argv[1] ); $m = new mysqli( $h[0], $argv[2], $argv[3], $argv[4], isset( $h[1] ) ? (int) $h[1] : 3306 );
$r = $m->query( "SHOW TABLES LIKE \"wp\\_%\"" );
while ( $row = $r->fetch_row() ) { $m->query( "DROP TABLE `" . $row[0] . "`" ); }
' "$DB_HOST" "$DB_USER" "$DB_PASSWORD" "$DB_NAME"
fi

ln -sfn "$PLUGIN_DIR" "$TARGET/wp-content/plugins/advercio-seo"

cat > "$TARGET/wp-config.php" <<PHP
<?php
define( 'DB_NAME', '${DB_NAME}' );
define( 'DB_USER', '${DB_USER}' );
define( 'DB_PASSWORD', '${DB_PASSWORD}' );
define( 'DB_HOST', '${DB_HOST}' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', 'tests.sqlite' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', true );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTH_KEY', 'test' ); define( 'SECURE_AUTH_KEY', 'test' ); define( 'LOGGED_IN_KEY', 'test' ); define( 'NONCE_KEY', 'test' );
define( 'AUTH_SALT', 'test' ); define( 'SECURE_AUTH_SALT', 'test' ); define( 'LOGGED_IN_SALT', 'test' ); define( 'NONCE_SALT', 'test' );
\$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
PHP

rm -rf "$TARGET/wp-content/database"
mkdir -p "$TARGET/wp-content/database"

php -d display_errors=1 -r '
$_SERVER["HTTP_HOST"] = "example.org"; $_SERVER["SERVER_NAME"] = "example.org"; $_SERVER["REQUEST_URI"] = "/";
define( "WP_INSTALLING", true );
require $argv[1] . "/wp-load.php";
require_once ABSPATH . "wp-admin/includes/upgrade.php";
wp_install( "Advercio Test", "admin", "admin@example.org", true, "", "password" );
update_option( "siteurl", "http://example.org" );
update_option( "home", "http://example.org" );
update_option( "permalink_structure", "/%postname%/" );
update_option( "active_plugins", array( "advercio-seo/advercio-seo.php" ) );
echo "WordPress installed at {$argv[1]}\n";
' "$TARGET"

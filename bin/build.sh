#!/usr/bin/env bash
# Build an installable WordPress plugin ZIP: dist/advercio-seo.zip
# The ZIP contains a single top-level "advercio-seo/" folder and no dev files.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SLUG=advercio-seo
BUILD="$ROOT/build"
DIST="$ROOT/dist"

HEADER_VERSION=$(grep -m1 -E '^\s*\*\s*Version:' "$ROOT/$SLUG.php" | awk '{print $NF}')
CONST_VERSION=$(grep -m1 "ADVERCIO_SEO_VERSION'" "$ROOT/$SLUG.php" | sed -E "s/.*'([0-9][^']*)'.*/\1/")
README_VERSION=$(grep -m1 -E '^Stable tag:' "$ROOT/readme.txt" | awk '{print $NF}')
if [ "$HEADER_VERSION" != "$CONST_VERSION" ] || [ "$HEADER_VERSION" != "$README_VERSION" ]; then
	echo "Version mismatch: header=$HEADER_VERSION constant=$CONST_VERSION readme=$README_VERSION" >&2
	exit 1
fi
if [ -n "${EXPECTED_VERSION:-}" ] && [ "$EXPECTED_VERSION" != "$HEADER_VERSION" ]; then
	echo "Version $HEADER_VERSION does not match expected $EXPECTED_VERSION" >&2
	exit 1
fi

rm -rf "${BUILD:?}"
mkdir -p "$BUILD/$SLUG" "$DIST"
tar -C "$ROOT" --exclude-from="$ROOT/.distignore" -cf - . | tar -C "$BUILD/$SLUG" -xf -
find "$BUILD/$SLUG" -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null
rm -f "${DIST:?}/${SLUG:?}.zip"
(cd "$BUILD" && zip -qr "$DIST/$SLUG.zip" "$SLUG")
unzip -tq "$DIST/$SLUG.zip" > /dev/null
(cd "$DIST" && sha256sum "$SLUG.zip" > "$SLUG.zip.sha256")
echo "Built $DIST/$SLUG.zip (version $HEADER_VERSION)"

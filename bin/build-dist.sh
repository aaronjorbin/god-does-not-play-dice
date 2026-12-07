#!/usr/bin/env bash
#
# Assembles the plugin as it is distributed: only the files WordPress needs to run it
# and the readme of the WordPress plugin directory.
#
# Usage: bin/build-dist.sh [<version>]
#
# The plugin is assembled in dist/god-does-not-play-dice and zipped as
# dist/god-does-not-play-dice.zip. When a version is given, such as the tag of a
# release, it must be the version of the plugin. Run the build script first.

set -euo pipefail

cd "$(dirname "$0")/.."

SLUG=god-does-not-play-dice
FILES=( "$SLUG.php" readme.txt includes build )

for file in build/index.js build/index.asset.php build/style-index.css build/style-index-rtl.css; do
	if [ ! -f "$file" ]; then
		echo "$file does not exist. Run \`npm run build\` first." >&2
		exit 1
	fi
done

if [ $# -gt 0 ]; then
	expected="${1#v}"
	header="$(sed -n 's/^ \* Version: *//p' "$SLUG.php")"
	constant="$(sed -n "s/^define( 'GDNPD_VERSION', '\(.*\)' );$/\1/p" "$SLUG.php")"
	stable="$(sed -n 's/^Stable tag: *//p' readme.txt)"

	if [ "$header" != "$expected" ] || [ "$constant" != "$expected" ] || [ "$stable" != "$expected" ]; then
		echo "Version $expected was requested, but the plugin header says \"$header\", GDNPD_VERSION is \"$constant\" and the stable tag of readme.txt is \"$stable\"." >&2
		exit 1
	fi
fi

rm -rf "dist/$SLUG" "dist/$SLUG.zip"
mkdir -p "dist/$SLUG"
cp -R "${FILES[@]}" "dist/$SLUG/"

# Source maps and operating system files are not needed to run the plugin.
find "dist/$SLUG" \( -name '*.map' -o -name '.DS_Store' \) -delete

( cd dist && zip -q -r -X "$SLUG.zip" "$SLUG" )

echo "Built dist/$SLUG.zip:"
unzip -Z1 "dist/$SLUG.zip"

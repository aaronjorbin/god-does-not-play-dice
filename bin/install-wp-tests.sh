#!/usr/bin/env bash
#
# Downloads a build of WordPress and the matching PHPUnit test library, and
# writes the test configuration.
#
# Usage: bin/install-wp-tests.sh [<version>]
#
# <version> is `nightly` (the default), for the latest nightly build, or a
# branch such as `7.2`, for the latest build of that branch.
#
# Environment variables:
#   WP_CORE_DIR   Where WordPress goes.         Default: $TMPDIR/wordpress
#   WP_TESTS_DIR  Where the test library goes.  Default: $TMPDIR/wordpress-tests-lib
#   WP_DB_NAME, WP_DB_USER, WP_DB_PASSWORD, WP_DB_HOST
#                 The database the tests use. EVERYTHING IN IT IS DELETED.
#                 Defaults: wordpress_test, root, an empty password, 127.0.0.1

set -euo pipefail

WP_VERSION="${1:-nightly}"

TMPDIR="${TMPDIR:-/tmp}"
TMPDIR="${TMPDIR%/}"
WP_CORE_DIR="${WP_CORE_DIR:-$TMPDIR/wordpress}"
WP_TESTS_DIR="${WP_TESTS_DIR:-$TMPDIR/wordpress-tests-lib}"

WP_DB_NAME="${WP_DB_NAME:-wordpress_test}"
WP_DB_USER="${WP_DB_USER:-root}"
WP_DB_PASSWORD="${WP_DB_PASSWORD:-}"
WP_DB_HOST="${WP_DB_HOST:-127.0.0.1}"

case "$WP_VERSION" in
	nightly | trunk)
		# Branches of the built mirror and of the development repository.
		CORE_REF="master"
		TESTS_REF="trunk"
		;;
	[0-9]*.[0-9]*)
		if [[ ! "$WP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]]; then
			echo "Unsupported WordPress version: $WP_VERSION. Use \`nightly\` or a branch such as \`7.2\`." >&2
			exit 1
		fi
		CORE_REF="$WP_VERSION-branch"
		TESTS_REF="$WP_VERSION"
		;;
	*)
		echo "Unsupported WordPress version: $WP_VERSION. Use \`nightly\` or a branch such as \`7.2\`." >&2
		exit 1
		;;
esac

download() {
	curl --fail --silent --show-error --location --retry 3 --output "$2" "$1"
}

WORK_DIR="$(mktemp -d)"
trap 'rm -rf "$WORK_DIR"' EXIT

echo "Installing WordPress ($CORE_REF) in $WP_CORE_DIR"
download "https://github.com/WordPress/WordPress/archive/refs/heads/$CORE_REF.tar.gz" "$WORK_DIR/core.tar.gz"
rm -rf "$WP_CORE_DIR"
mkdir -p "$WP_CORE_DIR"
tar -xzf "$WORK_DIR/core.tar.gz" -C "$WP_CORE_DIR" --strip-components=1

echo "Installing the test library ($TESTS_REF) in $WP_TESTS_DIR"
download "https://github.com/WordPress/wordpress-develop/archive/refs/heads/$TESTS_REF.tar.gz" "$WORK_DIR/develop.tar.gz"
mkdir -p "$WORK_DIR/develop"
tar -xzf "$WORK_DIR/develop.tar.gz" -C "$WORK_DIR/develop" --strip-components=1
rm -rf "$WP_TESTS_DIR"
mkdir -p "$WP_TESTS_DIR"
cp -R "$WORK_DIR/develop/tests/phpunit/includes" "$WORK_DIR/develop/tests/phpunit/data" "$WP_TESTS_DIR/"

php -r '
	list( , $sample, $target, $core, $name, $user, $password, $host ) = $argv;

	$config = file_get_contents( $sample );
	$config = str_replace(
		array(
			"dirname( __FILE__ ) . \x27/src/\x27",
			"__DIR__ . \x27/src/\x27",
			"youremptytestdbnamehere",
			"yourusernamehere",
			"yourpasswordhere",
			"\x27localhost\x27",
		),
		array(
			var_export( $core . "/", true ),
			var_export( $core . "/", true ),
			$name,
			$user,
			addcslashes( $password, "\x27\\" ),
			var_export( $host, true ),
		),
		$config
	);

	if ( false === strpos( $config, $core ) ) {
		fwrite( STDERR, "Could not set ABSPATH in the test configuration.\n" );
		exit( 1 );
	}

	file_put_contents( $target, $config );
' "$WORK_DIR/develop/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config.php" \
	"$WP_CORE_DIR" "$WP_DB_NAME" "$WP_DB_USER" "$WP_DB_PASSWORD" "$WP_DB_HOST"

echo "WordPress $(php -r 'include $argv[1]; echo $wp_version;' "$WP_CORE_DIR/wp-includes/version.php") is ready."
echo "Run the tests with: WP_TESTS_DIR=$WP_TESTS_DIR vendor/bin/phpunit"

<?php
/**
 * PHPUnit bootstrap: loads the WordPress test library with the plugin active.
 *
 * @package God_Does_Not_Play_Dice
 */

$gdnpd_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $gdnpd_tests_dir ) {
	$gdnpd_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $gdnpd_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "The WordPress test library was not found in {$gdnpd_tests_dir}. Run bin/install-wp-tests.sh first.\n" );
	exit( 1 );
}

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );
}

require_once $gdnpd_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__, 2 ) . '/god-does-not-play-dice.php';
	}
);

require $gdnpd_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/includes/class-gdnpd-unit-test-case.php';

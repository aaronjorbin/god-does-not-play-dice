<?php
/**
 * PluginTest class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Tests the plugin's main file.
 *
 * Its statements run when WordPress loads, before PHPUnit starts collecting coverage,
 * so what they set up is asserted here instead.
 */
class PluginTest extends GDNPD_Unit_Test_Case {

	public function test_constants_are_defined() {
		$plugin_file = dirname( __DIR__, 2 ) . '/god-does-not-play-dice.php';

		$this->assertSame( realpath( $plugin_file ), realpath( GDNPD_FILE ) );
		$this->assertSame( realpath( dirname( $plugin_file ) ), realpath( GDNPD_DIR ) );

		$headers = get_file_data( $plugin_file, array( 'version' => 'Version' ) );

		$this->assertSame( $headers['version'], GDNPD_VERSION, 'The constant should match the Version header.' );
	}

	public function test_version_matches_package_json() {
		$package = json_decode( file_get_contents( GDNPD_DIR . '/package.json' ), true );

		$this->assertSame( GDNPD_VERSION, $package['version'] );
	}

	/**
	 * @dataProvider data_hooks
	 *
	 * @param string $hook     Hook name. `%s` is replaced by the plugin's basename.
	 * @param string $callback Callback.
	 */
	public function test_hooks_are_added( string $hook, string $callback ) {
		$hook = sprintf( $hook, plugin_basename( GDNPD_FILE ) );

		$this->assertSame( 10, has_filter( $hook, $callback ) );
	}

	public function data_hooks(): array {
		return array(
			array( 'init', 'gdnpd_register_settings' ),
			array( 'rest_api_init', 'gdnpd_register_settings' ),
			array( 'admin_menu', 'gdnpd_add_settings_page' ),
			array( 'admin_enqueue_scripts', 'gdnpd_enqueue_settings_assets' ),
			array( 'plugin_action_links_%s', 'gdnpd_plugin_action_links' ),
			array( 'all_plugins', 'gdnpd_filter_plugin_description' ),
			array( 'wp_enable_random_content_redirect', 'gdnpd_filter_random_content_enabled' ),
			array( 'add_option_gdnpd_enabled', 'gdnpd_reset_rewrite_rules' ),
			array( 'update_option_gdnpd_enabled', 'gdnpd_reset_rewrite_rules' ),
			array( 'pre_get_posts', 'gdnpd_apply_rules_to_query' ),
		);
	}

	public function test_the_main_file_exits_when_loaded_outside_wordpress() {
		$code = sprintf(
			'require %s; echo function_exists( "gdnpd_get_rules" ) ? "loaded" : "not loaded";',
			var_export( GDNPD_FILE, true ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Exports the path as PHP code.
		);

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- The file is loaded in a process without WordPress.
		$output = shell_exec( escapeshellarg( PHP_BINARY ) . ' -n -r ' . escapeshellarg( $code ) . ' 2>&1' );

		$this->assertSame( '', (string) $output, 'The file should exit before defining or outputting anything.' );
	}
}

<?php
/**
 * AdminTest class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Tests the settings screen and the Plugins screen.
 */
class AdminTest extends GDNPD_Unit_Test_Case {

	private const HOOK_SUFFIX = 'settings_page_god-does-not-play-dice';

	private const ASSET_FILE = GDNPD_DIR . '/build/index.asset.php';

	/**
	 * @var int
	 */
	private static $admin_id;

	/**
	 * @var int
	 */
	private static $editor_id;

	/**
	 * Files to delete after the test.
	 *
	 * @var string[]
	 */
	private $created = array();

	/**
	 * Files to move back after the test, keyed by where they were moved to.
	 *
	 * @var array<string, string>
	 */
	private $moved = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	public function set_up() {
		parent::set_up();

		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
	}

	public function tear_down() {
		foreach ( $this->created as $file ) {
			unlink( $file );
		}

		foreach ( $this->moved as $to => $from ) {
			rename( $to, $from );
		}

		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;

		unset(
			$GLOBALS['menu'],
			$GLOBALS['submenu'],
			$GLOBALS['admin_page_hooks'],
			$GLOBALS['_registered_pages'],
			$GLOBALS['_parent_pages'],
			$GLOBALS['_wp_submenu_nopriv']
		);

		parent::tear_down();
	}

	/**
	 * Makes sure the plugin has been built, with a placeholder if need be.
	 *
	 * @return array{dependencies: string[], version: string} Asset data.
	 */
	private function ensure_built(): array {
		if ( ! file_exists( self::ASSET_FILE ) ) {
			if ( ! is_dir( dirname( self::ASSET_FILE ) ) ) {
				mkdir( dirname( self::ASSET_FILE ) );
				$this->created[] = dirname( self::ASSET_FILE );
			}

			file_put_contents( self::ASSET_FILE, "<?php return array( 'dependencies' => array( 'wp-element' ), 'version' => 'placeholder' );\n" );
			array_unshift( $this->created, self::ASSET_FILE );
		}

		return require self::ASSET_FILE;
	}

	/**
	 * Makes sure the plugin has not been built, by moving the build aside if need be.
	 */
	private function ensure_not_built(): void {
		if ( file_exists( self::ASSET_FILE ) ) {
			$to = self::ASSET_FILE . '.moved-by-tests';

			rename( self::ASSET_FILE, $to );
			$this->moved[ $to ] = self::ASSET_FILE;
		}
	}

	/**
	 * Reads the data passed to the script of the settings screen.
	 *
	 * @return array<string, mixed> Data.
	 */
	private function get_script_data(): array {
		$before = wp_scripts()->get_data( 'gdnpd-settings', 'before' );

		$this->assertIsArray( $before, 'The script should have an inline script before it.' );

		$inline = implode( "\n", array_filter( $before ) );

		$this->assertStringStartsWith( 'window.gdnpdData = ', $inline );
		$this->assertStringEndsWith( ';', $inline );

		$json = substr( $inline, strlen( 'window.gdnpdData = ' ), -1 );
		$data = json_decode( $json, true );

		$this->assertIsArray( $data, 'The data should be valid JSON.' );
		$this->assertStringNotContainsString( '<', $json, 'The data should not be able to close the script element.' );
		$this->assertStringNotContainsString( '>', $json, 'The data should not be able to close the script element.' );

		return $data;
	}

	public function test_settings_page_is_added_to_the_settings_menu() {
		global $submenu, $_registered_pages, $admin_page_hooks;

		wp_set_current_user( self::$admin_id );

		// As wp-admin/menu.php sets for the Settings menu.
		$admin_page_hooks['options-general.php'] = 'settings';

		gdnpd_add_settings_page();

		$this->assertSame(
			array( 'Random', 'manage_options', 'god-does-not-play-dice', 'God Does Not Play Dice' ),
			end( $submenu['options-general.php'] )
		);
		$this->assertArrayHasKey( self::HOOK_SUFFIX, $_registered_pages, 'The hook suffix the assets are enqueued for should be that of the screen.' );
		$this->assertSame( 10, has_action( self::HOOK_SUFFIX, 'gdnpd_render_settings_page' ) );
		$this->assertSame( self::HOOK_SUFFIX, get_plugin_page_hookname( 'god-does-not-play-dice', 'options-general.php' ) );
	}

	public function test_settings_page_is_not_added_for_users_who_can_not_manage_options() {
		global $submenu, $_wp_submenu_nopriv;

		wp_set_current_user( self::$editor_id );

		gdnpd_add_settings_page();

		$this->assertTrue( empty( $submenu['options-general.php'] ) );
		$this->assertTrue( $_wp_submenu_nopriv['options-general.php']['god-does-not-play-dice'] );
	}

	public function test_settings_page_is_rendered() {
		$output = get_echo( 'gdnpd_render_settings_page' );

		$this->assertStringContainsString( '<h1>God Does Not Play Dice</h1>', $output );
		$this->assertStringContainsString( '<cite>-- Albert Einstein</cite>', $output );
		$this->assertMatchesRegularExpression( '#<div id="gdnpd-root">\s*<noscript>\s*<p>JavaScript is required to manage the random content rules\.</p>\s*</noscript>\s*</div>#', $output );
		$this->assertSame( 1, substr_count( $output, 'id="gdnpd-root"' ) );
		$this->assertSame( substr_count( $output, '<div' ), substr_count( $output, '</div>' ) );
	}

	public function test_settings_page_escapes_translations() {
		add_filter(
			'gettext_god-does-not-play-dice',
			static function ( $translation ) {
				return $translation . '<script>alert( "translated" )</script>';
			}
		);

		$output = get_echo( 'gdnpd_render_settings_page' );

		$this->assertStringNotContainsString( '<script', $output );
		$this->assertSame( 4, substr_count( $output, '&lt;script&gt;alert( &quot;translated&quot; )&lt;/script&gt;' ) );
	}

	/**
	 * @dataProvider data_plugin_action_links
	 *
	 * @param mixed    $links    Links.
	 * @param string[] $expected Links before the one that is added.
	 */
	public function test_plugin_action_links_gain_a_settings_link( $links, array $expected ) {
		$expected[] = '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/options-general.php?page=god-does-not-play-dice">Settings</a>';

		$this->assertSame( $expected, gdnpd_plugin_action_links( $links ) );
	}

	public function data_plugin_action_links(): array {
		$deactivate = '<a href="plugins.php?action=deactivate">Deactivate</a>';

		return array(
			'links'    => array( array( 'deactivate' => $deactivate ), array( 'deactivate' => $deactivate ) ),
			'no links' => array( array(), array() ),
			'null'     => array( null, array() ),
			'false'    => array( false, array( false ) ),
			'string'   => array( $deactivate, array( $deactivate ) ),
		);
	}

	public function test_plugin_action_links_escape_the_url_and_text() {
		add_filter(
			'admin_url',
			static function ( $url ) {
				return $url . '&x="><script>alert(1)</script>';
			}
		);
		add_filter(
			'gettext_god-does-not-play-dice',
			static function () {
				return '<b>Settings</b>';
			}
		);

		$links = gdnpd_plugin_action_links( array() );

		$this->assertStringNotContainsString( '<script', $links[0] );
		$this->assertStringNotContainsString( '<b>', $links[0] );
		$this->assertStringContainsString( '&lt;b&gt;Settings&lt;/b&gt;', $links[0] );
		$this->assertSame( 1, substr_count( $links[0], '<a ' ) );
		$this->assertSame( 2, substr_count( $links[0], '"' ), 'The only quotes should be those around the URL.' );
	}

	/**
	 * @dataProvider data_other_hook_suffixes
	 *
	 * @param mixed $hook_suffix Hook suffix.
	 */
	public function test_assets_are_not_enqueued_on_other_screens( $hook_suffix ) {
		$this->ensure_built();

		$output = get_echo( 'gdnpd_enqueue_settings_assets', array( $hook_suffix ) );

		$this->assertSame( '', $output );
		$this->assertFalse( wp_script_is( 'gdnpd-settings', 'registered' ) );
		$this->assertFalse( wp_style_is( 'gdnpd-settings', 'registered' ) );
	}

	public function data_other_hook_suffixes(): array {
		return array(
			'general settings' => array( 'options-general.php' ),
			'plugins'          => array( 'plugins.php' ),
			'another plugin'   => array( 'settings_page_another-plugin' ),
			'top level page'   => array( 'toplevel_page_god-does-not-play-dice' ),
			'longer suffix'    => array( 'settings_page_god-does-not-play-dice-2' ),
			'uppercase'        => array( 'SETTINGS_PAGE_GOD-DOES-NOT-PLAY-DICE' ),
			'empty'            => array( '' ),
			'null'             => array( null ),
			'true'             => array( true ),
		);
	}

	public function test_assets_are_enqueued_on_the_settings_screen() {
		$asset = $this->ensure_built();

		$output = get_echo( 'gdnpd_enqueue_settings_assets', array( self::HOOK_SUFFIX ) );

		$this->assertSame( '', $output );

		$this->assertTrue( wp_script_is( 'gdnpd-settings', 'enqueued' ) );

		$script = wp_scripts()->registered['gdnpd-settings'];

		$this->assertSame( plugins_url( 'build/index.js', GDNPD_FILE ), $script->src );
		$this->assertSame( $asset['dependencies'], $script->deps );
		$this->assertSame( $asset['version'], $script->ver );
		$this->assertSame( 1, wp_scripts()->get_data( 'gdnpd-settings', 'group' ), 'The script should be in the footer.' );
		$this->assertSame( 'god-does-not-play-dice', $script->textdomain );
		$this->assertContains( 'wp-i18n', $script->deps, 'Script translations need wp-i18n.' );

		$this->assertTrue( wp_style_is( 'gdnpd-settings', 'enqueued' ) );

		$style = wp_styles()->registered['gdnpd-settings'];

		$this->assertSame( plugins_url( 'build/style-index.css', GDNPD_FILE ), $style->src );
		$this->assertSame( array( 'wp-components' ), $style->deps );
		$this->assertSame( $asset['version'], $style->ver );
		$this->assertSame( 'replace', wp_styles()->get_data( 'gdnpd-settings', 'rtl' ) );

		$this->assertSame(
			json_decode( wp_json_encode( gdnpd_get_settings_data() ), true ),
			$this->get_script_data()
		);
	}

	public function test_script_data_can_not_close_the_script_element() {
		$this->ensure_built();

		$post_id = self::factory()->post->create( array( 'post_title' => 'Fish & Chips < Pie > Mash' ) );
		$user_id = self::factory()->user->create( array( 'display_name' => 'Ada' ) );

		// Bypass the sanitization of names when they are saved.
		add_filter(
			'get_term',
			static function ( $term ) {
				$term->name = '</script><script>alert( "term" )</script>';
				return $term;
			}
		);
		add_filter(
			'the_title',
			static function ( $title ) {
				return $title . '&lt;/script&gt;';
			}
		);
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->users, array( 'display_name' => '</script><script>alert( "user" )</script>' ), array( 'ID' => $user_id ) );
		clean_user_cache( $user_id );

		$this->set_rules(
			array(
				self::rule(
					'taxonomy',
					array(
						'taxonomy' => 'category',
						'terms'    => array( 1 ),
					)
				),
				self::rule( 'post', array( 'posts' => array( $post_id ) ) ),
				self::rule( 'author', array( 'authors' => array( $user_id ) ) ),
				self::rule(
					'meta',
					array(
						'key'     => 'a>b',
						'compare' => '=',
						'value'   => '1 < 2 > 0',
					)
				),
			)
		);

		gdnpd_enqueue_settings_assets( self::HOOK_SUFFIX );

		$data = $this->get_script_data();

		$this->assertSame( '</script><script>alert( "term" )</script>', $data['labels']['terms'][1] );
		$this->assertSame( 'Fish & Chips < Pie > Mash</script>', $data['labels']['posts'][ $post_id ] );
		$this->assertSame( '</script><script>alert( "user" )</script>', $data['labels']['users'][ $user_id ] );
	}

	/**
	 * Creates an asset file that is deleted after the test.
	 *
	 * @param string $contents Contents of the file.
	 * @return string Path of the file.
	 */
	private function create_asset_file( string $contents ): string {
		$file = get_temp_dir() . 'gdnpd-' . wp_generate_uuid4() . '.asset.php';

		file_put_contents( $file, $contents );
		$this->created[] = $file;

		return $file;
	}

	/**
	 * @dataProvider data_asset_files
	 *
	 * @param string     $contents Contents of the asset file.
	 * @param array|null $expected Expected asset data.
	 */
	public function test_asset_data( string $contents, ?array $expected ) {
		$this->assertSame( $expected, gdnpd_get_asset_data( $this->create_asset_file( $contents ) ) );
	}

	public function data_asset_files(): array {
		return array(
			'a built asset file'                => array(
				"<?php return array( 'dependencies' => array( 'wp-element', 'wp-i18n' ), 'version' => 'abc123' );",
				array(
					'dependencies' => array( 'wp-element', 'wp-i18n' ),
					'version'      => 'abc123',
				),
			),
			'no dependencies'                   => array(
				"<?php return array( 'dependencies' => array(), 'version' => 'abc123' );",
				array(
					'dependencies' => array(),
					'version'      => 'abc123',
				),
			),
			'an empty array'                    => array(
				'<?php return array();',
				array(
					'dependencies' => array(),
					'version'      => GDNPD_VERSION,
				),
			),
			'dependencies that are not handles' => array(
				"<?php return array( 'dependencies' => array( 'k' => 'wp-element', '', 7, null, array( 'wp-data' ), 'wp-i18n' ), 'version' => 'abc123' );",
				array(
					'dependencies' => array( 'wp-element', 'wp-i18n' ),
					'version'      => 'abc123',
				),
			),
			'a single dependency'               => array(
				"<?php return array( 'dependencies' => 'wp-element', 'version' => 'abc123' );",
				array(
					'dependencies' => array( 'wp-element' ),
					'version'      => 'abc123',
				),
			),
			'null dependencies and version'     => array(
				"<?php return array( 'dependencies' => null, 'version' => null );",
				array(
					'dependencies' => array(),
					'version'      => GDNPD_VERSION,
				),
			),
			'a version that is not a string'    => array(
				"<?php return array( 'dependencies' => array( 'wp-element' ), 'version' => 123 );",
				array(
					'dependencies' => array( 'wp-element' ),
					'version'      => GDNPD_VERSION,
				),
			),
			'a file that returns nothing'       => array( '<?php', null ),
			'a file that returns a string'      => array( "<?php return 'abc123';", null ),
			'a file that returns false'         => array( '<?php return false;', null ),
		);
	}

	public function test_asset_data_of_a_missing_file() {
		$this->assertNull( gdnpd_get_asset_data( get_temp_dir() . 'gdnpd-' . wp_generate_uuid4() . '.asset.php' ) );
	}

	public function test_asset_data_of_a_directory() {
		$this->assertNull( gdnpd_get_asset_data( GDNPD_DIR . '/includes' ) );
	}

	public function test_random_url_without_the_rewrite_component() {
		global $wp_rewrite;

		$this->set_permalink_structure( '/%postname%/' );

		$original   = $wp_rewrite;
		$wp_rewrite = null;

		try {
			$url = gdnpd_get_random_url();
		} finally {
			$wp_rewrite = $original;
		}

		$this->assertSame( home_url( '/?random=1' ), $url );
	}

	public function test_a_notice_is_shown_instead_of_the_assets_when_the_plugin_is_not_built() {
		$this->ensure_not_built();

		$output = get_echo( 'gdnpd_enqueue_settings_assets', array( self::HOOK_SUFFIX ) );

		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertStringContainsString( 'God Does Not Play Dice has not been built.', $output );
		$this->assertFalse( wp_script_is( 'gdnpd-settings', 'registered' ) );
		$this->assertFalse( wp_style_is( 'gdnpd-settings', 'registered' ) );
	}

	public function test_no_notice_is_shown_on_other_screens_when_the_plugin_is_not_built() {
		$this->ensure_not_built();

		$this->assertSame( '', get_echo( 'gdnpd_enqueue_settings_assets', array( 'plugins.php' ) ) );
	}

	public function test_settings_data_without_rules() {
		$data = gdnpd_get_settings_data();

		$this->assertSame(
			array( 'enabled', 'coreEnabled', 'rules', 'labels', 'postTypes', 'taxonomies', 'randomUrl', 'permalinksUrl' ),
			array_keys( $data )
		);
		$this->assertTrue( $data['enabled'] );
		$this->assertTrue( $data['coreEnabled'] );
		$this->assertSame( array(), $data['rules'] );
		$this->assertSame(
			array(
				'terms' => array(),
				'posts' => array(),
				'users' => array(),
			),
			$data['labels']
		);
		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . '/?random=1', $data['randomUrl'] );
		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . '/wp-admin/options-permalink.php', $data['permalinksUrl'] );
	}

	public function test_settings_data_lists_the_randomable_post_types() {
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
				'label'       => 'Books',
			)
		);
		register_post_type(
			'film',
			array(
				'public'     => false,
				'randomable' => true,
				'label'      => 'Films',
			)
		);
		register_post_type(
			'note',
			array(
				'public'      => true,
				'has_archive' => false,
				'label'       => 'Notes',
			)
		);
		register_post_type(
			'memo',
			array(
				'public'      => true,
				'has_archive' => true,
				'randomable'  => false,
				'label'       => 'Memos',
			)
		);

		$this->assertSame(
			array(
				array(
					'slug'  => 'post',
					'label' => 'Posts',
				),
				array(
					'slug'  => 'book',
					'label' => 'Books',
				),
				array(
					'slug'  => 'film',
					'label' => 'Films',
				),
			),
			gdnpd_get_settings_data()['postTypes']
		);
	}

	public function test_settings_data_lists_the_public_taxonomies_with_rest_support() {
		register_taxonomy(
			'genre',
			'post',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'label'        => 'Genres',
			)
		);
		register_taxonomy(
			'mood',
			'post',
			array(
				'public'       => true,
				'show_in_rest' => false,
				'label'        => 'Moods',
			)
		);
		register_taxonomy(
			'shelf',
			'post',
			array(
				'public'       => false,
				'show_in_rest' => true,
				'label'        => 'Shelves',
			)
		);

		$this->assertSame(
			array(
				array(
					'slug'  => 'category',
					'label' => 'Categories',
				),
				array(
					'slug'  => 'post_tag',
					'label' => 'Tags',
				),
				array(
					'slug'  => 'genre',
					'label' => 'Genres',
				),
			),
			gdnpd_get_settings_data()['taxonomies']
		);
	}

	public function test_settings_data_names_what_the_rules_refer_to() {
		$term_id = self::factory()->category->create( array( 'name' => 'Rock & Roll' ) );
		$tag_id  = self::factory()->tag->create( array( 'name' => 'Live' ) );
		$post_id = self::factory()->post->create( array( 'post_title' => 'Tom & Jerry: <em>The</em> Movie' ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => '',
			)
		);
		$user_id = self::factory()->user->create( array( 'display_name' => 'Ada Lovelace' ) );

		$gone_term = self::factory()->category->create();
		$gone_post = self::factory()->post->create();
		$gone_user = self::factory()->user->create();

		wp_delete_term( $gone_term, 'category' );
		wp_delete_post( $gone_post, true );
		wp_delete_user( $gone_user );

		$rules = array(
			self::rule(
				'taxonomy',
				array(
					'taxonomy' => 'category',
					'terms'    => array( $term_id, $gone_term ),
				)
			),
			self::rule(
				'taxonomy',
				array(
					'taxonomy' => 'post_tag',
					'terms'    => array( $tag_id, $term_id ),
				),
				'include'
			),
			self::rule( 'post', array( 'posts' => array( $post_id, $gone_post, $page_id ) ) ),
			self::rule( 'author', array( 'authors' => array( $gone_user, $user_id ) ), 'include' ),
			self::rule(
				'date',
				array(
					'operator' => 'before',
					'date'     => '2024-01-15',
				)
			),
			self::rule(
				'meta',
				array(
					'key'     => 'color',
					'compare' => '=',
					'value'   => 'red',
				)
			),
		);

		$this->set_rules( $rules );

		$data = gdnpd_get_settings_data();

		$this->assertSame( $rules, $data['rules'] );
		$this->assertSame(
			array(
				'terms' => array(
					$term_id => 'Rock & Roll',
					$tag_id  => 'Live',
				),
				'posts' => array(
					$post_id => 'Tom & Jerry: The Movie',
					$page_id => '',
				),
				'users' => array(
					$user_id => 'Ada Lovelace',
				),
			),
			$data['labels'],
			'Names should be plain text, and what no longer exists should not be named.'
		);
	}

	public function test_settings_data_reports_whether_the_setting_is_enabled() {
		update_option( 'gdnpd_enabled', false );

		$data = gdnpd_get_settings_data();

		$this->assertFalse( $data['enabled'] );
		$this->assertTrue( $data['coreEnabled'], 'The setting of the plugin should not count as something else disabling the redirects.' );
		$this->assertSame( 10, has_filter( 'wp_enable_random_content_redirect', 'gdnpd_filter_random_content_enabled' ), 'The filter should be added back.' );
		$this->assertFalse( wp_is_random_content_redirect_enabled() );
	}

	public function test_settings_data_reports_whether_something_else_disabled_the_redirects() {
		add_filter( 'wp_enable_random_content_redirect', '__return_false' );

		$data = gdnpd_get_settings_data();

		$this->assertTrue( $data['enabled'] );
		$this->assertFalse( $data['coreEnabled'] );
		$this->assertSame( 10, has_filter( 'wp_enable_random_content_redirect', 'gdnpd_filter_random_content_enabled' ), 'The filter should be added back.' );
	}

	/**
	 * @dataProvider data_permalink_structures
	 *
	 * @param string $structure   Permalink structure.
	 * @param string $random_base Custom random base, if any.
	 * @param string $expected    Path and query string of the random URL.
	 */
	public function test_random_url( string $structure, string $random_base, string $expected ) {
		global $wp_rewrite;

		update_option( 'wp_random_base', $random_base );
		$this->set_permalink_structure( $structure );
		$wp_rewrite->init();

		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . $expected, gdnpd_get_random_url() );
	}

	public function data_permalink_structures(): array {
		return array(
			'plain'                        => array( '', '', '/?random=1' ),
			'plain, with a custom base'    => array( '', 'lucky', '/?random=1' ),
			'post name'                    => array( '/%postname%/', '', '/random/' ),
			'no trailing slash'            => array( '/%postname%', '', '/random' ),
			'with a front'                 => array( '/blog/%postname%/', '', '/random/' ),
			'custom base'                  => array( '/%postname%/', 'lucky-dip', '/lucky-dip/' ),
			'PATHINFO'                     => array( '/index.php/%postname%/', '', '/index.php/random/' ),
			'PATHINFO, with a custom base' => array( '/index.php/%year%/%postname%', 'lucky', '/index.php/lucky' ),
		);
	}

	/**
	 * @dataProvider data_permalink_structures
	 *
	 * @param string $structure   Permalink structure.
	 * @param string $random_base Custom random base, if any.
	 * @param string $expected    Path and query string of the random URL.
	 */
	public function test_random_url_requests_random_content( string $structure, string $random_base, string $expected ) {
		global $wp_rewrite;

		update_option( 'wp_random_base', $random_base );
		$this->set_permalink_structure( $structure );
		$wp_rewrite->init();
		flush_rewrite_rules();

		$post_id = self::factory()->post->create();

		$this->assertSame( array( $post_id ), $this->get_eligible_post_ids( $expected ), 'The URL shown to the user should be one that works.' );
	}

	public function test_random_url_follows_the_home_url() {
		update_option( 'home', 'https://example.com/blog' );

		$this->assertSame( 'https://example.com/blog/?random=1', gdnpd_get_random_url() );

		$this->set_permalink_structure( '/%postname%/' );

		$this->assertSame( 'https://example.com/blog/random/', gdnpd_get_random_url() );
	}

	public function test_plugin_description_is_the_random_url() {
		$file    = plugin_basename( GDNPD_FILE );
		$plugins = array(
			'hello.php' => array(
				'Name'        => 'Hello Dolly',
				'Description' => 'This is not just a plugin.',
			),
			$file       => array(
				'Name'        => 'God Does Not Play Dice',
				'Description' => 'Rules for which posts the random content redirect may select.',
			),
		);

		$filtered = gdnpd_filter_plugin_description( $plugins );

		$this->assertSame( '<a href="http://' . WP_TESTS_DOMAIN . '/?random=1">http://' . WP_TESTS_DOMAIN . '/?random=1</a>', $filtered[ $file ]['Description'] );
		$this->assertSame( 'God Does Not Play Dice', $filtered[ $file ]['Name'] );
		$this->assertSame( $plugins['hello.php'], $filtered['hello.php'] );
		$this->assertSame( array_keys( $plugins ), array_keys( $filtered ) );

		$this->set_permalink_structure( '/%postname%/' );

		$filtered = gdnpd_filter_plugin_description( $plugins );

		$this->assertSame( '<a href="http://' . WP_TESTS_DOMAIN . '/random/">http://' . WP_TESTS_DOMAIN . '/random/</a>', $filtered[ $file ]['Description'] );
	}

	public function test_plugin_description_is_escaped() {
		$file = plugin_basename( GDNPD_FILE );

		add_filter(
			'home_url',
			static function () {
				return 'http://example.org/?a=1&b="><script>alert(1)</script>';
			}
		);

		$filtered = gdnpd_filter_plugin_description( array( $file => array( 'Description' => '' ) ) );

		$this->assertStringNotContainsString( '<script', $filtered[ $file ]['Description'] );
		$this->assertSame( 1, substr_count( $filtered[ $file ]['Description'], '<a ' ) );
		$this->assertSame( 2, substr_count( $filtered[ $file ]['Description'], '"' ), 'The only quotes should be those around the URL.' );
	}

	/**
	 * @dataProvider data_plugins_without_this_plugin
	 *
	 * @param mixed                $plugins  Plugins.
	 * @param array<string, mixed> $expected Filtered plugins.
	 */
	public function test_plugin_description_filter_without_this_plugin( $plugins, array $expected ) {
		$this->assertSame( $expected, gdnpd_filter_plugin_description( $plugins ) );
	}

	public function data_plugins_without_this_plugin(): array {
		$hello = array(
			'hello.php' => array(
				'Name'        => 'Hello Dolly',
				'Description' => 'This is not just a plugin.',
			),
		);

		return array(
			'other plugins' => array( $hello, $hello ),
			'no plugins'    => array( array(), array() ),
			'null'          => array( null, array() ),
			'string'        => array( 'plugins', array( 'plugins' ) ),
		);
	}

	public function test_plugins_screen_shows_the_random_url() {
		$file = plugin_basename( GDNPD_FILE );

		$plugins = apply_filters( 'all_plugins', array( $file => array( 'Description' => 'Original.' ) ) );

		$this->assertStringContainsString( '/?random=1', $plugins[ $file ]['Description'] );

		$links = apply_filters( "plugin_action_links_{$file}", array() );

		$this->assertStringContainsString( 'options-general.php?page=god-does-not-play-dice', $links[0] );
	}
}

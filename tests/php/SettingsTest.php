<?php
/**
 * SettingsTest class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Tests the registration and storage of the settings.
 */
class SettingsTest extends GDNPD_Unit_Test_Case {

	/**
	 * @var int
	 */
	private static $admin_id;

	/**
	 * @var int
	 */
	private static $editor_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * Dispatches a request to the settings endpoint.
	 *
	 * @param array<string, mixed>|null $settings Settings to save, or null to read the settings.
	 * @return WP_REST_Response Response.
	 */
	private function request_settings( ?array $settings = null ): WP_REST_Response {
		$request = new WP_REST_Request( null === $settings ? 'GET' : 'POST', '/wp/v2/settings' );

		if ( null !== $settings ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $settings ) );
		}

		return rest_get_server()->dispatch( $request );
	}

	public function test_settings_are_registered() {
		$settings = get_registered_settings();

		$this->assertArrayHasKey( 'gdnpd_enabled', $settings );
		$this->assertSame( 'gdnpd', $settings['gdnpd_enabled']['group'] );
		$this->assertSame( 'boolean', $settings['gdnpd_enabled']['type'] );
		$this->assertTrue( $settings['gdnpd_enabled']['default'] );
		$this->assertTrue( $settings['gdnpd_enabled']['show_in_rest'] );

		$this->assertArrayHasKey( 'gdnpd_rules', $settings );
		$this->assertSame( 'gdnpd', $settings['gdnpd_rules']['group'] );
		$this->assertSame( 'array', $settings['gdnpd_rules']['type'] );
		$this->assertSame( array(), $settings['gdnpd_rules']['default'] );
		$this->assertSame( 'gdnpd_sanitize_rules', $settings['gdnpd_rules']['sanitize_callback'] );

		$schema = $settings['gdnpd_rules']['show_in_rest']['schema'];

		$this->assertSame( 'array', $schema['type'] );
		$this->assertSame( 'object', $schema['items']['type'] );
		$this->assertSame(
			array( 'id', 'type', 'mode', 'taxonomy', 'terms', 'post_types', 'posts', 'authors', 'operator', 'date', 'date_end', 'amount', 'unit', 'key', 'compare', 'value' ),
			array_keys( $schema['items']['properties'] )
		);
		$this->assertSame( gdnpd_get_rule_types(), $schema['items']['properties']['type']['enum'] );
		$this->assertSame( array( 'exclude', 'include' ), $schema['items']['properties']['mode']['enum'] );
	}

	public function test_registering_the_settings_again_keeps_them() {
		gdnpd_register_settings();
		gdnpd_register_settings();

		$this->assertArrayHasKey( 'gdnpd_enabled', get_registered_settings() );
		$this->assertArrayHasKey( 'gdnpd_rules', get_registered_settings() );
	}

	public function test_options_have_defaults() {
		$this->assertTrue( get_option( 'gdnpd_enabled' ) );
		$this->assertSame( array(), get_option( 'gdnpd_rules' ) );
		$this->assertSame( array(), gdnpd_get_rules() );
	}

	public function test_saving_the_rules_option_sanitizes_it() {
		update_option(
			'gdnpd_rules',
			array(
				array(
					'id'    => 'Keep Me',
					'type'  => 'post',
					'mode'  => 'include',
					'posts' => array( '5', 5, 'x' ),
					'extra' => true,
				),
				array(
					'type'  => 'post',
					'posts' => array(),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'    => 'keepme',
					'type'  => 'post',
					'mode'  => 'include',
					'posts' => array( 5 ),
				),
			),
			get_option( 'gdnpd_rules' )
		);
	}

	/**
	 * @dataProvider data_stored_values_that_are_not_rules
	 *
	 * @param mixed $stored Stored option value.
	 */
	public function test_get_rules_survives_a_corrupt_option( $stored ) {
		// Bypass the sanitization of update_option(), as a database edit or an import would.
		add_filter(
			'option_gdnpd_rules',
			static function () use ( $stored ) {
				return $stored;
			}
		);

		$this->assertSame( array(), gdnpd_get_rules() );
	}

	public function data_stored_values_that_are_not_rules(): array {
		return array(
			'empty string'      => array( '' ),
			'string'            => array( 'a:0:{}' ),
			'false'             => array( false ),
			'integer'           => array( 1 ),
			'object'            => array( new stdClass() ),
			'list of non-rules' => array( array( 'post', 5, null, array(), array( 'type' => 'post' ) ) ),
		);
	}

	public function test_get_rules_removes_rules_that_have_become_invalid() {
		register_taxonomy( 'genre', 'post' );
		register_post_type( 'book', array( 'public' => true ) );

		$this->set_rules(
			array(
				self::rule(
					'taxonomy',
					array(
						'taxonomy' => 'genre',
						'terms'    => array( 1 ),
					)
				),
				self::rule( 'post_type', array( 'post_types' => array( 'book' ) ) ),
				self::rule( 'post_type', array( 'post_types' => array( 'book', 'post' ) ), 'include' ),
			)
		);

		$this->assertCount( 3, gdnpd_get_rules() );

		// For example, the plugin that registers them is deactivated.
		unregister_taxonomy( 'genre' );
		unregister_post_type( 'book' );

		$rules = gdnpd_get_rules();

		$this->assertCount( 1, $rules );
		$this->assertSame( 'post_type', $rules[0]['type'] );
		$this->assertSame( 'include', $rules[0]['mode'] );
		$this->assertSame( array( 'post' ), $rules[0]['post_types'] );
	}

	public function test_rest_settings_include_the_defaults() {
		wp_set_current_user( self::$admin_id );

		$response = $this->request_settings();
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['gdnpd_enabled'] );
		$this->assertSame( array(), $data['gdnpd_rules'] );
	}

	public function test_rest_settings_can_be_saved() {
		wp_set_current_user( self::$admin_id );

		$response = $this->request_settings(
			array(
				'gdnpd_enabled' => false,
				'gdnpd_rules'   => array(
					array(
						'id'       => 'one',
						'type'     => 'date',
						'mode'     => 'include',
						'operator' => 'within_last',
						'amount'   => 3,
						'unit'     => 'month',
						'date'     => '',
						'date_end' => '',
					),
					array(
						'id'      => 'two',
						'type'    => 'meta',
						'mode'    => 'exclude',
						'key'     => ' hidden ',
						'compare' => 'EXISTS',
						'value'   => 'ignored',
						'amount'  => 0,
					),
				),
			)
		);

		$expected = array(
			array(
				'id'       => 'one',
				'type'     => 'date',
				'mode'     => 'include',
				'operator' => 'within_last',
				'amount'   => 3,
				'unit'     => 'month',
			),
			array(
				'id'      => 'two',
				'type'    => 'meta',
				'mode'    => 'exclude',
				'key'     => 'hidden',
				'compare' => 'EXISTS',
				'value'   => '',
			),
		);

		$data = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $data['gdnpd_enabled'] );
		$this->assertSame( $expected, $data['gdnpd_rules'] );
		$this->assertSame( $expected, gdnpd_get_rules() );
		$this->assertFalse( (bool) get_option( 'gdnpd_enabled' ) );
	}

	public function test_rest_settings_remove_incomplete_rules() {
		wp_set_current_user( self::$admin_id );

		$response = $this->request_settings(
			array(
				'gdnpd_rules' => array(
					array(
						'id'       => 'incomplete1',
						'type'     => 'taxonomy',
						'mode'     => 'exclude',
						'taxonomy' => 'category',
						'terms'    => array(),
					),
					array(
						'id'    => 'complete',
						'type'  => 'post',
						'mode'  => 'exclude',
						'posts' => array( 4 ),
					),
					array(
						'id'       => 'incomplete2',
						'type'     => 'date',
						'mode'     => 'exclude',
						'operator' => 'before',
						'date'     => '',
						'date_end' => '',
						'amount'   => 30,
						'unit'     => 'day',
					),
				),
			)
		);

		$data = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $data['gdnpd_rules'] );
		$this->assertSame( 'complete', $data['gdnpd_rules'][0]['id'] );
		$this->assertTrue( $data['gdnpd_enabled'], 'A setting that was not sent should keep its value.' );
	}

	/**
	 * @dataProvider data_rules_the_rest_schema_rejects
	 *
	 * @param mixed $rules Value of the rules setting.
	 */
	public function test_rest_settings_reject_rules_that_do_not_match_the_schema( $rules ) {
		wp_set_current_user( self::$admin_id );

		$existing = array(
			self::rule( 'post', array( 'posts' => array( 4 ) ) ),
		);
		$this->set_rules( $existing );

		$response = $this->request_settings( array( 'gdnpd_rules' => $rules ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $existing, gdnpd_get_rules(), 'The saved rules should not change.' );
	}

	public function data_rules_the_rest_schema_rejects(): array {
		return array(
			'a string'                  => array( 'everything' ),
			'a rule that is a string'   => array( array( 'post' ) ),
			'an unknown rule type'      => array( array( array( 'type' => 'comment' ) ) ),
			'an unknown mode'           => array(
				array(
					array(
						'type'  => 'post',
						'mode'  => 'maybe',
						'posts' => array( 1 ),
					),
				),
			),
			'IDs that are not integers' => array(
				array(
					array(
						'type'  => 'post',
						'posts' => array( 'hello-world' ),
					),
				),
			),
			'an amount in words'        => array(
				array(
					array(
						'type'     => 'date',
						'operator' => 'older_than',
						'amount'   => 'three',
						'unit'     => 'day',
					),
				),
			),
			'a key that is an object'   => array(
				array(
					array(
						'type'    => 'meta',
						'key'     => array( 'a' => 'b' ),
						'compare' => '=',
					),
				),
			),
		);
	}

	public function test_rest_settings_can_not_be_read_or_saved_without_permission() {
		$rules = array(
			array(
				'id'    => 'sneaky',
				'type'  => 'post',
				'mode'  => 'include',
				'posts' => array( 1 ),
			),
		);

		foreach ( array( 0, self::$editor_id ) as $user_id ) {
			wp_set_current_user( $user_id );

			$expected_status = $user_id ? 403 : 401;

			$this->assertSame( $expected_status, $this->request_settings()->get_status() );
			$this->assertSame(
				$expected_status,
				$this->request_settings(
					array(
						'gdnpd_enabled' => false,
						'gdnpd_rules'   => $rules,
					)
				)->get_status()
			);
		}

		$this->assertTrue( get_option( 'gdnpd_enabled' ) );
		$this->assertSame( array(), gdnpd_get_rules() );
	}
}

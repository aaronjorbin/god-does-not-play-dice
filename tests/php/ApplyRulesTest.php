<?php
/**
 * ApplyRulesTest class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Tests how the rules change the query variables of a random content request.
 */
class ApplyRulesTest extends GDNPD_Unit_Test_Case {

	private const TAG_CLAUSE = array(
		'taxonomy' => 'post_tag',
		'field'    => 'term_id',
		'terms'    => array( 9 ),
	);

	/**
	 * Applies rules to the main query of a random content request.
	 *
	 * @param array<int, array<string, mixed>> $rules      Rules.
	 * @param array<string, mixed>             $query_vars Query variables already set on the query.
	 * @return WP_Query The query.
	 */
	private function apply( array $rules, array $query_vars = array() ): WP_Query {
		$this->set_rules( $rules );

		$query = $this->create_random_query( $query_vars );

		gdnpd_apply_rules_to_query( $query );

		return $query;
	}

	private static function exclude_posts_rule(): array {
		return self::rule( 'post', array( 'posts' => array( 5 ) ) );
	}

	/**
	 * @dataProvider data_values_that_are_not_queries
	 *
	 * @param mixed $value Value.
	 */
	public function test_values_that_are_not_queries_are_ignored( $value ) {
		$this->set_rules( array( self::exclude_posts_rule() ) );
		$copy = is_object( $value ) ? clone $value : $value;

		gdnpd_apply_rules_to_query( $value );

		$this->assertEquals( $copy, $value );
	}

	public function data_values_that_are_not_queries(): array {
		return array(
			'null'   => array( null ),
			'string' => array( 'random=1' ),
			'array'  => array( array( 'random' => '1' ) ),
			'object' => array( (object) array( 'query_vars' => array( 'random' => '1' ) ) ),
		);
	}

	public function test_the_rules_apply_to_random_content_requests() {
		$query = $this->apply( array( self::exclude_posts_rule() ) );

		$this->assertTrue( wp_is_random_content_query( $query ) );
		$this->assertSame( array( 5 ), $query->get( 'post__not_in' ) );
	}

	public function test_the_rules_apply_to_head_requests() {
		$_SERVER['REQUEST_METHOD'] = 'HEAD';

		$query = $this->apply( array( self::exclude_posts_rule() ) );

		$this->assertSame( array( 5 ), $query->get( 'post__not_in' ) );
	}

	public function test_requests_without_rules_are_not_changed() {
		$this->set_rules( array() );

		$query  = $this->create_random_query( array( 'cat' => '3' ) );
		$before = $query->query_vars;

		gdnpd_apply_rules_to_query( $query );

		$this->assertSame( $before, $query->query_vars );
	}

	public function test_requests_with_only_invalid_rules_are_not_changed() {
		$stored = array(
			array(
				'type'  => 'post',
				'posts' => array( 'x' ),
			),
			array(
				'type'     => 'taxonomy',
				'taxonomy' => 'gone',
				'terms'    => array( 1 ),
			),
			'nonsense',
		);

		add_filter(
			'option_gdnpd_rules',
			static function () use ( $stored ) {
				return $stored;
			}
		);

		$query  = $this->create_random_query();
		$before = $query->query_vars;

		gdnpd_apply_rules_to_query( $query );

		$this->assertSame( $before, $query->query_vars );
	}

	public function test_requests_that_are_not_for_random_content_are_not_changed() {
		$this->set_rules( array( self::exclude_posts_rule() ) );

		$query = new WP_Query();

		$GLOBALS['wp_the_query'] = $query;
		$GLOBALS['wp_query']     = $query;

		$query->parse_query( array() );
		$before = $query->query_vars;

		gdnpd_apply_rules_to_query( $query );

		$this->assertSame( $before, $query->query_vars );
	}

	public function test_queries_other_than_the_main_query_are_not_changed() {
		$this->set_rules( array( self::exclude_posts_rule() ) );
		$this->create_random_query();

		$query = new WP_Query();
		$query->parse_query( array( 'random' => '1' ) );
		$before = $query->query_vars;

		gdnpd_apply_rules_to_query( $query );

		$this->assertTrue( $query->is_random() );
		$this->assertSame( $before, $query->query_vars );
	}

	/**
	 * @dataProvider data_query_vars_of_requests_that_never_select_random_content
	 *
	 * @param array<string, mixed> $query_vars Query variables.
	 */
	public function test_requests_that_never_select_random_content_are_not_changed( array $query_vars ) {
		$this->set_rules( array( self::exclude_posts_rule() ) );

		$query  = $this->create_random_query( $query_vars );
		$before = $query->query_vars;

		gdnpd_apply_rules_to_query( $query );

		$this->assertSame( $before, $query->query_vars );
	}

	public function data_query_vars_of_requests_that_never_select_random_content(): array {
		return array(
			'search'                           => array( array( 's' => 'dice' ) ),
			'feed'                             => array( array( 'feed' => 'rss2' ) ),
			'single post'                      => array( array( 'p' => '5' ) ),
			'page'                             => array( array( 'pagename' => 'about' ) ),
			'post type that is not randomable' => array( array( 'post_type' => 'page' ) ),
			'post type that does not exist'    => array( array( 'post_type' => 'nope' ) ),
		);
	}

	/**
	 * @dataProvider data_request_methods_that_never_select_random_content
	 *
	 * @param string|null $method Request method, or null for none.
	 */
	public function test_requests_with_other_methods_are_not_changed( ?string $method ) {
		if ( null === $method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $method;
		}

		$query = $this->apply( array( self::exclude_posts_rule() ) );

		$this->assertSame( array(), $query->get( 'post__not_in' ) );
	}

	public function data_request_methods_that_never_select_random_content(): array {
		return array(
			'POST'   => array( 'POST' ),
			'PUT'    => array( 'PUT' ),
			'DELETE' => array( 'DELETE' ),
			'empty'  => array( '' ),
			'none'   => array( null ),
		);
	}

	public function test_admin_requests_are_not_changed() {
		set_current_screen( 'edit.php' );

		$query = $this->apply( array( self::exclude_posts_rule() ) );

		$this->assertSame( array(), $query->get( 'post__not_in' ) );
	}

	public function test_requests_are_not_changed_when_the_redirects_are_disabled_by_the_setting() {
		update_option( 'gdnpd_enabled', false );

		$query = $this->apply( array( self::exclude_posts_rule() ) );

		$this->assertSame( array(), $query->get( 'post__not_in' ) );
	}

	public function test_requests_are_not_changed_when_the_redirects_are_disabled_by_a_filter() {
		add_filter( 'wp_enable_random_content_redirect', '__return_false' );

		$query = $this->apply( array( self::exclude_posts_rule() ) );

		$this->assertSame( array(), $query->get( 'post__not_in' ) );
	}

	/**
	 * @dataProvider data_clause_rules
	 *
	 * @param string               $query_var Query variable the rule sets.
	 * @param array<string, mixed> $rule      Rule.
	 */
	public function test_clauses_are_joined_by_and( string $query_var, array $rule ) {
		$clause = gdnpd_get_query_constraints( array( $rule ) )[ $query_var ][0];
		$query  = $this->apply( array( $rule, $rule ) );

		$this->assertSame(
			array(
				'relation' => 'AND',
				$clause,
				$clause,
			),
			$query->get( $query_var )
		);

		foreach ( array_diff( array( 'tax_query', 'meta_query', 'date_query' ), array( $query_var ) ) as $other ) {
			$this->assertEmpty( $query->get( $other ), "The {$other} query variable should not be set." );
		}

		$this->assertSame( array(), $query->get( 'post__in' ) );
		$this->assertSame( array(), $query->get( 'post__not_in' ) );
		$this->assertSame( array(), $query->get( 'author__in' ) );
		$this->assertSame( array(), $query->get( 'author__not_in' ) );
		$this->assertEmpty( $query->get( 'post_type' ) );
	}

	/**
	 * @dataProvider data_clause_rules
	 *
	 * @param string               $query_var Query variable the rule sets.
	 * @param array<string, mixed> $rule      Rule.
	 */
	public function test_clauses_already_on_the_query_are_nested( string $query_var, array $rule ) {
		$clause   = gdnpd_get_query_constraints( array( $rule ) )[ $query_var ][0];
		$existing = array(
			'relation' => 'OR',
			array( 'existing' => 'clause' ),
			array( 'another' => 'clause' ),
		);

		$query = $this->apply( array( $rule ), array( $query_var => $existing ) );

		$this->assertSame(
			array(
				'relation' => 'AND',
				$existing,
				$clause,
			),
			$query->get( $query_var )
		);
	}

	/**
	 * @dataProvider data_clause_rules
	 *
	 * @param string               $query_var Query variable the rule sets.
	 * @param array<string, mixed> $rule      Rule.
	 */
	public function test_empty_values_already_on_the_query_are_replaced( string $query_var, array $rule ) {
		$clause = gdnpd_get_query_constraints( array( $rule ) )[ $query_var ][0];

		foreach ( array( array(), '', null, false, 'not clauses' ) as $existing ) {
			$query = $this->create_random_query();
			$query->set( $query_var, $existing );
			$this->set_rules( array( $rule ) );

			gdnpd_apply_rules_to_query( $query );

			$this->assertSame(
				array(
					'relation' => 'AND',
					$clause,
				),
				$query->get( $query_var )
			);
		}
	}

	public function data_clause_rules(): array {
		return array(
			'taxonomy' => array(
				'tax_query',
				self::rule(
					'taxonomy',
					array(
						'taxonomy' => 'category',
						'terms'    => array( 3 ),
					)
				),
			),
			'meta'     => array(
				'meta_query',
				self::rule(
					'meta',
					array(
						'key'     => 'color',
						'compare' => '=',
						'value'   => 'red',
					),
					'include'
				),
			),
			'date'     => array(
				'date_query',
				self::rule(
					'date',
					array(
						'operator' => 'before',
						'date'     => '2024-01-15',
					)
				),
			),
		);
	}

	/**
	 * @dataProvider data_post_rules
	 *
	 * @param array<int, array{0: string, 1: int[]}> $rules                 Mode and posts of each rule.
	 * @param array<string, mixed>                   $query_vars            Query variables already on the query.
	 * @param array<int>                             $expected_post__in     Resulting `post__in`.
	 * @param array<int>                             $expected_post__not_in Resulting `post__not_in`.
	 */
	public function test_post_rules( array $rules, array $query_vars, array $expected_post__in, array $expected_post__not_in ) {
		$rules = array_map(
			static function ( array $rule ): array {
				return self::rule( 'post', array( 'posts' => $rule[1] ), $rule[0] );
			},
			$rules
		);

		$query = $this->apply( $rules, $query_vars );

		$this->assertSame( $expected_post__in, $query->get( 'post__in' ), 'post__in' );
		$this->assertSame( $expected_post__not_in, $query->get( 'post__not_in' ), 'post__not_in' );
	}

	public function data_post_rules(): array {
		// WP_Query selects nothing when `post__in` is array( 0 ).
		$nothing = array( 0 );

		return array(
			'exclude'                                    => array(
				array( array( 'exclude', array( 5, 6 ) ) ),
				array(),
				array(),
				array( 5, 6 ),
			),
			'exclude twice'                              => array(
				array( array( 'exclude', array( 5, 6 ) ), array( 'exclude', array( 6, 7 ) ) ),
				array(),
				array(),
				array( 5, 6, 7 ),
			),
			'exclude, with posts already excluded'       => array(
				array( array( 'exclude', array( 5, 6 ) ) ),
				array( 'post__not_in' => array( '6', 8 ) ),
				array(),
				array( 6, 8, 5 ),
			),
			'exclude, with posts already included'       => array(
				array( array( 'exclude', array( 5, 6 ) ) ),
				array( 'post__in' => array( '4', 5, 7 ) ),
				array( 4, 7 ),
				array(),
			),
			'exclude, with posts already included and excluded' => array(
				array( array( 'exclude', array( 5 ) ) ),
				array(
					'post__in'     => array( 4, 5, 7 ),
					'post__not_in' => array( 7 ),
				),
				array( 4 ),
				array( 7 ),
			),
			'exclude every post already included'        => array(
				array( array( 'exclude', array( 5, 6 ) ) ),
				array( 'post__in' => array( 6, 5 ) ),
				$nothing,
				array(),
			),
			'include'                                    => array(
				array( array( 'include', array( 5, 6 ) ) ),
				array(),
				array( 5, 6 ),
				array(),
			),
			'include twice'                              => array(
				array( array( 'include', array( 5, 6, 7 ) ), array( 'include', array( 7, 8, 6 ) ) ),
				array(),
				array( 6, 7 ),
				array(),
			),
			'include twice, without posts in common'     => array(
				array( array( 'include', array( 5 ) ), array( 'include', array( 6 ) ) ),
				array(),
				$nothing,
				array(),
			),
			'include and exclude'                        => array(
				array( array( 'include', array( 5, 6, 7 ) ), array( 'exclude', array( 6 ) ) ),
				array(),
				array( 5, 7 ),
				array(),
			),
			'include and exclude the same posts'         => array(
				array( array( 'exclude', array( 5, 6, 9 ) ), array( 'include', array( 6, 5 ) ) ),
				array(),
				$nothing,
				array(),
			),
			'include, with posts already included'       => array(
				array( array( 'include', array( 5, 6, 7 ) ) ),
				array( 'post__in' => array( '7', 8, 5 ) ),
				array( 7, 5 ),
				array(),
			),
			'include, with other posts already included' => array(
				array( array( 'include', array( 5, 6 ) ) ),
				array( 'post__in' => array( 7, 8 ) ),
				$nothing,
				array(),
			),
			'include, with posts already excluded'       => array(
				array( array( 'include', array( 5, 6, 7 ) ) ),
				array( 'post__not_in' => array( '6' ) ),
				array( 5, 7 ),
				array( '6' ),
			),
			'include, with every post already excluded'  => array(
				array( array( 'include', array( 5, 6 ) ) ),
				array( 'post__not_in' => array( 5, 6, 7 ) ),
				$nothing,
				array( 5, 6, 7 ),
			),
		);
	}

	/**
	 * @dataProvider data_author_rules
	 *
	 * @param array<int, array{0: string, 1: int[]}> $rules                   Mode and authors of each rule.
	 * @param array<string, mixed>                   $query_vars              Query variables already on the query.
	 * @param array<int>                             $expected_author__in     Resulting `author__in`.
	 * @param array<int>                             $expected_author__not_in Resulting `author__not_in`.
	 * @param bool                                   $expected_nothing        Whether no post may be selected.
	 */
	public function test_author_rules( array $rules, array $query_vars, array $expected_author__in, array $expected_author__not_in, bool $expected_nothing = false ) {
		$rules = array_map(
			static function ( array $rule ): array {
				return self::rule( 'author', array( 'authors' => $rule[1] ), $rule[0] );
			},
			$rules
		);

		$query = $this->apply( $rules, $query_vars );

		$this->assertSame( $expected_author__in, $query->get( 'author__in' ), 'author__in' );
		$this->assertSame( $expected_author__not_in, $query->get( 'author__not_in' ), 'author__not_in' );
		$this->assertSame( $expected_nothing ? array( 0 ) : array(), $query->get( 'post__in' ), 'post__in' );
	}

	public function data_author_rules(): array {
		return array(
			'exclude'                                      => array(
				array( array( 'exclude', array( 2, 3 ) ) ),
				array(),
				array(),
				array( 2, 3 ),
			),
			'exclude twice'                                => array(
				array( array( 'exclude', array( 2, 3 ) ), array( 'exclude', array( 3, 4 ) ) ),
				array(),
				array(),
				array( 2, 3, 4 ),
			),
			'exclude, with authors already excluded'       => array(
				array( array( 'exclude', array( 2, 3 ) ) ),
				array( 'author__not_in' => array( '3', 9 ) ),
				array(),
				array( 3, 9, 2 ),
			),
			// WP_Query ignores `author__in` when `author__not_in` is set, so the lists are combined.
			'exclude, with authors already included'       => array(
				array( array( 'exclude', array( 2, 3 ) ) ),
				array( 'author__in' => array( '3', 4, 5 ) ),
				array( 4, 5 ),
				array(),
			),
			'exclude every author already included'        => array(
				array( array( 'exclude', array( 2, 3 ) ) ),
				array( 'author__in' => array( 3, 2 ) ),
				array(),
				array(),
				true,
			),
			'include'                                      => array(
				array( array( 'include', array( 2, 3 ) ) ),
				array(),
				array( 2, 3 ),
				array(),
			),
			'include twice'                                => array(
				array( array( 'include', array( 2, 3, 4 ) ), array( 'include', array( 4, 3, 5 ) ) ),
				array(),
				array( 3, 4 ),
				array(),
			),
			'include twice, without authors in common'     => array(
				array( array( 'include', array( 2 ) ), array( 'include', array( 3 ) ) ),
				array(),
				array(),
				array(),
				true,
			),
			'include and exclude'                          => array(
				array( array( 'include', array( 2, 3, 4 ) ), array( 'exclude', array( 3 ) ) ),
				array(),
				array( 2, 4 ),
				array(),
			),
			'include and exclude the same authors'         => array(
				array( array( 'include', array( 2, 3 ) ), array( 'exclude', array( 3, 2, 7 ) ) ),
				array(),
				array(),
				array(),
				true,
			),
			'include, with authors already included'       => array(
				array( array( 'include', array( 2, 3, 4 ) ) ),
				array( 'author__in' => array( '4', 5, 2 ) ),
				array( 4, 2 ),
				array(),
			),
			'include, with other authors already included' => array(
				array( array( 'include', array( 2, 3 ) ) ),
				array( 'author__in' => array( 4 ) ),
				array( 4 ),
				array(),
				true,
			),
			'include, with authors already excluded'       => array(
				array( array( 'include', array( 2, 3, 4 ) ) ),
				array( 'author__not_in' => array( '3' ) ),
				array( 2, 4 ),
				array(),
			),
			'include, with every author already excluded'  => array(
				array( array( 'include', array( 2, 3 ) ) ),
				array( 'author__not_in' => array( 2, 3 ) ),
				array(),
				array(),
				true,
			),
		);
	}

	/**
	 * @dataProvider data_post_type_rules
	 *
	 * @param array<int, array{0: string, 1: string[]}> $rules      Mode and post types of each rule.
	 * @param array<string, mixed>                      $query_vars Query variables already on the query.
	 * @param string[]|null                             $expected   Resulting `post_type`, or null if no
	 *                                                              post may be selected.
	 */
	public function test_post_type_rules( array $rules, array $query_vars, ?array $expected ) {
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);
		register_post_type(
			'film',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);
		register_post_type(
			'note',
			array(
				'public'      => true,
				'has_archive' => false,
			)
		);

		$rules = array_map(
			static function ( array $rule ): array {
				return self::rule( 'post_type', array( 'post_types' => $rule[1] ), $rule[0] );
			},
			$rules
		);

		$query = $this->apply( $rules, $query_vars );

		if ( null === $expected ) {
			$this->assertSame( array( 0 ), $query->get( 'post__in' ) );
			$this->assertSame( $query_vars['post_type'] ?? '', $query->get( 'post_type' ), 'The post types should not change.' );
		} else {
			$this->assertSame( array(), $query->get( 'post__in' ) );
			$this->assertSame( $expected, $query->get( 'post_type' ) );
		}
	}

	public function data_post_type_rules(): array {
		return array(
			// The random URL on its own selects posts, unless a rule includes other post types.
			'home, include another post type'             => array(
				array( array( 'include', array( 'book' ) ) ),
				array(),
				array( 'book' ),
			),
			'home, include several post types'            => array(
				array( array( 'include', array( 'film', 'post', 'book' ) ) ),
				array(),
				array( 'film', 'post', 'book' ),
			),
			'home, include post types that are not randomable' => array(
				array( array( 'include', array( 'page', 'book', 'note', 'attachment' ) ) ),
				array(),
				array( 'book' ),
			),
			'home, include only post types that are not randomable' => array(
				array( array( 'include', array( 'page', 'note' ) ) ),
				array(),
				null,
			),
			'home, include twice'                         => array(
				array( array( 'include', array( 'post', 'book' ) ), array( 'include', array( 'book', 'film' ) ) ),
				array(),
				array( 'book' ),
			),
			'home, include twice, without post types in common' => array(
				array( array( 'include', array( 'post' ) ), array( 'include', array( 'book' ) ) ),
				array(),
				null,
			),
			'home, include and exclude'                   => array(
				array( array( 'include', array( 'post', 'book', 'film' ) ), array( 'exclude', array( 'book' ) ) ),
				array(),
				array( 'post', 'film' ),
			),
			'home, include and exclude the same post types' => array(
				array( array( 'exclude', array( 'book', 'post' ) ), array( 'include', array( 'book' ) ) ),
				array(),
				null,
			),
			'home, exclude another post type'             => array(
				array( array( 'exclude', array( 'book' ) ) ),
				array(),
				array( 'post' ),
			),
			'home, exclude posts'                         => array(
				array( array( 'exclude', array( 'post' ) ) ),
				array(),
				null,
			),
			'archive, include its post type'              => array(
				array( array( 'include', array( 'post', 'book' ) ) ),
				array( 'post_type' => 'book' ),
				array( 'book' ),
			),
			'archive, include another post type'          => array(
				array( array( 'include', array( 'post', 'film' ) ) ),
				array( 'post_type' => 'book' ),
				null,
			),
			'archive, exclude its post type'              => array(
				array( array( 'exclude', array( 'book' ) ) ),
				array( 'post_type' => 'book' ),
				null,
			),
			'archive, exclude another post type'          => array(
				array( array( 'exclude', array( 'film' ) ) ),
				array( 'post_type' => 'book' ),
				array( 'book' ),
			),
			'several post types, include one'             => array(
				array( array( 'include', array( 'film' ) ) ),
				array( 'post_type' => array( 'book', 'film', 'page' ) ),
				array( 'film' ),
			),
			'several post types, exclude one'             => array(
				array( array( 'exclude', array( 'film' ) ) ),
				array( 'post_type' => array( 'book', 'film', 'page' ) ),
				array( 'book' ),
			),
			'any post type, exclude one'                  => array(
				array( array( 'exclude', array( 'post' ) ) ),
				array( 'post_type' => 'any' ),
				array( 'book', 'film' ),
			),
			'category archive, include another post type' => array(
				array( array( 'include', array( 'book' ) ) ),
				array( 'cat' => '1' ),
				null,
			),
			'category archive, include posts'             => array(
				array( array( 'include', array( 'post', 'book' ) ) ),
				array( 'cat' => '1' ),
				array( 'post' ),
			),
		);
	}

	public function test_query_variables_that_do_not_hold_ids_do_not_cause_errors() {
		$query = $this->apply(
			array(
				self::rule( 'post', array( 'posts' => array( 5 ) ) ),
				self::rule( 'author', array( 'authors' => array( 6 ) ) ),
			),
			array(
				'post__not_in'   => array( '7', new stdClass(), array( 8 ) ),
				'author__not_in' => array( '9', new stdClass() ),
			)
		);

		$this->assertSame( array( 7, 0, 5 ), $query->get( 'post__not_in' ) );
		$this->assertSame( array( 9, 0, 6 ), $query->get( 'author__not_in' ) );
	}

	public function test_rules_of_every_type_are_applied_together() {
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);

		$query = $this->apply(
			array(
				self::rule(
					'taxonomy',
					array(
						'taxonomy' => 'category',
						'terms'    => array( 3 ),
					)
				),
				self::rule( 'post_type', array( 'post_types' => array( 'post', 'book' ) ), 'include' ),
				self::rule( 'post', array( 'posts' => array( 5 ) ) ),
				self::rule( 'author', array( 'authors' => array( 2 ) ), 'include' ),
				self::rule(
					'date',
					array(
						'operator' => 'on_or_after',
						'date'     => '2024-01-15',
					),
					'include'
				),
				self::rule(
					'meta',
					array(
						'key'     => 'hidden',
						'compare' => 'EXISTS',
						'value'   => '',
					)
				),
			),
			array(
				'tax_query' => array( self::TAG_CLAUSE ),
			)
		);

		$this->assertSame(
			array(
				'relation' => 'AND',
				array( self::TAG_CLAUSE ),
				array(
					'taxonomy' => 'category',
					'field'    => 'term_id',
					'terms'    => array( 3 ),
					'operator' => 'NOT IN',
				),
			),
			$query->get( 'tax_query' )
		);
		$this->assertSame(
			array(
				'relation' => 'AND',
				array(
					'key'     => 'hidden',
					'compare' => 'NOT EXISTS',
				),
			),
			$query->get( 'meta_query' )
		);
		$this->assertSame(
			array(
				'relation' => 'AND',
				array(
					'after'     => '2024-01-15',
					'inclusive' => true,
				),
			),
			$query->get( 'date_query' )
		);
		$this->assertSame( array(), $query->get( 'post__in' ) );
		$this->assertSame( array( 5 ), $query->get( 'post__not_in' ) );
		$this->assertSame( array( 2 ), $query->get( 'author__in' ) );
		$this->assertSame( array(), $query->get( 'author__not_in' ) );
		$this->assertSame( array( 'post' ), $query->get( 'post_type' ), 'The tag clause makes this a tag archive, which only selects posts.' );
	}

	public function test_nothing_is_selected_when_any_rule_type_allows_nothing() {
		$query = $this->apply(
			array(
				self::rule( 'post', array( 'posts' => array( 5, 6 ) ), 'include' ),
				self::rule( 'author', array( 'authors' => array( 2 ) ), 'include' ),
				self::rule( 'author', array( 'authors' => array( 2 ) ) ),
			)
		);

		$this->assertSame( array( 0 ), $query->get( 'post__in' ), 'The posts a rule includes should not be selected when another rule allows nothing.' );
	}
}

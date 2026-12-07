<?php
/**
 * QueryConstraintsTest class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Tests the conversion of rules to query constraints, and the enabled setting.
 */
class QueryConstraintsTest extends GDNPD_Unit_Test_Case {

	private const NO_CONSTRAINTS = array(
		'tax_query'         => array(),
		'meta_query'        => array(),
		'date_query'        => array(),
		'post__in'          => null,
		'post__not_in'      => array(),
		'author__in'        => null,
		'author__not_in'    => array(),
		'post_type__in'     => null,
		'post_type__not_in' => array(),
	);

	public function test_random_content_is_enabled_by_default() {
		$this->assertTrue( gdnpd_filter_random_content_enabled( true ) );
		$this->assertTrue( wp_is_random_content_redirect_enabled() );
	}

	/**
	 * @dataProvider data_enabled_values
	 *
	 * @param mixed $value    Value the setting is saved with.
	 * @param bool  $expected Whether random content redirects are enabled.
	 */
	public function test_random_content_follows_the_setting( $value, bool $expected ) {
		update_option( 'gdnpd_enabled', $value );

		$this->assertSame( $expected, gdnpd_filter_random_content_enabled( true ) );
		$this->assertSame( $expected, wp_is_random_content_redirect_enabled() );
	}

	public function data_enabled_values(): array {
		return array(
			'true'         => array( true, true ),
			'1'            => array( 1, true ),
			'"1"'          => array( '1', true ),
			'"true"'       => array( 'true', true ),
			'false'        => array( false, false ),
			'0'            => array( 0, false ),
			'"0"'          => array( '0', false ),
			'"false"'      => array( 'false', false ),
			'empty string' => array( '', false ),
		);
	}

	public function test_random_content_stays_disabled_when_something_else_disabled_it() {
		$this->assertFalse( gdnpd_filter_random_content_enabled( false ) );

		add_filter( 'wp_enable_random_content_redirect', '__return_false', 5 );

		$this->assertFalse( wp_is_random_content_redirect_enabled() );
	}

	public function test_random_content_can_be_disabled_after_the_plugin_enabled_it() {
		add_filter( 'wp_enable_random_content_redirect', '__return_false', 20 );

		$this->assertFalse( wp_is_random_content_redirect_enabled() );
	}

	public function test_reset_rewrite_rules_removes_the_stored_rules() {
		update_option( 'rewrite_rules', array( 'regex' => 'query' ) );

		gdnpd_reset_rewrite_rules();

		$this->assertFalse( get_option( 'rewrite_rules' ) );
	}

	public function test_reset_rewrite_rules_without_stored_rules() {
		delete_option( 'rewrite_rules' );

		gdnpd_reset_rewrite_rules();

		$this->assertFalse( get_option( 'rewrite_rules' ) );
	}

	/**
	 * @dataProvider data_ids
	 *
	 * @param mixed $value    Query variable.
	 * @param int[] $expected Expected IDs.
	 */
	public function test_query_variables_are_converted_to_ids( $value, array $expected ) {
		$this->assertSame( $expected, gdnpd_get_ids( $value ) );
	}

	public function data_ids(): array {
		return array(
			'an empty array'        => array( array(), array() ),
			'an empty string'       => array( '', array( 0 ) ),
			'null'                  => array( null, array() ),
			'integers'              => array( array( 3, 1, 3 ), array( 3, 1, 3 ) ),
			'numeric strings'       => array( array( '7', ' 8', '9.9' ), array( 7, 8, 9 ) ),
			'the no posts marker'   => array( array( 0 ), array( 0 ) ),
			'a single ID'           => array( 12, array( 12 ) ),
			'string keys'           => array(
				array(
					'a' => 4,
					'b' => '5',
				),
				array( 4, 5 ),
			),
			'values without an ID'  => array( array( 'abc', null, true, false, 2.7 ), array( 0, 0, 1, 0, 2 ) ),
			'values of other types' => array( array( array( 6 ), new stdClass(), 6 ), array( 0, 0, 6 ) ),
		);
	}

	/**
	 * @dataProvider data_limited_lists
	 *
	 * @param array<int, int|string>|null $allowed  List to limit.
	 * @param array<int, int|string>      $values   Values to limit it to.
	 * @param array<int, int|string>      $expected Expected list.
	 */
	public function test_lists_are_limited_to_the_values_in_both( ?array $allowed, array $values, array $expected ) {
		$this->assertSame( $expected, gdnpd_limit_list( $allowed, $values ) );
	}

	public function data_limited_lists(): array {
		return array(
			'nothing limits the list yet' => array( null, array( 2, 1 ), array( 2, 1 ) ),
			'an overlap'                  => array( array( 1, 2, 3 ), array( 3, 4, 2 ), array( 2, 3 ) ),
			'no overlap'                  => array( array( 1, 2 ), array( 3 ), array() ),
			'an empty list stays empty'   => array( array(), array( 1 ), array() ),
			'no values'                   => array( array( 1 ), array(), array() ),
			'names'                       => array( array( 'post', 'page' ), array( 'page', 'book' ), array( 'page' ) ),
			'IDs are not names'           => array( array( 1 ), array( '1' ), array( 1 ) ),
		);
	}

	public function test_changing_the_setting_resets_the_rewrite_rules() {
		$rules = array( 'regex' => 'query' );

		// The option does not exist yet, so it is added.
		update_option( 'rewrite_rules', $rules );
		update_option( 'gdnpd_enabled', false );

		$this->assertFalse( get_option( 'rewrite_rules' ), 'Adding the option should reset the rewrite rules.' );

		update_option( 'rewrite_rules', $rules );
		update_option( 'gdnpd_enabled', true );

		$this->assertFalse( get_option( 'rewrite_rules' ), 'Updating the option should reset the rewrite rules.' );
	}

	public function test_saving_the_setting_without_changing_it_keeps_the_rewrite_rules() {
		$rules = array( 'regex' => 'query' );

		update_option( 'rewrite_rules', $rules );
		update_option( 'gdnpd_enabled', true );

		$this->assertSame( $rules, get_option( 'rewrite_rules' ), 'The setting is enabled by default.' );

		update_option( 'gdnpd_enabled', false );
		update_option( 'rewrite_rules', $rules );
		update_option( 'gdnpd_enabled', false );

		$this->assertSame( $rules, get_option( 'rewrite_rules' ) );
	}

	public function test_saving_the_rules_keeps_the_rewrite_rules() {
		$rules = array( 'regex' => 'query' );

		update_option( 'rewrite_rules', $rules );
		$this->set_rules( array( self::rule( 'post', array( 'posts' => array( 1 ) ) ) ) );

		$this->assertSame( $rules, get_option( 'rewrite_rules' ) );
	}

	public function test_the_random_rewrite_rules_follow_the_setting() {
		global $wp_rewrite;

		$this->set_permalink_structure( '/%postname%/' );

		$has_random_rules = static function () use ( $wp_rewrite ): bool {
			return (bool) preg_grep( '/[?&]random=1/', $wp_rewrite->wp_rewrite_rules() );
		};

		$this->assertTrue( $has_random_rules(), 'The random URL should have rewrite rules by default.' );

		update_option( 'gdnpd_enabled', false );

		$this->assertFalse( $has_random_rules(), 'Disabling the redirects should remove their rewrite rules.' );

		update_option( 'gdnpd_enabled', true );

		$this->assertTrue( $has_random_rules(), 'Enabling the redirects should add their rewrite rules.' );
	}

	public function test_no_rules_place_no_constraints() {
		$this->assertSame( self::NO_CONSTRAINTS, gdnpd_get_query_constraints( array() ) );
	}

	public function test_taxonomy_rules_become_tax_query_clauses() {
		$constraints = gdnpd_get_query_constraints(
			array(
				self::rule(
					'taxonomy',
					array(
						'taxonomy' => 'category',
						'terms'    => array( 1, 2 ),
					)
				),
				self::rule(
					'taxonomy',
					array(
						'taxonomy' => 'post_tag',
						'terms'    => array( 3 ),
					),
					'include'
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'taxonomy' => 'category',
					'field'    => 'term_id',
					'terms'    => array( 1, 2 ),
					'operator' => 'NOT IN',
				),
				array(
					'taxonomy' => 'post_tag',
					'field'    => 'term_id',
					'terms'    => array( 3 ),
					'operator' => 'IN',
				),
			),
			$constraints['tax_query']
		);

		unset( $constraints['tax_query'] );
		$this->assertSame( array_diff_key( self::NO_CONSTRAINTS, array( 'tax_query' => true ) ), $constraints );
	}

	/**
	 * @dataProvider data_list_rule_types
	 *
	 * @param string $type   Rule type.
	 * @param string $field  Field of the rule holding its values.
	 * @param string $prefix Prefix of the constraints.
	 * @param array  $values Four distinct values.
	 */
	public function test_exclude_lists_are_merged( string $type, string $field, string $prefix, array $values ) {
		list( $a, $b, $c ) = $values;

		$constraints = gdnpd_get_query_constraints(
			array(
				self::rule( $type, array( $field => array( $a, $b ) ) ),
				self::rule( $type, array( $field => array( $b, $c ) ) ),
			)
		);

		$this->assertSame( array( $a, $b, $b, $c ), $constraints[ $prefix . '__not_in' ] );
		$this->assertNull( $constraints[ $prefix . '__in' ], 'Excluding should not limit what is included.' );
	}

	/**
	 * @dataProvider data_list_rule_types
	 *
	 * @param string $type   Rule type.
	 * @param string $field  Field of the rule holding its values.
	 * @param string $prefix Prefix of the constraints.
	 * @param array  $values Four distinct values.
	 */
	public function test_include_lists_are_intersected( string $type, string $field, string $prefix, array $values ) {
		list( $a, $b, $c, $d ) = $values;

		$one_rule = gdnpd_get_query_constraints(
			array(
				self::rule( $type, array( $field => array( $a, $b ) ), 'include' ),
			)
		);

		$this->assertSame( array( $a, $b ), $one_rule[ $prefix . '__in' ] );
		$this->assertSame( array(), $one_rule[ $prefix . '__not_in' ] );

		$overlapping = gdnpd_get_query_constraints(
			array(
				self::rule( $type, array( $field => array( $a, $b, $c ) ), 'include' ),
				self::rule( $type, array( $field => array( $c, $d, $b ) ), 'include' ),
				self::rule( $type, array( $field => array( $c, $a ) ), 'include' ),
			)
		);

		$this->assertSame( array( $c ), $overlapping[ $prefix . '__in' ], 'A post must pass every rule.' );

		$disjoint = gdnpd_get_query_constraints(
			array(
				self::rule( $type, array( $field => array( $a, $b ) ), 'include' ),
				self::rule( $type, array( $field => array( $c, $d ) ), 'include' ),
			)
		);

		$this->assertSame( array(), $disjoint[ $prefix . '__in' ], 'An empty list, unlike null, allows nothing.' );
	}

	/**
	 * @dataProvider data_list_rule_types
	 *
	 * @param string $type   Rule type.
	 * @param string $field  Field of the rule holding its values.
	 * @param string $prefix Prefix of the constraints.
	 * @param array  $values Four distinct values.
	 */
	public function test_include_and_exclude_lists_are_kept_apart( string $type, string $field, string $prefix, array $values ) {
		list( $a, $b, $c ) = $values;

		$constraints = gdnpd_get_query_constraints(
			array(
				self::rule( $type, array( $field => array( $a ) ) ),
				self::rule( $type, array( $field => array( $a, $b ) ), 'include' ),
				self::rule( $type, array( $field => array( $c ) ) ),
			)
		);

		$this->assertSame( array( $a, $b ), $constraints[ $prefix . '__in' ] );
		$this->assertSame( array( $a, $c ), $constraints[ $prefix . '__not_in' ] );

		foreach ( array_diff( array( 'post', 'author', 'post_type' ), array( $prefix ) ) as $other ) {
			$this->assertNull( $constraints[ $other . '__in' ] );
			$this->assertSame( array(), $constraints[ $other . '__not_in' ] );
		}
	}

	public function data_list_rule_types(): array {
		return array(
			'post'      => array( 'post', 'posts', 'post', array( 11, 12, 13, 14 ) ),
			'author'    => array( 'author', 'authors', 'author', array( 21, 22, 23, 24 ) ),
			'post_type' => array( 'post_type', 'post_types', 'post_type', array( 'post', 'page', 'book', 'film' ) ),
		);
	}

	public function test_date_and_meta_rules_become_clauses() {
		$date = self::rule(
			'date',
			array(
				'operator' => 'before',
				'date'     => '2024-01-15',
			)
		);
		$meta = self::rule(
			'meta',
			array(
				'key'     => 'color',
				'compare' => 'EXISTS',
				'value'   => '',
			),
			'include'
		);

		$constraints = gdnpd_get_query_constraints( array( $date, $meta, $date ) );

		$this->assertSame( array( gdnpd_get_date_clause( $date ), gdnpd_get_date_clause( $date ) ), $constraints['date_query'] );
		$this->assertSame( array( gdnpd_get_meta_clause( $meta ) ), $constraints['meta_query'] );
	}

	/**
	 * @dataProvider data_specific_date_rules
	 *
	 * @param string               $mode     Either `exclude` or `include`.
	 * @param array<string, mixed> $fields   Fields of the date rule.
	 * @param array<mixed>         $expected Date query clause.
	 */
	public function test_specific_date_clause( string $mode, array $fields, array $expected ) {
		$this->assertSame( $expected, gdnpd_get_date_clause( self::rule( 'date', $fields, $mode ) ) );
	}

	public function data_specific_date_rules(): array {
		$before      = array(
			'before'    => '2024-01-15',
			'inclusive' => false,
		);
		$on_or_after = array(
			'after'     => '2024-01-15',
			'inclusive' => true,
		);

		return array(
			'include before'      => array(
				'include',
				array(
					'operator' => 'before',
					'date'     => '2024-01-15',
				),
				$before,
			),
			'exclude before'      => array(
				'exclude',
				array(
					'operator' => 'before',
					'date'     => '2024-01-15',
				),
				$on_or_after,
			),
			'include on or after' => array(
				'include',
				array(
					'operator' => 'on_or_after',
					'date'     => '2024-01-15',
				),
				$on_or_after,
			),
			'exclude on or after' => array(
				'exclude',
				array(
					'operator' => 'on_or_after',
					'date'     => '2024-01-15',
				),
				$before,
			),
			'include between'     => array(
				'include',
				array(
					'operator' => 'between',
					'date'     => '2024-01-15',
					'date_end' => '2024-01-20',
				),
				array(
					'after'     => '2024-01-15',
					'before'    => '2024-01-20',
					'inclusive' => true,
				),
			),
			'exclude between'     => array(
				'exclude',
				array(
					'operator' => 'between',
					'date'     => '2024-01-15',
					'date_end' => '2024-01-20',
				),
				array(
					'relation' => 'OR',
					array(
						'before'    => '2024-01-15',
						'inclusive' => false,
					),
					array(
						'after'     => '2024-01-20',
						'inclusive' => false,
					),
				),
			),
		);
	}

	/**
	 * @dataProvider data_relative_date_rules
	 *
	 * @param string $mode     Either `exclude` or `include`.
	 * @param string $operator Either `within_last` or `older_than`.
	 * @param int    $amount   Number of units.
	 * @param string $unit     Unit.
	 * @param string $interval The same period as an ISO 8601 duration.
	 * @param string $key      Expected key of the clause holding the date.
	 */
	public function test_relative_date_clause( string $mode, string $operator, int $amount, string $unit, string $interval, string $key ) {
		// A timezone far from UTC, in which today is often not the same day as in UTC.
		update_option( 'timezone_string', 'Pacific/Kiritimati' );

		$expected_date = static function () use ( $interval ): string {
			$now = new DateTimeImmutable( 'now', new DateTimeZone( 'Pacific/Kiritimati' ) );

			return $now->setTime( 0, 0 )->sub( new DateInterval( $interval ) )->format( 'Y-m-d' );
		};

		// The date is determined before and after, in case the day changes in between.
		$expected   = array( $expected_date() );
		$clause     = gdnpd_get_date_clause(
			self::rule(
				'date',
				array(
					'operator' => $operator,
					'amount'   => $amount,
					'unit'     => $unit,
				),
				$mode
			)
		);
		$expected[] = $expected_date();

		$this->assertSame( array( $key, 'inclusive' ), array_keys( $clause ) );
		$this->assertContains( $clause[ $key ], $expected );
		$this->assertSame( 'after' === $key, $clause['inclusive'] );
	}

	public function data_relative_date_rules(): array {
		return array(
			'include within the last 1 day'   => array( 'include', 'within_last', 1, 'day', 'P1D', 'after' ),
			'exclude within the last 30 days' => array( 'exclude', 'within_last', 30, 'day', 'P30D', 'before' ),
			'include older than 2 weeks'      => array( 'include', 'older_than', 2, 'week', 'P14D', 'before' ),
			'exclude older than 2 weeks'      => array( 'exclude', 'older_than', 2, 'week', 'P14D', 'after' ),
			'include within the last 3 years' => array( 'include', 'within_last', 3, 'year', 'P3Y', 'after' ),
			'exclude older than 10000 days'   => array( 'exclude', 'older_than', 10000, 'day', 'P10000D', 'after' ),
		);
	}

	public function test_relative_date_clause_counts_months_from_today() {
		update_option( 'timezone_string', 'America/Chicago' );

		$today  = new DateTimeImmutable( 'today', new DateTimeZone( 'America/Chicago' ) );
		$clause = gdnpd_get_date_clause(
			self::rule(
				'date',
				array(
					'operator' => 'within_last',
					'amount'   => 6,
					'unit'     => 'month',
				),
				'include'
			)
		);

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $clause['after'], new DateTimeZone( 'America/Chicago' ) );

		$this->assertInstanceOf( DateTimeImmutable::class, $date );

		// Months differ in length, so six of them are between 181 and 184 days, or one more if the day changed.
		$days = $date->diff( $today )->days;

		$this->assertGreaterThanOrEqual( 181, $days );
		$this->assertLessThanOrEqual( 185, $days );
	}

	public function test_relative_date_clause_uses_the_utc_offset_of_the_site() {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 14 );

		$expected   = array( gmdate( 'Y-m-d', time() + 14 * HOUR_IN_SECONDS - DAY_IN_SECONDS ) );
		$clause     = gdnpd_get_date_clause(
			self::rule(
				'date',
				array(
					'operator' => 'older_than',
					'amount'   => 1,
					'unit'     => 'day',
				),
				'include'
			)
		);
		$expected[] = gmdate( 'Y-m-d', time() + 14 * HOUR_IN_SECONDS - DAY_IN_SECONDS );

		$this->assertContains( $clause['before'], $expected );
	}

	/**
	 * @dataProvider data_meta_rules
	 *
	 * @param string               $mode     Either `exclude` or `include`.
	 * @param array<string, mixed> $fields   Fields of the meta rule.
	 * @param array<mixed>         $expected Meta query clause.
	 */
	public function test_meta_clause( string $mode, array $fields, array $expected ) {
		$this->assertSame( $expected, gdnpd_get_meta_clause( self::rule( 'meta', $fields, $mode ) ) );
	}

	public function data_meta_rules(): array {
		$data = array(
			'include exists'                               => array(
				'include',
				array(
					'key'     => 'color',
					'compare' => 'EXISTS',
					'value'   => '',
				),
				array(
					'key'     => 'color',
					'compare' => 'EXISTS',
				),
			),
			'exclude exists'                               => array(
				'exclude',
				array(
					'key'     => 'color',
					'compare' => 'EXISTS',
					'value'   => '',
				),
				array(
					'key'     => 'color',
					'compare' => 'NOT EXISTS',
				),
			),
			'include does not exist'                       => array(
				'include',
				array(
					'key'     => 'color',
					'compare' => 'NOT EXISTS',
					'value'   => '',
				),
				array(
					'key'     => 'color',
					'compare' => 'NOT EXISTS',
				),
			),
			'exclude does not exist'                       => array(
				'exclude',
				array(
					'key'     => 'color',
					'compare' => 'NOT EXISTS',
					'value'   => '',
				),
				array(
					'key'     => 'color',
					'compare' => 'EXISTS',
				),
			),
			'include a numeric string that is not ordered' => array(
				'include',
				array(
					'key'     => 'rating',
					'compare' => '=',
					'value'   => '5',
				),
				array(
					'key'     => 'rating',
					'value'   => '5',
					'compare' => '=',
				),
			),
			'include contains a number'                    => array(
				'include',
				array(
					'key'     => 'rating',
					'compare' => 'LIKE',
					'value'   => '5',
				),
				array(
					'key'     => 'rating',
					'value'   => '5',
					'compare' => 'LIKE',
				),
			),
			'include greater than text'                    => array(
				'include',
				array(
					'key'     => 'grade',
					'compare' => '>',
					'value'   => 'b',
				),
				array(
					'key'     => 'grade',
					'value'   => 'b',
					'compare' => '>',
				),
			),
			'include at most a decimal'                    => array(
				'include',
				array(
					'key'     => 'price',
					'compare' => '<=',
					'value'   => '-9.50',
				),
				array(
					'key'     => 'price',
					'value'   => '-9.50',
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			),
			'exclude less than an empty value'             => array(
				'exclude',
				array(
					'key'     => 'price',
					'compare' => '<',
					'value'   => '',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'price',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'price',
						'value'   => '',
						'compare' => '>=',
					),
				),
			),
		);

		$inverse = array(
			'='        => '!=',
			'!='       => '=',
			'>'        => '<=',
			'>='       => '<',
			'<'        => '>=',
			'<='       => '>',
			'LIKE'     => 'NOT LIKE',
			'NOT LIKE' => 'LIKE',
		);

		foreach ( $inverse as $compare => $inverted ) {
			$numeric = in_array( $compare, array( '>', '>=', '<', '<=' ), true ) ? array( 'type' => 'NUMERIC' ) : array();

			$data[ "include {$compare}" ] = array(
				'include',
				array(
					'key'     => 'rating',
					'compare' => $compare,
					'value'   => '7',
				),
				array(
					'key'     => 'rating',
					'value'   => '7',
					'compare' => $compare,
				) + $numeric,
			);

			$data[ "exclude {$compare}" ] = array(
				'exclude',
				array(
					'key'     => 'rating',
					'compare' => $compare,
					'value'   => '7',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'rating',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'rating',
						'value'   => '7',
						'compare' => $inverted,
					) + $numeric,
				),
			);
		}

		return $data;
	}

	public function test_every_meta_comparison_has_a_clause_in_both_modes() {
		foreach ( gdnpd_get_meta_compares() as $compare ) {
			foreach ( array( 'include', 'exclude' ) as $mode ) {
				$clause = gdnpd_get_meta_clause(
					self::rule(
						'meta',
						array(
							'key'     => 'color',
							'compare' => $compare,
							'value'   => 'red',
						),
						$mode
					)
				);

				$this->assertNotEmpty( $clause, "{$mode} {$compare}" );
			}
		}
	}
}

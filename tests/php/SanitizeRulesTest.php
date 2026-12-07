<?php
/**
 * SanitizeRulesTest class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Tests the sanitization of rules.
 */
class SanitizeRulesTest extends GDNPD_Unit_Test_Case {

	public function test_rule_types_operators_units_and_comparisons() {
		$this->assertSame( array( 'taxonomy', 'post_type', 'post', 'author', 'date', 'meta' ), gdnpd_get_rule_types() );
		$this->assertSame( array( 'before', 'on_or_after', 'between', 'within_last', 'older_than' ), gdnpd_get_date_operators() );
		$this->assertSame( array( 'day', 'week', 'month', 'year' ), gdnpd_get_date_units() );
		$this->assertSame( array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'EXISTS', 'NOT EXISTS' ), gdnpd_get_meta_compares() );
	}

	/**
	 * @dataProvider data_values_that_are_not_lists_of_rules
	 *
	 * @param mixed $value Value.
	 */
	public function test_sanitize_rules_returns_an_empty_array_for_values_that_are_not_arrays( $value ) {
		$this->assertSame( array(), gdnpd_sanitize_rules( $value ) );
	}

	public function data_values_that_are_not_lists_of_rules(): array {
		return array(
			'null'         => array( null ),
			'false'        => array( false ),
			'true'         => array( true ),
			'empty string' => array( '' ),
			'string'       => array( 'taxonomy' ),
			'JSON string'  => array( '[{"type":"post","posts":[1]}]' ),
			'integer'      => array( 5 ),
			'float'        => array( 1.5 ),
			'object'       => array( new stdClass() ),
		);
	}

	public function test_sanitize_rules_removes_invalid_rules_and_reindexes_the_rest() {
		$rules = gdnpd_sanitize_rules(
			array(
				'first'  => 'not a rule',
				'second' => array(
					'id'    => 'a',
					'type'  => 'post',
					'posts' => array( 1 ),
				),
				'third'  => array( 'type' => 'unknown' ),
				'fourth' => array(
					'id'      => 'b',
					'type'    => 'author',
					'mode'    => 'include',
					'authors' => array(),
				),
				'fifth'  => array(
					'id'      => 'c',
					'type'    => 'author',
					'mode'    => 'include',
					'authors' => array( 2 ),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'    => 'a',
					'type'  => 'post',
					'mode'  => 'exclude',
					'posts' => array( 1 ),
				),
				array(
					'id'      => 'c',
					'type'    => 'author',
					'mode'    => 'include',
					'authors' => array( 2 ),
				),
			),
			$rules
		);
	}

	public function test_sanitize_rules_is_idempotent() {
		register_post_type( 'book', array( 'public' => true ) );

		$once = gdnpd_sanitize_rules( array_column( $this->data_valid_rules(), 0 ) );

		$this->assertCount( count( $this->data_valid_rules() ), $once );
		$this->assertSame( $once, gdnpd_sanitize_rules( $once ) );
	}

	/**
	 * @dataProvider data_valid_rules
	 *
	 * @param array<string, mixed> $rule     Rule.
	 * @param array<string, mixed> $expected Sanitized rule.
	 */
	public function test_sanitize_rule_returns_the_sanitized_rule( array $rule, array $expected ) {
		register_post_type( 'book', array( 'public' => true ) );

		$this->assertSame( $expected, gdnpd_sanitize_rule( $rule ) );
	}

	public function data_valid_rules(): array {
		return array(
			'taxonomy'                                   => array(
				array(
					'id'       => 'tax1',
					'type'     => 'taxonomy',
					'mode'     => 'include',
					'taxonomy' => 'category',
					'terms'    => array( 3, 4 ),
				),
				array(
					'id'       => 'tax1',
					'type'     => 'taxonomy',
					'mode'     => 'include',
					'taxonomy' => 'category',
					'terms'    => array( 3, 4 ),
				),
			),
			'taxonomy with untidy term IDs'              => array(
				array(
					'id'       => 'tax2',
					'type'     => 'taxonomy',
					'mode'     => 'exclude',
					'taxonomy' => 'post_tag',
					'terms'    => array(
						'a' => '7',
						'b' => 7,
						'c' => 0,
						'd' => -2,
						'e' => 'seven',
						'f' => 4.9,
						'g' => null,
						'h' => array( 9 ),
						'i' => true,
						'j' => ' 12',
					),
				),
				array(
					'id'       => 'tax2',
					'type'     => 'taxonomy',
					'mode'     => 'exclude',
					'taxonomy' => 'post_tag',
					'terms'    => array( 7, 4, 12 ),
				),
			),
			'fields of other rule types are removed'     => array(
				array(
					'id'         => 'tax3',
					'type'       => 'taxonomy',
					'mode'       => 'exclude',
					'taxonomy'   => 'category',
					'terms'      => array( 1 ),
					'post_types' => array( 'post' ),
					'posts'      => array( 1 ),
					'authors'    => array( 1 ),
					'operator'   => 'before',
					'date'       => '2024-01-01',
					'key'        => 'color',
					'compare'    => '=',
					'value'      => 'red',
					'unknown'    => 'field',
				),
				array(
					'id'       => 'tax3',
					'type'     => 'taxonomy',
					'mode'     => 'exclude',
					'taxonomy' => 'category',
					'terms'    => array( 1 ),
				),
			),
			'post types'                                 => array(
				array(
					'id'         => 'pt1',
					'type'       => 'post_type',
					'mode'       => 'include',
					'post_types' => array( 'post', 'book' ),
				),
				array(
					'id'         => 'pt1',
					'type'       => 'post_type',
					'mode'       => 'include',
					'post_types' => array( 'post', 'book' ),
				),
			),
			'post types with unknown and repeated names' => array(
				array(
					'id'         => 'pt2',
					'type'       => 'post_type',
					'post_types' => array( 'nope', 'book', 5, array( 'post' ), 'book', null, 'page' ),
				),
				array(
					'id'         => 'pt2',
					'type'       => 'post_type',
					'mode'       => 'exclude',
					'post_types' => array( 'book', 'page' ),
				),
			),
			'post type as a string'                      => array(
				array(
					'id'         => 'pt3',
					'type'       => 'post_type',
					'post_types' => 'post',
				),
				array(
					'id'         => 'pt3',
					'type'       => 'post_type',
					'mode'       => 'exclude',
					'post_types' => array( 'post' ),
				),
			),
			'posts'                                      => array(
				array(
					'id'      => 'p1',
					'type'    => 'post',
					'mode'    => 'include',
					'posts'   => array( '10', 11, 10 ),
					'authors' => array( 5 ),
				),
				array(
					'id'    => 'p1',
					'type'  => 'post',
					'mode'  => 'include',
					'posts' => array( 10, 11 ),
				),
			),
			'authors'                                    => array(
				array(
					'id'      => 'a1',
					'type'    => 'author',
					'mode'    => 'exclude',
					'authors' => array( 2, '3' ),
					'posts'   => array( 5 ),
				),
				array(
					'id'      => 'a1',
					'type'    => 'author',
					'mode'    => 'exclude',
					'authors' => array( 2, 3 ),
				),
			),
			'date before'                                => array(
				array(
					'id'       => 'd1',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'before',
					'date'     => '2024-02-29',
					'date_end' => '2024-03-05',
					'amount'   => 30,
					'unit'     => 'day',
				),
				array(
					'id'       => 'd1',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'before',
					'date'     => '2024-02-29',
				),
			),
			'date on or after'                           => array(
				array(
					'id'       => 'd2',
					'type'     => 'date',
					'mode'     => 'include',
					'operator' => 'on_or_after',
					'date'     => '1999-12-31',
				),
				array(
					'id'       => 'd2',
					'type'     => 'date',
					'mode'     => 'include',
					'operator' => 'on_or_after',
					'date'     => '1999-12-31',
				),
			),
			'date between'                               => array(
				array(
					'id'       => 'd3',
					'type'     => 'date',
					'mode'     => 'include',
					'operator' => 'between',
					'date'     => '2024-01-01',
					'date_end' => '2024-12-31',
					'amount'   => 30,
					'unit'     => 'day',
				),
				array(
					'id'       => 'd3',
					'type'     => 'date',
					'mode'     => 'include',
					'operator' => 'between',
					'date'     => '2024-01-01',
					'date_end' => '2024-12-31',
				),
			),
			'date between, in reverse order'             => array(
				array(
					'id'       => 'd4',
					'type'     => 'date',
					'operator' => 'between',
					'date'     => '2024-12-31',
					'date_end' => '2024-01-01',
				),
				array(
					'id'       => 'd4',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'between',
					'date'     => '2024-01-01',
					'date_end' => '2024-12-31',
				),
			),
			'date between, a single day'                 => array(
				array(
					'id'       => 'd5',
					'type'     => 'date',
					'operator' => 'between',
					'date'     => '2024-06-15',
					'date_end' => '2024-06-15',
				),
				array(
					'id'       => 'd5',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'between',
					'date'     => '2024-06-15',
					'date_end' => '2024-06-15',
				),
			),
			'date within the last'                       => array(
				array(
					'id'       => 'd6',
					'type'     => 'date',
					'mode'     => 'include',
					'operator' => 'within_last',
					'amount'   => 6,
					'unit'     => 'month',
					'date'     => '2024-01-01',
					'date_end' => '2024-12-31',
				),
				array(
					'id'       => 'd6',
					'type'     => 'date',
					'mode'     => 'include',
					'operator' => 'within_last',
					'amount'   => 6,
					'unit'     => 'month',
				),
			),
			'date older than, with a numeric string'     => array(
				array(
					'id'       => 'd7',
					'type'     => 'date',
					'operator' => 'older_than',
					'amount'   => '2',
					'unit'     => 'year',
				),
				array(
					'id'       => 'd7',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'older_than',
					'amount'   => 2,
					'unit'     => 'year',
				),
			),
			'relative date with a fractional amount'     => array(
				array(
					'id'       => 'd8',
					'type'     => 'date',
					'operator' => 'within_last',
					'amount'   => 2.9,
					'unit'     => 'week',
				),
				array(
					'id'       => 'd8',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'within_last',
					'amount'   => 2,
					'unit'     => 'week',
				),
			),
			'relative date with the largest amount'      => array(
				array(
					'id'       => 'd9',
					'type'     => 'date',
					'operator' => 'within_last',
					'amount'   => 10000,
					'unit'     => 'day',
				),
				array(
					'id'       => 'd9',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'within_last',
					'amount'   => 10000,
					'unit'     => 'day',
				),
			),
			'relative date with too large an amount'     => array(
				array(
					'id'       => 'd10',
					'type'     => 'date',
					'operator' => 'older_than',
					'amount'   => 10001,
					'unit'     => 'day',
				),
				array(
					'id'       => 'd10',
					'type'     => 'date',
					'mode'     => 'exclude',
					'operator' => 'older_than',
					'amount'   => 10000,
					'unit'     => 'day',
				),
			),
			'meta'                                       => array(
				array(
					'id'      => 'm1',
					'type'    => 'meta',
					'mode'    => 'include',
					'key'     => 'color',
					'compare' => '=',
					'value'   => 'red',
				),
				array(
					'id'      => 'm1',
					'type'    => 'meta',
					'mode'    => 'include',
					'key'     => 'color',
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta with an untidy key and value'          => array(
				array(
					'id'      => 'm2',
					'type'    => 'meta',
					'key'     => "  <b>_my key</b>\n",
					'compare' => 'NOT LIKE',
					'value'   => "  dark <em>red</em>\tor blue ",
				),
				array(
					'id'      => 'm2',
					'type'    => 'meta',
					'mode'    => 'exclude',
					'key'     => '_my key',
					'compare' => 'NOT LIKE',
					'value'   => 'dark red or blue',
				),
			),
			'meta with an integer value'                 => array(
				array(
					'id'      => 'm3',
					'type'    => 'meta',
					'key'     => 'rating',
					'compare' => '>=',
					'value'   => 4,
				),
				array(
					'id'      => 'm3',
					'type'    => 'meta',
					'mode'    => 'exclude',
					'key'     => 'rating',
					'compare' => '>=',
					'value'   => '4',
				),
			),
			'meta with a boolean value'                  => array(
				array(
					'id'      => 'm4',
					'type'    => 'meta',
					'key'     => 'featured',
					'compare' => '!=',
					'value'   => true,
				),
				array(
					'id'      => 'm4',
					'type'    => 'meta',
					'mode'    => 'exclude',
					'key'     => 'featured',
					'compare' => '!=',
					'value'   => '1',
				),
			),
			'meta with a value that is not scalar'       => array(
				array(
					'id'      => 'm5',
					'type'    => 'meta',
					'key'     => 'colors',
					'compare' => 'LIKE',
					'value'   => array( 'red' ),
				),
				array(
					'id'      => 'm5',
					'type'    => 'meta',
					'mode'    => 'exclude',
					'key'     => 'colors',
					'compare' => 'LIKE',
					'value'   => '',
				),
			),
			'meta without a value'                       => array(
				array(
					'id'      => 'm6',
					'type'    => 'meta',
					'key'     => 'color',
					'compare' => '<',
				),
				array(
					'id'      => 'm6',
					'type'    => 'meta',
					'mode'    => 'exclude',
					'key'     => 'color',
					'compare' => '<',
					'value'   => '',
				),
			),
			'meta exists ignores the value'              => array(
				array(
					'id'      => 'm7',
					'type'    => 'meta',
					'mode'    => 'include',
					'key'     => 'color',
					'compare' => 'EXISTS',
					'value'   => 'red',
				),
				array(
					'id'      => 'm7',
					'type'    => 'meta',
					'mode'    => 'include',
					'key'     => 'color',
					'compare' => 'EXISTS',
					'value'   => '',
				),
			),
			'meta does not exist ignores the value'      => array(
				array(
					'id'      => 'm8',
					'type'    => 'meta',
					'key'     => '0',
					'compare' => 'NOT EXISTS',
					'value'   => 'red',
				),
				array(
					'id'      => 'm8',
					'type'    => 'meta',
					'mode'    => 'exclude',
					'key'     => '0',
					'compare' => 'NOT EXISTS',
					'value'   => '',
				),
			),
		);
	}

	/**
	 * @dataProvider data_invalid_rules
	 *
	 * @param mixed $rule Rule.
	 */
	public function test_sanitize_rule_returns_null_for_invalid_and_incomplete_rules( $rule ) {
		$this->assertNull( gdnpd_sanitize_rule( $rule ) );
	}

	public function data_invalid_rules(): array {
		$date = array(
			'id'   => 'd',
			'type' => 'date',
		);
		$meta = array(
			'id'   => 'm',
			'type' => 'meta',
		);

		return array(
			'null'                                         => array( null ),
			'string'                                       => array( 'post' ),
			'integer'                                      => array( 1 ),
			'object'                                       => array(
				(object) array(
					'type'  => 'post',
					'posts' => array( 1 ),
				),
			),
			'empty array'                                  => array( array() ),
			'no type'                                      => array( array( 'posts' => array( 1 ) ) ),
			'null type'                                    => array(
				array(
					'type'  => null,
					'posts' => array( 1 ),
				),
			),
			'unknown type'                                 => array(
				array(
					'type'  => 'comment',
					'posts' => array( 1 ),
				),
			),
			'type in the wrong case'                       => array(
				array(
					'type'  => 'Post',
					'posts' => array( 1 ),
				),
			),
			'type with whitespace'                         => array(
				array(
					'type'  => ' post',
					'posts' => array( 1 ),
				),
			),
			'type that is an integer'                      => array(
				array(
					'type'  => 0,
					'posts' => array( 1 ),
				),
			),
			'type that is true'                            => array(
				array(
					'type'  => true,
					'posts' => array( 1 ),
				),
			),
			'type that is an array'                        => array(
				array(
					'type'  => array( 'post' ),
					'posts' => array( 1 ),
				),
			),

			'taxonomy without a taxonomy'                  => array(
				array(
					'type'  => 'taxonomy',
					'terms' => array( 1 ),
				),
			),
			'taxonomy that does not exist'                 => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => 'genre',
					'terms'    => array( 1 ),
				),
			),
			'taxonomy that is empty'                       => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => '',
					'terms'    => array( 1 ),
				),
			),
			'taxonomy that is not a string'                => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => array( 'category' ),
					'terms'    => array( 1 ),
				),
			),
			'taxonomy without terms'                       => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => 'category',
				),
			),
			'taxonomy with no terms'                       => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => 'category',
					'terms'    => array(),
				),
			),
			'taxonomy with only invalid terms'             => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => 'category',
					'terms'    => array( 0, -1, 'news', null ),
				),
			),
			'taxonomy with terms that are not a list'      => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => 'category',
					'terms'    => '1,2',
				),
			),
			'taxonomy with a single term ID'               => array(
				array(
					'type'     => 'taxonomy',
					'taxonomy' => 'category',
					'terms'    => 1,
				),
			),

			'post type without post types'                 => array( array( 'type' => 'post_type' ) ),
			'post type with no post types'                 => array(
				array(
					'type'       => 'post_type',
					'post_types' => array(),
				),
			),
			'post type with unknown post types'            => array(
				array(
					'type'       => 'post_type',
					'post_types' => array( 'nope', 'POST', '' ),
				),
			),
			'post type with null'                          => array(
				array(
					'type'       => 'post_type',
					'post_types' => null,
				),
			),
			'post type with values that are not names'     => array(
				array(
					'type'       => 'post_type',
					'post_types' => array( 1, true, array( 'post' ) ),
				),
			),

			'post without posts'                           => array( array( 'type' => 'post' ) ),
			'post with no posts'                           => array(
				array(
					'type'  => 'post',
					'posts' => array(),
				),
			),
			'post with only invalid posts'                 => array(
				array(
					'type'  => 'post',
					'posts' => array( 0, '0', -5, 'hello-world' ),
				),
			),
			'post with a single post ID'                   => array(
				array(
					'type'  => 'post',
					'posts' => 5,
				),
			),
			'post with the field of authors'               => array(
				array(
					'type'    => 'post',
					'authors' => array( 1 ),
				),
			),

			'author without authors'                       => array( array( 'type' => 'author' ) ),
			'author with no authors'                       => array(
				array(
					'type'    => 'author',
					'authors' => array(),
				),
			),
			'author with only invalid authors'             => array(
				array(
					'type'    => 'author',
					'authors' => array( 'admin', 0 ),
				),
			),
			'author with the field of posts'               => array(
				array(
					'type'  => 'author',
					'posts' => array( 1 ),
				),
			),

			'date without an operator'                     => array( $date + array( 'date' => '2024-01-01' ) ),
			'date with an unknown operator'                => array(
				$date + array(
					'operator' => 'after',
					'date'     => '2024-01-01',
				),
			),
			'date with an operator in the wrong case'      => array(
				$date + array(
					'operator' => 'BEFORE',
					'date'     => '2024-01-01',
				),
			),
			'date with an operator that is an array'       => array(
				$date + array(
					'operator' => array( 'before' ),
					'date'     => '2024-01-01',
				),
			),
			'date without a date'                          => array( $date + array( 'operator' => 'before' ) ),
			'date with an empty date'                      => array(
				$date + array(
					'operator' => 'on_or_after',
					'date'     => '',
				),
			),
			'date with a null date'                        => array(
				$date + array(
					'operator' => 'before',
					'date'     => null,
				),
			),
			'date with a date that is an integer'          => array(
				$date + array(
					'operator' => 'before',
					'date'     => 20240101,
				),
			),
			'date with a date that is an array'            => array(
				$date + array(
					'operator' => 'before',
					'date'     => array( '2024-01-01' ),
				),
			),
			'date with a day that does not exist'          => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2024-02-30',
				),
			),
			'date with a leap day in a common year'        => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2023-02-29',
				),
			),
			'date with month 13'                           => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2024-13-01',
				),
			),
			'date with month 0'                            => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2024-00-10',
				),
			),
			'date with day 0'                              => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2024-01-00',
				),
			),
			'date with year 0'                             => array(
				$date + array(
					'operator' => 'before',
					'date'     => '0000-01-01',
				),
			),
			'date without leading zeros'                   => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2024-1-5',
				),
			),
			'date with a time'                             => array(
				$date + array(
					'operator' => 'before',
					'date'     => '2024-01-01 00:00:00',
				),
			),
			'date in another format'                       => array(
				$date + array(
					'operator' => 'before',
					'date'     => '01/05/2024',
				),
			),
			'date in words'                                => array(
				$date + array(
					'operator' => 'before',
					'date'     => 'yesterday',
				),
			),
			'date with whitespace before it'               => array(
				$date + array(
					'operator' => 'before',
					'date'     => ' 2024-01-01',
				),
			),
			'date with a line break after it'              => array(
				$date + array(
					'operator' => 'before',
					'date'     => "2024-01-01\n",
				),
			),
			'date with SQL after it'                       => array(
				$date + array(
					'operator' => 'before',
					'date'     => "2024-01-01' OR 1=1 -- ",
				),
			),
			'between without a last day'                   => array(
				$date + array(
					'operator' => 'between',
					'date'     => '2024-01-01',
				),
			),
			'between with an empty last day'               => array(
				$date + array(
					'operator' => 'between',
					'date'     => '2024-01-01',
					'date_end' => '',
				),
			),
			'between with an invalid last day'             => array(
				$date + array(
					'operator' => 'between',
					'date'     => '2024-01-01',
					'date_end' => '2024-04-31',
				),
			),
			'between with a line break after the last day' => array(
				$date + array(
					'operator' => 'between',
					'date'     => '2024-01-01',
					'date_end' => "2024-04-30\n",
				),
			),
			'between without a first day'                  => array(
				$date + array(
					'operator' => 'between',
					'date_end' => '2024-01-01',
				),
			),
			'between with an invalid first day'            => array(
				$date + array(
					'operator' => 'between',
					'date'     => 'soon',
					'date_end' => '2024-01-01',
				),
			),
			'relative date without an amount'              => array(
				$date + array(
					'operator' => 'within_last',
					'unit'     => 'day',
				),
			),
			'relative date with an amount of zero'         => array(
				$date + array(
					'operator' => 'within_last',
					'amount'   => 0,
					'unit'     => 'day',
				),
			),
			'relative date with a negative amount'         => array(
				$date + array(
					'operator' => 'older_than',
					'amount'   => -3,
					'unit'     => 'day',
				),
			),
			'relative date with an amount below one'       => array(
				$date + array(
					'operator' => 'older_than',
					'amount'   => 0.5,
					'unit'     => 'day',
				),
			),
			'relative date with an amount in words'        => array(
				$date + array(
					'operator' => 'older_than',
					'amount'   => 'three',
					'unit'     => 'day',
				),
			),
			'relative date with an empty amount'           => array(
				$date + array(
					'operator' => 'older_than',
					'amount'   => '',
					'unit'     => 'day',
				),
			),
			'relative date with an amount that is an array' => array(
				$date + array(
					'operator' => 'older_than',
					'amount'   => array( 3 ),
					'unit'     => 'day',
				),
			),
			'relative date without a unit'                 => array(
				$date + array(
					'operator' => 'within_last',
					'amount'   => 3,
				),
			),
			'relative date with an unknown unit'           => array(
				$date + array(
					'operator' => 'within_last',
					'amount'   => 3,
					'unit'     => 'hour',
				),
			),
			'relative date with a plural unit'             => array(
				$date + array(
					'operator' => 'within_last',
					'amount'   => 3,
					'unit'     => 'days',
				),
			),
			'relative date with a unit that is an array'   => array(
				$date + array(
					'operator' => 'within_last',
					'amount'   => 3,
					'unit'     => array( 'day' ),
				),
			),
			'relative date with only a date'               => array(
				$date + array(
					'operator' => 'older_than',
					'date'     => '2024-01-01',
				),
			),

			'meta without a key'                           => array(
				$meta + array(
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta with an empty key'                       => array(
				$meta + array(
					'key'     => '',
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta with a blank key'                        => array(
				$meta + array(
					'key'     => " \t\n",
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta with a key that is only a tag'           => array(
				$meta + array(
					'key'     => '<script></script>',
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta with a key that is not a string'         => array(
				$meta + array(
					'key'     => 5,
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta with a key that is an array'             => array(
				$meta + array(
					'key'     => array( 'color' ),
					'compare' => '=',
					'value'   => 'red',
				),
			),
			'meta without a comparison'                    => array(
				$meta + array(
					'key'   => 'color',
					'value' => 'red',
				),
			),
			'meta with an unknown comparison'              => array(
				$meta + array(
					'key'     => 'color',
					'compare' => 'IN',
					'value'   => 'red',
				),
			),
			'meta with a comparison in the wrong case'     => array(
				$meta + array(
					'key'     => 'color',
					'compare' => 'like',
					'value'   => 'red',
				),
			),
			'meta with a regular expression'               => array(
				$meta + array(
					'key'     => 'color',
					'compare' => 'REGEXP',
					'value'   => 'red',
				),
			),
			'meta with a comparison that is an array'      => array(
				$meta + array(
					'key'     => 'color',
					'compare' => array( '=' ),
					'value'   => 'red',
				),
			),
		);
	}

	/**
	 * @dataProvider data_modes
	 *
	 * @param array<string, mixed> $fields   Fields setting the mode, if any.
	 * @param string               $expected Sanitized mode.
	 */
	public function test_sanitize_rule_only_includes_when_the_mode_is_include( array $fields, string $expected ) {
		$rule = gdnpd_sanitize_rule(
			$fields + array(
				'type'  => 'post',
				'posts' => array( 1 ),
			)
		);

		$this->assertSame( $expected, $rule['mode'] );
	}

	public function data_modes(): array {
		return array(
			'include'    => array( array( 'mode' => 'include' ), 'include' ),
			'exclude'    => array( array( 'mode' => 'exclude' ), 'exclude' ),
			'no mode'    => array( array(), 'exclude' ),
			'null'       => array( array( 'mode' => null ), 'exclude' ),
			'empty'      => array( array( 'mode' => '' ), 'exclude' ),
			'unknown'    => array( array( 'mode' => 'only' ), 'exclude' ),
			'wrong case' => array( array( 'mode' => 'Include' ), 'exclude' ),
			'true'       => array( array( 'mode' => true ), 'exclude' ),
			'array'      => array( array( 'mode' => array( 'include' ) ), 'exclude' ),
		);
	}

	public function test_sanitize_rule_sanitizes_the_id() {
		$rule = gdnpd_sanitize_rule(
			array(
				'id'    => 'Ab-C_1 <2>!',
				'type'  => 'post',
				'posts' => array( 1 ),
			)
		);

		$this->assertSame( 'ab-c_12', $rule['id'] );
	}

	/**
	 * @dataProvider data_unusable_ids
	 *
	 * @param array<string, mixed> $fields Fields setting the ID, if any.
	 */
	public function test_sanitize_rule_generates_an_id_when_it_is_unusable( array $fields ) {
		$rule = array(
			'type'  => 'post',
			'posts' => array( 1 ),
		);

		$first  = gdnpd_sanitize_rule( $fields + $rule );
		$second = gdnpd_sanitize_rule( $fields + $rule );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $first['id'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $second['id'] );
		$this->assertNotSame( $first['id'], $second['id'], 'Generated IDs should be unique.' );
	}

	public function data_unusable_ids(): array {
		return array(
			'no ID'                   => array( array() ),
			'null'                    => array( array( 'id' => null ) ),
			'empty'                   => array( array( 'id' => '' ) ),
			'integer'                 => array( array( 'id' => 12 ) ),
			'array'                   => array( array( 'id' => array( 'abc' ) ) ),
			'only invalid characters' => array( array( 'id' => '!@ #$%' ) ),
		);
	}

	/**
	 * @dataProvider data_ids
	 *
	 * @param mixed $ids      IDs.
	 * @param int[] $expected Sanitized IDs.
	 */
	public function test_sanitize_ids( $ids, array $expected ) {
		$this->assertSame( $expected, gdnpd_sanitize_ids( $ids ) );
	}

	public function data_ids(): array {
		return array(
			'null'                    => array( null, array() ),
			'string'                  => array( '1,2,3', array() ),
			'integer'                 => array( 7, array() ),
			'object'                  => array( (object) array( 1, 2 ), array() ),
			'empty array'             => array( array(), array() ),
			'integers'                => array( array( 3, 1, 2 ), array( 3, 1, 2 ) ),
			'numeric strings'         => array( array( '3', '01', '2.0' ), array( 3, 1, 2 ) ),
			'repeated IDs'            => array( array( 5, '5', 5.2, 6, 5 ), array( 5, 6 ) ),
			'zero and negative IDs'   => array( array( 0, '0', -1, '-7', 0.9, 4 ), array( 4 ) ),
			'values that are not IDs' => array( array( 'one', '', null, true, false, array( 1 ), new stdClass(), '1 OR 1=1', 8 ), array( 8 ) ),
			'string keys'             => array(
				array(
					'x' => 9,
					'y' => 10,
				),
				array( 9, 10 ),
			),
		);
	}

	/**
	 * @dataProvider data_dates
	 *
	 * @param mixed  $date     Date.
	 * @param string $expected Sanitized date.
	 */
	public function test_sanitize_date( $date, string $expected ) {
		$this->assertSame( $expected, gdnpd_sanitize_date( $date ) );
	}

	public function data_dates(): array {
		return array(
			'date'                     => array( '2024-06-15', '2024-06-15' ),
			'first day of a year'      => array( '2024-01-01', '2024-01-01' ),
			'last day of a year'       => array( '2024-12-31', '2024-12-31' ),
			'leap day'                 => array( '2024-02-29', '2024-02-29' ),
			'leap day in 2000'         => array( '2000-02-29', '2000-02-29' ),
			'no leap day in 1900'      => array( '1900-02-29', '' ),
			'no leap day in 2023'      => array( '2023-02-29', '' ),
			'day 31 of a 30 day month' => array( '2024-11-31', '' ),
			'day 32'                   => array( '2024-01-32', '' ),
			'month 13'                 => array( '2024-13-01', '' ),
			'zeros'                    => array( '0000-00-00', '' ),
			'empty'                    => array( '', '' ),
			'null'                     => array( null, '' ),
			'timestamp'                => array( 1718409600, '' ),
			'array'                    => array( array( '2024-06-15' ), '' ),
			'DateTime'                 => array( new DateTime( '2024-06-15' ), '' ),
			'two digit year'           => array( '24-06-15', '' ),
			'five digit year'          => array( '12024-06-15', '' ),
			'slashes'                  => array( '2024/06/15', '' ),
			'ISO 8601 with a time'     => array( '2024-06-15T00:00:00', '' ),
			'trailing line break'      => array( "2024-06-15\n", '' ),
			'leading line break'       => array( "\n2024-06-15", '' ),
			'multiple lines'           => array( "2024-06-15\n2024-06-16", '' ),
			'full width digits'        => array( '２０２４-06-15', '' ),
		);
	}
}

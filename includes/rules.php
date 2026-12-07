<?php
/**
 * Rule storage and sanitization.
 *
 * A rule is an array with an `id`, a `type`, a `mode` of `exclude` or `include`,
 * and the fields of its type:
 *
 * - `taxonomy`:  `taxonomy` (string) and `terms` (term IDs).
 * - `post_type`: `post_types` (post type names).
 * - `post`:      `posts` (post IDs).
 * - `author`:    `authors` (user IDs).
 * - `date`:      `operator`, and either `date` (and `date_end` for `between`), as `Y-m-d`,
 *                or `amount` and `unit` for the relative operators.
 * - `meta`:      `key`, `compare` and `value`.
 *
 * @package God_Does_Not_Play_Dice
 */

// @codeCoverageIgnoreStart
// The file runs when WordPress loads, before the tests start collecting coverage.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// @codeCoverageIgnoreEnd

/**
 * Retrieves the rule types.
 *
 * @return string[] Rule type names.
 *
 * @phpstan-return list<'taxonomy'|'post_type'|'post'|'author'|'date'|'meta'>
 */
function gdnpd_get_rule_types(): array {
	return array( 'taxonomy', 'post_type', 'post', 'author', 'date', 'meta' );
}

/**
 * Retrieves the operators of date rules.
 *
 * @return string[] Operator names.
 *
 * @phpstan-return list<'before'|'on_or_after'|'between'|'within_last'|'older_than'>
 */
function gdnpd_get_date_operators(): array {
	return array( 'before', 'on_or_after', 'between', 'within_last', 'older_than' );
}

/**
 * Retrieves the units of relative date rules.
 *
 * @return string[] Unit names.
 *
 * @phpstan-return list<GdnpdDateUnit>
 */
function gdnpd_get_date_units(): array {
	return array( 'day', 'week', 'month', 'year' );
}

/**
 * Retrieves the comparisons of meta rules.
 *
 * @return string[] Comparison operators.
 *
 * @phpstan-return list<GdnpdMetaCompare>
 */
function gdnpd_get_meta_compares(): array {
	return array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'EXISTS', 'NOT EXISTS' );
}

/**
 * Registers the plugin's settings, including for the REST API settings endpoint.
 */
function gdnpd_register_settings(): void {
	register_setting(
		'gdnpd',
		'gdnpd_enabled',
		array(
			'type'              => 'boolean',
			'description'       => __( 'Whether random content redirects are enabled.', 'god-does-not-play-dice' ),
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
			'show_in_rest'      => true,
		)
	);

	$strings  = array(
		'type'  => 'array',
		'items' => array( 'type' => 'string' ),
	);
	$integers = array(
		'type'  => 'array',
		'items' => array( 'type' => 'integer' ),
	);

	register_setting(
		'gdnpd',
		'gdnpd_rules',
		array(
			'type'              => 'array',
			'description'       => __( 'Rules for the posts eligible for random content redirects.', 'god-does-not-play-dice' ),
			'sanitize_callback' => 'gdnpd_sanitize_rules',
			'default'           => array(),
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'         => array( 'type' => 'string' ),
							'type'       => array(
								'type' => 'string',
								'enum' => gdnpd_get_rule_types(),
							),
							'mode'       => array(
								'type' => 'string',
								'enum' => array( 'exclude', 'include' ),
							),
							'taxonomy'   => array( 'type' => 'string' ),
							'terms'      => $integers,
							'post_types' => $strings,
							'posts'      => $integers,
							'authors'    => $integers,
							'operator'   => array( 'type' => 'string' ),
							'date'       => array( 'type' => 'string' ),
							'date_end'   => array( 'type' => 'string' ),
							'amount'     => array( 'type' => 'integer' ),
							'unit'       => array( 'type' => 'string' ),
							'key'        => array( 'type' => 'string' ),
							'compare'    => array( 'type' => 'string' ),
							'value'      => array( 'type' => 'string' ),
						),
					),
				),
			),
		)
	);
}

/**
 * Retrieves the saved rules.
 *
 * @return array<int, array<string, mixed>> Rules.
 *
 * @phpstan-return list<GdnpdRule>
 */
function gdnpd_get_rules(): array {
	return gdnpd_sanitize_rules( get_option( 'gdnpd_rules', array() ) );
}

/**
 * Sanitizes rules, removing those that are invalid or incomplete.
 *
 * @param mixed $value Rules.
 * @return array<int, array<string, mixed>> Sanitized rules.
 *
 * @phpstan-return list<GdnpdRule>
 */
function gdnpd_sanitize_rules( $value ): array {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$rules = array();

	foreach ( $value as $rule ) {
		$rule = gdnpd_sanitize_rule( $rule );

		if ( null !== $rule ) {
			$rules[] = $rule;
		}
	}

	return $rules;
}

/**
 * Sanitizes a rule.
 *
 * @param mixed $rule Rule.
 * @return array<string, mixed>|null The sanitized rule, or null if it is invalid or incomplete.
 *
 * @phpstan-return GdnpdRule|null
 */
function gdnpd_sanitize_rule( $rule ): ?array {
	if ( ! is_array( $rule ) || ! isset( $rule['type'] ) || ! in_array( $rule['type'], gdnpd_get_rule_types(), true ) ) {
		return null;
	}

	$id   = isset( $rule['id'] ) && is_string( $rule['id'] ) ? sanitize_key( $rule['id'] ) : '';
	$id   = '' !== $id ? $id : str_replace( '-', '', wp_generate_uuid4() );
	$mode = isset( $rule['mode'] ) && 'include' === $rule['mode'] ? 'include' : 'exclude';

	switch ( $rule['type'] ) {
		case 'taxonomy':
			$taxonomy = isset( $rule['taxonomy'] ) && is_string( $rule['taxonomy'] ) ? $rule['taxonomy'] : '';
			$terms    = gdnpd_sanitize_ids( $rule['terms'] ?? array() );

			if ( ! taxonomy_exists( $taxonomy ) || ! $terms ) {
				return null;
			}

			return array(
				'id'       => $id,
				'type'     => 'taxonomy',
				'mode'     => $mode,
				'taxonomy' => $taxonomy,
				'terms'    => $terms,
			);

		case 'post_type':
			$post_types = array();

			foreach ( (array) ( $rule['post_types'] ?? array() ) as $post_type ) {
				if ( is_string( $post_type ) && post_type_exists( $post_type ) ) {
					$post_types[] = $post_type;
				}
			}

			if ( ! $post_types ) {
				return null;
			}

			return array(
				'id'         => $id,
				'type'       => 'post_type',
				'mode'       => $mode,
				'post_types' => array_values( array_unique( $post_types ) ),
			);

		case 'post':
			$posts = gdnpd_sanitize_ids( $rule['posts'] ?? array() );

			if ( ! $posts ) {
				return null;
			}

			return array(
				'id'    => $id,
				'type'  => 'post',
				'mode'  => $mode,
				'posts' => $posts,
			);

		case 'author':
			$authors = gdnpd_sanitize_ids( $rule['authors'] ?? array() );

			if ( ! $authors ) {
				return null;
			}

			return array(
				'id'      => $id,
				'type'    => 'author',
				'mode'    => $mode,
				'authors' => $authors,
			);

		case 'date':
			$operator = $rule['operator'] ?? '';

			if ( ! in_array( $operator, gdnpd_get_date_operators(), true ) ) {
				return null;
			}

			if ( 'within_last' === $operator || 'older_than' === $operator ) {
				$amount = isset( $rule['amount'] ) && is_numeric( $rule['amount'] ) ? (int) $rule['amount'] : 0;
				$unit   = $rule['unit'] ?? '';

				if ( $amount < 1 || ! in_array( $unit, gdnpd_get_date_units(), true ) ) {
					return null;
				}

				return array(
					'id'       => $id,
					'type'     => 'date',
					'mode'     => $mode,
					'operator' => $operator,
					'amount'   => min( $amount, 10000 ),
					'unit'     => $unit,
				);
			}

			$date = gdnpd_sanitize_date( $rule['date'] ?? '' );

			if ( '' === $date ) {
				return null;
			}

			if ( 'between' !== $operator ) {
				return array(
					'id'       => $id,
					'type'     => 'date',
					'mode'     => $mode,
					'operator' => $operator,
					'date'     => $date,
				);
			}

			$date_end = gdnpd_sanitize_date( $rule['date_end'] ?? '' );

			if ( '' === $date_end ) {
				return null;
			}

			return array(
				'id'       => $id,
				'type'     => 'date',
				'mode'     => $mode,
				'operator' => $operator,
				'date'     => min( $date, $date_end ),
				'date_end' => max( $date, $date_end ),
			);

		// The remaining type is `meta`.
		default:
			$key     = isset( $rule['key'] ) && is_string( $rule['key'] ) ? trim( sanitize_text_field( $rule['key'] ) ) : '';
			$compare = $rule['compare'] ?? '';

			if ( '' === $key || ! in_array( $compare, gdnpd_get_meta_compares(), true ) ) {
				return null;
			}

			$value = '';

			if ( 'EXISTS' !== $compare && 'NOT EXISTS' !== $compare ) {
				$value = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? sanitize_text_field( (string) $rule['value'] ) : '';
			}

			return array(
				'id'      => $id,
				'type'    => 'meta',
				'mode'    => $mode,
				'key'     => $key,
				'compare' => $compare,
				'value'   => $value,
			);
	}
}

/**
 * Sanitizes a list of IDs.
 *
 * @param mixed $ids IDs.
 * @return int[] Distinct positive IDs.
 *
 * @phpstan-return list<int>
 */
function gdnpd_sanitize_ids( $ids ): array {
	if ( ! is_array( $ids ) ) {
		return array();
	}

	$ids = array_filter(
		$ids,
		static function ( $id ): bool {
			return is_numeric( $id ) && (int) $id > 0;
		}
	);

	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * Sanitizes a date.
 *
 * @param mixed $date Date in the `Y-m-d` format.
 * @return string The date, or an empty string if it is not a valid date.
 */
function gdnpd_sanitize_date( $date ): string {
	if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $matches ) ) {
		return '';
	}

	return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ? $date : '';
}

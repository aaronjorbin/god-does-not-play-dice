<?php
/**
 * Applies the rules to random content requests.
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
 * Filters whether random content redirects are enabled.
 *
 * @param bool $enabled Whether random content redirects are enabled.
 * @return bool Whether random content redirects are enabled.
 */
function gdnpd_filter_random_content_enabled( $enabled ): bool {
	return $enabled && get_option( 'gdnpd_enabled', true );
}

/**
 * Removes the stored rewrite rules, so they are generated again on the next request.
 *
 * The random content rewrite rules only exist while the redirects are enabled.
 */
function gdnpd_reset_rewrite_rules(): void {
	delete_option( 'rewrite_rules' );
}

/**
 * Converts rules to the constraints they place on a query.
 *
 * A post must satisfy every rule. Within a rule, matching any of its values counts.
 *
 * @param array<int, array<string, mixed>> $rules Sanitized rules.
 * @return array<string, mixed> Query constraints: `tax_query`, `meta_query` and `date_query`
 *                              clauses, and the `post__in`, `post__not_in`, `author__in`,
 *                              `author__not_in`, `post_type__in` and `post_type__not_in` lists.
 *                              The `__in` lists are null when no rule limits them.
 *
 * @phpstan-param list<GdnpdRule> $rules
 * @phpstan-return GdnpdConstraints
 */
function gdnpd_get_query_constraints( array $rules ): array {
	$tax_query         = array();
	$meta_query        = array();
	$date_query        = array();
	$post__in          = null;
	$post__not_in      = array();
	$author__in        = null;
	$author__not_in    = array();
	$post_type__in     = null;
	$post_type__not_in = array();

	foreach ( $rules as $rule ) {
		$include = 'include' === $rule['mode'];

		switch ( $rule['type'] ) {
			case 'taxonomy':
				$tax_query[] = array(
					'taxonomy' => $rule['taxonomy'],
					'field'    => 'term_id',
					'terms'    => $rule['terms'],
					'operator' => $include ? 'IN' : 'NOT IN',
				);
				break;

			case 'post':
				if ( $include ) {
					$post__in = gdnpd_limit_list( $post__in, $rule['posts'] );
				} else {
					$post__not_in = array_merge( $post__not_in, $rule['posts'] );
				}
				break;

			case 'author':
				if ( $include ) {
					$author__in = gdnpd_limit_list( $author__in, $rule['authors'] );
				} else {
					$author__not_in = array_merge( $author__not_in, $rule['authors'] );
				}
				break;

			case 'post_type':
				if ( $include ) {
					$post_type__in = gdnpd_limit_list( $post_type__in, $rule['post_types'] );
				} else {
					$post_type__not_in = array_merge( $post_type__not_in, $rule['post_types'] );
				}
				break;

			case 'date':
				$date_query[] = gdnpd_get_date_clause( $rule );
				break;

			case 'meta':
				$meta_query[] = gdnpd_get_meta_clause( $rule );
				break;
		}
	}

	return array(
		'tax_query'         => $tax_query,
		'meta_query'        => $meta_query,
		'date_query'        => $date_query,
		'post__in'          => $post__in,
		'post__not_in'      => $post__not_in,
		'author__in'        => $author__in,
		'author__not_in'    => $author__not_in,
		'post_type__in'     => $post_type__in,
		'post_type__not_in' => $post_type__not_in,
	);
}

/**
 * Limits a list to the values that are also in another list.
 *
 * @template T of int|string
 *
 * @param array<int, int|string>|null $allowed The list to limit, or null when nothing limits it yet.
 * @param array<int, int|string>      $values  The values to limit the list to.
 * @return array<int, int|string> The values in both lists, or the given values when nothing limited them yet.
 *
 * @phpstan-param list<T>|null $allowed
 * @phpstan-param list<T>      $values
 * @phpstan-return list<T>
 */
function gdnpd_limit_list( ?array $allowed, array $values ): array {
	return null === $allowed ? $values : array_values( array_intersect( $allowed, $values ) );
}

/**
 * Converts a value to a list of integers.
 *
 * @param mixed $value A query variable that holds IDs.
 * @return int[] The IDs. Values that are not scalar become 0.
 *
 * @phpstan-return list<int>
 */
function gdnpd_get_ids( $value ): array {
	$ids = array();

	foreach ( (array) $value as $id ) {
		$ids[] = is_scalar( $id ) ? (int) $id : 0;
	}

	return $ids;
}

/**
 * Converts a date rule to a date query clause.
 *
 * Dates are whole days in the site's timezone. Relative dates are counted from the
 * start of today rather than the current time, so the SQL of the random content
 * query, which keys core's cache of eligible posts, only changes once a day.
 *
 * @param array<string, mixed> $rule Sanitized date rule.
 * @return array<int|string, mixed> Date query clause.
 *
 * @phpstan-param GdnpdDateRule $rule
 */
function gdnpd_get_date_clause( array $rule ): array {
	if ( 'between' === $rule['operator'] ) {
		if ( 'include' === $rule['mode'] ) {
			return array(
				'after'     => $rule['date'],
				'before'    => $rule['date_end'],
				'inclusive' => true,
			);
		}

		return array(
			'relation' => 'OR',
			array(
				'before'    => $rule['date'],
				'inclusive' => false,
			),
			array(
				'after'     => $rule['date_end'],
				'inclusive' => false,
			),
		);
	}

	if ( 'within_last' === $rule['operator'] || 'older_than' === $rule['operator'] ) {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$date  = $today->modify( sprintf( '-%d %s', $rule['amount'], $rule['unit'] ) )->format( 'Y-m-d' );
	} else {
		$date = $rule['date'];
	}

	// Whether the rule matches posts published before the date, rather than on or after it.
	$matches_before = in_array( $rule['operator'], array( 'before', 'older_than' ), true );

	// Excluding the posts before a date selects those on or after it, and vice versa.
	if ( 'exclude' === $rule['mode'] ) {
		$matches_before = ! $matches_before;
	}

	if ( $matches_before ) {
		return array(
			'before'    => $date,
			'inclusive' => false,
		);
	}

	return array(
		'after'     => $date,
		'inclusive' => true,
	);
}

/**
 * Converts a meta rule to a meta query clause.
 *
 * Excluding the posts matching a comparison selects the posts with a value that does
 * not match, as well as the posts without the meta key.
 *
 * @param array<string, mixed> $rule Sanitized meta rule.
 * @return array<int|string, mixed> Meta query clause.
 *
 * @phpstan-param GdnpdMetaRule $rule
 */
function gdnpd_get_meta_clause( array $rule ): array {
	$compare = $rule['compare'];
	$include = 'include' === $rule['mode'];

	if ( 'EXISTS' === $compare || 'NOT EXISTS' === $compare ) {
		if ( ! $include ) {
			$compare = 'EXISTS' === $compare ? 'NOT EXISTS' : 'EXISTS';
		}

		return array(
			'key'     => $rule['key'],
			'compare' => $compare,
		);
	}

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

	$clause = array(
		'key'     => $rule['key'],
		'value'   => $rule['value'],
		'compare' => $include ? $compare : $inverse[ $compare ],
	);

	if ( in_array( $compare, array( '>', '>=', '<', '<=' ), true ) && is_numeric( $rule['value'] ) ) {
		$clause['type'] = 'NUMERIC';
	}

	if ( $include ) {
		return $clause;
	}

	return array(
		'relation' => 'OR',
		array(
			'key'     => $rule['key'],
			'compare' => 'NOT EXISTS',
		),
		$clause,
	);
}

/**
 * Limits random content requests to the posts the rules allow.
 *
 * The random post is selected by the main query, so the rules are applied as query
 * variables, alongside whatever the requested archive and other plugins have set.
 *
 * @param WP_Query $query The WP_Query instance (passed by reference).
 */
function gdnpd_apply_rules_to_query( $query ): void {
	if (
		! $query instanceof WP_Query
		|| ! function_exists( 'wp_is_random_content_query' )
		|| ! wp_is_random_content_query( $query )
	) {
		return;
	}

	$rules = gdnpd_get_rules();

	if ( ! $rules ) {
		return;
	}

	$constraints = gdnpd_get_query_constraints( $rules );
	$no_posts    = false;

	foreach ( array( 'tax_query', 'meta_query', 'date_query' ) as $query_var ) {
		if ( ! $constraints[ $query_var ] ) {
			continue;
		}

		$clauses  = $constraints[ $query_var ];
		$existing = $query->get( $query_var );

		// Clauses already set on the query are nested, to preserve their relation.
		if ( is_array( $existing ) && $existing ) {
			array_unshift( $clauses, $existing );
		}

		$query->set( $query_var, array_merge( array( 'relation' => 'AND' ), $clauses ) );
	}

	// Posts.
	$post__in     = gdnpd_get_ids( $query->get( 'post__in' ) );
	$post__not_in = array_merge( gdnpd_get_ids( $query->get( 'post__not_in' ) ), $constraints['post__not_in'] );

	if ( null !== $constraints['post__in'] ) {
		$post__in = $post__in ? array_intersect( $post__in, $constraints['post__in'] ) : $constraints['post__in'];

		// WP_Query ignores `post__not_in` when `post__in` is set.
		$post__in = array_values( array_diff( $post__in, $post__not_in ) );
		$no_posts = ! $post__in;

		$query->set( 'post__in', $post__in );
	} elseif ( $constraints['post__not_in'] ) {
		if ( $post__in ) {
			$post__in = array_values( array_diff( $post__in, $post__not_in ) );
			$no_posts = ! $post__in;

			$query->set( 'post__in', $post__in );
		} else {
			$query->set( 'post__not_in', array_values( array_unique( $post__not_in ) ) );
		}
	}

	// Authors.
	$author__in     = gdnpd_get_ids( $query->get( 'author__in' ) );
	$author__not_in = array_merge( gdnpd_get_ids( $query->get( 'author__not_in' ) ), $constraints['author__not_in'] );

	if ( null !== $constraints['author__in'] ) {
		$author__in = $author__in ? array_intersect( $author__in, $constraints['author__in'] ) : $constraints['author__in'];
	}

	if ( null !== $constraints['author__in'] || $constraints['author__not_in'] ) {
		if ( $author__in ) {
			// WP_Query ignores `author__in` when `author__not_in` is set.
			$author__in = array_values( array_diff( $author__in, $author__not_in ) );
			$no_posts   = $no_posts || ! $author__in;

			$query->set( 'author__in', $author__in );
			$query->set( 'author__not_in', array() );
		} elseif ( null !== $constraints['author__in'] ) {
			$no_posts = true;
		} else {
			$query->set( 'author__not_in', array_values( array_unique( $author__not_in ) ) );
		}
	}

	// Post types.
	if ( null !== $constraints['post_type__in'] || $constraints['post_type__not_in'] ) {
		$post_types = wp_get_random_content_post_types( $query );

		if ( null !== $constraints['post_type__in'] ) {
			if ( $query->is_home() && empty( $query->get( 'post_type' ) ) ) {
				/*
				 * The random base on its own, such as example.com/random/, only selects
				 * posts by default. A rule may select from other randomable post types.
				 */
				$post_types = array();

				foreach ( $constraints['post_type__in'] as $post_type ) {
					$post_type_object = get_post_type_object( $post_type );

					if ( $post_type_object && $post_type_object->randomable ) {
						$post_types[] = $post_type;
					}
				}
			} else {
				$post_types = array_intersect( $post_types, $constraints['post_type__in'] );
			}
		}

		$post_types = array_values( array_diff( $post_types, $constraints['post_type__not_in'] ) );

		if ( $post_types ) {
			$query->set( 'post_type', $post_types );
		} else {
			// An empty `post_type` query variable selects the default post types.
			$no_posts = true;
		}
	}

	if ( $no_posts ) {
		$query->set( 'post__in', array( 0 ) );
	}
}

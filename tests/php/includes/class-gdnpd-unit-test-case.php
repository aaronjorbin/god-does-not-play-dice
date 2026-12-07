<?php
/**
 * GDNPD_Unit_Test_Case class.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Base class of the plugin's tests.
 */
abstract class GDNPD_Unit_Test_Case extends WP_UnitTestCase {

	/**
	 * The main query before the test replaced it.
	 *
	 * @var WP_Query|null
	 */
	private $original_wp_the_query;

	/**
	 * The current query before the test replaced it.
	 *
	 * @var WP_Query|null
	 */
	private $original_wp_query;

	public function set_up() {
		global $wp_rewrite;

		parent::set_up();

		/*
		 * The test library only resets these between the tests of core itself, as plugins
		 * tend to register post types and taxonomies once, on the `init` action.
		 */
		$this->reset_post_types();
		$this->reset_taxonomies();
		$this->reset__SERVER();

		if ( '' !== (string) get_option( 'permalink_structure' ) || $wp_rewrite->using_permalinks() || '' !== $wp_rewrite->random_base ) {
			delete_option( 'wp_random_base' );
			$this->set_permalink_structure( '' );
		}

		$this->original_wp_the_query = $GLOBALS['wp_the_query'] ?? null;
		$this->original_wp_query     = $GLOBALS['wp_query'] ?? null;
	}

	public function tear_down() {
		$GLOBALS['wp_the_query'] = $this->original_wp_the_query;
		$GLOBALS['wp_query']     = $this->original_wp_query;

		parent::tear_down();
	}

	/**
	 * Builds a rule as it is stored.
	 *
	 * @param string               $type   Rule type.
	 * @param array<string, mixed> $fields Fields of the rule type.
	 * @param string               $mode   Either `exclude` or `include`.
	 * @return array<string, mixed> Rule.
	 */
	protected static function rule( string $type, array $fields, string $mode = 'exclude' ): array {
		static $count = 0;

		return array_merge(
			array(
				'id'   => 'rule' . ( ++$count ),
				'type' => $type,
				'mode' => $mode,
			),
			$fields
		);
	}

	/**
	 * Saves rules.
	 *
	 * @param array<int, array<string, mixed>> $rules Rules.
	 */
	protected function set_rules( array $rules ): void {
		update_option( 'gdnpd_rules', $rules );
	}

	/**
	 * Creates the main query of a random content request, without running it.
	 *
	 * @param array<string, mixed> $query_vars Query variables besides `random`.
	 * @return WP_Query The main query, as it is when the `pre_get_posts` action fires.
	 */
	protected function create_random_query( array $query_vars = array() ): WP_Query {
		$query = new WP_Query();

		$GLOBALS['wp_the_query'] = $query;
		$GLOBALS['wp_query']     = $query;

		$query->parse_query( array_merge( array( 'random' => '1' ), $query_vars ) );

		return $query;
	}

	/**
	 * Requests random content and retrieves every post the request could have selected.
	 *
	 * Core selects one of the eligible posts at random. To make assertions deterministic,
	 * every eligible post is read with the SQL of the random content query, just before
	 * core selects one of them.
	 *
	 * @param string $path Path and query string of the random content request.
	 * @return int[]|null Sorted IDs of the eligible posts, or null if the request did not
	 *                    run a random content query.
	 */
	protected function get_eligible_post_ids( string $path = '/?random=1' ): ?array {
		$post_ids = null;

		$capture = static function ( $posts, $query ) use ( &$post_ids ) {
			global $wpdb;

			if ( wp_is_random_content_query( $query ) ) {
				/*
				 * Core limits the query to a sample of up to 50 random post IDs, which is
				 * every post ID only while there are no more than that. The limit is the
				 * last clause core adds, and is removed to read every eligible post.
				 */
				$sample   = "{$wpdb->posts}.ID IN (" . implode( ',', array_map( 'intval', (array) $query->get( 'random_sample_ids' ) ) ) . ')';
				$request  = $wpdb->remove_placeholder_escape( $query->request );
				$position = strrpos( $request, $sample );

				if ( false === $position ) {
					throw new RuntimeException( 'The random content query is not limited to the sample of post IDs.' );
				}

				$request = substr_replace( $request, '1=1', $position, strlen( $sample ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SQL was prepared by WP_Query.
				$post_ids = array_map( 'intval', $wpdb->get_col( $request ) );
				sort( $post_ids );
			}

			return $posts;
		};

		// Core selects the post at priority 20.
		add_filter( 'posts_pre_query', $capture, 19, 2 );
		$this->go_to( home_url( $path ) );
		remove_filter( 'posts_pre_query', $capture, 19 );

		if ( null !== $post_ids ) {
			$selected = $GLOBALS['wp_the_query']->post;

			if ( $post_ids ) {
				$this->assertInstanceOf( WP_Post::class, $selected, 'A post should be selected when there are eligible posts.' );
				$this->assertContains( $selected->ID, $post_ids, 'The selected post should be one of the eligible posts.' );
				$this->assertFalse( is_404(), 'The request should not be a 404 when there are eligible posts.' );
			} else {
				$this->assertNull( $selected, 'No post should be selected when there are no eligible posts.' );
				$this->assertTrue( is_404(), 'The request should be a 404 when there are no eligible posts.' );
			}
		}

		return $post_ids;
	}

	/**
	 * Sorts post IDs, for comparison with the eligible posts.
	 *
	 * @param int ...$post_ids Post IDs.
	 * @return int[] Sorted post IDs.
	 */
	protected static function sorted( int ...$post_ids ): array {
		sort( $post_ids );

		return $post_ids;
	}
}

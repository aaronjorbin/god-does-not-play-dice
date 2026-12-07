<?php
/**
 * Declarations of the functions WordPress 7.2 adds, for PHPStan.
 *
 * To be removed once the WordPress stubs include WordPress 7.2.
 *
 * @package God_Does_Not_Play_Dice
 */

/**
 * Determines whether random content redirects are enabled.
 *
 * @since 7.2.0
 *
 * @return bool True if random content redirects are enabled, false otherwise.
 */
function wp_is_random_content_redirect_enabled(): bool {}

/**
 * Determines whether a query is a request for random content.
 *
 * @since 7.2.0
 *
 * @param WP_Query $query The query to check.
 * @return bool True if the query is a request for random content, false otherwise.
 */
function wp_is_random_content_query( WP_Query $query ): bool {}

/**
 * Retrieves the post types a random content query selects from.
 *
 * @since 7.2.0
 *
 * @param WP_Query $query The query to retrieve the post types for.
 * @return string[] Post type names eligible for random selection.
 */
function wp_get_random_content_post_types( WP_Query $query ): array {}

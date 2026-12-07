<?php
/**
 * Settings screen.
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
 * Adds the settings screen to the Settings menu.
 */
function gdnpd_add_settings_page(): void {
	add_options_page(
		__( 'God Does Not Play Dice', 'god-does-not-play-dice' ),
		__( 'Random', 'god-does-not-play-dice' ),
		'manage_options',
		'god-does-not-play-dice',
		'gdnpd_render_settings_page'
	);
}

/**
 * Adds a link to the settings screen to the plugin's row on the Plugins screen.
 *
 * @param string[] $links Plugin action links.
 * @return string[] Plugin action links.
 */
function gdnpd_plugin_action_links( $links ): array {
	$links   = (array) $links;
	$links[] = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'options-general.php?page=god-does-not-play-dice' ) ),
		esc_html__( 'Settings', 'god-does-not-play-dice' )
	);

	return $links;
}

/**
 * Renders the settings screen, which is mounted by the script.
 */
function gdnpd_render_settings_page(): void {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'God Does Not Play Dice', 'god-does-not-play-dice' ); ?></h1>
		<blockquote class="gdnpd-quote">
			<p><?php esc_html_e( 'Quantum mechanics is certainly imposing. But an inner voice tells me that it is not yet the real thing. The theory says a lot, but does not really bring us any closer to the secret of the “old one”. I, at any rate, am convinced that He [God] is not playing at dice.', 'god-does-not-play-dice' ); ?></p>
			<cite><?php esc_html_e( '-- Albert Einstein', 'god-does-not-play-dice' ); ?></cite>
		</blockquote>
		<div id="gdnpd-root">
			<noscript>
				<p><?php esc_html_e( 'JavaScript is required to manage the random content rules.', 'god-does-not-play-dice' ); ?></p>
			</noscript>
		</div>
	</div>
	<?php
}

/**
 * Enqueues the script and styles of the settings screen.
 *
 * @param string $hook_suffix The current admin page.
 */
function gdnpd_enqueue_settings_assets( $hook_suffix ): void {
	if ( 'settings_page_god-does-not-play-dice' !== $hook_suffix ) {
		return;
	}

	$asset = gdnpd_get_asset_data( GDNPD_DIR . '/build/index.asset.php' );

	if ( null === $asset ) {
		wp_admin_notice(
			__( 'God Does Not Play Dice has not been built. Run the build script in the plugin directory.', 'god-does-not-play-dice' ),
			array( 'type' => 'error' )
		);
		return;
	}

	wp_enqueue_script(
		'gdnpd-settings',
		plugins_url( 'build/index.js', GDNPD_FILE ),
		$asset['dependencies'],
		$asset['version'],
		array( 'in_footer' => true )
	);
	wp_set_script_translations( 'gdnpd-settings', 'god-does-not-play-dice' );

	wp_add_inline_script(
		'gdnpd-settings',
		'window.gdnpdData = ' . wp_json_encode( gdnpd_get_settings_data(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		'before'
	);

	wp_enqueue_style(
		'gdnpd-settings',
		plugins_url( 'build/style-index.css', GDNPD_FILE ),
		array( 'wp-components' ),
		$asset['version']
	);
	wp_style_add_data( 'gdnpd-settings', 'rtl', 'replace' );
}

/**
 * Reads the asset file the build script generates for the settings screen's script.
 *
 * @param string $asset_file Path of the asset file.
 * @return array{dependencies: string[], version: string}|null The handles of the scripts the script
 *                                                             depends on and its version, or null
 *                                                             if the plugin has not been built.
 *
 * @phpstan-return array{dependencies: list<non-empty-string>, version: string}|null
 */
function gdnpd_get_asset_data( string $asset_file ): ?array {
	if ( ! is_file( $asset_file ) || ! is_readable( $asset_file ) ) {
		return null;
	}

	$asset = require $asset_file;

	if ( ! is_array( $asset ) ) {
		return null;
	}

	$dependencies = array();

	foreach ( (array) ( $asset['dependencies'] ?? array() ) as $handle ) {
		if ( is_string( $handle ) && '' !== $handle ) {
			$dependencies[] = $handle;
		}
	}

	return array(
		'dependencies' => $dependencies,
		'version'      => isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : GDNPD_VERSION,
	);
}

/**
 * Retrieves the data the settings screen starts with.
 *
 * @return array<string, mixed> Settings, the choices available to rules, and the names
 *                              of the terms, posts and users the rules refer to.
 */
function gdnpd_get_settings_data(): array {
	$rules  = gdnpd_get_rules();
	$labels = array(
		'terms' => array(),
		'posts' => array(),
		'users' => array(),
	);

	foreach ( $rules as $rule ) {
		foreach ( $rule['terms'] ?? array() as $term_id ) {
			$term = get_term( $term_id );

			if ( $term instanceof WP_Term ) {
				$labels['terms'][ $term_id ] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			}
		}

		foreach ( $rule['posts'] ?? array() as $post_id ) {
			if ( get_post( $post_id ) ) {
				$labels['posts'][ $post_id ] = html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' );
			}
		}

		foreach ( $rule['authors'] ?? array() as $user_id ) {
			$user = get_userdata( $user_id );

			if ( $user ) {
				$labels['users'][ $user_id ] = $user->display_name;
			}
		}
	}

	$post_types = array();

	foreach ( get_post_types( array(), 'objects' ) as $post_type ) {
		if ( $post_type->randomable ) {
			$post_types[] = array(
				'slug'  => $post_type->name,
				'label' => $post_type->label,
			);
		}
	}

	$taxonomies = array();

	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
		// Terms are searched for with the REST API.
		if ( $taxonomy->show_in_rest ) {
			$taxonomies[] = array(
				'slug'  => $taxonomy->name,
				'label' => $taxonomy->label,
			);
		}
	}

	$core_enabled = false;

	if ( function_exists( 'wp_is_random_content_redirect_enabled' ) ) {
		remove_filter( 'wp_enable_random_content_redirect', 'gdnpd_filter_random_content_enabled' );
		$core_enabled = wp_is_random_content_redirect_enabled();
		add_filter( 'wp_enable_random_content_redirect', 'gdnpd_filter_random_content_enabled' );
	}

	return array(
		'enabled'       => (bool) get_option( 'gdnpd_enabled', true ),
		'coreEnabled'   => $core_enabled,
		'rules'         => $rules,
		'labels'        => $labels,
		'postTypes'     => $post_types,
		'taxonomies'    => $taxonomies,
		'randomUrl'     => gdnpd_get_random_url(),
		'permalinksUrl' => admin_url( 'options-permalink.php' ),
	);
}

/**
 * Retrieves the URL that redirects to a randomly selected post.
 *
 * @global WP_Rewrite $wp_rewrite WordPress rewrite component.
 *
 * @return string The random content URL, such as https://example.com/random/.
 */
function gdnpd_get_random_url(): string {
	global $wp_rewrite;

	if ( $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks() ) {
		return home_url( user_trailingslashit( $wp_rewrite->root . $wp_rewrite->get_random_base() ) );
	}

	return add_query_arg( 'random', '1', home_url( '/' ) );
}

/**
 * Shows the site's random content URL as the plugin's description on the Plugins screen.
 *
 * @param array<string, array<string, mixed>> $plugins Plugin data, keyed by plugin file.
 * @return array<string, array<string, mixed>> Plugin data.
 */
function gdnpd_filter_plugin_description( $plugins ): array {
	$plugins = (array) $plugins;
	$file    = plugin_basename( GDNPD_FILE );

	if ( isset( $plugins[ $file ] ) ) {
		$url = gdnpd_get_random_url();

		$plugins[ $file ]['Description'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $url ) );
	}

	return $plugins;
}

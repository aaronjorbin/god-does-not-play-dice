<?php
/**
 * Plugin Name:       God Does Not Play Dice
 * Description:       Rules for which posts the random content redirect, such as example.com/random/, may select.
 * Version:           1.0.1
 * Requires at least: 7.2
 * Requires PHP:      7.4
 * Author:            Aaron Jorbin
 * License:           GPL-2.0-or-later
 * Text Domain:       god-does-not-play-dice
 *
 * @package God_Does_Not_Play_Dice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GDNPD_VERSION', '1.0.1' );
define( 'GDNPD_FILE', __FILE__ );
define( 'GDNPD_DIR', __DIR__ );

require_once GDNPD_DIR . '/includes/rules.php';
require_once GDNPD_DIR . '/includes/query.php';
require_once GDNPD_DIR . '/includes/admin.php';

add_action( 'init', 'gdnpd_register_settings' );
add_action( 'rest_api_init', 'gdnpd_register_settings' );
add_action( 'admin_menu', 'gdnpd_add_settings_page' );
add_action( 'admin_enqueue_scripts', 'gdnpd_enqueue_settings_assets' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'gdnpd_plugin_action_links' );
add_filter( 'all_plugins', 'gdnpd_filter_plugin_description' );

add_filter( 'wp_enable_random_content_redirect', 'gdnpd_filter_random_content_enabled' );
add_action( 'add_option_gdnpd_enabled', 'gdnpd_reset_rewrite_rules' );
add_action( 'update_option_gdnpd_enabled', 'gdnpd_reset_rewrite_rules' );

// Core limits the query to randomable post types at priority 20, so the rules run first.
add_action( 'pre_get_posts', 'gdnpd_apply_rules_to_query' );

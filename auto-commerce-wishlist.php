<?php
/**
 * Plugin Name: Auto Commerce Wishlist
 * Description: A lightweight wishlist plugin for WooCommerce stores that automatically matches the active theme's button styling and accent color, with no manual CSS required.
 * Plugin URI: https://seplugins.com/product/auto-commerce-wishlist/
 * Version:     1.3.0
 * Author:      SEPlugins
 * Author URI:  https://seplugins.com/
 * Text Domain: auto-commerce-wishlist
 * Requires at least: 5.9
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'PB_WISHLIST_VERSION', '1.3.0' );
define( 'PB_WISHLIST_PRODUCT_URL', 'https://seplugins.com/product/auto-commerce-wishlist/' );
define( 'PB_WISHLIST_PATH', plugin_dir_path( __FILE__ ) );
define( 'PB_WISHLIST_URL', plugin_dir_url( __FILE__ ) );

// Bail early with an admin notice if WooCommerce isn't active.
add_action( 'plugins_loaded', function () {

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p><strong>Auto Commerce Wishlist</strong> requires WooCommerce to be installed and active.</p></div>';
		} );
		return;
	}

	require_once PB_WISHLIST_PATH . 'includes/class-theme-color-detector.php';
	require_once PB_WISHLIST_PATH . 'includes/class-settings.php';
	require_once PB_WISHLIST_PATH . 'includes/class-guidance.php';
	require_once PB_WISHLIST_PATH . 'includes/class-share.php';
	require_once PB_WISHLIST_PATH . 'includes/class-wishlist.php';
	require_once PB_WISHLIST_PATH . 'includes/class-notifications.php';
	require_once PB_WISHLIST_PATH . 'includes/class-admin-report.php';

	PB_Wishlist_Settings::instance();
	PB_Wishlist_Guidance::instance();
	PB_Wishlist::instance();
	PB_Wishlist_Notifications::instance();
	PB_Wishlist_Report::instance();

} );

/**
 * Runs on activation: creates the [auto_commerce_wishlist] page automatically
 * so the store owner doesn't have to build it manually.
 */
function auto_commerce_wishlist_activate() {

	$page_id = absint( get_option( 'auto_commerce_wishlist_page_id', 0 ) );
	if ( ! $page_id || 'page' !== get_post_type( $page_id ) ) {
		$existing = get_page_by_path( 'wishlist' );
		$page_id  = $existing ? $existing->ID : wp_insert_post( array(
			'post_title'   => 'Wishlist',
			'post_name'    => 'wishlist',
			'post_content' => '<!-- wp:shortcode -->[auto_commerce_wishlist]<!-- /wp:shortcode -->',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		) );
		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_option( 'auto_commerce_wishlist_page_id', absint( $page_id ) );
		}
	}

	// Clear any cached theme-color detection so it re-runs fresh on next load.
	delete_transient( 'auto_commerce_wishlist_theme_accent_color' );

	// Schedule the daily cron used for wishlist reminder emails.
	if ( ! wp_next_scheduled( 'auto_commerce_wishlist_daily_cron' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'auto_commerce_wishlist_daily_cron' );
	}
}
register_activation_hook( __FILE__, 'auto_commerce_wishlist_activate' );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=auto-commerce-wishlist' ) ) . '">' . esc_html__( 'Settings', 'auto-commerce-wishlist' ) . '</a>' );
	return $links;
} );
add_filter( 'plugin_row_meta', function ( $links, $file ) {
	if ( plugin_basename( __FILE__ ) === $file ) {
		$links[] = '<a href="' . esc_url( PB_WISHLIST_PRODUCT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plugin website', 'auto-commerce-wishlist' ) . '</a>';
	}
	return $links;
}, 10, 2 );

/**
 * Runs on deactivation: clean up the scheduled cron so it doesn't keep
 * firing on a site where the plugin is no longer active.
 */
function auto_commerce_wishlist_deactivate() {
	wp_clear_scheduled_hook( 'auto_commerce_wishlist_daily_cron' );
}
register_deactivation_hook( __FILE__, 'auto_commerce_wishlist_deactivate' );

/**
 * Clear the cached color whenever an admin updates the Customizer,
 * so the wishlist stays in sync if branding colors change later.
 */
add_action( 'customize_save_after', function () {
	delete_transient( 'auto_commerce_wishlist_theme_accent_color' );
} );
add_action( 'switch_theme', function () {
	delete_transient( 'auto_commerce_wishlist_theme_accent_color' );
} );

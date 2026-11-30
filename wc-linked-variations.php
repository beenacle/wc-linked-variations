<?php
/**
 * Plugin Name: WC Linked Variations
 * Plugin URI:  https://github.com/beenacle/wc-linked-variations
 * Description: Link separate WooCommerce products together by shared attributes and display them as variable-product-style switchers.
 * Version:     1.2.10
 * Author:      Beenacle
 * Author URI:  https://beenacle.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wc-linked-variations
 * Domain Path: /languages
 * Requires at least: 5.9
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 11.3.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WCLV_VERSION', '1.2.10' );
define( 'WCLV_PLUGIN_FILE', __FILE__ );
define( 'WCLV_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCLV_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WCLV_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// GitHub-Releases self-updater (shared across beenacle plugins).
require_once WCLV_PLUGIN_DIR . 'includes/GitHubUpdater.php';
( new \Beenacle\WcLinkedVariations\GitHubUpdater( WCLV_PLUGIN_FILE, 'beenacle', 'wc-linked-variations' ) )->register();

/**
 * Check that WooCommerce is active before bootstrapping.
 */
function wclv_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			esc_html_e( 'WC Linked Variations requires WooCommerce to be installed and active.', 'wc-linked-variations' );
			echo '</p></div>';
		} );
		return false;
	}
	return true;
}

/**
 * Autoload plugin classes from the includes/ directory.
 */
spl_autoload_register( function ( $class ) {
	$prefix = 'WCLV_';
	if ( 0 !== strpos( $class, $prefix ) ) {
		return;
	}

	$relative = substr( $class, strlen( $prefix ) );
	$file     = WCLV_PLUGIN_DIR . 'includes/class-wclv-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';

	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Load the plugin text domain.
 *
 * The plugin is distributed via GitHub rather than wordpress.org, so
 * WordPress's automatic language-pack loading does not apply; bundled
 * translations in /languages are loaded explicitly on init.
 */
add_action( 'init', function () {
	load_plugin_textdomain( 'wc-linked-variations', false, dirname( WCLV_PLUGIN_BASENAME ) . '/languages' );
} );

register_activation_hook( __FILE__, array( 'WCLV_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WCLV_Deactivator', 'deactivate' ) );

add_filter( 'wpmu_drop_tables', array( 'WCLV_Activator', 'drop_site_table' ) );

add_action( 'plugins_loaded', function () {
	WCLV_Activator::maybe_upgrade();

	if ( ! wclv_check_woocommerce() ) {
		return;
	}

	WCLV_Post_Type::init();
	WCLV_Admin_Meta::init();
	WCLV_Ajax::init();
	WCLV_Index::init();
	WCLV_Frontend::init();
	WCLV_Shortcode::init();

	if ( is_admin() ) {
		WCLV_Import::init();
	}
} );

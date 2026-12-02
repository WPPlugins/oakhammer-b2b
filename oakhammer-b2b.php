<?php
/**
 * Plugin Name:       Oakhammer B2B for WooCommerce
 * Plugin URI:        https://www.oakhammersoftware.com/b2b/
 * Description:       Wholesale pricing for WooCommerce: a wholesale customer role, wholesale prices per product or variation (fixed or % off retail), hidden prices for guests, and a wholesale minimum order. Add-on plans add cost-based pricing, margin floors, dealer applications, quotes and net terms.
 * Version:           0.1.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Oakhammer Software LLC
 * Author URI:        https://www.oakhammersoftware.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oakhammer-b2b
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.1
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

define( 'OHB2B_VERSION', '0.1.4' );
define( 'OHB2B_DB_VERSION', '1' );
// Product name shown in the UI. The final name is not decided yet: change it here, in the plugin
// headers above, and in readme.txt / README.md.
define( 'OHB2B_NAME', 'Oakhammer B2B' );
define( 'OHB2B_FILE', __FILE__ );
define( 'OHB2B_DIR', plugin_dir_path( __FILE__ ) );
define( 'OHB2B_URL', plugin_dir_url( __FILE__ ) );

require_once OHB2B_DIR . 'includes/functions.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-install.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-settings.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-cost.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-pricing.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-guest.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-min-order.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-mail.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-uninstall.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-freemius.php';
require_once OHB2B_DIR . 'includes/class-ohb2b-feedback.php';

register_activation_hook( __FILE__, array( 'OHB2B_Install', 'activate' ) );

// Declare compatibility with WooCommerce High-Performance Order Storage and the cart/checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

// Priority 30: after other Oakhammer plugins (20) so did_action( 'ohbp_loaded' ) is reliable.
add_action( 'plugins_loaded', 'ohb2b_bootstrap', 30 );

/**
 * B2B rows for the Help & feedback diagnostics (versions, settings and counts only).
 *
 * @param array $rows Rows.
 * @return array
 */
function ohb2b_feedback_diagnostics( $rows ) {
	$roles     = array_keys( ohb2b_roles() );
	$customers = 0;
	if ( $roles ) {
		$customers = count(
			get_users(
				array(
					'role__in' => $roles,
					'fields'   => 'ID',
					'number'   => 10000,
				)
			)
		);
	}
	$rows[ OHB2B_NAME . ' Pro' ] = defined( 'OHB2B_PRO_VERSION' ) ? OHB2B_PRO_VERSION : 'not installed';
	$rows['BOM Pricing']         = defined( 'OHBP_VERSION' ) ? OHBP_VERSION : 'not active';
	$rows['B2B roles']           = count( $roles );
	$rows['B2B customers']       = $customers;
	return $rows;
}

/**
 * Boot the plugin once WooCommerce is available.
 */
function ohb2b_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				/* translators: %s: plugin name */
				echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( '%s needs WooCommerce to be installed and active.', 'oakhammer-b2b' ), OHB2B_NAME ) ) . '</p></div>';
			}
		);
		return;
	}

	OHB2B_Install::maybe_upgrade();
	OHB2B_Feedback::setup(
		array(
			'slug'    => 'oakhammer-b2b',
			'name'    => OHB2B_NAME,
			'version' => OHB2B_VERSION,
		)
	);
	add_filter( 'ohb2b_feedback_diagnostics', 'ohb2b_feedback_diagnostics' );
	OHB2B_Cost::init();
	OHB2B_Pricing::init();
	OHB2B_Guest::init();
	OHB2B_Min_Order::init();
	OHB2B_Settings::init();
	// Shop managers can edit customers; let them edit B2B customers too.
	add_filter(
		'woocommerce_shop_manager_editable_roles',
		static function ( $roles ) {
			return array_values( array_unique( array_merge( (array) $roles, array_keys( ohb2b_roles() ) ) ) );
		}
	);

	if ( is_admin() ) {
		require_once OHB2B_DIR . 'includes/admin/class-ohb2b-admin-product.php';
		require_once OHB2B_DIR . 'includes/admin/class-ohb2b-admin-users.php';
		require_once OHB2B_DIR . 'includes/admin/class-ohb2b-admin-help.php';
		OHB2B_Admin_Product::init();
		OHB2B_Admin_Users::init();
		OHB2B_Admin_Help::init();
		add_filter( 'plugin_action_links_' . plugin_basename( OHB2B_FILE ), 'ohb2b_action_links' );
	}

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		require_once OHB2B_DIR . 'includes/class-ohb2b-cli.php';
		WP_CLI::add_command( 'ohb2b', 'OHB2B_CLI' );
	}

	/**
	 * Fires after the B2B core has loaded. Add-ons hook here.
	 */
	do_action( 'ohb2b_loaded' );
}

/**
 * Settings link on the Plugins screen.
 *
 * @param string[] $links Links.
 * @return string[]
 */
function ohb2b_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=ohb2b' ) ) . '">' . esc_html__( 'Settings', 'oakhammer-b2b' ) . '</a>' );
	return $links;
}

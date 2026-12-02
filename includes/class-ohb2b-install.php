<?php
/**
 * Activation and upgrades.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install routines.
 */
class OHB2B_Install {

	/**
	 * Activation: create the wholesale role and default options.
	 */
	public static function activate() {
		self::add_roles();
		add_option( 'ohb2b_hide_guest_prices', 'no' );
		add_option( 'ohb2b_guest_price_text', __( 'Log in to see prices', 'oakhammer-b2b' ) );
		add_option( 'ohb2b_min_order', '' );
		add_option( 'ohb2b_notify_email', '' );
		add_option( 'ohb2b_delete_data', 'no' );
		add_option( 'ohb2b_price_gen', 1 );
		update_option( 'ohb2b_db_version', OHB2B_DB_VERSION );
	}

	/**
	 * Run activation again after an update, or if the role went missing.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'ohb2b_db_version' ) !== OHB2B_DB_VERSION || ! get_role( OHB2B_WHOLESALE_ROLE ) ) {
			self::activate();
		}
	}

	/**
	 * Create the wholesale role with the same capabilities as a WooCommerce customer.
	 */
	public static function add_roles() {
		if ( ! get_role( OHB2B_WHOLESALE_ROLE ) ) {
			add_role( OHB2B_WHOLESALE_ROLE, __( 'Wholesale customer', 'oakhammer-b2b' ), array( 'read' => true ) );
		}
	}
}

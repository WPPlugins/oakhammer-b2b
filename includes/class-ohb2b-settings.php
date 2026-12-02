<?php
/**
 * Settings: WooCommerce → Settings → B2B.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings registration.
 */
class OHB2B_Settings {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_settings_pages', array( __CLASS__, 'add_page' ) );
		add_action( 'woocommerce_update_options_ohb2b', array( 'OHB2B_Cost', 'flush_all' ), 99 );
	}

	/**
	 * Add the settings page.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public static function add_page( $pages ) {
		require_once OHB2B_DIR . 'includes/admin/class-ohb2b-settings-page.php';
		$pages[] = new OHB2B_Settings_Page();
		return $pages;
	}

	/**
	 * General section fields (free).
	 *
	 * @return array
	 */
	public static function general_fields() {
		$fields = array(
			array(
				'title' => OHB2B_NAME,
				'type'  => 'title',
				'desc'  => __( 'Wholesale customers get the role "Wholesale customer" (Users → edit user). Set wholesale prices on each product or variation in the B2B tab of the product editor.', 'oakhammer-b2b' ),
				'id'    => 'ohb2b_general',
			),
			array(
				'title'   => __( 'Hide prices from guests', 'oakhammer-b2b' ),
				'desc'    => __( 'Visitors who are not logged in see a message instead of prices and can\'t add to cart.', 'oakhammer-b2b' ),
				'id'      => 'ohb2b_hide_guest_prices',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'   => __( 'Message instead of price', 'oakhammer-b2b' ),
				'id'      => 'ohb2b_guest_price_text',
				'type'    => 'text',
				'default' => __( 'Log in to see prices', 'oakhammer-b2b' ),
			),
			array(
				'title'             => __( 'Wholesale minimum order', 'oakhammer-b2b' ),
				'desc'              => __( 'Cart subtotal (before tax and shipping) a B2B customer must reach to check out. Leave empty for no minimum.', 'oakhammer-b2b' ),
				'desc_tip'          => true,
				'id'                => 'ohb2b_min_order',
				'type'              => 'text',
				'css'               => 'width:8em',
				'custom_attributes' => array( 'inputmode' => 'decimal' ),
				'default'           => '',
			),
			array(
				'title'       => __( 'Notification email', 'oakhammer-b2b' ),
				'desc'        => __( 'Where B2B notifications go (applications, quote requests). Defaults to the site admin email.', 'oakhammer-b2b' ),
				'desc_tip'    => true,
				'id'          => 'ohb2b_notify_email',
				'type'        => 'email',
				'placeholder' => get_option( 'admin_email' ),
				'default'     => '',
			),
			array(
				'title'   => __( 'Remove data on delete', 'oakhammer-b2b' ),
				'desc'    => __( 'When the plugin is deleted, also delete its settings, wholesale prices, costs, customer B2B details and quotes. Wholesale customers become regular customers.', 'oakhammer-b2b' ),
				'id'      => 'ohb2b_delete_data',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ohb2b_general',
			),
		);
		/**
		 * Filter the General section fields.
		 *
		 * @param array $fields Fields.
		 */
		return (array) apply_filters( 'ohb2b_general_settings', $fields );
	}

	/**
	 * Sanitize the minimum order on save.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_amount( $value ) {
		$value = wc_format_decimal( $value );
		return ( '' === $value || ! is_numeric( $value ) || (float) $value < 0 ) ? '' : $value;
	}
}

add_filter( 'woocommerce_admin_settings_sanitize_option_ohb2b_min_order', array( 'OHB2B_Settings', 'sanitize_amount' ) );

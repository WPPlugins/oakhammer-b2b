<?php
/**
 * Minimum order amount for B2B customers.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimum order.
 */
class OHB2B_Min_Order {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'classic_check' ) );
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'store_api_check' ), 10, 2 );
	}

	/**
	 * Minimum for a user (role setting from the Pro add-on, else the store setting). 0 = none.
	 *
	 * @param int|null $user_id User id.
	 * @return float
	 */
	public static function minimum( $user_id = null ) {
		$role = ohb2b_user_role( $user_id );
		if ( '' === $role ) {
			return 0.0;
		}
		$min   = get_option( 'ohb2b_min_order', '' );
		$roles = ohb2b_roles();
		if ( isset( $roles[ $role ]['min_order'] ) && is_numeric( $roles[ $role ]['min_order'] ) ) {
			$min = $roles[ $role ]['min_order'];
		}
		/**
		 * Filter the B2B minimum order amount.
		 *
		 * @param float  $min     Minimum (0 = none).
		 * @param string $role    Role.
		 * @param int    $user_id User id.
		 */
		return (float) apply_filters( 'ohb2b_min_order_amount', is_numeric( $min ) ? (float) $min : 0.0, $role, $user_id );
	}

	/**
	 * Error message when the cart is below the minimum, or '' when it's fine.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return string
	 */
	public static function error( $cart = null ) {
		$cart = $cart ? $cart : WC()->cart;
		if ( ! $cart ) {
			return '';
		}
		$min = self::minimum();
		if ( $min <= 0 || $cart->is_empty() ) {
			return '';
		}
		$subtotal = (float) $cart->get_subtotal();
		if ( $subtotal + 0.0001 >= $min ) {
			return '';
		}
		/* translators: 1: minimum amount, 2: current subtotal */
		return sprintf( __( 'Wholesale orders have a minimum of %1$s (before tax and shipping). Your cart is %2$s.', 'oakhammer-b2b' ), ohb2b_money_text( $min ), ohb2b_money_text( $subtotal ) );
	}

	/**
	 * Classic cart and checkout.
	 */
	public static function classic_check() {
		$msg = self::error();
		if ( '' !== $msg ) {
			wc_add_notice( $msg, 'error' );
		}
	}

	/**
	 * Block cart and checkout (Store API).
	 *
	 * @param WP_Error $errors Errors.
	 * @param WC_Cart  $cart   Cart.
	 */
	public static function store_api_check( $errors, $cart ) {
		$msg = self::error( $cart );
		if ( '' !== $msg ) {
			$errors->add( 'ohb2b_min_order', $msg );
		}
	}
}

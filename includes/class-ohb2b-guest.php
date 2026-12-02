<?php
/**
 * Hide prices and add-to-cart from guests (optional).
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Guest price hiding.
 */
class OHB2B_Guest {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 50, 2 );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 50, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'purchasable' ), 50, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 50, 3 );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'structured_data' ), 50, 2 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'store_api' ), 50, 3 );
	}

	/**
	 * Whether prices are hidden for the current visitor.
	 *
	 * @return bool
	 */
	public static function hiding() {
		$hide = 'yes' === get_option( 'ohb2b_hide_guest_prices', 'no' ) && ! is_user_logged_in();
		/**
		 * Filter whether prices are hidden for the current visitor.
		 *
		 * @param bool $hide Hide.
		 */
		return (bool) apply_filters( 'ohb2b_hide_prices', $hide );
	}

	/**
	 * Message shown instead of a price.
	 *
	 * @return string HTML.
	 */
	public static function message_html() {
		$text = (string) get_option( 'ohb2b_guest_price_text', '' );
		if ( '' === trim( $text ) ) {
			$text = __( 'Log in to see prices', 'oakhammer-b2b' );
		}
		$url = wc_get_page_permalink( 'myaccount' );
		return '<span class="ohb2b-login-for-price"><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></span>';
	}

	/**
	 * Replace the price HTML.
	 *
	 * @param string     $html    HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		unset( $product );
		return self::hiding() ? self::message_html() : $html;
	}

	/**
	 * Guests can't buy while prices are hidden.
	 *
	 * @param bool       $purchasable Purchasable.
	 * @param WC_Product $product     Product.
	 * @return bool
	 */
	public static function purchasable( $purchasable, $product ) {
		unset( $product );
		return self::hiding() ? false : $purchasable;
	}

	/**
	 * Remove prices from the variation data sent to the product page.
	 *
	 * @param array                $data      Data.
	 * @param WC_Product           $product   Parent.
	 * @param WC_Product_Variation $variation Variation.
	 * @return array
	 */
	public static function variation_data( $data, $product, $variation ) {
		unset( $product, $variation );
		if ( self::hiding() ) {
			$data['display_price']         = '';
			$data['display_regular_price'] = '';
			$data['price_html']            = self::message_html();
		}
		return $data;
	}

	/**
	 * No price in structured data for guests.
	 *
	 * @param array      $markup  Markup.
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function structured_data( $markup, $product ) {
		unset( $product );
		if ( self::hiding() ) {
			unset( $markup['offers'] );
		}
		return $markup;
	}

	/**
	 * Strip prices from Store API product responses for guests.
	 *
	 * @param WP_REST_Response|WP_Error $response Response.
	 * @param array                     $handler  Route handler.
	 * @param WP_REST_Request           $request  Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function store_api( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $response instanceof WP_REST_Response || ! self::hiding() ) {
			return $response;
		}
		if ( ! preg_match( '#^/wc/store(/v\d+)?/products#', (string) $request->get_route() ) ) {
			return $response;
		}
		// The Store API returns nested objects; work on plain arrays.
		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		if ( ! is_array( $data ) ) {
			return $response;
		}
		if ( isset( $data['id'] ) ) {
			$data = self::strip_product( $data );
		} elseif ( is_array( $data ) ) {
			foreach ( $data as $i => $row ) {
				if ( is_array( $row ) && isset( $row['id'] ) ) {
					$data[ $i ] = self::strip_product( $row );
				}
			}
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Remove price fields from one Store API product.
	 *
	 * @param array $row Product data.
	 * @return array
	 */
	private static function strip_product( array $row ) {
		if ( isset( $row['prices'] ) && is_array( $row['prices'] ) ) {
			foreach ( array( 'price', 'regular_price', 'sale_price' ) as $k ) {
				if ( array_key_exists( $k, $row['prices'] ) ) {
					$row['prices'][ $k ] = '';
				}
			}
			unset( $row['prices']['price_range'] );
		}
		$row['price_html']     = self::message_html();
		$row['is_purchasable'] = false;
		if ( isset( $row['add_to_cart'] ) && is_array( $row['add_to_cart'] ) ) {
			$row['add_to_cart']['text'] = __( 'Read more', 'oakhammer-b2b' );
		}
		return $row;
	}
}

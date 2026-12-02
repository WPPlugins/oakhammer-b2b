<?php
/**
 * B2B price engine.
 *
 * For a logged-in B2B customer the most specific rule wins: variation → product → category → role →
 * store default (category, role and store levels come from the Pro add-on through `ohb2b_rule_chain`).
 * Then the add-on applies quantity breaks and the margin floor through `ohb2b_price_context`.
 * Retail customers and guests are never affected. All prices are computed on the server; the cart,
 * mini-cart, classic and block checkout, Store API and emails read the same numbers.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Price engine.
 */
class OHB2B_Pricing {

	const META_RULES = '_ohb2b_rules';

	/**
	 * Memo of computed prices for this request.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Recursion guard.
	 *
	 * @var bool
	 */
	private static $busy = false;

	/**
	 * Cart product objects whose price was set for their line quantity: spl_object_id => product.
	 * (The object is kept so its id can't be reused within the request.)
	 *
	 * @var WC_Product[]
	 */
	private static $locked = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'filter_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( __CLASS__, 'filter_price' ), 99, 2 );
		add_filter( 'woocommerce_variation_prices_price', array( __CLASS__, 'filter_variation_prices_price' ), 99, 3 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'variation_prices_hash' ), 99, 3 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'apply_cart_prices' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_cart_prices' ), 20 );
	}

	/**
	 * Clear the memo (costs or rules changed).
	 */
	public static function flush_memo() {
		self::$memo = array();
	}

	/**
	 * Rule types available now: fixed price and % off retail. Other plugins can add types through the
	 * `ohb2b_rule_types` filter and price them through `ohb2b_apply_rule`.
	 *
	 * @return array<string, string> type => label
	 */
	public static function rule_types() {
		$types = array(
			'fixed'       => __( 'Fixed price', 'oakhammer-b2b' ),
			'percent_off' => __( '% off retail', 'oakhammer-b2b' ),
		);
		/**
		 * Filter the rule types that may be used.
		 *
		 * @param array $types type => label.
		 */
		return (array) apply_filters( 'ohb2b_rule_types', $types );
	}

	/**
	 * Whether a rule type needs a cost.
	 *
	 * @param string $type Rule type.
	 * @return bool
	 */
	public static function is_cost_type( $type ) {
		/**
		 * Whether a rule type needs the product cost (rules that need a cost are skipped when there is none).
		 *
		 * @param bool   $needs Default false.
		 * @param string $type  Rule type.
		 */
		return (bool) apply_filters( 'ohb2b_rule_needs_cost', false, (string) $type );
	}

	/**
	 * Rule types a stored rule may have. Rules of other types are dropped when saved.
	 *
	 * @return string[]
	 */
	public static function valid_types() {
		/**
		 * Filter the rule types accepted when a rule is stored or read.
		 *
		 * @param string[] $types Types.
		 */
		return (array) apply_filters( 'ohb2b_valid_rule_types', array( 'fixed', 'percent_off' ) );
	}

	/**
	 * Clean a rule. Returns null when it is empty or of an unknown type.
	 *
	 * @param mixed $rule Raw rule.
	 * @return array{type:string, value:float}|null
	 */
	public static function normalize_rule( $rule ) {
		if ( ! is_array( $rule ) || empty( $rule['type'] ) || ! isset( $rule['value'] ) || '' === $rule['value'] || ! is_numeric( $rule['value'] ) ) {
			return null;
		}
		$type = sanitize_key( $rule['type'] );
		if ( ! in_array( $type, self::valid_types(), true ) ) {
			return null;
		}
		$value = (float) $rule['value'];
		if ( $value < 0 || ( 'percent_off' === $type && $value > 100 ) ) {
			return null;
		}
		return array(
			'type'  => $type,
			'value' => $value,
		);
	}

	/**
	 * All rules stored on a product or variation: role => rule.
	 *
	 * @param int $id Product or variation id.
	 * @return array
	 */
	public static function get_item_rules( $id ) {
		$rules = get_post_meta( $id, self::META_RULES, true );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Save rules on a product or variation (role => rule; empty rules are dropped).
	 *
	 * @param int   $id    Product or variation id.
	 * @param array $rules Rules.
	 */
	public static function save_item_rules( $id, array $rules ) {
		$clean = array();
		foreach ( $rules as $role => $rule ) {
			$rule = self::normalize_rule( $rule );
			if ( $rule ) {
				$clean[ sanitize_key( $role ) ] = $rule;
			}
		}
		if ( $clean ) {
			update_post_meta( $id, self::META_RULES, $clean );
		} else {
			delete_post_meta( $id, self::META_RULES );
		}
		OHB2B_Cost::invalidate( (int) $id );
	}

	/**
	 * Candidate rules for a product and role, most specific first.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param string     $role    B2B role.
	 * @return array[] Each: level, rule, source_id.
	 */
	public static function rule_chain( WC_Product $product, $role ) {
		$chain = array();
		if ( $product->is_type( 'variation' ) ) {
			$chain[] = array(
				'level'     => 'variation',
				'rule'      => self::item_rule( $product->get_id(), $role ),
				'source_id' => $product->get_id(),
			);
			$chain[] = array(
				'level'     => 'product',
				'rule'      => self::item_rule( $product->get_parent_id(), $role ),
				'source_id' => $product->get_parent_id(),
			);
		} else {
			$chain[] = array(
				'level'     => 'product',
				'rule'      => self::item_rule( $product->get_id(), $role ),
				'source_id' => $product->get_id(),
			);
		}
		/**
		 * Filter the rule chain. The Pro add-on appends category, role and store levels.
		 *
		 * @param array      $chain   Levels, most specific first.
		 * @param WC_Product $product Product.
		 * @param string     $role    Role.
		 */
		return (array) apply_filters( 'ohb2b_rule_chain', $chain, $product, $role );
	}

	/**
	 * Rule stored on an item for a role.
	 *
	 * @param int    $id   Product id.
	 * @param string $role Role.
	 * @return array|null
	 */
	public static function item_rule( $id, $role ) {
		$rules = self::get_item_rules( $id );
		return isset( $rules[ $role ] ) ? self::normalize_rule( $rules[ $role ] ) : null;
	}

	/**
	 * Retail price the rules start from: the regular price, else the active price.
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	public static function retail( WC_Product $product ) {
		// Stored values, not unsaved changes: cart lines carry a price we set ourselves.
		$data    = $product->get_data();
		$regular = isset( $data['regular_price'] ) ? $data['regular_price'] : '';
		if ( '' === $regular || null === $regular ) {
			$regular = isset( $data['price'] ) ? $data['price'] : '';
		}
		return ( '' === $regular || null === $regular || ! is_numeric( $regular ) ) ? null : (float) $regular;
	}

	/**
	 * What a retail customer pays right now: the active price (the sale price while a sale runs).
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	public static function active_retail( WC_Product $product ) {
		$data = $product->get_data();
		$p    = isset( $data['price'] ) ? $data['price'] : '';
		return ( '' === $p || null === $p || ! is_numeric( $p ) ) ? null : (float) $p;
	}

	/**
	 * Apply one rule.
	 *
	 * @param array      $rule   Rule.
	 * @param float|null $retail Retail price.
	 * @param float|null $cost   Cost.
	 * @return float|null Null when the rule can't apply.
	 */
	public static function apply_rule( array $rule, $retail, $cost ) {
		switch ( $rule['type'] ) {
			case 'fixed':
				return (float) $rule['value'];
			case 'percent_off':
				return null === $retail ? null : $retail * ( 1 - $rule['value'] / 100 );
		}
		/**
		 * Price a rule type added by another plugin. Return a float, or null when it can't apply.
		 *
		 * @param float|null $price  Default null.
		 * @param array      $rule   Rule (type, value).
		 * @param float|null $retail Retail price.
		 * @param float|null $cost   Cost.
		 */
		$p = apply_filters( 'ohb2b_apply_rule', null, $rule, $retail, $cost );
		return null === $p ? null : (float) $p;
	}

	/**
	 * B2B price for a product, user and quantity.
	 *
	 * @param WC_Product|int $product Product or id.
	 * @param int|null       $user_id User; defaults to the current user.
	 * @param int            $qty     Line quantity (for quantity breaks).
	 * @return array|null Null for retail customers/guests or when no price can be found. Keys: price,
	 *                    retail, role, level, rule, cost, cost_source, qty, qty_break, floor, floored, notes.
	 */
	public static function compute( $product, $user_id = null, $qty = 1 ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product ) {
			return null;
		}
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		$role    = ohb2b_user_role( $user_id );
		if ( '' === $role ) {
			return null;
		}
		return self::compute_for_role( $product, $role, $qty, $user_id );
	}

	/**
	 * B2B price for a role (used for customers and for the previews on admin screens).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $role    B2B role.
	 * @param int        $qty     Quantity.
	 * @param int        $user_id Customer, or 0 for a preview.
	 * @return array|null See compute().
	 */
	public static function compute_for_role( $product, $role, $qty = 1, $user_id = 0 ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product || '' === (string) $role ) {
			return null;
		}
		$qty = max( 1, (int) $qty );
		$key = $product->get_id() . '|' . $role . '|' . (int) $user_id . '|' . $qty . '|' . OHB2B_Cost::generation();
		if ( array_key_exists( $key, self::$memo ) ) {
			return self::$memo[ $key ];
		}

		$retail = self::retail( $product );
		$cost   = ohb2b_get_cost( $product );
		$types  = self::rule_types();
		$notes  = array();
		$price  = null;
		$level  = 'retail';
		$rule   = null;

		foreach ( self::rule_chain( $product, $role ) as $candidate ) {
			$r = isset( $candidate['rule'] ) ? self::normalize_rule( $candidate['rule'] ) : null;
			if ( ! $r || ! isset( $types[ $r['type'] ] ) ) {
				continue;
			}
			if ( self::is_cost_type( $r['type'] ) && null === $cost['cost'] ) {
				// No cost anywhere: skip cost-based rules and fall back to fixed / % off retail.
				$notes[] = 'no_cost';
				continue;
			}
			$p = self::apply_rule( $r, $retail, $cost['cost'] );
			if ( null === $p ) {
				continue;
			}
			$price = $p;
			$level = $candidate['level'];
			$rule  = $r;
			break;
		}

		$active = self::active_retail( $product );
		if ( null === $price ) {
			// No rule: B2B customers pay what retail customers pay now.
			$price = null !== $active ? $active : $retail;
			if ( null === $price ) {
				self::$memo[ $key ] = null;
				return null;
			}
		}
		/**
		 * Whether a B2B price may never be higher than what retail customers pay right now (e.g. during a
		 * sale). The margin floor still applies afterwards.
		 *
		 * @param bool       $cap     Cap. Default true.
		 * @param WC_Product $product Product.
		 * @param string     $role    Role.
		 */
		if ( null !== $active && $price > $active + 0.00001 && apply_filters( 'ohb2b_cap_at_retail', true, $product, $role ) ) {
			$price   = $active;
			$notes[] = 'capped_at_retail';
		}
		if ( null === $cost['cost'] ) {
			$notes[] = 'margin_not_checked';
		}

		$ctx = array(
			'price'       => max( 0.0, (float) $price ),
			'retail'      => $retail,
			'role'        => $role,
			'level'       => $level,
			'rule'        => $rule,
			'cost'        => $cost['cost'],
			'cost_source' => $cost['source'],
			'qty'         => $qty,
			'qty_break'   => null,
			'floor'       => null,
			'floored'     => false,
			'notes'       => array_values( array_unique( $notes ) ),
		);

		/**
		 * Filter the computed price context. The Pro add-on applies quantity breaks, then the margin floor.
		 *
		 * @param array      $ctx     Context.
		 * @param WC_Product $product Product.
		 * @param int        $user_id User id.
		 */
		$ctx          = (array) apply_filters( 'ohb2b_price_context', $ctx, $product, $user_id );
		$ctx['price'] = round( (float) $ctx['price'], wc_get_price_decimals() );

		self::$memo[ $key ] = $ctx;
		return $ctx;
	}

	/**
	 * Filter a product's active price for B2B customers.
	 *
	 * @param string     $price   Price.
	 * @param WC_Product $product Product.
	 * @return string|float
	 */
	public static function filter_price( $price, $product ) {
		if ( self::$busy || ! $product instanceof WC_Product ) {
			return $price;
		}
		if ( isset( self::$locked[ spl_object_id( $product ) ] ) && self::$locked[ spl_object_id( $product ) ] === $product ) {
			return $price; // Cart line: already priced for its quantity.
		}
		if ( ! is_user_logged_in() && ! get_current_user_id() ) {
			return $price;
		}
		self::$busy = true;
		try {
			$ctx = self::compute( $product );
		} finally {
			self::$busy = false;
		}
		return null === $ctx ? $price : $ctx['price'];
	}

	/**
	 * Variation prices used for variable product price ranges.
	 *
	 * @param string               $price     Price.
	 * @param WC_Product_Variation $variation Variation.
	 * @param WC_Product           $product   Parent.
	 * @return string|float
	 */
	public static function filter_variation_prices_price( $price, $variation, $product ) {
		unset( $product );
		return self::filter_price( $price, $variation );
	}

	/**
	 * Make WooCommerce cache variation prices per B2B role and cost generation.
	 *
	 * @param array      $hash         Hash parts.
	 * @param WC_Product $product      Product.
	 * @param bool       $for_display  For display.
	 * @return array
	 */
	public static function variation_prices_hash( $hash, $product, $for_display ) {
		unset( $product, $for_display );
		$role = ohb2b_user_role();
		if ( '' !== $role ) {
			$hash[] = 'ohb2b:' . $role . ':' . get_current_user_id() . ':' . OHB2B_Cost::generation();
		}
		return $hash;
	}

	/**
	 * Show the retail price struck through next to the B2B price.
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( ! $product instanceof WC_Product || ! ( $product->is_type( 'simple' ) || $product->is_type( 'variation' ) ) ) {
			return $html;
		}
		$ctx = self::compute( $product );
		if ( null === $ctx || null === $ctx['retail'] || $ctx['price'] >= $ctx['retail'] - 0.004 ) {
			return $html;
		}
		$html = wc_format_sale_price(
			wc_get_price_to_display( $product, array( 'price' => $ctx['retail'] ) ),
			wc_get_price_to_display( $product, array( 'price' => $ctx['price'] ) )
		) . $product->get_price_suffix();
		/**
		 * Filter the B2B price HTML.
		 *
		 * @param string     $html    HTML.
		 * @param WC_Product $product Product.
		 * @param array      $ctx     Price context.
		 */
		return (string) apply_filters( 'ohb2b_price_html', $html, $product, $ctx );
	}

	/**
	 * Price each cart line for its quantity (quantity breaks) before totals are calculated.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function apply_cart_prices( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			$cart = WC()->cart;
		}
		if ( ! $cart || ! ohb2b_is_b2b() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			/**
			 * Let an add-on price a cart line itself (return a float), e.g. a quote-locked price.
			 *
			 * @param float|null $price Price or null.
			 * @param array      $item  Cart item.
			 */
			$override = apply_filters( 'ohb2b_cart_item_price', null, $item );
			if ( null !== $override ) {
				$price = (float) $override;
			} else {
				$product = $item['data'];
				unset( self::$locked[ spl_object_id( $product ) ] );
				$ctx = self::compute( $product, null, (int) $item['quantity'] );
				if ( null === $ctx ) {
					continue;
				}
				$price = $ctx['price'];
			}
			$item['data']->set_price( $price );
			self::$locked[ spl_object_id( $item['data'] ) ] = $item['data'];
		}
	}
}

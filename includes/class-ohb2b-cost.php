<?php
/**
 * Cost resolution — the one place pricing and margin math gets a cost from.
 *
 * Order:
 *   1. Filter `oakhammer_product_cost` (shared by Oakhammer plugins; returns float or null).
 *   2. Oakhammer BOM Pricing, read directly when it is active (rolled-up cost for kits, unit cost for parts).
 *   3. WooCommerce core cost of goods, when that feature is on.
 *   4. This plugin's own cost field, `_ohb2b_cost`.
 *   5. None: cost-based rules don't apply and margins aren't checked.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cost resolver and price cache invalidation.
 */
class OHB2B_Cost {

	const META_COST = '_ohb2b_cost';

	/**
	 * Meta keys that feed a cost. A write to any of them clears cached B2B prices.
	 */
	const WATCHED_META = array( '_ohb2b_cost', '_ohb2b_rules', '_cogs_total_value', '_ohbp_cost', '_ohbp_rolled_cost' );

	/**
	 * Per-request memo: id => result.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		// BOM Pricing fires these only when it is active; listening is harmless otherwise.
		add_action( 'ohbp_component_cost_changed', array( __CLASS__, 'on_bom_cost_changed' ), 10, 1 );
		add_action( 'ohbp_assembly_cost_changed', array( __CLASS__, 'on_bom_cost_changed' ), 10, 1 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta_deleted' ), 10, 3 );
		// BOM Pricing activated or deactivated: every cost may come from somewhere else now.
		add_action( 'activated_plugin', array( __CLASS__, 'flush_all' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'flush_all' ) );
	}

	/**
	 * Whether Oakhammer BOM Pricing is loaded in this request.
	 *
	 * @return bool
	 */
	public static function bom_active() {
		if ( ! did_action( 'ohbp_loaded' ) || ! defined( 'OHBP_FILE' ) ) {
			return false;
		}
		// Still active? (It can be deactivated later in the same request.)
		$basename = plugin_basename( OHBP_FILE );
		if ( in_array( $basename, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $basename ] );
	}

	/**
	 * Whether WooCommerce core cost of goods is enabled.
	 *
	 * @return bool
	 */
	public static function wc_cogs_enabled() {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) || ! method_exists( 'WC_Product', 'get_cogs_value' ) ) {
			return false;
		}
		return (bool) \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' );
	}

	/**
	 * Resolve a cost.
	 *
	 * @param WC_Product|int $product Product, variation or id.
	 * @return array{cost: float|null, source: string}
	 */
	public static function get( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product ) {
			return array(
				'cost'   => null,
				'source' => 'none',
			);
		}
		$id = $product->get_id();
		if ( isset( self::$memo[ $id ] ) ) {
			return self::$memo[ $id ];
		}

		$result = array(
			'cost'   => null,
			'source' => 'none',
		);

		/**
		 * Shared cost filter for Oakhammer plugins. Return a float to answer, or null to pass.
		 *
		 * @param float|null $cost    Cost.
		 * @param int        $id      Product or variation id.
		 * @param WC_Product $product Product.
		 */
		$filtered = apply_filters( 'oakhammer_product_cost', null, $id, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- shared across Oakhammer plugins by design.
		if ( null !== $filtered && is_numeric( $filtered ) ) {
			$result = array(
				'cost'   => (float) $filtered,
				/**
				 * Source key reported for a cost answered through `oakhammer_product_cost`.
				 *
				 * @param string $source Default 'bom' (BOM Pricing is the provider).
				 * @param int    $id     Product id.
				 */
				'source' => (string) apply_filters( 'ohb2b_filtered_cost_source', 'bom', $id ),
			);
		}

		if ( null === $result['cost'] && self::bom_active() ) {
			$c = self::bom_cost( $product );
			if ( null !== $c ) {
				$result = array(
					'cost'   => $c,
					'source' => 'bom',
				);
			}
		}

		if ( null === $result['cost'] ) {
			$c = self::cogs_cost( $product );
			if ( null !== $c ) {
				$result = array(
					'cost'   => $c,
					'source' => 'woo_cogs',
				);
			}
		}

		if ( null === $result['cost'] ) {
			$c = self::own_cost( $product );
			if ( null !== $c ) {
				$result = array(
					'cost'   => $c,
					'source' => 'ohb2b',
				);
			}
		}

		self::$memo[ $id ] = $result;
		return $result;
	}

	/**
	 * Cost from BOM Pricing's stored meta (works with BOM Pricing 0.2.0 as shipped).
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	public static function bom_cost( WC_Product $product ) {
		$id     = $product->get_id();
		$rolled = get_post_meta( $id, '_ohbp_rolled_cost', true );
		if ( is_numeric( $rolled ) ) {
			return (float) $rolled;
		}
		$unit = get_post_meta( $id, '_ohbp_cost', true );
		if ( ! is_numeric( $unit ) && $product->is_type( 'variation' ) ) {
			// BOM Pricing: a variation without its own cost uses the parent's.
			$unit = get_post_meta( $product->get_parent_id(), '_ohbp_cost', true );
		}
		return is_numeric( $unit ) ? (float) $unit : null;
	}

	/**
	 * Cost from WooCommerce core cost of goods, when enabled and set.
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	public static function cogs_cost( WC_Product $product ) {
		if ( ! self::wc_cogs_enabled() ) {
			return null;
		}
		$defined = $product->get_cogs_value();
		if ( null === $defined && $product->is_type( 'variation' ) ) {
			$parent  = wc_get_product( $product->get_parent_id() );
			$defined = $parent ? $parent->get_cogs_value() : null;
		}
		if ( null === $defined ) {
			return null;
		}
		return (float) $product->get_cogs_total_value();
	}

	/**
	 * This plugin's own cost field. Variations fall back to the parent.
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	public static function own_cost( WC_Product $product ) {
		$v = get_post_meta( $product->get_id(), self::META_COST, true );
		if ( ! is_numeric( $v ) && $product->is_type( 'variation' ) ) {
			$v = get_post_meta( $product->get_parent_id(), self::META_COST, true );
		}
		return is_numeric( $v ) ? (float) $v : null;
	}

	/**
	 * Which source would answer if our own field were empty (used to decide whether to show the field).
	 *
	 * @param WC_Product $product Product.
	 * @return string Source key, or 'none'.
	 */
	public static function external_source( WC_Product $product ) {
		$r = self::get( $product );
		if ( null !== $r['cost'] && 'ohb2b' !== $r['source'] ) {
			return $r['source'];
		}
		return 'none';
	}

	/**
	 * BOM Pricing says a cost changed.
	 *
	 * @param int $id Product id.
	 */
	public static function on_bom_cost_changed( $id ) {
		self::invalidate( (int) $id );
	}

	/**
	 * A post meta write.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Post id.
	 * @param string $key       Meta key.
	 */
	public static function on_meta( $meta_id, $object_id, $key ) {
		if ( in_array( $key, self::WATCHED_META, true ) ) {
			self::invalidate( (int) $object_id );
		}
	}

	/**
	 * A post meta delete.
	 *
	 * @param string[] $meta_ids  Meta ids.
	 * @param int      $object_id Post id.
	 * @param string   $key       Meta key.
	 */
	public static function on_meta_deleted( $meta_ids, $object_id, $key ) {
		self::on_meta( 0, $object_id, $key );
	}

	/**
	 * Clear cached costs and B2B prices for a product (and its parent/children).
	 *
	 * @param int $id Product or variation id.
	 */
	public static function invalidate( $id ) {
		$ids = array( $id );
		$pt  = get_post_type( $id );
		if ( 'product_variation' === $pt ) {
			$ids[] = (int) wp_get_post_parent_id( $id );
		} elseif ( 'product' === $pt ) {
			$ids = array_merge(
				$ids,
				array_map(
					'intval',
					get_children(
						array(
							'post_parent' => $id,
							'post_type'   => 'product_variation',
							'fields'      => 'ids',
						)
					)
				)
			);
		}
		foreach ( $ids as $pid ) {
			unset( self::$memo[ $pid ] );
		}
		self::bump_generation();
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			foreach ( array_unique( array_filter( $ids ) ) as $pid ) {
				if ( 'product' === get_post_type( $pid ) ) {
					wc_delete_product_transients( $pid );
				}
			}
		}
		/**
		 * Fires after B2B cost/price caches for a product were cleared.
		 *
		 * @param int $id Product or variation id.
		 */
		do_action( 'ohb2b_price_cache_cleared', $id );
	}

	/**
	 * Clear everything (plugin activated/deactivated, settings saved).
	 */
	public static function flush_all() {
		self::$memo = array();
		self::bump_generation();
	}

	/**
	 * Clear the per-request memo only.
	 */
	public static function flush_memo() {
		self::$memo = array();
	}

	/**
	 * Cache generation: part of every B2B price cache key and of WooCommerce's variation price hash.
	 *
	 * @return int
	 */
	public static function generation() {
		return (int) get_option( 'ohb2b_price_gen', 1 );
	}

	/**
	 * Move to a new cache generation.
	 */
	private static function bump_generation() {
		update_option( 'ohb2b_price_gen', self::generation() + 1, true );
		OHB2B_Pricing::flush_memo();
	}
}

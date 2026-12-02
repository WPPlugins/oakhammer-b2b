<?php
/**
 * Product editor: B2B tab (products) and B2B block (variations).
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product editor fields.
 */
class OHB2B_Admin_Product {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'variation_fields' ), 30, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'css' ), 20 );
	}

	/**
	 * Small styles on product screens, added to WooCommerce's admin stylesheet.
	 */
	public static function css() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id || ! wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) {
			return;
		}
		wp_add_inline_style( 'woocommerce_admin_styles', '#woocommerce-product-data ul.wc-tabs li.ohb2b_options a::before{content:"\f307"}.ohb2b-rules{margin:4px 12px 12px;border-collapse:collapse}.ohb2b-rules th,.ohb2b-rules td{padding:4px 8px 4px 0;text-align:left;vertical-align:middle}.ohb2b-rules input[type=text]{width:7em}.ohb2b-cost-line{margin:12px;color:#50575e}.ohb2b-h{margin:16px 12px 4px}.ohb2b-desc{margin:0 12px 6px!important}.ohb2b-preview{white-space:nowrap}.ohb2b-cost-line strong{color:#1d2327}.woocommerce_variation .ohb2b-var{clear:both;border-top:1px solid #eee;padding-top:6px}' );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['ohb2b'] = array(
			'label'    => __( 'B2B', 'oakhammer-b2b' ),
			'target'   => 'ohb2b_product_data',
			'class'    => array( 'hide_if_grouped', 'hide_if_external' ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Cost line, e.g. "Cost $182.40 · from BOM Pricing".
	 *
	 * @param WC_Product $product Product.
	 * @return string HTML.
	 */
	public static function cost_line( WC_Product $product ) {
		$cost = ohb2b_get_cost( $product );
		$text = ohb2b_cost_text( $cost );
		return '<p class="ohb2b-cost-line" data-ohb2b-cost-source="' . esc_attr( $cost['source'] ) . '"><strong>' . esc_html( $text ) . '</strong></p>';
	}

	/**
	 * Rule table rows for every B2B role.
	 *
	 * @param string $name_prefix Input name prefix, e.g. ohb2b_rules or ohb2b_var_rules[3].
	 * @param array  $rules       Current rules.
	 * @return string HTML.
	 */
	public static function rules_table( $name_prefix, array $rules, $product = null ) {
		$types   = OHB2B_Pricing::rule_types();
		$preview = $product instanceof WC_Product && ! $product->is_type( 'variable' );
		$html    = '<table class="ohb2b-rules"><thead><tr><th>' . esc_html__( 'Customer role', 'oakhammer-b2b' ) . '</th><th>' . esc_html__( 'Price rule', 'oakhammer-b2b' ) . '</th><th>' . esc_html__( 'Value', 'oakhammer-b2b' ) . '</th>' . ( $preview ? '<th>' . esc_html__( 'Price now (qty 1)', 'oakhammer-b2b' ) . '</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( ohb2b_roles() as $slug => $role ) {
			$cur   = isset( $rules[ $slug ] ) && is_array( $rules[ $slug ] ) ? $rules[ $slug ] : array();
			$type  = isset( $cur['type'] ) ? $cur['type'] : '';
			$value = isset( $cur['value'] ) ? wc_format_localized_decimal( $cur['value'] ) : '';
			$html .= '<tr><td>' . esc_html( $role['label'] ) . '</td><td><select name="' . esc_attr( $name_prefix . '[' . $slug . '][type]' ) . '">';
			$html .= '<option value="">' . esc_html__( '— Use next level —', 'oakhammer-b2b' ) . '</option>';
			foreach ( $types as $k => $label ) {
				$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $type, $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			if ( '' !== $type && ! isset( $types[ $type ] ) ) {
				// A rule type no active plugin provides: keep it, but say it isn't applied.
				$html .= '<option value="' . esc_attr( $type ) . '" selected>' . esc_html__( 'Not available (not applied)', 'oakhammer-b2b' ) . '</option>';
			}
			$html .= '</select></td><td><input type="text" class="wc_input_price" name="' . esc_attr( $name_prefix . '[' . $slug . '][value]' ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'price or %', 'oakhammer-b2b' ) . '"></td>';
			if ( $preview ) {
				$html .= '<td class="ohb2b-preview">' . wp_kses_post( self::preview_text( $product, $slug ) ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table>';
		return $html;
	}

	/**
	 * What a role pays now, with margin and where the price came from (saved values).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $role    Role.
	 * @return string HTML.
	 */
	public static function preview_text( WC_Product $product, $role ) {
		$ctx = OHB2B_Pricing::compute_for_role( $product, $role );
		if ( null === $ctx ) {
			return '—';
		}
		$levels = array(
			'variation' => __( 'variation rule', 'oakhammer-b2b' ),
			'product'   => __( 'product rule', 'oakhammer-b2b' ),
			'category'  => __( 'category rule', 'oakhammer-b2b' ),
			'role'      => __( 'role default', 'oakhammer-b2b' ),
			'store'     => __( 'store default', 'oakhammer-b2b' ),
			'retail'    => __( 'retail price', 'oakhammer-b2b' ),
		);
		$bits   = array( isset( $levels[ $ctx['level'] ] ) ? $levels[ $ctx['level'] ] : $ctx['level'] );
		$m      = ohb2b_margin_pct( $ctx['price'], $ctx['cost'] );
		if ( null !== $m ) {
			/* translators: %s: margin percent */
			$bits[] = sprintf( __( '%s%% margin', 'oakhammer-b2b' ), wc_format_localized_decimal( $m ) );
		}
		if ( ! empty( $ctx['floored'] ) ) {
			$bits[] = __( 'raised to margin floor', 'oakhammer-b2b' );
		}
		return '<strong>' . wc_price( $ctx['price'] ) . '</strong> <span class="description">' . esc_html( implode( ' · ', $bits ) ) . '</span>';
	}

	/**
	 * Product panel.
	 */
	public static function panel() {
		global $post;
		$product = wc_get_product( $post );
		if ( ! $product ) {
			return;
		}
		echo '<div id="ohb2b_product_data" class="panel woocommerce_options_panel hidden">';
		echo '<input type="hidden" name="ohb2b_panel" value="1">';
		echo wp_kses_post( self::cost_line( $product ) );

		if ( 'none' === OHB2B_Cost::external_source( $product ) ) {
			woocommerce_wp_text_input(
				array(
					'id'          => '_ohb2b_cost',
					'label'       => __( 'Cost', 'oakhammer-b2b' ),
					'desc_tip'    => true,
					'description' => __( 'Your cost for this item. Used for cost-based wholesale prices and margin checks. Only shown when no other cost source (BOM Pricing, WooCommerce cost of goods) has a cost.', 'oakhammer-b2b' ),
					'data_type'   => 'price',
					'value'       => wc_format_localized_price( (string) get_post_meta( $product->get_id(), '_ohb2b_cost', true ) ),
				)
			);
		}

		echo '<h4 class="ohb2b-h">' . esc_html__( 'Wholesale prices', 'oakhammer-b2b' ) . '</h4>';
		echo '<p class="ohb2b-desc description">' . esc_html( $product->is_type( 'variable' ) ? __( 'Applies to every variation that has no rule of its own. Set variation rules on the Variations tab.', 'oakhammer-b2b' ) : __( 'Fixed price: what B2B customers pay. % off retail: discount from the regular price. Leave a role on "Use next level" to fall back to the category, role or store default.', 'oakhammer-b2b' ) ) . '</p>';
		echo self::rules_table( 'ohb2b_rules', OHB2B_Pricing::get_item_rules( $product->get_id() ), $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
		/**
		 * Fires at the end of the product B2B panel.
		 *
		 * @param WC_Product $product Product.
		 */
		do_action( 'ohb2b_product_panel_after', $product );
		echo '</div>';
	}

	/**
	 * Read posted rules for the roles on screen, keeping rules for roles that aren't shown.
	 *
	 * @param array $posted   Posted role => rule.
	 * @param array $existing Existing rules.
	 * @return array
	 */
	private static function merge_posted_rules( $posted, array $existing ) {
		$out = $existing;
		foreach ( array_keys( ohb2b_roles() ) as $slug ) {
			unset( $out[ $slug ] );
			if ( isset( $posted[ $slug ] ) && is_array( $posted[ $slug ] ) ) {
				$type  = isset( $posted[ $slug ]['type'] ) ? sanitize_key( $posted[ $slug ]['type'] ) : '';
				$value = isset( $posted[ $slug ]['value'] ) ? wc_format_decimal( sanitize_text_field( $posted[ $slug ]['value'] ) ) : '';
				$rule  = OHB2B_Pricing::normalize_rule(
					array(
						'type'  => $type,
						'value' => $value,
					)
				);
				if ( $rule ) {
					$out[ $slug ] = $rule;
				}
			}
		}
		return $out;
	}

	/**
	 * Save the product panel. WooCommerce has verified the nonce and capability before this action.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by WooCommerce (woocommerce_meta_nonce) before this hook.
		if ( empty( $_POST['ohb2b_panel'] ) ) {
			return;
		}
		$posted = isset( $_POST['ohb2b_rules'] ) && is_array( $_POST['ohb2b_rules'] ) ? map_deep( wp_unslash( $_POST['ohb2b_rules'] ), 'sanitize_text_field' ) : array();
		$rules  = self::merge_posted_rules( $posted, OHB2B_Pricing::get_item_rules( $product->get_id() ) );
		if ( $rules ) {
			$product->update_meta_data( OHB2B_Pricing::META_RULES, $rules );
		} else {
			$product->delete_meta_data( OHB2B_Pricing::META_RULES );
		}
		if ( isset( $_POST['_ohb2b_cost'] ) ) {
			$cost = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_ohb2b_cost'] ) ) );
			if ( '' === $cost || ! is_numeric( $cost ) ) {
				$product->delete_meta_data( '_ohb2b_cost' );
			} else {
				$product->update_meta_data( '_ohb2b_cost', wc_format_decimal( $cost, 4 ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Variation block.
	 *
	 * @param int     $loop           Index.
	 * @param array   $variation_data Data.
	 * @param WP_Post $variation      Variation post.
	 */
	public static function variation_fields( $loop, $variation_data, $variation ) {
		unset( $variation_data );
		$v = wc_get_product( $variation->ID );
		if ( ! $v ) {
			return;
		}
		$loop = (int) $loop;
		echo '<div class="ohb2b-var form-row form-row-full">';
		echo '<input type="hidden" name="ohb2b_var_panel[' . esc_attr( (string) $loop ) . ']" value="1">';
		echo '<strong>' . esc_html__( 'B2B', 'oakhammer-b2b' ) . '</strong>';
		echo wp_kses_post( self::cost_line( $v ) );
		if ( 'none' === OHB2B_Cost::external_source( $v ) || '' !== (string) get_post_meta( $v->get_id(), '_ohb2b_cost', true ) ) {
			echo '<p><label>' . esc_html__( 'Cost', 'oakhammer-b2b' ) . ' <input type="text" class="wc_input_price" name="ohb2b_var_cost[' . esc_attr( (string) $loop ) . ']" value="' . esc_attr( wc_format_localized_price( (string) get_post_meta( $v->get_id(), '_ohb2b_cost', true ) ) ) . '" placeholder="' . esc_attr__( 'Same as parent', 'oakhammer-b2b' ) . '"></label></p>';
		}
		echo self::rules_table( 'ohb2b_var_rules[' . $loop . ']', OHB2B_Pricing::get_item_rules( $v->get_id() ), $v ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
		echo '</div>';
	}

	/**
	 * Save a variation. WooCommerce checks the save-variations nonce and edit_products before this hook.
	 *
	 * @param int $variation_id Variation id.
	 * @param int $i            Index.
	 */
	public static function save_variation( $variation_id, $i ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by WooCommerce (save-variations) before this hook.
		if ( empty( $_POST['ohb2b_var_panel'][ $i ] ) ) {
			return;
		}
		$posted = isset( $_POST['ohb2b_var_rules'][ $i ] ) && is_array( $_POST['ohb2b_var_rules'][ $i ] ) ? map_deep( wp_unslash( $_POST['ohb2b_var_rules'][ $i ] ), 'sanitize_text_field' ) : array();
		$rules  = self::merge_posted_rules( $posted, OHB2B_Pricing::get_item_rules( $variation_id ) );
		if ( $rules ) {
			update_post_meta( $variation_id, OHB2B_Pricing::META_RULES, $rules );
		} else {
			delete_post_meta( $variation_id, OHB2B_Pricing::META_RULES );
		}
		if ( isset( $_POST['ohb2b_var_cost'][ $i ] ) ) {
			$cost = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['ohb2b_var_cost'][ $i ] ) ) );
			if ( '' === $cost || ! is_numeric( $cost ) ) {
				delete_post_meta( $variation_id, '_ohb2b_cost' );
			} else {
				update_post_meta( $variation_id, '_ohb2b_cost', wc_format_decimal( $cost, 4 ) );
			}
		}
		// phpcs:enable
	}
}
